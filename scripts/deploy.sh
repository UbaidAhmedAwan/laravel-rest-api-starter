#!/usr/bin/env bash
#
# Deploy the API to AWS ECS Fargate.
#
# Flow:
#   1. Build & tag the Docker image (with the git short SHA).
#   2. Push to ECR.
#   3. Run `php artisan migrate --force` as a one-off ECS task.
#   4. Force a new deployment of the service so it picks up the new image.
#
# Required env (export before running, or source from a .env.deploy file):
#   AWS_REGION              e.g. us-east-1
#   AWS_ACCOUNT_ID          12-digit account id
#   ECR_REPOSITORY          e.g. laravel-rest-api-starter
#   ECS_CLUSTER             e.g. api-prod
#   ECS_SERVICE             e.g. api-web
#   ECS_TASK_DEFINITION     family name of the task def used for migrations
#   ECS_SUBNETS             comma-separated subnet ids (for the migrate task)
#   ECS_SECURITY_GROUPS     comma-separated security-group ids
#
# Usage:  ./scripts/deploy.sh

set -Eeuo pipefail

require() {
  local var="$1"
  if [[ -z "${!var:-}" ]]; then
    echo "ERROR: \$$var is not set" >&2
    exit 1
  fi
}

for v in AWS_REGION AWS_ACCOUNT_ID ECR_REPOSITORY ECS_CLUSTER ECS_SERVICE \
         ECS_TASK_DEFINITION ECS_SUBNETS ECS_SECURITY_GROUPS; do
  require "$v"
done

GIT_SHA="$(git rev-parse --short HEAD)"
IMAGE_TAG="${IMAGE_TAG:-$GIT_SHA}"
REGISTRY="${AWS_ACCOUNT_ID}.dkr.ecr.${AWS_REGION}.amazonaws.com"
IMAGE_URI="${REGISTRY}/${ECR_REPOSITORY}:${IMAGE_TAG}"

log() { printf "\033[1;34m[deploy]\033[0m %s\n" "$*"; }

log "Image: ${IMAGE_URI}"

# 1. ECR login
log "Logging in to ECR (${REGISTRY})"
aws ecr get-login-password --region "${AWS_REGION}" \
  | docker login --username AWS --password-stdin "${REGISTRY}"

# 2. Build & push (linux/amd64 so it always matches Fargate, even if you're on Apple Silicon)
log "Building image (linux/amd64)"
docker buildx build \
  --platform linux/amd64 \
  --file docker/Dockerfile \
  --target runtime \
  --tag "${IMAGE_URI}" \
  --tag "${REGISTRY}/${ECR_REPOSITORY}:latest" \
  --push \
  .

# 3. Run migrations as a one-off task. We override the container command on
#    the existing task definition so we don't need a separate migration TD.
log "Running migrations as one-off ECS task"
CONTAINER_NAME="$(aws ecs describe-task-definition \
  --task-definition "${ECS_TASK_DEFINITION}" \
  --region "${AWS_REGION}" \
  --query 'taskDefinition.containerDefinitions[0].name' \
  --output text)"

OVERRIDES=$(cat <<JSON
{
  "containerOverrides": [{
    "name": "${CONTAINER_NAME}",
    "command": ["php", "artisan", "migrate", "--force"]
  }]
}
JSON
)

NETWORK=$(cat <<JSON
{
  "awsvpcConfiguration": {
    "subnets": [$(echo "$ECS_SUBNETS" | sed 's/,/","/g; s/^/"/; s/$/"/')],
    "securityGroups": [$(echo "$ECS_SECURITY_GROUPS" | sed 's/,/","/g; s/^/"/; s/$/"/')],
    "assignPublicIp": "DISABLED"
  }
}
JSON
)

TASK_ARN="$(aws ecs run-task \
  --cluster "${ECS_CLUSTER}" \
  --launch-type FARGATE \
  --task-definition "${ECS_TASK_DEFINITION}" \
  --overrides "${OVERRIDES}" \
  --network-configuration "${NETWORK}" \
  --region "${AWS_REGION}" \
  --query 'tasks[0].taskArn' \
  --output text)"

log "Migration task: ${TASK_ARN}"
aws ecs wait tasks-stopped \
  --cluster "${ECS_CLUSTER}" \
  --tasks "${TASK_ARN}" \
  --region "${AWS_REGION}"

EXIT_CODE="$(aws ecs describe-tasks \
  --cluster "${ECS_CLUSTER}" \
  --tasks "${TASK_ARN}" \
  --region "${AWS_REGION}" \
  --query 'tasks[0].containers[0].exitCode' \
  --output text)"

if [[ "${EXIT_CODE}" != "0" ]]; then
  echo "ERROR: migrations exited with status ${EXIT_CODE}" >&2
  aws ecs describe-tasks \
    --cluster "${ECS_CLUSTER}" \
    --tasks "${TASK_ARN}" \
    --region "${AWS_REGION}" >&2
  exit 1
fi
log "Migrations OK"

# 4. Roll the service. Fargate handles draining the old tasks behind the LB.
log "Forcing new deployment of ${ECS_SERVICE}"
aws ecs update-service \
  --cluster "${ECS_CLUSTER}" \
  --service "${ECS_SERVICE}" \
  --force-new-deployment \
  --region "${AWS_REGION}" \
  --query 'service.deployments[0].{status:status,desired:desiredCount,running:runningCount}' \
  --output table

log "Waiting for service to stabilize"
aws ecs wait services-stable \
  --cluster "${ECS_CLUSTER}" \
  --services "${ECS_SERVICE}" \
  --region "${AWS_REGION}"

log "Deployed ${IMAGE_TAG} to ${ECS_SERVICE}"

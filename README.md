# laravel-rest-api-starter

[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE) [![Laravel 11](https://img.shields.io/badge/Laravel-11-FF2D20.svg?style=flat-square)](https://laravel.com) [![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg?style=flat-square)](https://www.php.net) [![Sanctum](https://img.shields.io/badge/Auth-Sanctum-4E5D94.svg?style=flat-square)](https://laravel.com/docs/sanctum) [![Pest](https://img.shields.io/badge/Tests-Pest%203-9B59B6.svg?style=flat-square)](https://pestphp.com) [![AWS ECS](https://img.shields.io/badge/AWS-ECS-FF9900.svg?style=flat-square)](https://aws.amazon.com/ecs/) [![Docker](https://img.shields.io/badge/Docker-multi--stage-2496ED.svg?style=flat-square)](https://www.docker.com)

A no-nonsense Laravel 11 REST API starter. The goal is a project you can clone, get green tests inside five minutes, and deploy to AWS ECS Fargate with a single bash script. Opinionated where it should be, boring where it should be.

What's in the box:

- Laravel 11 (slim `bootstrap/app.php`, no `Kernel.php`)
- Sanctum personal-access tokens for API auth
- A small `Article` resource (model, migration, factory, seeder, request, resource, controller, routes)
- Pest 3 feature tests with `RefreshDatabase`
- Laravel Pint with strict types and sane defaults
- Multi-stage Docker image (composer → php-fpm + nginx + supervisord)
- `docker-compose.yml` for local dev (PHP 8.3 + MySQL 8 + Redis)
- GitHub Actions CI: Pint check + Pest against MySQL/Redis services
- A real Bash deploy script that ships to ECR and rolls an ECS service

## Quick start (local, without Docker)

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan test
php artisan serve
```

Then:

```bash
curl http://localhost:8000/api/health
curl http://localhost:8000/api/articles
```

## Quick start (Docker)

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
open http://localhost:8000/api/health
```

## Endpoints

| Method | Path                  | Auth          | Notes                                  |
| ------ | --------------------- | ------------- | -------------------------------------- |
| GET    | `/api/health`         | public        | DB + cache + redis liveness + version  |
| GET    | `/api/articles`       | public        | Paginated, only published, newest first |
| GET    | `/api/articles/{id}`  | public        | Single article with embedded author    |
| POST   | `/api/articles`       | `auth:sanctum` | Validated via `StoreArticleRequest`    |
| GET    | `/api/user`           | `auth:sanctum` | Returns the authenticated user         |

To hit the authenticated endpoints, mint a token in tinker:

```php
User::factory()->create()->createToken('local')->plainTextToken;
```

Then:

```bash
curl -X POST http://localhost:8000/api/articles \
  -H "Authorization: Bearer <token>" \
  -H "Accept: application/json" \
  -d '{"title":"Hello","body":"A reasonably long body for validation."}'
```

## Tests

```bash
php artisan test         # alias for vendor/bin/pest
vendor/bin/pint          # fix style
vendor/bin/pint --test   # check style (CI mode)
```

Tests run against an in-memory SQLite by default (see `phpunit.xml`). CI runs them against a real MySQL service container so the migrations are exercised end to end.

## Deploying to AWS

`scripts/deploy.sh` is intentionally a Bash script, not a Terraform module. Set the env vars at the top, then:

```bash
./scripts/deploy.sh
```

It will:

1. Build the runtime image for `linux/amd64` (so it works from an Apple Silicon laptop).
2. Push it to ECR tagged with the git short SHA, plus `:latest`.
3. Run `php artisan migrate --force` as a one-off Fargate task using the existing task definition with an overridden command. Waits for it and aborts if the exit code is non-zero.
4. Call `aws ecs update-service --force-new-deployment` and `wait services-stable` so you know whether the rollout actually succeeded.

The infrastructure itself (cluster, task definition, ALB, RDS, secrets) is provisioned ahead of time in the AWS console; see "Decisions worth calling out" below.

## Project layout

```
app/
  Http/
    Controllers/Api/   ArticleController, HealthController
    Requests/          StoreArticleRequest
    Resources/         ArticleResource
  Models/              User, Article
  Providers/           AppServiceProvider
bootstrap/             app.php (Laravel 11 style)
database/
  migrations/          users, personal_access_tokens, articles
  factories/           UserFactory, ArticleFactory
  seeders/             DatabaseSeeder
docker/                Dockerfile, nginx.conf, supervisord.conf, php.ini
routes/                api.php, console.php
scripts/               deploy.sh
tests/Feature/         HealthTest, ArticleTest
.github/workflows/     ci.yml
```

## Decisions worth calling out

**Sanctum, not Passport.** Passport is a full OAuth2 server, which is overkill for first-party API tokens or SPA cookies. Sanctum gives you both, with one migration and one trait. Reach for Passport only when you need authorization-code flow for third-party clients.

**Pest, not PHPUnit.** Pest is the modern Laravel default and reads better for behavioural tests (`it('does X', ...)`). It's built on PHPUnit, so any PHPUnit assertion still works and the IDE/CI tooling is identical. The cost is essentially zero.

**ECS Fargate, not Elastic Beanstalk.** Beanstalk is a leaky abstraction; you end up SSHing into the underlying EC2 to debug, and the platform updates lag. Fargate gives you a real container runtime, no host management, real per-task IAM roles, and `update-service --force-new-deployment` is a one-liner that handles draining behind the ALB. App Runner was tempting but it doesn't expose enough networking primitives once you need a private RDS.

**Bash deploy, not Terraform.** Terraform earns its keep when multiple engineers are changing infrastructure or when you're recreating environments per PR. For a single-service API where the cluster, ALB, and RDS were stood up once in the console, a 100-line Bash script is honest about what's actually happening: build, push, migrate, roll. The infra itself lives in the console; CI/CD only owns the deployable artifact and the rollout. When the team grows past two engineers or environments past three, lift the AWS resources into Terraform, but not before.

**Strict-typed PHP everywhere.** `declare(strict_types=1)` at the top of every file (enforced by Pint) and `Model::shouldBeStrict()` in non-prod so missing relations and lazy-loaded queries blow up loudly in dev and never in prod.

**Health endpoint actually checks dependencies.** `/api/health` probes the DB and cache (and Redis if it's the queue driver) and returns 503 when any check fails. The Laravel built-in `/up` endpoint is also wired (in `bootstrap/app.php`) for the simple liveness probe used by the Docker `HEALTHCHECK`.

## Author

Built by **Ubaid Ahmed Awan**, Senior Full-Stack Engineer.
Solo engineer at [Signal](https://www.learnsignal.com), where I built and maintain Learnsignal: marketing site, custom Next.js LMS, Stripe billing, study planner, and course delivery for ACCA, CIMA, and AAT learners.

- Portfolio: [ubaidahmedawan.github.io](https://ubaidahmedawan.github.io)
- LinkedIn: [linkedin.com/in/ubaidahmedawan](https://linkedin.com/in/ubaidahmedawan)
- GitHub: [@UbaidAhmedAwan](https://github.com/UbaidAhmedAwan)

# Contributing

This is a personal opinionated Laravel 11 REST API starter. Feedback and corrections welcome via Issues; PRs are reviewed when I have time.

For larger changes, please open an Issue first to discuss the direction.

## Local development

See README.md for full setup. Quick checks before opening a PR:

- `composer install` runs cleanly
- `vendor/bin/pint --test` passes
- `php artisan test` is green
- `docker compose up -d --build` produces a working stack
- No new dependencies without justification in the PR description

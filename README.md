# Laravel REST API Boilerplate (Laravel 12)

Production-ready Laravel API template for Svelte/React/Vue/Vanilla/mobile clients.

## Included
- Laravel 12, API-first routing (`/api/v1`)
- Sanctum access tokens
- Refresh token rotation (database-backed)
- Optional TOTP 2FA (authenticator app + recovery codes)
- Role/permission authorization (Spatie)
- Email verification + password reset
- OpenAPI docs + UI (Scramble)
- Docker stack (Sail + PostgreSQL + Redis + Mailpit)
- CI (`test` + `pint` + `larastan`)
- Postman collection
- GitHub templates (issues, PR, dependabot, security)

## Quick Start (Docker)
```bash
cp .env.example .env
composer install
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
```

URLs:
- App: `http://localhost`
- API: `http://localhost/api/v1`
- Docs UI: `http://localhost/docs/api`
- Mailpit: `http://localhost:8025`

## Auth Endpoints
- `POST /api/v1/auth/register`
- `POST /api/v1/auth/login`
- `POST /api/v1/auth/refresh`
- `POST /api/v1/auth/logout`
- `GET /api/v1/auth/me`
- `POST /api/v1/auth/forgot-password`
- `POST /api/v1/auth/reset-password`
- `GET /api/v1/auth/verify-email/{id}/{hash}`
- `POST /api/v1/auth/email/verification-notification`

### Token model
- Short-lived access token (Bearer)
- Long-lived refresh token (`REFRESH_TOKEN_TTL_DAYS`, default `30`)
- Refresh rotates token and revokes previous refresh token

## 2FA Endpoints
(auth required)
- `GET /api/v1/auth/2fa/setup`
- `POST /api/v1/auth/2fa/enable`
- `POST /api/v1/auth/2fa/recovery-codes`
- `DELETE /api/v1/auth/2fa/disable`
- `POST /api/v1/auth/2fa/challenge` (used after login challenge)

## Authorization
Example protected endpoint:
- `GET /api/v1/admin/users` (permission: `user.view`)

Seeded:
- Roles: `user`, `admin`
- Permissions: `base.access`, `user.view`, `user.manage`, `role.manage`

## Default Seeded Admin
Configured in `.env`:
- `SEED_ADMIN_EMAIL=admin@example.com`
- `SEED_ADMIN_PASSWORD=ChangeMe123!`

Change immediately before real use.

## OpenAPI / Swagger
- UI: `GET /docs/api`
- Export JSON:
```bash
php artisan scramble:export
```
Output: `api/openapi.json`

## Postman
Collection:
- `docs/postman/Laravel-API-Boilerplate.postman_collection.json`

## Quality Commands
```bash
php artisan test
./vendor/bin/pint --test
./vendor/bin/phpstan analyse --memory-limit=1G --debug
composer run lint
```

## Maintenance Command
Prune expired/revoked refresh tokens:
```bash
php artisan tokens:prune-refresh
```
Scheduled daily in `routes/console.php`.

## Push to GitHub
```bash
git init
git add .
git commit -m "feat: bootstrap laravel api boilerplate"
git branch -M main
git remote add origin <YOUR_GITHUB_REPO_URL>
git push -u origin main
```

## Notes
- If you want compromised-password checks in runtime, set:
  - `PASSWORD_UNCOMPROMISED_CHECK=true`
- Keep it `false` in offline/dev environments.

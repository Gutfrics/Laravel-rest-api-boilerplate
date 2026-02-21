# Contributing

## Setup
1. Fork and clone.
2. Run:
```bash
cp .env.example .env
composer install
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
```

## Branching
- Use short feature branches.
- Keep PRs focused and small.

## Quality checks
Run before opening a PR:
```bash
php artisan test
./vendor/bin/pint --test
./vendor/bin/phpstan analyse --memory-limit=1G --debug
```

## Commit style
Use conventional-style messages when possible:
- `feat: add refresh token rotation`
- `fix: tighten auth throttle`
- `docs: expand onboarding section`

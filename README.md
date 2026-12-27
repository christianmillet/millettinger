# Frambly

A private site for an extended family and its friends, about **events** and
**relationships**: a shared calendar with guest lists and household RSVPs, and
a family tree. It lives at frambly.app; the repository keeps
the working name, "millettinger".

See [`docs/PLAN.md`](docs/PLAN.md) for the product, decisions and phases.

## Run it locally

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed      # a small made-up family to click around in
composer run dev
```

The first sign-in is by email link, then you choose a password. With `MAIL_MAILER=log` the link lands in
`storage/logs/laravel.log`. Seeded logins: `admin@example.test`,
`host@example.test`, `member@example.test`.

## Bringing in a past event

`php artisan event:import <folder>` adds an event from `event.json` (title,
`starts_at`, location, address, description, and optionally a `cover` file name
and `chapters` with a `from` time) and its album from `photos/`. Safe to run
again. Keep the folder out of this repository.

## Production

See [docs/PRODUCTION.md](docs/PRODUCTION.md): setup on the M4, `family:admin` for the first login, and `./deploy.sh` for updates.

## Tests

```bash
./vendor/bin/pest          # PHP
npm run test:js            # family tree layout (ported from TrojanConnect)
```

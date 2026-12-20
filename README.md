# Millettinger

A private site for an extended family and its friends, about **events** and
**relationships**: a shared calendar with guest lists and household RSVPs, and
a family tree. "Millettinger" (Millet + Ettinger) is a working name.

See [`docs/PLAN.md`](docs/PLAN.md) for the product, decisions and phases.

## Run it locally

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed      # a small made-up family to click around in
composer run dev
```

Sign in by email link. With `MAIL_MAILER=log` the link lands in
`storage/logs/laravel.log`. Seeded logins: `admin@example.test`,
`host@example.test`, `member@example.test`.

## Production

See [docs/PRODUCTION.md](docs/PRODUCTION.md): setup on the M4, `family:admin` for the first login, and `./deploy.sh` for updates.

## Tests

```bash
./vendor/bin/pest          # PHP
npm run test:js            # family tree layout (ported from TrojanConnect)
```

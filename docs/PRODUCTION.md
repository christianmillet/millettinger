# Putting Frambly in production

The shortest safe path, alongside TrojanConnect on the M4 (Apache, MySQL,
Mailgun). Nothing here touches TrojanConnect: its own folder, database,
vhost and `.env` stay as they are.

## Decide first (Chris)

1. **The address**, e.g. `family.example.com`, pointed at the M4 the same way
   TrojanConnect's address is, with HTTPS.
2. **Mail.** A Mailgun sending domain for this site (or TrojanConnect's
   domain with a different "from"). Sign-in links and invitations are email,
   so without this nobody can sign in.
3. **Merge PR 2** into `main`.

## One-time setup on the M4

```sh
cd ~/Sites
git clone git@github.com:christianmillet/millettinger.git
cd millettinger
cp .env.example .env
```

Create the database (pick your own password):

```sql
CREATE DATABASE millettinger CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'millettinger'@'localhost' IDENTIFIED BY '…';
GRANT ALL ON millettinger.* TO 'millettinger'@'localhost';
```

Then set these in `.env`:

```dotenv
APP_NAME=Frambly
APP_ENV=production
APP_DEBUG=false
APP_URL=https://family.example.com
APP_TIMEZONE=America/Chicago

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=millettinger
DB_USERNAME=millettinger
DB_PASSWORD=…

MAIL_MAILER=mailgun
MAILGUN_DOMAIN=mg.example.com
MAILGUN_SECRET=…
MAIL_FROM_ADDRESS=family@example.com
MAIL_FROM_NAME="Frambly"

SESSION_SECURE_COOKIE=true
```

```sh
php artisan key:generate
php artisan storage:link
./deploy.sh
```

**Apache:** copy TrojanConnect's vhost, change `ServerName` to the new address
and `DocumentRoot` to `~/Sites/millettinger/public`, then
`sudo apachectl -k graceful`. HTTPS the same way TrojanConnect's is done.

**Never run `db:seed` or `migrate:fresh` in production.** The seeder is
made-up sample people for local testing only.

## First sign-in

```sh
php artisan family:admin you@example.com First Last --send
```

That makes your admin login and emails (and prints) a sign-in link. From
there, everything is on the site: **Add people** (account menu or the Family
page), **Tribes → Start a tribe**, **New event**, then **Send invitations** on
the event page.

## Later deploys

```sh
ssh m4 'zsh -lc "cd ~/Sites/millettinger && ./deploy.sh"'
```

## Photos

Photos and clips are stored privately on the server's disk
(`storage/app/private`) and served only to people invited to the event. That's
fine for a first group of testers; back the folder up with the server. Moving
to R2 (as TrojanConnect has configured) can come later.

**Picking the best ones.** When someone uploads four or more photos to an
event, Claude recommends which to keep and which lead each moment. That needs
an API key from <https://platform.claude.com> in `.env` as
`ANTHROPIC_API_KEY=…` (then `php artisan config:cache`), and usage is billed to
that account, separately from a Claude subscription. Set a monthly spend limit
there. Without a key it still works, but only catches near-identical and blurry
shots. Small copies of the photos, with no location or names attached, are what
Claude is sent.

**Upload size.** Photos go up one per request, so PHP only needs room for the
largest single file: `upload_max_filesize = 200M` and `post_max_size = 210M` in
the server's `php.ini` covers video clips.

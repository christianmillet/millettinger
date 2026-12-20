#!/usr/bin/env zsh
# Production deploy, run on the server from the checkout (same recipe as TrojanConnect's).
# From a laptop:  ssh m4 'zsh -lc "cd ~/Sites/millettinger && ./deploy.sh"'
# A login shell matters: without it php and npm are not on PATH.
set -euo pipefail

git pull --no-rebase
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force --no-interaction
npm ci --no-audit --no-fund
npm run build

# Cache config, routes, views and events for the new code.
php artisan optimize

# Opcache never revalidates on this server, so Apache must reload the code.
sudo -n /opt/homebrew/bin/apachectl -k graceful

echo "Deployed $(git rev-parse --short HEAD)"

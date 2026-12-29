#!/bin/sh
set -e
cd /var/www/html
if [ ! -f .env ]; then cp .env.example .env; fi
if ! grep -q '^APP_KEY=base64:' .env; then php artisan key:generate --force; fi
php artisan migrate --force --seed
php artisan storage:link || true
exec php artisan serve --host=0.0.0.0 --port=8000

#!/bin/sh
# Runs every time the container starts. Render's free plan has no permanent disk,
# so the demo database is rebuilt with fresh sample data on each start.
set -e
cd /app/demo

# Make an app key if Render didn't provide one (Laravel needs it to encrypt sessions).
if [ -z "$APP_KEY" ]; then
  APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
  export APP_KEY
fi

touch database/database.sqlite
php artisan config:clear
php artisan migrate --force --no-interaction
php artisan sms:seed-demo --force --no-interaction

# Automations (ready-for-pickup texts, reminders) every minute, in the background.
php artisan sms:run-automations --loop --every=60 &

# Web server on the port Render gives us.
export PHP_CLI_SERVER_WORKERS=4
exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}" --no-reload

#!/bin/sh
# Development-only bootstrap, run by the serversideup entrypoint before the
# container command.
#
# Only the container with TICKETOS_DEV_BOOTSTRAP=true (the "app" service)
# installs dependencies and generates the key; queue and scheduler start
# after "app" is healthy, so they never race on the shared vendor/ folder.
set -e

cd "${APP_BASE_DIR:-/var/www/html}"

if [ ! -f .env ]; then
  echo "[ticketos] backend/.env is missing. Run: cp backend/.env.example backend/.env" >&2
  exit 1
fi

if [ "${TICKETOS_DEV_BOOTSTRAP:-false}" = "true" ]; then
  mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

  if [ ! -f vendor/autoload.php ]; then
    echo "[ticketos] vendor/ missing: running composer install"
    composer install --no-interaction --no-progress --prefer-dist
  fi

  if ! grep -qE '^APP_KEY=.+' .env; then
    echo "[ticketos] APP_KEY empty: generating a local application key"
    php artisan key:generate --force --no-interaction
  fi
elif [ ! -f vendor/autoload.php ]; then
  echo "[ticketos] vendor/ missing; start the app service first (it runs composer install)" >&2
  exit 1
fi

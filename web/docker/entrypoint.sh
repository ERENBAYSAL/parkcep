#!/bin/sh
set -e
cd /var/www/html

# .env yoksa örnekten oluştur; APP_KEY yoksa üret (yalnızca bu kutunun içinde kalır).
[ -f .env ] || cp .env.example .env

if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/backups bootstrap/cache

# Veritabanı şemasını güncelle (yalnızca ana kutu; zamanlayıcı kutusu RUN_MIGRATIONS=0 ile atlar).
if [ "${RUN_MIGRATIONS:-1}" = "1" ]; then
    php artisan migrate --force
fi

exec "$@"

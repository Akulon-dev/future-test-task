#!/bin/sh
set -e

# Путь к базе берём из окружения (в Docker — отдельный том /data), иначе дефолт проекта
DB_PATH="${DB_DATABASE:-database/database.sqlite}"
mkdir -p "$(dirname "$DB_PATH")"
if [ ! -f "$DB_PATH" ]; then
    touch "$DB_PATH"
fi

if [ -z "$APP_KEY" ]; then
    php artisan key:generate --force
fi

php artisan migrate --force

# Регенерируем Swagger-документацию, чтобы она не расходилась с кодом
php artisan l5-swagger:generate || true

exec "$@"

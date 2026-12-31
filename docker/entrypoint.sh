#!/usr/bin/env bash
set -Eeuo pipefail

cd /var/www/html

role="${CONTAINER_ROLE:-app}"

ensure_directories() {
    mkdir -p \
        storage/app/private \
        storage/app/private/passport \
        storage/app/private/articles/covers \
        storage/app/private/articles/inline \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache

    chown -R www-data:www-data storage bootstrap/cache
    chmod -R ug+rwX storage bootstrap/cache

    # Keep Passport RSA key files strictly permissioned even after recursive chmod.
    if [ -f storage/app/private/passport/oauth-private.key ]; then
        chmod 600 storage/app/private/passport/oauth-private.key
    fi
    if [ -f storage/app/private/passport/oauth-public.key ]; then
        chmod 600 storage/app/private/passport/oauth-public.key
    fi
}

ensure_passport_keys() {
    if [ -n "${PASSPORT_PRIVATE_KEY:-}" ] && [ -n "${PASSPORT_PUBLIC_KEY:-}" ]; then
        return 0
    fi

    if [ ! -f storage/app/private/passport/oauth-private.key ] || [ ! -f storage/app/private/passport/oauth-public.key ]; then
        echo "[entrypoint:app] Membuat Passport OAuth keys di storage/app/private/passport..."
        su-exec www-data php artisan passport:keys --no-interaction
    fi

    chown www-data:www-data storage/app/private/passport/oauth-*.key
    chmod 600 storage/app/private/passport/oauth-private.key storage/app/private/passport/oauth-public.key
}

validate_environment() {
    if [ -z "${APP_KEY:-}" ]; then
        echo "[ERROR] APP_KEY belum diisi. Set APP_KEY di file .env sebelum menjalankan container." >&2
        exit 1
    fi
}

wait_for_database() {
    local connection="${DB_CONNECTION:-mysql}"
    if [ "${connection}" = "sqlite" ]; then
        return 0
    fi

    echo "[entrypoint:${role}] Menunggu koneksi database (${connection})..."
    local attempt=0
    local max_attempts=30

    until su-exec www-data php -r '
        $driver = getenv("DB_CONNECTION") ?: "mysql";
        $host = getenv("DB_HOST") ?: "db";
        $port = getenv("DB_PORT") ?: "3306";
        $db = getenv("DB_DATABASE") ?: "laravel";
        $user = getenv("DB_USERNAME") ?: "root";
        $pass = getenv("DB_PASSWORD") ?: "";
        try {
            $dsn = match ($driver) {
                "pgsql" => "pgsql:host={$host};port={$port};dbname={$db}",
                default => "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4",
            };
            new PDO($dsn, $user, $pass, [PDO::ATTR_TIMEOUT => 3]);
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    ' >/dev/null 2>&1; do
        attempt=$((attempt + 1))
        if [ "${attempt}" -ge "${max_attempts}" ]; then
            echo "[ERROR] Database tidak merespons setelah ${max_attempts} percobaan." >&2
            exit 1
        fi
        sleep 2
    done
    echo "[entrypoint:${role}] Database siap."
}

ensure_directories
validate_environment
wait_for_database

if [ "${role}" = "app" ]; then
    rm -f public/hot

    if [ ! -L public/storage ]; then
        su-exec www-data php artisan storage:link --no-interaction || true
    fi

    ensure_passport_keys

    if [ "${AUTO_MIGRATE:-true}" = "true" ]; then
        echo "[entrypoint:app] Menjalankan migrasi database..."
        su-exec www-data php artisan migrate --force --no-interaction
    fi

    if [ "${RUN_SEEDERS:-true}" = "true" ]; then
        echo "[entrypoint:app] Menjalankan seeder database..."
        su-exec www-data php artisan db:seed --force --no-interaction
    fi

    if [ "${OPTIMIZE_APP:-true}" = "true" ]; then
        echo "[entrypoint:app] Membersihkan dan mengoptimalkan cache aplikasi..."
        su-exec www-data php artisan optimize:clear --no-interaction
        su-exec www-data php artisan optimize --no-interaction
    fi

    exec "$@"
elif [ "${role}" = "scheduler" ]; then
    if [ "${OPTIMIZE_APP:-true}" = "true" ]; then
        su-exec www-data php artisan config:cache --no-interaction
    fi

    echo "[entrypoint:scheduler] Menjalankan Laravel scheduler sebagai www-data..."
    exec su-exec www-data "$@"
else
    exec su-exec www-data "$@"
fi

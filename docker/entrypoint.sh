#!/usr/bin/env bash
# VaultChat container entrypoint.
# Idempotent bootstrap: prepare env/keys, sync the public volume, run DB
# migrations + seeds (app role only), then hand off to the given command.
set -euo pipefail

APP_DIR=/var/www/html
cd "$APP_DIR"

ROLE="${CONTAINER_ROLE:-app}"

log() { echo "[entrypoint] $*"; }

# Ensure a writable .env exists (Compose passes config via env_file too).
if [ ! -f "$APP_DIR/.env" ]; then
    if [ -f "$APP_DIR/.env.example" ]; then
        cp "$APP_DIR/.env.example" "$APP_DIR/.env"
        log "Created .env from .env.example"
    else
        touch "$APP_DIR/.env"
    fi
fi

# Generate the Laravel APP_KEY if it is missing/empty.
if ! grep -q '^APP_KEY=base64:' "$APP_DIR/.env"; then
    php artisan key:generate --force
    log "Generated APP_KEY"
fi

# Generate the organization-scoped message encryption key if missing/empty.
if ! grep -q '^VAULTCHAT_ENCRYPTION_KEY=.\+' "$APP_DIR/.env"; then
    ORG_KEY=$(php -r 'echo base64_encode(random_bytes(32));')
    if grep -q '^VAULTCHAT_ENCRYPTION_KEY=' "$APP_DIR/.env"; then
        sed -i "s#^VAULTCHAT_ENCRYPTION_KEY=.*#VAULTCHAT_ENCRYPTION_KEY=base64:${ORG_KEY}#" "$APP_DIR/.env"
    else
        echo "VAULTCHAT_ENCRYPTION_KEY=base64:${ORG_KEY}" >> "$APP_DIR/.env"
    fi
    log "Generated VAULTCHAT_ENCRYPTION_KEY"
fi

# Sync compiled public/ assets into the shared volume used by the web tier.
if [ -d /opt/public-dist ]; then
    cp -R /opt/public-dist/. "$APP_DIR/public/"
    log "Synced public assets into shared volume"
fi

# Ensure runtime directories exist and are writable by the FPM/CLI user.
# storage/app is a mounted volume (root-owned by default), so ownership must be
# fixed at runtime here, not only at image build time.
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views \
         storage/logs storage/app/public storage/app/exports bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache || true
chmod -R 775 storage bootstrap/cache || true

# Only the primary app role runs migrations/seeds to avoid races.
if [ "$ROLE" = "app" ]; then
    log "Waiting for database..."
    until php -r '
        try {
            new PDO(
                sprintf("pgsql:host=%s;port=%s;dbname=%s", getenv("DB_HOST"), getenv("DB_PORT"), getenv("DB_DATABASE")),
                getenv("DB_USERNAME"),
                getenv("DB_PASSWORD")
            );
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    '; do
        sleep 2
        log "  ...still waiting for database"
    done
    log "Database is ready"

    php artisan config:clear || true
    php artisan migrate --force
    php artisan db:seed --force
    php artisan storage:link || true
    php artisan config:cache || true
    php artisan route:cache || true
    log "Migrations and seeds complete"
fi

# Re-assert ownership: the root-run artisan commands above can create log files
# (e.g. storage/logs/compliance.log) owned by root, which the www-data FPM/CLI
# user could not then append to. Fix ownership once more before handing off.
chown -R www-data:www-data storage bootstrap/cache || true

log "Starting role '${ROLE}' with: $*"
exec "$@"

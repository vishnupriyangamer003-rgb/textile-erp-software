#!/bin/sh
# Copyright (c) 2026 Vishnupriyan R.
# All Rights Reserved.
# Developer: Vishnupriyan R
# Website: https://vishnupriyanweb.free.nf/
# Email: vishnupriyanrenganathan@gmail.com
# Mobile: +91 9629760070
# Unauthorized copying, redistribution, modification,
# or commercial exploitation without written permission
# is prohibited, except where permitted by applicable law.

set -e

PORT="${PORT:-10000}"

# Bind Apache + the vhost to Render's dynamic port.
sed -i "s/\${PORT}/${PORT}/g" /etc/apache2/sites-available/000-default.conf
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf

if [ -z "$APP_KEY" ]; then
    echo "WARNING: APP_KEY is not set. Set it in the environment before serving real traffic." >&2
fi

# Safe, idempotent, non-destructive: never run migrate:fresh/reset/db:wipe here.
if [ "$RUN_MIGRATIONS_ON_BOOT" = "true" ]; then
    php artisan migrate --force
fi

if [ "$DEMO_MODE" = "true" ] && [ "$SEED_DEMO_ON_BOOT" = "true" ]; then
    php artisan demo:seed
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec apache2-foreground

#!/bin/sh
# Runs at container start, after migrations.
cd /var/www/html || exit 1

if [ "$DEMO_DATA" = "true" ]; then
  echo "Adding demo data..."
  php artisan db:seed --force
fi

if [ -n "$ADMIN_EMAIL" ] && [ -n "$ADMIN_PASSWORD" ]; then
  echo "Creating first admin..."
  php artisan admin:create "$ADMIN_EMAIL"
fi

# Lists old double bookings if there are any. Never stops the start.
php artisan appointments:protect || true

# Sends the reminder emails. Runs beside the web server, so no separate cron service is needed.
php artisan schedule:work >/dev/null 2>&1 &

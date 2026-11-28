#!/usr/bin/env bash
# Memperbarui CargoTrace di server setelah ada perubahan di GitHub.
set -euo pipefail
cd /var/www/cargotrace

git pull --ff-only
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
chown -R www-data:www-data /var/www/cargotrace
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
systemctl reload php8.4-fpm
echo "Selesai."
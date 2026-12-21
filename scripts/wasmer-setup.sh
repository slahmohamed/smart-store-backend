#!/usr/bin/env sh
# ==============================================================================
# سكربت تهيئة قاعدة البيانات والصلاحيات بعد الرفع على Wasmer (scripts/wasmer-setup.sh)
# ==============================================================================
set -e

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
chmod -R 775 storage bootstrap/cache || true

php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=LandlordPlansAndAdminSeeder --force
php artisan db:seed --class=SmartStoreDemoSeeder --force
php artisan storage:link || true
php artisan config:cache
php artisan view:cache

echo "Smart Store Wasmer setup completed successfully."

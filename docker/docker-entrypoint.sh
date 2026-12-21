#!/usr/bin/env sh
# ==============================================================================
# سكربت إقلاع السيرفر السحابي لتطبيق «المتجر الذكي» (docker-entrypoint.sh)
# - يربط Apache تلقائياً بمنفذ السحابة الديناميكي ($PORT).
# - يهيئ مجلدات التخزين وقاعدة البيانات ويشغّل الترحيلات والبذر التلقائي الآمن.
# ==============================================================================
set -e

PORT_TO_USE="${PORT:-10000}"

# استخدام رابط Render التلقائي (RENDER_EXTERNAL_URL) كقيمة لـ APP_URL تلقائياً إذا لم يُحدّد يدوياً
if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="${RENDER_EXTERNAL_URL}"
fi

# ربط متغير DATABASE_URL الخاص بـ Render تلقائياً مع متغير DB_URL الذي يقرأه Laravel 12
if [ -z "${DB_URL:-}" ] && [ -n "${DATABASE_URL:-}" ]; then
    export DB_URL="${DATABASE_URL}"
fi

# 1. ضبط منفذ الاستماع في Apache ليتطابق مع المنفذ الذي تفرضه الاستضافة السحابية (Render / Koyeb)
sed -ri "s/Listen [0-9]+/Listen ${PORT_TO_USE}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT_TO_USE}>/g" /etc/apache2/sites-available/000-default.conf

# 2. ضمان وجود المجلدات التشغيلية وصلاحيات الكتابة لخادم Apache
mkdir -p /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/storage/app/public \
         /var/www/html/bootstrap/cache

# 3. في حال استخدام SQLite مؤقتاً للتجربة السريعة نضمن إنشاء ملف قاعدة البيانات تلقائياً
if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB_FILE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    mkdir -p "$(dirname "$DB_FILE")"
    if [ ! -f "$DB_FILE" ]; then
        touch "$DB_FILE"
    fi
fi

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/database
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# 4. إنشاء رابط التخزين العام للصور والملفات المرفوعة
php artisan storage:link || true

# 5. تنفيذ الترحيلات بوضع آمن + بذر الأدوار والباقات وحساب المطور العام (لا يكرر البيانات)
echo ">>> Running database migrations..."
php artisan migrate --force

echo ">>> Seeding roles, plans, and super admin..."
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=LandlordPlansAndAdminSeeder --force

# بذر بيانات المتجر التجريبي تلقائياً فقط إذا كان SEED_DEMO_DATA=true ولم يكن هناك متجر مسجّل بعد
if [ "${SEED_DEMO_DATA:-true}" = "true" ]; then
    STORES_COUNT=$(php -r "require '/var/www/html/vendor/autoload.php'; \$app = require '/var/www/html/bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo \App\Models\Store::count();" 2>/dev/null | tr -dc '0-9')
    if [ "${STORES_COUNT:-0}" = "0" ]; then
        echo ">>> Seeding initial demo store (owner@smartstore.sd / cashier@smartstore.sd)..."
        php artisan db:seed --class=SmartStoreDemoSeeder --force
    fi
fi

# 6. بناء كاش الإعدادات والواجهات لتسريع الاستجابة (دون route:cache لوجود مسارات Closure مثل /api/health)
php artisan config:cache
php artisan view:cache

echo ">>> Starting Smart Store Apache Server on port ${PORT_TO_USE}..."
exec apache2-foreground

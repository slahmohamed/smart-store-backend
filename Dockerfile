# ==============================================================================
# ملف Docker الإنتاجي لتشغيل باكند «المتجر الذكي» (Laravel 12 + PHP 8.3 + Apache)
# متوافق 100% مع Render.com و Koyeb و أي سيرفر VPS Linux بدون الحاجة لـ Docker على Windows.
# ==============================================================================

FROM php:8.3-apache

# 1. تثبيت حزم النظام ومكتبات PHP المطلوبة لـ Laravel 12 (MySQL, PostgreSQL, SQLite, الصور، الضغط، التدويل)
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libwebp-dev \
    libzip-dev \
    libicu-dev \
    libpq-dev \
    libsqlite3-dev \
    libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        pdo_pgsql \
        pdo_sqlite \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl \
    && a2enmod rewrite headers \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# 2. ضبط حدود رفع الصور وملفات APK (حتى 120 ميجابايت) وإعدادات الذاكرة والمنطقة الزمنية
RUN { \
    echo "upload_max_filesize=120M"; \
    echo "post_max_size=128M"; \
    echo "memory_limit=256M"; \
    echo "max_execution_time=120"; \
    echo "date.timezone=Africa/Khartoum"; \
} > /usr/local/etc/php/conf.d/smart-store.ini

# 3. توجيه مجلد Apache الرئيسي مباشرة إلى مجلد public الخاص بـ Laravel مع تفعيل AllowOverride All
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '<Directory /var/www/html/public>\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/laravel-public.conf \
    && a2enconf laravel-public

# 4. نسخ أداة Composer الرسمية وتثبيت حزم Laravel الإنتاجية فقط (خفيف وسريع)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --prefer-dist

# 5. نسخ كود المشروع وتنفيذ اكتشاف الحزم وضبط الصلاحيات
COPY . .
RUN mkdir -p storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        storage/app/public \
        bootstrap/cache \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache database \
    && chmod -R 775 storage bootstrap/cache \
    && sed -i 's/\r$//' /var/www/html/docker/docker-entrypoint.sh \
    && chmod +x /var/www/html/docker/docker-entrypoint.sh

# Render يمرر متغير PORT تلقائياً (الافتراضي 10000) ويعالجه سكربت الإقلاع ديناميكياً
EXPOSE 10000

ENTRYPOINT ["/var/www/html/docker/docker-entrypoint.sh"]

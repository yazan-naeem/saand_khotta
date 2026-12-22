#!/bin/bash

# 1. ضبط المنفذ الديناميكي الخاص بـ Render
PORT=${PORT:-80}
echo "==> Configuring Apache to listen on port: $PORT"
sed -i "s/Listen 80/Listen $PORT/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost \*:$PORT>/g" /etc/apache2/sites-available/000-default.conf

# 2. تنظيف ملفات الكاش القديمة بأمان
echo "==> Clearing old cache..."
php artisan optimize:clear || true
echo "==> Checking database configuration..."
php artisan tinker --execute="dump(config('database.default')); dump(config('database.connections.pgsql.database'));"

# 3. ضبط صلاحيات مجلدات التخزين
echo "==> Fixing permissions..."
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# 4. تنفيذ ترحيل الجداول في PostgreSQL وزرع البيانات الحقيقية
echo "==> Running database migrations on PostgreSQL..."
php artisan migrate --force --seed || echo "==> Migrations failed or database not ready."

# 5. تشغيل سيرفر Apache فوراً
echo "==> Starting Apache web server..."
exec apache2-foreground

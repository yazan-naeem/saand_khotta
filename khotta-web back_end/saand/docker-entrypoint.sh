#!/bin/bash
set -e

# 1. ضبط منفذ الاستماع الديناميكي الخاص بـ Render
PORT=${PORT:-80}
echo "==> Configuring Apache to listen on port: $PORT"
sed -i "s/Listen 80/Listen $PORT/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost \*:$PORT>/g" /etc/apache2/sites-available/000-default.conf

# 2. تنظيف وإعادة بناء ملفات الكاش للإنتاج
echo "==> Optimizing Laravel Cache..."
php artisan config:clear
php artisan route:clear
php artisan view:clear

php artisan config:cache
php artisan route:cache
php artisan view:cache

# 3. التأكد من صلاحيات المجلدات
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# 4. تنفيذ ترحيل الجداول في PostgreSQL
echo "==> Running database migrations on PostgreSQL..."
php artisan migrate --force || echo "==> Migrations failed or database not ready."

# 5. تشغيل سيرفر Apache
echo "==> Starting Apache web server..."
exec apache2-foreground

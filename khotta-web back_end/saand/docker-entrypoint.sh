#!/bin/bash
set -e

# 1. ضبط المنفذ الديناميكي
PORT=${PORT:-80}
echo "==> Configuring Apache to listen on port: $PORT"
sed -i "s/Listen 80/Listen $PORT/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost \*:$PORT>/g" /etc/apache2/sites-available/000-default.conf

# 2. تنظيف وإعادة بناء الكاش للإنتاج
echo "==> Optimizing Laravel Cache..."
php artisan config:clear
php artisan route:clear
php artisan view:clear

php artisan config:cache
php artisan route:cache
php artisan view:cache

# 3. ضبط صلاحيات التخزين
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# 4. تنفيذ ترحيل الجداول وزرع البيانات التأسيسية تلقائياً
echo "==> Running database migrations and seeding on PostgreSQL..."
php artisan migrate --force --seed || echo "==> Migrations failed or database not ready."

# 5. تشغيل سيرفر Apache
echo "==> Starting Apache web server..."
exec apache2-foreground

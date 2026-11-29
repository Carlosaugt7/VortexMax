#!/bin/sh
set -e

mkdir -p /var/www/html/private/sessions /var/www/html/uploads
chown -R www-data:www-data /var/www/html/private /var/www/html/uploads
chmod 700 /var/www/html/private /var/www/html/private/sessions
chmod 755 /var/www/html/uploads

exec apache2-foreground

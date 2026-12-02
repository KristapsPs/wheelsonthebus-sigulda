#!/bin/sh
# App Service startup: nginx konfigurācija + shēmas migrācija.
cp /home/site/wwwroot/deploy/nginx.conf /etc/nginx/sites-available/default
cp /home/site/wwwroot/deploy/nginx.conf /etc/nginx/sites-enabled/default 2>/dev/null || true
service nginx reload
php /home/site/wwwroot/bin/migrate.php || true

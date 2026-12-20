#!/bin/sh
# SHAGGY DOWNLOAD HUB - Docker entrypoint
# Makes Apache listen on 0.0.0.0:$PORT (PORT injected by EthioDeploy at runtime)
set -e

PORT="${PORT:-8080}"

# Reconfigure Apache to listen on the runtime port
if ! grep -q "Listen 0.0.0.0:${PORT}" /etc/apache2/ports.conf 2>/dev/null; then
  # Remove any existing Listen directives we added and append ours
  sed -i '/^Listen 0\.0\.0\.0/d' /etc/apache2/ports.conf 2>/dev/null || true
  echo "Listen 0.0.0.0:${PORT}" >> /etc/apache2/ports.conf
fi

# Document root
export APACHE_DOCUMENT_ROOT="${APACHE_DOCUMENT_ROOT:-/var/www/html/public}"
sed -ri -e "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" /etc/apache2/sites-available/000-default.conf 2>/dev/null || true
sed -ri -e "s!/var/www/!${APACHE_DOCUMENT_ROOT}!g" /etc/apache2/apache2.conf 2>/dev/null || true
sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf 2>/dev/null || true

exec apache2-foreground


# SHAGGY DOWNLOAD HUB - Dockerfile for EthioDeploy (PHP 8.2 + Apache + MySQL client)
# Application listens on 0.0.0.0:$PORT at runtime (PORT injected by EthioDeploy).
# Health-check endpoint: GET /health returns HTTP 200 when healthy.

FROM php:8.2-apache

# Install PDO MySQL extension
RUN docker-php-ext-install pdo pdo_mysql

# Enable Apache rewrite module so the front controller (public/index.php) handles all routes
RUN a2enmod rewrite

WORKDIR /var/www/html

# Copy application source
COPY . /var/www/html/

# Make the entrypoint executable
RUN chmod +x /var/www/html/docker-entrypoint.sh

# Do NOT copy real .env or credentials. .env.example is a reference only.

# Default port (overridden by EthioDeploy at runtime via the PORT environment variable)
ENV PORT=8080
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
EXPOSE 8080

# Health-check endpoint: GET /health returns HTTP 200 when the app is healthy
HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
  CMD curl -fsS http://127.0.0.1:${PORT}/health || exit 1

# Production startup command (entrypoint rewrites Listen to 0.0.0.0:$PORT at runtime)
ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]

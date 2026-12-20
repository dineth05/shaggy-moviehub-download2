FROM php:8.2-apache
RUN docker-php-ext-install pdo_mysql && a2enmod rewrite headers
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf
COPY . /var/www/html
RUN chown -R www-data:www-data /var/www/html
EXPOSE 8080
CMD ["sh", "-c", "sed -i 's/^Listen 80$/Listen 0.0.0.0:'\"${PORT:-8080}\"'/' /etc/apache2/ports.conf; sed -i 's/<VirtualHost \\*:80>/<VirtualHost *:'\"${PORT:-8080}\"'>/' /etc/apache2/sites-available/000-default.conf; apache2-foreground"]

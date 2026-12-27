# RePlate Cloud Deployment Dockerfile (Apache + PHP 8.2 + PDO MySQL)
FROM php:8.2-apache

RUN docker-php-ext-install pdo pdo_mysql mysqli \
    && a2enmod rewrite headers

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p /var/www/html/uploads/food /var/www/html/uploads/docs \
    && chown -R www-data:www-data /var/www/html/uploads \
    && chmod -R 755 /var/www/html/uploads

EXPOSE 80

CMD ["sh", "-c", "PORT_NUM=${PORT:-80}; sed -i \"s/Listen 80/Listen ${PORT_NUM}/g\" /etc/apache2/ports.conf && sed -i \"s/:80>/:${PORT_NUM}>/g\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]

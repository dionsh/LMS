# The portal in a container, for Render (T26): PHP 8.2 with Apache, serving
# public/ only, with the Anthropic SDK from composer.lock. The settings come
# from the environment (config/config.php): APP_ENV, DB_*, ANTHROPIC_API_KEY…

# 1. Composer's packages, without the development ones
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader

# 2. The portal
FROM php:8.2-apache

# pdo_mysql and opcache are the extensions the image lacks
# (mbstring, fileinfo, openssl, zlib, Phar and curl are built in)
RUN docker-php-ext-install pdo_mysql opcache \
 && a2enmod rewrite headers \
 && a2dissite 000-default \
 && printf 'ServerName localhost\nServerTokens Prod\nServerSignature Off\nTraceEnable Off\n' > /etc/apache2/conf-available/zz-kuvendi.conf \
 && a2enconf zz-kuvendi

COPY docker/ports.conf /etc/apache2/ports.conf
COPY docker/apache.conf /etc/apache2/sites-available/kuvendi.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-kuvendi.ini
RUN a2ensite kuvendi

WORKDIR /var/www/kuvendi
COPY . .
COPY --from=vendor /app/vendor ./vendor

# The folders the portal writes to, and the demo news photo (database/install.php --demo
# points the sample news at it). The disk of a free Render service is wiped on every
# restart: what is uploaded on the live site lasts until then.
RUN mkdir -p storage/logs storage/uploads/assignments storage/uploads/submissions public/uploads/posts \
 && cp public/assets/img/school.jpg public/uploads/posts/demo-shkolla.jpg \
 && chown -R www-data:www-data storage public/uploads

COPY docker/entrypoint.sh /usr/local/bin/kuvendi-entrypoint
RUN chmod +x /usr/local/bin/kuvendi-entrypoint

ENV PORT=10000 APP_ENV=production LOG_CHANNEL=stderr
EXPOSE 10000
ENTRYPOINT ["kuvendi-entrypoint"]
CMD ["apache2-foreground"]

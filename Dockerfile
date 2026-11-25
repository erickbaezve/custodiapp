# Rastreo Carga Crítica · imagen para Google Cloud Run, AWS (App Runner, ECS, Elastic Beanstalk) o cualquier servidor con Docker
FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers deflate expires \
 && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
 && { echo 'upload_max_filesize=16M'; echo 'post_max_size=32M'; echo 'memory_limit=256M'; echo 'expose_php=Off'; } > /usr/local/etc/php/conf.d/rcc.ini
# Cloud Run indica el puerto en $PORT (8080 por defecto)
ENV PORT=8080
RUN sed -ri 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf && sed -ri 's/:80>/:${PORT}>/' /etc/apache2/sites-available/000-default.conf
# 1.9.71 (GPS-04): el registro de accesos va SIN la consulta de la dirección: ni la clave de los GPS viejos (k=) ni los tokens de los
# enlaces de seguimiento (?t=) quedan en los logs. (Con una condición por variable no alcanza: las reglas del .htaccess la renombran.)
RUN echo 'LogFormat "%h %l %u %t \"%m %U %H\" %>s %b \"%{Referer}i\" \"%{User-agent}i\"" combined' > /etc/apache2/conf-available/rcc-logs.conf \
 && a2enconf rcc-logs
COPY servidor/ /var/www/html/
RUN chown -R www-data:www-data /var/www/html/datos
EXPOSE 8080

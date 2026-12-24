# Démo en ligne : le site PHP et sa base MariaDB dans un seul conteneur.
# La base est créée pendant la construction de l'image : chaque redémarrage repart d'une base neuve.
FROM php:8.3-apache

ARG DB_NAME=app
ENV DB_HOST=127.0.0.1 \
    DB_PORT=3306 \
    DB_NAME=${DB_NAME} \
    DB_USER=app \
    DB_PASS=demo-interne \
    APP_ENV=production \
    APP_DEBUG=false \
    DEMO_USER=invite \
    DEMO_PASSWORD=bienvenue

RUN apt-get update \
 && apt-get install -y --no-install-recommends mariadb-server \
 && docker-php-ext-install pdo_mysql opcache \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY demo/vhost.conf /etc/apache2/sites-available/000-default.conf
COPY demo/my.cnf /etc/mysql/mariadb.conf.d/99-demo.cnf
COPY demo/start.sh /usr/local/bin/start-demo
COPY . /var/www/html

# La base n'écoute que dans le conteneur ; son mot de passe ne sort jamais de l'image.
RUN chmod +x /usr/local/bin/start-demo \
 && rm -f /var/www/html/.env \
 && mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld \
 && (mariadbd --user=mysql &) \
 && until mariadb-admin ping --silent 2>/dev/null; do sleep 1; done \
 && mariadb -e "CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; \
      CREATE USER 'app'@'localhost' IDENTIFIED BY 'demo-interne'; CREATE USER 'app'@'127.0.0.1' IDENTIFIED BY 'demo-interne'; \
      GRANT ALL ON \`${DB_NAME}\`.* TO 'app'@'localhost'; GRANT ALL ON \`${DB_NAME}\`.* TO 'app'@'127.0.0.1';" \
 && mariadb "${DB_NAME}" < /var/www/html/database/schema.sql \
 && php /var/www/html/demo/compte-demo.php \
 && mariadb-admin shutdown \
 && chown -R www-data:www-data /var/www/html

CMD ["start-demo"]

#!/bin/sh
# Démarre MariaDB puis Apache sur le port fourni par l'hébergeur.
set -e
PORT="${PORT:-10000}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
mariadbd --user=mysql &
until mariadb-admin ping --silent 2>/dev/null; do sleep 1; done
exec apache2-foreground

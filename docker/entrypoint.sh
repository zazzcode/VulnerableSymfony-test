#!/bin/bash

# Files that a stopped container leaves behind. No server runs at this point.
rm -f /run/mysqld/*.lock /run/mysqld/*.pid /var/lib/mysql/*.pid /run/apache2/apache2.pid

# mysqld_safe starts the server again after a crash
mysqld_safe --user=mysql > /dev/null 2>&1 &
mysql_pid=$!
ready=no
for _ in {1..120}; do
    mysqladmin ping --silent > /dev/null 2>&1 && ready=yes && break
    kill -0 "$mysql_pid" 2> /dev/null || break
    sleep 1
done
if [ "$ready" = no ]; then
    echo "MySQL is not running. See /var/log/mysql/error.log and check that /var/lib/mysql belongs to mysql." >&2
fi

service cron start
apache2ctl -D FOREGROUND

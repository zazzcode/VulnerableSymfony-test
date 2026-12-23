#!/bin/bash

# Files that a stopped container leaves behind. No server runs at this point.
rm -f /run/mysqld/*.lock /run/mysqld/*.pid /var/lib/mysql/*.pid /run/apache2/apache2.pid

# mysqld_safe starts the server again after a crash
mysqld_safe --user=mysql > /dev/null 2>&1 &
for _ in {1..120}; do
    mysqladmin ping --silent > /dev/null 2>&1 && break
    sleep 1
done

service cron start
apache2ctl -D FOREGROUND

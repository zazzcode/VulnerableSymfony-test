#!/bin/bash

mysqld --user=mysql --daemonize
service cron start
apache2ctl -D FOREGROUND
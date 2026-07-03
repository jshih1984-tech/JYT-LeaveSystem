@echo off
chcp 65001 > nul
title Leave DB - MySQL

set "MYSQL_EXE=C:\Program Files\MySQL\MySQL Server 8.4\bin\mysqld.exe"
set "MYSQL_DATA=C:\tmp\leave-approval-mysql-3307"

echo ============================================================
echo  Leave DB - MySQL
echo  DO NOT CLOSE THIS WINDOW WHILE TESTING.
echo  Close MySQL / Laravel / Vue windows only after testing.
echo ============================================================
echo.

"%MYSQL_EXE%" --no-defaults --standalone --basedir="C:\Program Files\MySQL\MySQL Server 8.4" --datadir="%MYSQL_DATA%" --port=3307 --bind-address=127.0.0.1 --mysqlx=0 --log-error="%~dp0mysql-3307.err.log"

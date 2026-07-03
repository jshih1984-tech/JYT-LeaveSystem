@echo off
chcp 65001 > nul
title Leave API - Laravel
cd /d "%~dp0laravel-app12"

echo ============================================================
echo  Leave API - Laravel
echo  DO NOT CLOSE THIS WINDOW WHILE TESTING.
echo  Close MySQL / Laravel / Vue windows only after testing.
echo ============================================================
echo.

set "PHP_EXE=C:\Users\jarvis\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe"
if not exist "%PHP_EXE%" set "PHP_EXE=php"

"%PHP_EXE%" artisan config:clear
"%PHP_EXE%" artisan serve --host=127.0.0.1 --port=8000 1>"%~dp0laravel-server.out.log" 2>"%~dp0laravel-server.err.log"

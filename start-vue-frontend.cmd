@echo off
chcp 65001 > nul
title Leave Frontend - Vue
cd /d "%~dp0vue-frontend"

echo ============================================================
echo  Leave Frontend - Vue
echo  DO NOT CLOSE THIS WINDOW WHILE TESTING.
echo  Close MySQL / Laravel / Vue windows only after testing.
echo ============================================================
echo.

set "NPM_CMD=C:\nvm4w\nodejs\npm.cmd"
if not exist "%NPM_CMD%" set "NPM_CMD=npm"

"%NPM_CMD%" run dev -- --host 127.0.0.1 --port 5173 1>"%~dp0vite-5173.out.log" 2>"%~dp0vite-5173.err.log"

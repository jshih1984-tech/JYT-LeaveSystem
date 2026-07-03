@echo off
chcp 65001 > nul
cd /d "%~dp0"

set "MYSQL_EXE=C:\Program Files\MySQL\MySQL Server 8.4\bin\mysqld.exe"
set "MYSQL_DATA=C:\tmp\leave-approval-mysql-3307"

echo [1/4] Starting MySQL on 127.0.0.1:3307
netstat -ano | findstr ":3307" > nul
if errorlevel 1 (
  start "Leave DB - MySQL" /min cmd /k call "%~dp0start-mysql-db.cmd"
  timeout /t 6 /nobreak > nul
) else (
  echo MySQL 3307 is already running.
)

echo [2/4] Starting Laravel API on http://127.0.0.1:8000/
netstat -ano | findstr ":8000" > nul
if errorlevel 1 (
  start "Leave API - Laravel" cmd /k call "%~dp0start-laravel-api.cmd"
) else (
  echo Laravel API 8000 is already running.
)

echo Waiting for Laravel API to respond...
set "API_READY="
for /l %%i in (1,1,30) do (
  powershell -NoProfile -ExecutionPolicy Bypass -Command "try { $r = Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:8000/' -TimeoutSec 1; if ($r.StatusCode -ge 200) { exit 0 } } catch { exit 1 }"
  if not errorlevel 1 (
    set "API_READY=1"
    goto start_frontend
  )
  timeout /t 1 /nobreak > nul
)

:start_frontend
if not defined API_READY (
  echo Laravel API did not respond within 30 seconds. Check the "Leave API - Laravel" window for errors.
)

echo [3/4] Starting Vue frontend on http://127.0.0.1:5173/
netstat -ano | findstr ":5173" > nul
if errorlevel 1 (
  start "Leave Frontend - Vue" cmd /k call "%~dp0start-vue-frontend.cmd"
) else (
  echo Vue frontend 5173 is already running.
)

echo Waiting for Vue frontend to respond...
set "FRONTEND_READY="
for /l %%i in (1,1,30) do (
  powershell -NoProfile -ExecutionPolicy Bypass -Command "try { $r = Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:5173/' -TimeoutSec 1; if ($r.StatusCode -ge 200) { exit 0 } } catch { exit 1 }"
  if not errorlevel 1 (
    set "FRONTEND_READY=1"
    goto open_frontend
  )
  timeout /t 1 /nobreak > nul
)

:open_frontend
if not defined FRONTEND_READY (
  echo Vue frontend did not respond within 30 seconds. Check the "Leave Frontend - Vue" window for errors.
)

start "" "http://127.0.0.1:5173/"
echo.
echo [4/4] Testing URL opened.
echo Login:
echo   Account: aj002  or  AJ002
echo   Password: 1234
echo.
echo Keep these 3 black windows open while testing:
echo   Leave DB - MySQL
echo   Leave API - Laravel
echo   Leave Frontend - Vue
echo Close them only after testing is finished.
echo.
echo Press any key to close this launcher.
if /i "%~1"=="--no-pause" goto end
pause > nul

:end

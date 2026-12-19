@echo off
setlocal EnableExtensions
set "PHP=D:\tools\php\8.3\php.exe"
set "ROOT=%~dp0"
set "HOST=127.0.0.1"
set "PORT=8080"

if not exist "%PHP%" (
  echo [ERROR] PHP not found: %PHP%
  echo Install PHP to D:\tools\php\8.3 first.
  pause
  exit /b 1
)

cd /d "%ROOT%"
if errorlevel 1 (
  echo [ERROR] Cannot cd to project: %ROOT%
  pause
  exit /b 1
)

echo.
echo  PixPro dev server
echo  ----------------
echo  PHP : %PHP%
"%PHP%" -v
if errorlevel 1 (
  echo [ERROR] php -v failed
  pause
  exit /b 1
)

echo  URL : http://%HOST%:%PORT%/
if not exist "%ROOT%.env" (
  echo  Hint: no .env yet, open the URL to finish install.
)
echo  Press Ctrl+C to stop
echo.

start "" "http://%HOST%:%PORT%/"
REM router-dev.php blocks .env / database.db / vendor (php -S ignores .htaccess)
"%PHP%" -S %HOST%:%PORT% -t "%ROOT%" "%ROOT%router-dev.php"
set "ERR=%ERRORLEVEL%"

echo.
echo Server stopped. exit=%ERR%
pause
exit /b %ERR%

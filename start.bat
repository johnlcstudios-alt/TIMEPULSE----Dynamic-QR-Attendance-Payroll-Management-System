@echo off
setlocal enabledelayedexpansion

echo ========================================================================
echo   TIMEPULSE - Start Server
echo   Dynamic QR Attendance & Payroll Management System
echo ========================================================================
echo.

:: Change to the project root directory
cd /d "%~dp0"
if errorlevel 1 (
    echo ERROR: Could not change to project directory.
    pause
    exit /b 1
)
echo [OK] Working directory: %~dp0

:: ---------------------------------------------------------------------------
:: Step 1: Verify PHP is available
:: ---------------------------------------------------------------------------
echo.
echo [1/4] Checking PHP...
where php >nul 2>&1
if errorlevel 1 (
    echo ERROR: PHP is not installed or not in your PATH.
    echo       Please install PHP 8.2+ and add php.exe to PATH.
    echo.
    echo   Download: https://www.php.net/downloads
    echo   Or install XAMPP: https://www.apachefriends.org
    pause
    exit /b 1
)
echo [OK] PHP found.

for /f "tokens=*" %%v in ('php -v 2^>nul') do set "phpver=%%v"
echo [OK] PHP version: %phpver%

:: ---------------------------------------------------------------------------
:: Step 2: Check if MariaDB/MySQL is running
:: ---------------------------------------------------------------------------
echo.
echo [2/4] Checking database (MariaDB/MySQL)...

tasklist | findstr /i "mysqld.exe" >nul 2>&1
if errorlevel 1 (
    echo MariaDB is not running. Attempting to start...
    if exist "C:\xampp\mysql\bin\mysqld.exe" (
        echo Starting C:\xampp\mysql\bin\mysqld.exe...
        start "" "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
    ) else if exist "C:\xampp\mysql_start.bat" (
        echo Running C:\xampp\mysql_start.bat...
        call "C:\xampp\mysql_start.bat"
    ) else (
        echo WARNING: Could not find MariaDB executable.
        echo   Searched:
        echo     C:\xampp\mysql\bin\mysqld.exe
        echo     C:\xampp\mysql_start.bat
        echo.
        echo Please start MariaDB/MySQL manually, then run start.bat again.
        pause
        exit /b 1
    )
    echo Waiting for MariaDB to start (up to 30 seconds)...
    set /a tries=0
    :waitdb
    tasklist | findstr /i "mysqld.exe" >nul 2>&1
    if errorlevel 1 (
        set /a tries=tries+1
        if %tries% geq 30 (
            echo ERROR: MariaDB did not start in time.
            echo Please start it manually and run start.bat again.
            pause
            exit /b 1
        )
        timeout /t 1 >nul
        goto waitdb
    )
    echo MariaDB is running.
) else (
    echo MariaDB is already running.
)

:: ---------------------------------------------------------------------------
:: Step 3: Check if port 8080 is already in use
:: ---------------------------------------------------------------------------
echo.
echo [3/4] Checking port 8080...
netstat -an | findstr ":8080" >nul 2>&1
if errorlevel 0 (
    echo Port 8080 is already in use.
    echo If TIMEPULSE is already running, open:
    echo   http://localhost:8080/login
    echo.
    echo If another app is using port 8080, close it or edit start.bat
    echo to use a different port.
    pause
    exit /b 0
)
echo Port 8080 is available.

:: ---------------------------------------------------------------------------
:: Step 4: Start the PHP web server (runs in THIS window)
:: ---------------------------------------------------------------------------
echo.
echo [4/4] Starting TIMEPULSE web server on port 8080...
echo.
echo   Server URL: http://localhost:8080
echo   Press Ctrl+C in this window to stop the server.
echo.

:: Run PHP directly in this window (blocks until you close it)
php -S 0.0.0.0:8080 router.php

echo.
echo PHP web server has stopped.
pause

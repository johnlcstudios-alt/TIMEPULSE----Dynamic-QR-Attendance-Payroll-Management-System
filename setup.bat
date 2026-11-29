@echo off
setlocal enabledelayedexpansion

echo ================================================
echo   TIMEPULSE - Automatic Setup
echo   Dynamic QR Attendance ^& Payroll Management System
echo ================================================
echo.

:: Change to the project root directory
cd /d "%~dp0"

:: Verify PHP is available
echo [1/6] Checking PHP...
where php >nul 2>&1
if errorlevel 1 (
    echo ERROR: PHP is not installed or not in your PATH.
    echo       Please install PHP 8.2+ and ensure php.exe is in PATH.
    pause
    exit /b 1
)
echo OK: PHP found.

:: Verify Composer PHAR is present
echo [2/6] Checking Composer...
if not exist "composer.phar" (
    echo Downloading composer.phar...
    powershell -Command "Invoke-WebRequest -Uri https://getcomposer.org/composer-stable.phar -OutFile composer.phar"
)
php composer.phar --version >nul 2>&1
if errorlevel 1 (
    echo ERROR: composer.phar could not be executed.
    pause
    exit /b 1
)
echo OK: Composer ready.

:: Install PHP dependencies
echo [3/6] Installing composer dependencies...
php composer.phar install --no-interaction --no-progress
if errorlevel 1 (
    echo ERROR: Composer install failed.
    pause
    exit /b 1
)

:: Check/start MariaDB before creating database
echo [4/6] Checking database (MariaDB/MySQL)...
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
        echo Please start MariaDB/MySQL manually, then run setup.bat again.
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
            echo Please start it manually and run setup.bat again.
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

:: Create the database
echo [5/6] Creating database...
php bin/db.php create
if errorlevel 1 (
    echo ERROR: Could not create database. Make sure MySQL/MariaDB is running.
    pause
    exit /b 1
)

:: Run migrations
echo [6/7] Running database migrations...
php bin/migrate.php
if errorlevel 1 (
    echo ERROR: Migration failed.
    pause
    exit /b 1
)

:: Seed the database
echo [7/7] Seeding database (demo orgs, payroll rules, demo data)...
php bin/seed.php
if errorlevel 1 (
    echo ERROR: Seeding failed.
    pause
    exit /b 1
)

echo.
echo ================================================
echo   SETUP COMPLETE!
echo ================================================
echo.
echo   Next step: Run start.bat to launch the application.
echo   Then open:   http://localhost:8080/login
echo   Kiosk:       http://localhost:8080/kiosk/login
echo.
echo   Demo accounts are listed in README.md (and on the login screen).
echo.
pause

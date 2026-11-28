@echo off
setlocal enabledelayedexpansion

echo ================================================
echo   TIMEPULSE - Start Server
echo   Dynamic QR Attendance & Payroll Management System
echo ================================================
echo.

:: Change to the project root directory
cd /d "%~dp0"

:: Verify PHP is available
php -v >nul 2>&1
if errorlevel 1 (
    echo ERROR: PHP is not installed or not in your PATH.
    pause
    exit /b 1
)

:: Check if MariaDB/MySQL is already running on port 3306
netstat -an | findstr ":3306" >nul 2>&1
if errorlevel 1 (
    echo [*] MariaDB is not running. Starting MariaDB...
    if exist "C:\xampp\mysql\bin\mysqld.exe" (
        start "" "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
    ) else (
        echo WARNING: Could not find C:\xampp\mysql\bin\mysqld.exe
        echo          Please start MariaDB/MySQL manually, then run start.bat again.
        pause
        exit /b 1
    )
    echo Waiting for MariaDB to start (up to 30 seconds)...
    set /a tries=0
    :waitdb
    netstat -an | findstr ":3306" >nul 2>&1
    if errorlevel 1 (
        set /a tries=tries+1
        if %tries% geq 30 (
            echo ERROR: MariaDB did not start in time. Please start it manually.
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

:: Check if the PHP server is already running on port 8080
netstat -an | findstr ":8080" >nul 2>&1
if errorlevel 1 (
    echo [*] Starting TIMEPULSE web server on port 8080...
    start "" php -S 0.0.0.0:8080 router.php
    echo.
    echo TIMEPULSE is now running!
    echo   Application: http://localhost:8080/login
    echo   Kiosk:       http://localhost:8080/kiosk/login
    echo.
    echo  Leave this window open to keep the server running.
    echo  Close this window to stop the server.
) else (
    echo TIMEPULSE web server is already running on port 8080.
    echo   Application: http://localhost:8080/login
    echo   Kiosk:       http://localhost:8080/kiosk/login
)

pause

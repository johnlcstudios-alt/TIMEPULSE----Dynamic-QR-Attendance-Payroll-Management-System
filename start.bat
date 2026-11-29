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
echo [1/3] Checking PHP...
where php >nul 2>&1
if errorlevel 1 (
    echo ERROR: PHP is not installed or not in your PATH.
    echo       Please install PHP 8.2+ and ensure php.exe is in PATH.
    pause
    exit /b 1
)
echo OK: PHP found.

:: Check if MariaDB/MySQL is already running
echo [2/3] Checking database...
tasklist | findstr /i "mysqld.exe" >nul 2>&1
if errorlevel 1 (
    echo MariaDB is not running. Starting MariaDB...
    if exist "C:\xampp\mysql\bin\mysqld.exe" (
        start "" "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
    ) else if exist "C:\xampp\mysql_start.bat" (
        call "C:\xampp\mysql_start.bat"
    ) else (
        echo WARNING: Could not find MariaDB executable.
        echo          Please start MariaDB/MySQL manually, then run start.bat again.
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

:: Start the PHP web server
echo [3/3] Starting TIMEPULSE web server...
start "" "cmd" /c "cd /d ""%~dp0"" && php -S 0.0.0.0:8080 router.php"
if errorlevel 1 (
    echo ERROR: Failed to start PHP web server.
    pause
    exit /b 1
)

echo.
echo ================================================
echo   TIMEPULSE is now running!
echo ================================================
echo.
echo   Application: http://localhost:8080/login
echo   Kiosk:       http://localhost:8080/kiosk/login
echo.
echo  Leave this window open to keep the server running.
echo  Close this window to stop the server.
echo.
pause

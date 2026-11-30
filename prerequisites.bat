@echo off
setlocal enabledelayedexpansion

:: ============================================================================
:: TIMEPULSE - Prerequisites Installer
:: Installs PHP, MariaDB/MySQL, and Composer using multiple methods
:: Supports: winget, chocolatey, direct download, XAMPP
:: ============================================================================

echo ========================================================================
echo   TIMEPULSE - Prerequisites Installer
echo   Dynamic QR Attendance & Payroll Management System
echo ========================================================================
echo.

:: Change to the project root directory
cd /d "%~dp0"

:: Check if running as administrator (needed for winget/choco installs sometimes)
net session >nul 2>&1
if errorlevel 1 (
    echo NOTE: Not running as Administrator. Some installation methods may fail.
    echo       Run this script as Administrator for best results.
    echo.
)

:: ============================================================================
:: STEP 0: Check what's already installed
:: ============================================================================

echo [0/5] Checking existing installations...
set PHP_INSTALLED=0
set MARIADB_INSTALLED=0
set COMPOSER_INSTALLED=0

where php >nul 2>&1
if not errorlevel 1 (
    echo [OK] PHP is already installed: %~dp0
    set PHP_INSTALLED=1
)

tasklist | findstr /i "mysqld.exe" >nul 2>&1
if not errorlevel 1 (
    echo [OK] MariaDB/MySQL is already running
    set MARIADB_INSTALLED=1
)

where composer >nul 2>&1
if not errorlevel 1 (
    echo [OK] Composer is already installed
    set COMPOSER_INSTALLED=1
)

echo.

:: ============================================================================
:: STEP 1: Install PHP
:: ============================================================================

if %PHP_INSTALLED%==1 (
    echo [1/5] PHP already installed - skipping.
) else (
    echo [1/5] Installing PHP...
    echo.
    echo   Choose installation method:
    echo     1) winget (recommended - built into Windows 10/11)
    echo     2) chocolatey
    echo     3) XAMPP (includes PHP + MariaDB)
    echo     4) Skip (I'll install PHP manually)
    echo.
    set /p php_choice="Enter choice (1-4): "

    if "%php_choice%"=="1" (
        echo Installing PHP via winget...
        winget install --id PHP.PHP --accept-package-agreements --accept-source-agreements
        if errorlevel 1 (
            echo WARNING: winget install failed. You may need to run as Administrator.
        ) else (
            echo PHP installed via winget. You may need to restart your terminal.
            set PHP_INSTALLED=1
        )
    ) else if "%php_choice%"=="2" (
        echo Installing PHP via chocolatey...
        choco install php -y
        if errorlevel 1 (
            echo WARNING: chocolatey install failed.
        ) else (
            echo PHP installed via chocolatey.
            set PHP_INSTALLED=1
        )
    ) else if "%php_choice%"=="3" (
        echo Installing XAMPP (includes PHP + MariaDB + Apache)...
        echo   Download XAMPP from: https://www.apachefriends.org/download.html
        echo   Run the installer, then re-run this script.
        set SKIP_XAMPP=1
    ) else (
        echo Skipping PHP installation. Please install PHP 8.2+ manually.
    )
    echo.
)

:: Verify PHP
if %PHP_INSTALLED%==0 (
    where php >nul 2>&1
    if not errorlevel 1 (
        echo [OK] PHP detected after installation.
        set PHP_INSTALLED=1
    )
)

:: ============================================================================
:: STEP 2: Install MariaDB/MySQL
:: ============================================================================

if %MARIADB_INSTALLED%==1 (
    echo [2/5] MariaDB/MySQL already running - skipping.
) else (
    echo [2/5] Installing MariaDB/MySQL...
    echo.
    echo   Choose installation method:
    echo     1) winget (recommended)
    echo     2) chocolatey
    echo     3) XAMPP (includes PHP + MariaDB + Apache)
    echo     4) Skip (I'll install MariaDB manually)
    echo.
    set /p db_choice="Enter choice (1-4): "

    if "%db_choice%"=="1" (
        echo Installing MariaDB via winget...
        winget install --id MariaDB.MariaDB --accept-package-agreements --accept-source-agreements
        if errorlevel 1 (
            echo WARNING: winget install failed. You may need to run as Administrator.
        ) else (
            echo MariaDB installed via winget.
            set MARIADB_INSTALLED=1
        )
    ) else if "%db_choice%"=="2" (
        echo Installing MariaDB via chocolatey...
        choco install mariadb -y
        if errorlevel 1 (
            echo WARNING: chocolatey install failed.
        ) else (
            echo MariaDB installed via chocolatey.
            set MARIADB_INSTALLED=1
        )
    ) else if "%db_choice%"=="3" (
        if not defined SKIP_XAMPP (
            echo Installing XAMPP (includes MariaDB + PHP + Apache)...
            echo   Download XAMPP from: https://www.apachefriends.org/download.html
            echo   Run the installer, then re-run this script.
        )
    ) else (
        echo Skipping MariaDB installation. Please install MariaDB 10.4+ manually.
    )
    echo.
)

:: ============================================================================
:: STEP 3: Install Composer
:: ============================================================================

if %COMPOSER_INSTALLED%==1 (
    echo [3/5] Composer already installed - skipping.
) else (
    echo [3/5] Installing Composer...
    echo.
    echo   Choose installation method:
    echo     1) winget (recommended)
    echo     2) chocolatey
    echo     3) Download composer.phar manually
    echo     4) Skip (I'll install Composer manually)
    echo.
    set /p comp_choice="Enter choice (1-4): "

    if "%comp_choice%"=="1" (
        echo Installing Composer via winget...
        winget install --id Composer.Composer --accept-package-agreements --accept-source-agreements
        if errorlevel 1 (
            echo WARNING: winget install failed. You may need to run as Administrator.
        ) else (
            echo Composer installed via winget.
            set COMPOSER_INSTALLED=1
        )
    ) else if "%comp_choice%"=="2" (
        echo Installing Composer via chocolatey...
        choco install composer -y
        if errorlevel 1 (
            echo WARNING: chocolatey install failed.
        ) else (
            echo Composer installed via chocolatey.
            set COMPOSER_INSTALLED=1
        )
    ) else if "%comp_choice%"=="3" (
        echo Downloading composer.phar...
        powershell -Command "Invoke-WebRequest -Uri https://getcomposer.org/composer-stable.phar -OutFile composer.phar"
        if exist composer.phar (
            echo [OK] composer.phar downloaded to: %~dp0composer.phar
            echo   Run PHP commands with: php composer.phar
            set COMPOSER_INSTALLED=1
        ) else (
            echo WARNING: Failed to download composer.phar.
        )
    ) else (
        echo Skipping Composer installation. Please install Composer manually.
    )
    echo.
)

:: ============================================================================
:: STEP 4: Verify installations
:: ============================================================================

echo [4/5] Verifying installations...
echo.

set ALL_OK=1

where php >nul 2>&1
if not errorlevel 1 (
    for /f "tokens=*" %%v in ('php -v 2^>nul') do echo [OK] PHP: %%v
) else (
    echo [MISSING] PHP - please install PHP 8.2+
    set ALL_OK=0
)

tasklist | findstr /i "mysqld.exe" >nul 2>&1
if not errorlevel 1 (
    echo [OK] MariaDB/MySQL is running
) else (
    echo [MISSING] MariaDB/MySQL - please start MariaDB service
    set ALL_OK=0
)

where composer >nul 2>&1
if not errorlevel 1 (
    for /f "tokens=*" %%v in ('composer --version 2^>nul') do echo [OK] Composer: %%v
) else if exist composer.phar (
    echo [OK] composer.phar found in project folder
    for /f "tokens=*" %%v in ('php composer.phar --version 2^>nul') do echo [OK]      %%v
) else (
    echo [MISSING] Composer - please install Composer
    set ALL_OK=0
)

echo.

:: ============================================================================
:: STEP 5: Next steps
:: ============================================================================

echo [5/5] Next steps...
echo.

if %ALL_OK%==1 (
    echo ========================================================================
    echo   ALL PREREQUISITES INSTALLED!
    echo ========================================================================
    echo.
    echo   Now run:
    echo     setup.bat   - creates database, runs migrations, seeds demo data
    echo     start.bat   - starts the web server
    echo.
    echo   Then open: http://localhost:8080/login
    echo.
) else (
    echo ========================================================================
    echo   SOME PREREQUISITES ARE MISSING
    echo ========================================================================
    echo.
    echo   Please install the missing components above, then run this script again.
    echo   Once all prerequisites are installed:
    echo.
    echo     setup.bat   - creates database, runs migrations, seeds demo data
    echo     start.bat   - starts the web server
    echo.
    echo   Then open: http://localhost:8080/login
    echo.
)

pause

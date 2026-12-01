@echo off
chcp 65001 >nul
echo ========================================================
echo   KHOI TAO CO SO DU LIEU MYSQL - SURFACE DEFECT SYSTEM
echo ========================================================

set DB_HOST=127.0.0.1
set DB_USER=root
set DB_PASS=

:: Tim kiem mysql.exe trong PATH hoac thu muc XAMPP mac dinh
where mysql >nul 2>nul
if %errorlevel% equ 0 (
    set MYSQL_CMD=mysql
) else if exist "C:\xampp\mysql\bin\mysql.exe" (
    set MYSQL_CMD="C:\xampp\mysql\bin\mysql.exe"
) else (
    echo [LOI] Khong tim thay MySQL CLI. Vui long cai dat XAMPP hoac them mysql vao PATH.
    pause
    exit /b 1
)

echo [1/2] Dang chay migration tao bang (001_init_schema.sql)...
if "%DB_PASS%"=="" (
    %MYSQL_CMD% -h %DB_HOST% -u %DB_USER% < "%~dp0..\database\migrations\001_init_schema.sql"
) else (
    %MYSQL_CMD% -h %DB_HOST% -u %DB_USER% -p%DB_PASS% < "%~dp0..\database\migrations\001_init_schema.sql"
)

if %errorlevel% neq 0 (
    echo [LOI] Khoi tao schema that bai! Hay kiem tra MySQL Server da duoc bat chua.
    pause
    exit /b 1
)

echo [2/2] Dang nap du lieu mau (002_seed_data.sql)...
if "%DB_PASS%"=="" (
    %MYSQL_CMD% -h %DB_HOST% -u %DB_USER% < "%~dp0..\database\seed\002_seed_data.sql"
) else (
    %MYSQL_CMD% -h %DB_HOST% -u %DB_USER% -p%DB_PASS% < "%~dp0..\database\seed\002_seed_data.sql"
)

echo.
echo [THANH CONG] Da khoi tao database 'surface_defect_db' va nap du lieu mau!
echo Tai khoan mac dinh: qc_operator / password123
pause

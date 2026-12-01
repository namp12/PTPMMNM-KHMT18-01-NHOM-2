@echo off
chcp 65001 >nul
echo ========================================================
echo   KHOI TAO CO SO DU LIEU MYSQL - SURFACE DEFECT SYSTEM
echo ========================================================

set DB_HOST=127.0.0.1
set DB_PORT=3306
set DB_USER=root
set DB_PASS=

:: Tim kiem mysql.exe trong PATH hoac thu muc XAMPP/Laragon mac dinh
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

echo [1/2] Dang tao CSDL, 7 bang, 3 views va 2 stored procedures (001_schema.sql)...
call :run_sql "%~dp0..\database\migrations\001_schema.sql"
if %errorlevel% neq 0 goto :db_error

echo [2/2] Dang nap du lieu mau dong bo (001_seed.sql)...
call :run_sql "%~dp0..\database\seed\001_seed.sql"
if %errorlevel% neq 0 goto :db_error

echo.
echo [THANH CONG] Da khoi tao hoan chinh database 'surface_defect_db'!
echo Tai khoan thu nghiem: qc_operator / password123
pause
exit /b 0

:run_sql
if "%DB_PASS%"=="" (
    %MYSQL_CMD% -h %DB_HOST% -P %DB_PORT% -u %DB_USER% < %1
) else (
    %MYSQL_CMD% -h %DB_HOST% -P %DB_PORT% -u %DB_USER% -p%DB_PASS% < %1
)
exit /b %errorlevel%

:db_error
echo [LOI] Khoi tao schema that bai! Hay kiem tra MySQL Server da duoc bat chua.
pause
exit /b 1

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

echo [1/4] Dang tao CSDL, schema chinh (001_schema.sql)...
call :run_sql "%~dp0..\database\migrations\001_schema.sql"
if %errorlevel% neq 0 goto :db_error

echo [2/4] Dang nap quan ly lo (002_batch_quality_actions.sql)...
call :run_sql "%~dp0..\database\migrations\002_batch_quality_actions.sql"
if %errorlevel% neq 0 goto :db_error

echo [3/5] Dang nap QMS NCR/CAPA (003_qms_ncr_capa.sql)...
call :run_sql "%~dp0..\database\migrations\003_qms_ncr_capa.sql"
if %errorlevel% neq 0 goto :db_error

echo [4/6] Dang nap QMS Phase 1 Foundation (004_qms_phase1_foundation.sql)...
call :run_sql "%~dp0..\database\migrations\004_qms_phase1_foundation.sql"
if %errorlevel% neq 0 goto :db_error

echo [5/6] Dang nap QMS Phase 2 Enterprise (005_qms_phase2_enterprise.sql)...
call :run_sql "%~dp0..\database\migrations\005_qms_phase2_enterprise.sql"
if %errorlevel% neq 0 goto :db_error

if exist "%~dp0..\database\seed\001_seed.sql" (
    echo [6/6] Dang nap du lieu mau dong bo (001_seed.sql)...
    call :run_sql "%~dp0..\database\seed\001_seed.sql"
    if %errorlevel% neq 0 goto :db_error
) else (
    echo [4/4] Bo qua seed demo: khong tim thay database\seed\001_seed.sql.
)

echo.
echo [THANH CONG] Da khoi tao hoan chinh database 'surface_defect_db'!
echo Hay tao tai khoan dau tien qua quy trinh quan tri an toan.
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

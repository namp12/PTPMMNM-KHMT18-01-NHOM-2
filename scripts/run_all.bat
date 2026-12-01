@echo off
chcp 65001 >nul
echo ========================================================
echo   KHOI DONG HE THONG KIEM DINH LOI BE MAT (PHP + PYTHON)
echo ========================================================

set ROOT_DIR=%~dp0..

:: 1. Khoi dong Python FastAPI AI Microservice
echo [1/2] Dang khoi dong Python AI Service tai http://127.0.0.1:8000 ...
start "Python FastAPI AI Service" cmd /k "cd /d "%ROOT_DIR%\service-python" && uvicorn app.main:app --host 127.0.0.1 --port 8000 --reload"

:: 2. Khoi dong PHP Built-in Web Server
echo [2/2] Dang khoi dong PHP Web App tai http://127.0.0.1:8080 ...
where php >nul 2>nul
if %errorlevel% equ 0 (
    set PHP_CMD=php
) else if exist "C:\xampp\php\php.exe" (
    set PHP_CMD="C:\xampp\php\php.exe"
) else (
    echo [CANH BAO] Khong tim thay php.exe trong PATH hoac C:\xampp\php\.
    echo Neu ban dung Apache trong XAMPP, hay tro DocumentRoot vao: %ROOT_DIR%\app-php\public
    pause
    exit /b 0
)

start "PHP Web Server" cmd /k "cd /d "%ROOT_DIR%\app-php\public" && %PHP_CMD% -S 127.0.0.1:8080"

echo.
echo He thong da duoc khoi dong!
echo - Giao dien Web QC: http://127.0.0.1:8080
echo - Tai lieu API AI : http://127.0.0.1:8000/docs
pause

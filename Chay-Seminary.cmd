@echo off
setlocal
cd /d "%~dp0" || exit /b 1
where docker >nul 2>nul || goto missing
docker info >nul 2>nul
if not errorlevel 1 goto engine_ready
docker desktop start || goto failed
set /a engine_checks=0
:wait_for_engine
docker info >nul 2>nul
if not errorlevel 1 goto engine_ready
set /a engine_checks+=1
if %engine_checks% geq 60 goto failed
timeout /t 2 /nobreak >nul
goto wait_for_engine
:engine_ready
if not exist "compose.yaml" goto missing
docker image inspect seminary-exam:1.1.1 >nul 2>nul
if errorlevel 1 (
    docker image load -i seminary-exam-1.1.1-amd64.tar || goto failed
)
docker compose up -d --wait --wait-timeout 120 || goto failed
set "address="
for /f "delims=" %%P in ('docker compose port app 80') do set "address=%%P"
if not defined address goto failed
set "port="
for /f "tokens=2 delims=:" %%P in ("%address%") do set "port=%%P"
if not defined port goto failed
set "setup="
for /f "delims=" %%K in ('docker compose exec -T app gosu www-data php artisan seminary:setup-key') do set "setup=%%K"
if defined setup (
    start "" "http://localhost:%port%/setup#setup_key=%setup%"
) else (
    start "" "http://localhost:%port%/login"
)
exit /b 0
:missing
echo Can cai Docker Desktop va giai nen tron goi seminary_exam.
pause
exit /b 1
:failed
echo Khong khoi dong duoc. Kiem tra Docker Desktop va xem DOCKER_GUIDE.md.
pause
exit /b 1

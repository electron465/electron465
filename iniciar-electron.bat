@echo off
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0start-electron.ps1" -Action start
if errorlevel 1 exit /b 1
start "" "http://localhost:8000/index.php/cooperativa/login"

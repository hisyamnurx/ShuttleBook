@echo off
setlocal
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\server.ps1" -Stop %*
set "hasil=%errorlevel%"
if "%~1"=="" pause
exit /b %hasil%

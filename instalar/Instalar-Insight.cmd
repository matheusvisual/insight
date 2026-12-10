@echo off
chcp 65001 >nul
title Instalar Insight
cd /d "%~dp0"

REM Duplo clique: usa URL padrao do XAMPP
set "APP_URL=http://localhost:8080/Reltorios/"
if not "%~1"=="" set "APP_URL=%~1"

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0criar-atalhos.ps1" -AppUrl "%APP_URL%" -AppName "Insight"
echo.
pause

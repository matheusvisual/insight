@echo off
chcp 65001 >nul
title Instalar Insight
cd /d "%~dp0"

set "APP_URL=%~1"
if "%APP_URL%"=="" (
  echo.
  echo Informe a URL do Insight, por exemplo:
  echo   Instalar-Insight.bat http://localhost:8080/Reltorios/
  echo.
  echo Ou abra a pagina instalar.php no navegador e clique em Instalar no Windows.
  echo.
  pause
  exit /b 1
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0criar-atalhos.ps1" -AppUrl "%APP_URL%" -AppName "Insight"
echo.
pause

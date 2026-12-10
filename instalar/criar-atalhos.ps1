# Insight — cria atalho na Área de Trabalho, Menu Iniciar e tenta fixar na barra
param(
    [string]$AppUrl = "",
    [string]$AppName = "Insight",
    [string]$IconPath = ""
)

$ErrorActionPreference = "Stop"

function Find-Browser {
    $candidates = @(
        "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe",
        "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe",
        "$env:ProgramFiles\Google\Chrome\Application\chrome.exe",
        "${env:ProgramFiles(x86)}\Google\Chrome\Application\chrome.exe",
        "$env:LocalAppData\Google\Chrome\Application\chrome.exe"
    )
    foreach ($p in $candidates) {
        if (Test-Path $p) { return $p }
    }
    return $null
}

if (-not $AppUrl) {
    Write-Host "URL do app nao informada." -ForegroundColor Red
    exit 1
}

$browser = Find-Browser
if (-not $browser) {
    Write-Host "Edge/Chrome nao encontrado. Instale o Microsoft Edge ou o Google Chrome." -ForegroundColor Red
    exit 1
}

$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$rootDir = Split-Path -Parent $scriptDir
if (-not $IconPath) {
    $IconPath = Join-Path $rootDir "assets\icons\insight.ico"
}
if (-not (Test-Path $IconPath)) {
    $IconPath = $browser
}

$Wsh = New-Object -ComObject WScript.Shell

function New-AppShortcut([string]$Path) {
    $dir = Split-Path -Parent $Path
    if (-not (Test-Path $dir)) {
        New-Item -ItemType Directory -Force -Path $dir | Out-Null
    }
    $sc = $Wsh.CreateShortcut($Path)
    $sc.TargetPath = $browser
    $sc.Arguments = "--app=`"$AppUrl`" --start-maximized"
    $sc.WorkingDirectory = $rootDir
    $sc.WindowStyle = 1
    $sc.Description = "$AppName - Gestao de Indicadores"
    if (Test-Path $IconPath) {
        $sc.IconLocation = "$IconPath,0"
    }
    $sc.Save()
    return $Path
}

$desktop = [Environment]::GetFolderPath("Desktop")
$desktopLnk = Join-Path $desktop "$AppName.lnk"
New-AppShortcut $desktopLnk | Out-Null
Write-Host "OK Area de Trabalho: $desktopLnk" -ForegroundColor Green

$startDir = Join-Path $env:APPDATA "Microsoft\Windows\Start Menu\Programs\$AppName"
$startLnk = Join-Path $startDir "$AppName.lnk"
New-AppShortcut $startLnk | Out-Null
Write-Host "OK Menu Iniciar: $startLnk" -ForegroundColor Green

# Tenta fixar na barra de tarefas (pode falhar no Windows 11 por politica)
$pinned = $false
try {
    $shell = New-Object -ComObject Shell.Application
    $folder = $shell.NameSpace((Split-Path $desktopLnk))
    $item = $folder.ParseName((Split-Path $desktopLnk -Leaf))
    foreach ($verb in @($item.Verbs())) {
        $name = [string]$verb.Name
        if ($name -match 'barra de tarefas|taskbar|task bar') {
            $verb.DoIt()
            $pinned = $true
            break
        }
    }
} catch {
    $pinned = $false
}

if ($pinned) {
    Write-Host "OK Fixado na barra de tarefas." -ForegroundColor Green
} else {
    Write-Host "Aviso: nao foi possivel fixar automaticamente." -ForegroundColor Yellow
    Write-Host "Abra o atalho, clique com o botao direito no icone da barra e escolha 'Fixar na barra de tarefas'." -ForegroundColor Yellow
}

# Abre o app
Start-Process -FilePath $browser -ArgumentList "--app=`"$AppUrl`"","--start-maximized"
Write-Host "Insight instalado e aberto." -ForegroundColor Cyan

param(
    [ValidateSet('start', 'stop', 'status', 'restart')]
    [string]$Action = 'start',
    [int]$Port = 8000
)

$ProjectDir = Join-Path $PSScriptRoot 'electron'
$Router = Join-Path $ProjectDir 'router.php'
$LogDir = Join-Path $PSScriptRoot 'logs'
$LogFile = Join-Path $LogDir 'electron-windows.log'
$ErrorFile = Join-Path $LogDir 'electron-windows-error.log'
$PidFile = Join-Path $LogDir 'electron-windows.pid'

New-Item -ItemType Directory -Force -Path $LogDir | Out-Null

function Get-PhpExe {
    $php = Get-Command php.exe -ErrorAction SilentlyContinue
    if ($php) {
        return $php.Source
    }

    $wingetPhp = Get-ChildItem "$env:LOCALAPPDATA\Microsoft\WinGet\Packages" -Filter php.exe -Recurse -ErrorAction SilentlyContinue |
        Where-Object FullName -Match 'PHP.PHP.8.2' |
        Select-Object -First 1 -ExpandProperty FullName
    if ($wingetPhp) {
        return $wingetPhp
    }

    throw 'PHP no está disponible en PATH ni en Winget.'
}

function Get-ListeningProcess {
    $connection = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    if ($connection) {
        return Get-Process -Id $connection.OwningProcess -ErrorAction SilentlyContinue
    }
    return $null
}

function Stop-Server {
    if (Test-Path $PidFile) {
        $processId = [int](Get-Content $PidFile -ErrorAction SilentlyContinue)
        if ($processId -gt 0) {
            Stop-Process -Id $processId -Force -ErrorAction SilentlyContinue
        }
        Remove-Item $PidFile -Force -ErrorAction SilentlyContinue
    }

    $process = Get-ListeningProcess
    if ($process) {
        Stop-Process -Id $process.Id -Force
    }
}

if ($Action -eq 'stop') {
    Stop-Server
    Write-Host 'Servidor detenido.'
    exit 0
}

if ($Action -eq 'status') {
    $process = Get-ListeningProcess
    if ($process) {
        Write-Host "Activo en http://localhost:$Port (PID $($process.Id))"
        exit 0
    }
    Write-Host "No hay servidor en el puerto $Port"
    exit 1
}

if ($Action -eq 'restart') {
    Stop-Server
}

$process = Get-ListeningProcess
if ($process) {
    Write-Host "Ya hay un servidor en el puerto $Port (PID $($process.Id))"
    Write-Host "http://localhost:$Port"
    exit 0
}

$php = Get-PhpExe
Push-Location $ProjectDir
try {
    $server = Start-Process -FilePath $php `
        -ArgumentList '-S', "127.0.0.1:$Port", $Router `
        -RedirectStandardOutput $LogFile `
        -RedirectStandardError $ErrorFile `
        -WorkingDirectory $ProjectDir `
        -PassThru
} finally {
    Pop-Location
}

Set-Content -Path $PidFile -Value $server.Id
Start-Sleep -Milliseconds 1000

if (!$server.HasExited -and (Get-ListeningProcess)) {
    Write-Host "Servidor iniciado en http://localhost:$Port (PID $($server.Id))"
    Write-Host "Login: http://localhost:$Port/index.php/cooperativa/login"
    Write-Host "Log: $LogFile"
    exit 0
}

Write-Host "El servidor no pudo iniciar. Revisa: $LogFile"
exit 1

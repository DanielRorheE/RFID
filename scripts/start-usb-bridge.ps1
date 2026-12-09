<#
.SYNOPSIS
    Starts the RFID USB auto-connect bridge (and the Laravel server) hidden.

.DESCRIPTION
    The bridge waits for a USB serial reader, connects as soon as Windows
    reports the COM port, and reconnects automatically when the reader is
    unplugged and plugged back in. The Laravel server is started first so
    scans can reach the dashboard.

    Run this once; it also registers a logon task so the bridge comes back
    automatically after a reboot.
#>

[CmdletBinding()]
param(
    [string]$PortName,
    [switch]$NoServer,
    [switch]$NoTask
)

$ErrorActionPreference = 'Stop'
$projectRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
$bridge = Join-Path $PSScriptRoot 'usb-bridge.ps1'
$serverLog = Join-Path $projectRoot 'storage\logs\server.log'
$serverErrorLog = Join-Path $projectRoot 'storage\logs\server-error.log'

function Get-ListeningPortCount {
    param([int]$Port)

    try {
        return @(Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction Stop).Count
    } catch {
        return 0
    }
}

function Get-BridgeProcesses {
    try {
        Get-CimInstance Win32_Process -Filter "Name='powershell.exe' OR Name='pwsh.exe'" -ErrorAction Stop |
            Where-Object {
                $_.ProcessId -ne $PID -and
                $_.CommandLine -match '(?<!-)usb-bridge\.ps1'
            }
    } catch {
        @()
    }
}

if (-not $NoServer) {
    if ((Get-ListeningPortCount -Port 8000) -eq 0) {
        Start-Process -FilePath 'php' `
            -ArgumentList @('artisan', 'serve', '--host=0.0.0.0', '--port=8000') `
            -WorkingDirectory $projectRoot `
            -WindowStyle Hidden `
            -RedirectStandardOutput $serverLog `
            -RedirectStandardError $serverErrorLog
        Write-Output 'Laravel server started at http://localhost:8000'
    } else {
        Write-Output 'Laravel server already listening on port 8000.'
    }
} else {
    Write-Output 'Skipping Laravel server start (-NoServer).'
}

$arguments = '-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File "{0}"' -f $bridge
if ($PortName) {
    $arguments += ' -PortName "{0}"' -f $PortName
}

$existing = @(Get-BridgeProcesses)
if ($existing.Count -eq 0) {
    Start-Process powershell -WindowStyle Hidden -ArgumentList $arguments
    Write-Output 'USB auto-connect bridge started. It will connect as soon as a reader is plugged in.'
} else {
    Write-Output "USB bridge is already running (PID $($existing[0].ProcessId))."
}

if (-not $NoTask) {
    try {
        $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument $arguments
        $trigger = New-ScheduledTaskTrigger -AtLogOn
        $settings = New-ScheduledTaskSettingsSet `
            -AllowStartIfOnBatteries `
            -DontStopIfGoingOnBatteries `
            -StartWhenAvailable `
            -ExecutionTimeLimit ([TimeSpan]::Zero)
        Register-ScheduledTask -TaskName 'RFID USB Bridge' -Action $action -Trigger $trigger -Settings $settings -Force -ErrorAction Stop | Out-Null
        Write-Output 'Logon task registered: RFID USB Bridge'
    } catch {
        # Registering a scheduled task needs admin rights. Fall back to the
        # per-user Startup folder, which starts the bridge at logon too.
        try {
            $startup = [Environment]::GetFolderPath('Startup')
            $shortcutPath = Join-Path $startup 'RFID USB Bridge.lnk'
            $shell = New-Object -ComObject WScript.Shell
            $shortcut = $shell.CreateShortcut($shortcutPath)
            $shortcut.TargetPath = 'powershell.exe'
            $shortcut.Arguments = $arguments
            $shortcut.WorkingDirectory = [string]$projectRoot
            $shortcut.WindowStyle = 7
            $shortcut.Save()
            Write-Output "Scheduled task needs admin rights; added logon shortcut instead: $shortcutPath"
        } catch {
            Write-Output "Could not register logon autostart: $($_.Exception.Message)"
        }
    }
}

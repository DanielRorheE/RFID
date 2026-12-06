<# Starts the RFID USB bridge hidden, and registers it to run at logon. #>

$bridge = Join-Path $PSScriptRoot 'usb-bridge.ps1'
$arguments = '-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File "{0}"' -f $bridge

$existing = Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.ProcessId -ne $PID -and $_.CommandLine -match '(?<!-)usb-bridge\.ps1' }
if (-not $existing) {
    Start-Process powershell -WindowStyle Hidden -ArgumentList $arguments
    Write-Output 'USB bridge started.'
} else {
    Write-Output 'USB bridge is already running.'
}

try {
    $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument $arguments
    $trigger = New-ScheduledTaskTrigger -AtLogOn
    Register-ScheduledTask -TaskName 'RFID USB Bridge' -Action $action -Trigger $trigger -Force -ErrorAction Stop | Out-Null
    Write-Output 'Logon task registered: RFID USB Bridge'
} catch {
    Write-Output "Could not register logon task: $($_.Exception.Message)"
}

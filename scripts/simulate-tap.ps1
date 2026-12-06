param(
    [Parameter(Mandatory = $true)]
    [string]$Uid
)

$trigger = Join-Path $PSScriptRoot 'trigger.txt'
$bridgeLog = Join-Path $PSScriptRoot '..\storage\logs\usb-bridge.log'

Set-Content -Path $trigger -Value $Uid -NoNewline -Encoding UTF8
Write-Output ("Sent tag " + $Uid + " to the kiosk.")
Start-Sleep -Seconds 3

if (Test-Path $bridgeLog) {
    Get-Content $bridgeLog -Tail 5
}

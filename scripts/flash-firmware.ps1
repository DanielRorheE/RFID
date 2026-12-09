[CmdletBinding()]
param(
    [string]$Port,
    [string]$Fqbn = 'esp32:esp32:esp32',
    # Reuse the artifacts from the last compile instead of rebuilding, e.g. when a
    # background compile already produced the binary.
    [switch]$SkipCompile
)

$ErrorActionPreference = 'Stop'
$projectRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
$sourceSketch = Join-Path $projectRoot 'firmware'
# Arduino CLI requires the sketch folder name to match the .ino file name, so
# stage firmware/rfid_kiosk.ino as <temp>\rfid_kiosk\rfid_kiosk.ino before building.
$stagingRoot = Join-Path $env:TEMP 'rfid-firmware-build'
$sketch = Join-Path $stagingRoot 'rfid_kiosk'
New-Item -ItemType Directory -Force -Path $sketch | Out-Null
Copy-Item -Path (Join-Path $sourceSketch '*.ino') -Destination $sketch -Force
$cliCandidates = @(
    (Join-Path $env:LOCALAPPDATA 'Programs\arduino-cli\arduino-cli.exe'),
    'arduino-cli.exe',
    'arduino-cli'
)

$cli = $null
foreach ($candidate in $cliCandidates) {
    $command = Get-Command $candidate -ErrorAction SilentlyContinue
    if ($command) {
        $cli = $command.Source
        break
    }
}

if (-not $cli) {
    throw 'arduino-cli was not found. Install it from https://arduino.github.io/arduino-cli/ or run the setup used to build this project.'
}

if (-not $Port) {
    $devices = @(& $cli board list --format json | ConvertFrom-Json).detected_ports
    $matching = @($devices | Where-Object { $_.port.address -match '^COM\d+$' })
    if ($matching.Count -ne 1) {
        throw "Could not pick a serial port automatically. Detected: $((($devices | ForEach-Object { $_.port.address }) -join ', ')). Use -Port COM3."
    }
    $Port = $matching[0].port.address
}

Write-Output "Compiling $sketch for $Fqbn ..."
if ($SkipCompile) {
    Write-Output 'Skipping compile (-SkipCompile); using the last build artifacts.'
} else {
    & $cli compile --fqbn $Fqbn $sketch
    if ($LASTEXITCODE -ne 0) {
        throw 'Compile failed.'
    }
}

Write-Output "Uploading to $Port ..."
& $cli upload --fqbn $Fqbn --port $Port $sketch
if ($LASTEXITCODE -ne 0) {
    throw 'Upload failed. Close the Arduino IDE Serial Monitor and any serial bridge, then retry.'
}

Write-Output "Firmware flashed to $Port."

[CmdletBinding()]
param(
    [string]$PortName,
    [int]$BaudRate = 115200,
    [int]$PollSeconds = 2
)

$ErrorActionPreference = 'Stop'
$projectRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
$logPath = Join-Path $projectRoot 'storage\logs\usb-bridge.log'
$envPath = Join-Path $projectRoot '.env'
$apiBase = 'http://127.0.0.1:8000/api'
$statusPath = Join-Path $projectRoot 'storage\app\private\rfid-bridge.json'

$statusDir = Split-Path -Parent $statusPath
if (-not (Test-Path $statusDir)) {
    New-Item -ItemType Directory -Force -Path $statusDir | Out-Null
}

function Write-BridgeLog {
    param([string]$Message)

    $entry = '{0} {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message
    Add-Content -Path $logPath -Value $entry -Encoding UTF8
    Write-Output $entry
}

function Write-BridgeStatus {
    param(
        [string]$State,
        [string]$Port = '',
        [string]$Device = ''
    )

    $payload = [ordered]@{
        state        = $State
        port         = $Port
        baud         = $BaudRate
        device       = $Device
        updated_unix = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
    }

    try {
        $json = ConvertTo-Json -InputObject $payload -Compress
        [System.IO.File]::WriteAllText(
            $statusPath,
            $json,
            (New-Object System.Text.UTF8Encoding($false))
        )
    } catch {
        Write-BridgeLog "Could not update bridge status file: $($_.Exception.Message)"
    }
}

function Clean-FeedbackValue {
    param([object]$Value)

    if ($null -eq $Value) {
        return ''
    }

    return ([string]$Value -replace '[\r\n|]', ' ').Trim()
}

if (-not (Test-Path $envPath)) {
    throw "Application .env file not found: $envPath"
}

$tokenLine = Get-Content $envPath | Where-Object { $_ -match '^RFID_DEVICE_TOKEN=' } | Select-Object -First 1
if (-not $tokenLine) {
    throw 'RFID_DEVICE_TOKEN is missing from the application .env file.'
}

$deviceToken = ($tokenLine -split '=', 2)[1].Trim().Trim('"').Trim("'")
if (-not $deviceToken) {
    throw 'RFID_DEVICE_TOKEN is empty in the application .env file.'
}

$script:headers = @{ 'X-Device-Token' = $deviceToken }
$script:deviceCode = ''
$script:apiOnline = $false
$script:serialStatusLines = @{}

function Write-SerialLog {
    param([string]$Line)

    if ($Line -match '^(READER_OK|version 0x[0-9A-Fa-f]+)$') {
        if ($script:serialStatusLines.ContainsKey($Line)) {
            return
        }

        $script:serialStatusLines[$Line] = $true
    }

    Write-BridgeLog "Serial: $Line"
}

function Send-Heartbeat {
    try {
        if (-not $script:deviceCode) {
            $ping = Invoke-RestMethod -Uri "$apiBase/ping" -Headers $script:headers -TimeoutSec 4
            if ($ping.device) {
                $script:deviceCode = [string]$ping.device
            }
        }

        $body = ConvertTo-Json -Compress -InputObject @{ firmware = 'usb-bridge-1.1' }
        Invoke-RestMethod -Uri "$apiBase/device/heartbeat" -Method Post `
            -Headers $script:headers -ContentType 'application/json' -Body $body -TimeoutSec 4 | Out-Null

        if (-not $script:apiOnline) {
            Write-BridgeLog 'Dashboard API reachable; reader is now shown online.'
            $script:apiOnline = $true
        }

        return $true
    } catch {
        if ($script:apiOnline) {
            Write-BridgeLog "Dashboard API heartbeat failed: $($_.Exception.Message)"
        }
        $script:apiOnline = $false
        return $false
    }
}

function Get-SerialPorts {
    $known = 'CP210|CH340|CH341|USB.?Serial|USB.?UART|Silicon Labs|FTDI|Prolific|ESP32'
    $all = @()

    try {
        $all = @(Get-CimInstance Win32_PnPEntity -ErrorAction Stop | ForEach-Object {
            if ($_.Name -match '\((COM\d+)\)') {
                [pscustomobject]@{
                    Port   = $Matches[1]
                    Name   = $_.Name
                    Status = $_.Status
                }
            }
        })
    } catch {
        $all = @()
    }

    if ($all.Count -eq 0) {
        $all = @([System.IO.Ports.SerialPort]::GetPortNames() | ForEach-Object {
            [pscustomobject]@{ Port = $_; Name = $_; Status = 'Unknown' }
        })
    }

    $matching = @($all | Where-Object { $_.Name -match $known })
    if ($matching.Count -eq 0 -and $all.Count -eq 1 -and $all[0].Name -notmatch 'Bluetooth') {
        $matching = $all
    }

    return $matching
}

function Resolve-ReaderPort {
    $found = @(Get-SerialPorts)
    if ($found.Count -eq 0) {
        return $null
    }

    $ready = @($found | Where-Object { $_.Status -eq 'OK' -or $_.Status -eq 'Unknown' })

    if ($found.Count -eq 1) {
        return $found[0].Port
    }

    if ($ready.Count -eq 0) {
        $ready = $found
    }

    $summary = ($found | ForEach-Object { '{0} ({1})' -f $_.Port, $_.Name }) -join '; '
    Write-BridgeLog ("Multiple serial readers found ({0}); using {1}. Pass -PortName to override." -f $summary, $ready[0].Port)
    return $ready[0].Port
}

function Send-ScanFeedback {
    param(
        [System.IO.Ports.SerialPort]$Serial,
        [string]$Uid
    )

    try {
        $body = ConvertTo-Json -InputObject @{ uid = $Uid } -Compress
        $result = Invoke-RestMethod -Uri "$apiBase/scans" -Method Post `
            -Headers $script:headers -ContentType 'application/json' -Body $body -TimeoutSec 4

        $ok = if ($result.ok) { 'ok' } else { 'fail' }
        $tone = Clean-FeedbackValue $result.tone
        $title = Clean-FeedbackValue $result.title
        $message = Clean-FeedbackValue $result.message
        $borrower = Clean-FeedbackValue $result.borrower
        $item = Clean-FeedbackValue $result.item
        $mode = Clean-FeedbackValue $result.mode
        $feedback = 'FEEDBACK:{0}|{1}|{2}|{3}|{4}|{5}|{6}' -f $ok, $tone, $title, $message, $borrower, $item, $mode

        $Serial.WriteLine($feedback)
        $script:apiOnline = $true
        Write-BridgeLog "API scan $Uid => $title ($ok)."
    } catch {
        try {
            $Serial.WriteLine('FEEDBACK:fail|error|API unavailable|Check server and bridge|||')
        } catch {
            # Port vanished while writing; the outer loop reconnects.
        }
        if ($script:apiOnline) {
            Write-BridgeLog "Dashboard API unreachable: $($_.Exception.Message)"
        }
        $script:apiOnline = $false
    }
}

Write-BridgeLog 'USB bridge watchdog started. Waiting for a USB reader...'
Write-BridgeStatus 'waiting'

$running = $true

try {
    while ($running) {
        $target = $PortName
        if (-not $target) {
            $target = Resolve-ReaderPort
            if (-not $target) {
                Write-BridgeStatus 'waiting'
                Start-Sleep -Seconds $PollSeconds
                continue
            }
        }

        $serial = $null
        try {
            $serial = [System.IO.Ports.SerialPort]::new(
                $target,
                $BaudRate,
                [System.IO.Ports.Parity]::None,
                8,
                [System.IO.Ports.StopBits]::One
            )
            $serial.Encoding = [System.Text.Encoding]::UTF8
            $serial.NewLine = "`n"
            $serial.ReadTimeout = 250
            $serial.WriteTimeout = 2000
            $serial.DtrEnable = $false
            $serial.RtsEnable = $false

            $serial.Open()
            $script:serialStatusLines = @{}

            # The firmware answers PING with OK:PING, which confirms we are
            # talking to the RFID kiosk and not some other serial device.
            $handshake = ''
            try {
                $serial.WriteLine('PING')
                $deadline = (Get-Date).AddSeconds(4)
                $nextPing = (Get-Date).AddSeconds(1.5)
                while ((Get-Date) -lt $deadline) {
                    try {
                        $reply = $serial.ReadLine().Trim()
                    } catch [System.TimeoutException] {
                        $reply = ''
                    }
                    if ($reply -eq 'OK:PING') {
                        $handshake = '; PING handshake OK'
                        break
                    }
                    if ($reply) {
                        Write-SerialLog $reply
                    }
                    if ((Get-Date) -ge $nextPing) {
                        # A board that resets when the port opens may miss the first PING.
                        $serial.WriteLine('PING')
                        $nextPing = (Get-Date).AddSeconds(30)
                    }
                }
            } catch {
                Write-BridgeLog "PING handshake failed: $($_.Exception.Message)"
            }

            Write-BridgeLog ("Connected to {0} at {1} baud{2}." -f $target, $BaudRate, $handshake)
            Write-BridgeStatus 'connected' $target $script:deviceCode

            $lastHeartbeat = [DateTime]::MinValue
            $lastPortCheck = Get-Date
            $lastStatusWrite = Get-Date

            while ($serial.IsOpen) {
                try {
                    $line = $serial.ReadLine().Trim()
                } catch [System.TimeoutException] {
                    $line = ''
                }

                $now = Get-Date

                # Detect an unplugged reader so we can wait for it to return.
                if (($now - $lastPortCheck).TotalSeconds -ge 3) {
                    $lastPortCheck = $now
                    if (-not (@([System.IO.Ports.SerialPort]::GetPortNames()) -contains $target)) {
                        Write-BridgeLog "Serial device $target disappeared; waiting for it to come back."
                        break
                    }
                }

                if (($now - $lastHeartbeat).TotalSeconds -ge 60) {
                    $lastHeartbeat = $now
                    Send-Heartbeat | Out-Null
                }

                if (($now - $lastStatusWrite).TotalSeconds -ge 10) {
                    $lastStatusWrite = $now
                    Write-BridgeStatus 'connected' $target $script:deviceCode
                }

                if (-not $line) {
                    continue
                }

                Write-SerialLog $line
                if (-not $line.StartsWith('SCAN_REQUEST:', [System.StringComparison]::Ordinal)) {
                    continue
                }

                $uid = $line.Substring('SCAN_REQUEST:'.Length).Trim()
                if (-not $uid) {
                    Write-BridgeLog 'Ignored empty scan request.'
                    continue
                }

                Send-ScanFeedback -Serial $serial -Uid $uid
            }
        } catch {
            Write-BridgeLog "Bridge error on ${target}: $($_.Exception.Message)"
        } finally {
            if ($serial) {
                try {
                    if ($serial.IsOpen) {
                        $serial.Close()
                    }
                } catch {
                    # Ignore close errors while unplugged.
                }
                $serial.Dispose()
            }

            if ($serial) {
                Write-BridgeLog "Disconnected from $target."
            }
            Write-BridgeStatus 'waiting'
            Start-Sleep -Seconds $PollSeconds
        }
    }
} finally {
    Write-BridgeStatus 'stopped'
    Write-BridgeLog 'USB bridge stopped.'
}

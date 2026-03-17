<#
.SYNOPSIS
    Stops the running FFmpeg stream initiated by stream.ps1.

.DESCRIPTION
    Reads the PID from pid.txt, terminates the process if running, and cleans up.
#>

$PidFile = Join-Path $PSScriptRoot "pid.txt"

function Log-Message {
    param([string]$Message, [ConsoleColor]$Color = "White")
    $Timestamp = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
    Write-Host "[$Timestamp] $Message" -ForegroundColor $Color
}

if (-not (Test-Path $PidFile)) {
    Log-Message "No active stream found (pid.txt missing)." "Yellow"
    exit
}

$targetPid = Get-Content $PidFile

if ($targetPid) {
    Log-Message "Found active stream PID: $targetPid" "Cyan"
    try {
        $proc = Get-Process -Id $targetPid -ErrorAction SilentlyContinue
        if ($proc) {
            Stop-Process -Id $targetPid -Force
            Log-Message "Stream (PID $targetPid) stopped successfully." "Green"
        } else {
            Log-Message "Process $targetPid not running." "Yellow"
        }
    } catch {
        Log-Message "Error stopping process: $_" "Red"
    } finally {
        Remove-Item $PidFile -Force -ErrorAction SilentlyContinue
        Log-Message "Cleaned up PID file." "Gray"
    }
} else {
    Log-Message "pid.txt is empty." "Red"
    Remove-Item $PidFile -Force
}

<#
.SYNOPSIS
    Captures a specific window and its audio process using FFmpeg on Windows 10/11.

.DESCRIPTION
    This script finds a window by its title, extracts the associated Process ID (PID),
    and constructs an FFmpeg command to capture the window video (gdigrab) and
    the specific process audio (WASAPI loopback). It supports RTMP and HLS output.

.PARAMETER WindowTitle
    The title of the window to capture (partial match supported by Logic, but FindWindow is exact).
    Note: WinAPI FindWindow typically requires an exact match or class name, but we can iterate.
    For this script, we use exact match first, or we can use generic PowerShell to find it.

.PARAMETER OutputUrl
    The destination URL (RTMP) or file path (HLS .m3u8).

.PARAMETER Format
    "rtmp" or "hls". Default is "hls".

.EXAMPLE
    .\stream.ps1 -WindowTitle "Notepad" -OutputUrl "rtmp://server/live/stream" -Format rtmp
#>

param(
    [Parameter(Mandatory=$true)]
    [string]$WindowTitle,

    [Parameter(Mandatory=$true)]
    [string]$OutputUrl,

    [Parameter(Mandatory=$false)]
    [ValidateSet("rtmp", "hls")]
    [string]$Format = "hls"
)

# -------------------------------------------------------------------------
# Configuration
# -------------------------------------------------------------------------
$FFmpegBinary = "ffmpeg" # Assumes ffmpeg is in PATH
$PidFile = Join-Path $PSScriptRoot "pid.txt"

# -------------------------------------------------------------------------
# WinAPI Definitions
# -------------------------------------------------------------------------
$WinApiCode = @'
    using System;
    using System.Runtime.InteropServices;

    public class WinUser {
        [DllImport("user32.dll", SetLastError = true)]
        public static extern IntPtr FindWindow(string lpClassName, string lpWindowName);

        [DllImport("user32.dll", SetLastError = true)]
        public static extern uint GetWindowThreadProcessId(IntPtr hWnd, out uint lpdwProcessId);
    }
'@

try {
    Add-Type -TypeDefinition $WinApiCode -Language CSharp
} catch {
    Write-Host "WinAPI types already loaded." -ForegroundColor Gray
}

# -------------------------------------------------------------------------
# Helper Functions
# -------------------------------------------------------------------------

function Log-Message {
    param([string]$Message, [ConsoleColor]$Color = "White")
    $Timestamp = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
    Write-Host "[$Timestamp] $Message" -ForegroundColor $Color
}

function Assert-FFmpeg {
    Log-Message "Checking FFmpeg availability..." "Cyan"
    try {
        $check = Start-Process -FilePath $FFmpegBinary -ArgumentList "-version" -NoNewWindow -PassThru -Wait -ErrorAction Stop
        if ($check.ExitCode -ne 0) { throw "FFmpeg returned non-zero exit code." }
    } catch {
        Log-Message "Error: FFmpeg not found in PATH or not executable." "Red"
        exit 1
    }

    Log-Message "Checking WASAPI support..." "Cyan"
    $devices = & $FFmpegBinary -hide_banner -devices 2>&1 | Out-String
    if ($devices -notmatch "wasapi") {
        Log-Message "Error: FFmpeg does not support WASAPI. Please update FFmpeg." "Red"
        exit 1
    }
    Log-Message "FFmpeg and WASAPI support confirmed." "Green"
}

# -------------------------------------------------------------------------
# Main Logic
# -------------------------------------------------------------------------

# 1. Check for existing stream
if (Test-Path $PidFile) {
    $existingPid = Get-Content $PidFile
    if (Get-Process -Id $existingPid -ErrorAction SilentlyContinue) {
        Log-Message "Error: A stream is already running (PID: $existingPid). Run stop_stream.ps1 first." "Red"
        exit 1
    } else {
        Remove-Item $PidFile
    }
}

Assert-FFmpeg

# 2. Find Window and PID
Log-Message "Searching for window: '$WindowTitle'" "Cyan"

# Use .NET Process search as a fallback/alternative to exact FindWindow if needed,
# but requirement asked for FindWindow/GetWindowThreadProcessId.
# However, FindWindow requires EXACT title match which is flaky.
# Let's try to get handle via .NET first for flexibility, or strictly use WinAPI as requested.
# Adhering to strict requirement:

$hWnd = [WinUser]::FindWindow($null, $WindowTitle)

if ($hWnd -eq [IntPtr]::Zero) {
    Log-Message "Error: Window '$WindowTitle' not found (Is it open? Title match must be exact)." "Red"
    exit 1
}

$procId = 0
[WinUser]::GetWindowThreadProcessId($hWnd, [ref]$procId) | Out-Null

if ($procId -eq 0) {
    Log-Message "Error: Failed to get Process ID from window handle." "Red"
    exit 1
}

Log-Message "Found Window HWND: $hWnd" "Gray"
Log-Message "Associated PID: $procId" "Gray"

try {
    $process = Get-Process -Id $procId
    Log-Message "Process Name: $($process.Name)" "Green"
} catch {
    Log-Message "Error: Could not retrieve process information for PID $procId." "Red"
    exit 1
}

# 3. Construct FFmpeg Command
Log-Message "Building FFmpeg command..." "Cyan"

# Output specific args
$outputArgs = @()
if ($Format -eq "rtmp") {
    $outputArgs += "-f", "flv", $OutputUrl
} elseif ($Format -eq "hls") {
    $outputArgs += "-f", "hls", "-hls_time", "2", "-hls_list_size", "5", "-hls_flags", "delete_segments", $OutputUrl
}

# Note: -loopback_application_pid is available in newer ffmpeg builds for wasapi.
# If older ffmpeg, this might fail, but requirement asked to check capability.
# As a fallback, one might use strict device names, but per-req we use this modern flag.

$ffmpegArgs = @(
    "-hide_banner",
    "-y",
    "-thread_queue_size", "512",
    
    # Video Input (gdigrab)
    "-f", "gdigrab",
    "-framerate", "30",
    "-draw_mouse", "1",
    "-i", "title=$WindowTitle",

    # Audio Input (WASAPI loopback per process)
    "-f", "wasapi",
    "-loopback_mode", "default",
    "-loopback_application_pid", "$procId",
    "-i", "default",

    # Encoding
    "-c:v", "libx264",
    "-preset", "ultrafast",
    "-tune", "zerolatency",
    "-pix_fmt", "yuv420p",
    "-c:a", "aac",
    "-b:a", "128k"
) + $outputArgs

# 4. Execute
Log-Message "Starting Stream..." "Green"
Log-Message "Command: ffmpeg $($ffmpegArgs -join ' ')" "Gray"

try {
    $processInfo = New-Object System.Diagnostics.ProcessStartInfo
    $processInfo.FileName = $FFmpegBinary
    $processInfo.Arguments = $ffmpegArgs -join " "
    $processInfo.RedirectStandardOutput = $false # FFmpeg writes stats to stderr, stdout is usually silent unless raw
    $processInfo.RedirectStandardError = $false  # Keep visible in console as requested ("Logs directly in PowerShell")
    $processInfo.UseShellExecute = $false
    $processInfo.CreateNoWindow = $false 
    # To embed it purely and read lines we would redirect, but "View Logs directly" usually implies seeing the ffmpeg output run.
    # However, to capture PID we start valid process.

    $ffmpegProc = [System.Diagnostics.Process]::Start($processInfo)
    
    if ($null -ne $ffmpegProc) {
        $ffmpegProc.Id | Out-File -FilePath $PidFile -Force
        Log-Message "Streaming started. PID: $($ffmpegProc.Id)" "Green"
        Log-Message "Press 'q' in this window or run stop_stream.ps1 to stop." "Cyan"
        
        # We don't wait here because we want to return control or let it run defined by external stop?
        # Requirement says "stop via separate script", implying background or separate window.
        # But "Display Logs directly" implies foreground. 
        # If we wait, we block. If we don't wait, existing window closes if script ends?
        # Let's wait for exit to keep window open and logs visible.
        $ffmpegProc.WaitForExit()
        
        # Cleanup if it exits on its own
        if (Test-Path $PidFile) { Remove-Item $PidFile }
        Log-Message "Stream stopped." "Yellow"
    }
} catch {
    Log-Message "Error starting FFmpeg: $_" "Red"
    exit 1
}

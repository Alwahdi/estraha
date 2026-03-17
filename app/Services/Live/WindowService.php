<?php

namespace App\Services\Live;

class WindowService
{
    private $processService;

    public function __construct(ProcessService $processService)
    {
        $this->processService = $processService;
    }

    public function getWindows(): array
    {
        if (!$this->processService->isWindows()) {
            return [];
        }

        // Use UTF-8 and add Win32 API for visibility and dimensions
        $ps = '
Add-Type @"
using System;
using System.Runtime.InteropServices;
public class Win {
    [DllImport("user32.dll")]
    [return: MarshalAs(UnmanagedType.Bool)]
    public static extern bool IsIconic(IntPtr hWnd);
    
    [DllImport("user32.dll")]
    [return: MarshalAs(UnmanagedType.Bool)]
    public static extern bool IsWindowVisible(IntPtr hWnd);

    [StructLayout(LayoutKind.Sequential)]
    public struct RECT {
        public int Left, Top, Right, Bottom;
    }

    [DllImport("user32.dll")]
    [return: MarshalAs(UnmanagedType.Bool)]
    public static extern bool GetWindowRect(IntPtr hWnd, out RECT lpRect);
}
"@;
$OutputEncoding = [Console]::OutputEncoding = [System.Text.Encoding]::UTF8; 
Get-Process | Where-Object { $_.MainWindowTitle -ne "" -and $_.MainWindowHandle -ne 0 } | 
ForEach-Object { 
    $h = $_.MainWindowHandle;
    $rect = New-Object Win+RECT;
    if ([Win]::IsWindowVisible($h) -and -not [Win]::IsIconic($h) -and [Win]::GetWindowRect($h, [ref]$rect)) {
        $w = $rect.Right - $rect.Left;
        $h_ = $rect.Bottom - $rect.Top;
        if ($w -gt 0 -and $h_ -gt 0) {
            [PSCustomObject]@{ MainWindowTitle = $_.MainWindowTitle }
        }
    }
} | ConvertTo-Json';
        
        // Encode the script for PowerShell to handle all characters safely
        $u16 = mb_convert_encoding($ps, 'UTF-16LE', 'UTF-8');
        $encoded = base64_encode($u16);
        $cmd = 'powershell -NoProfile -ExecutionPolicy Bypass -EncodedCommand ' . $encoded;
        
        $out = [];
        exec($cmd, $out);
        
        $json = implode('', $out);
        $data = json_decode($json, true);
        
        if (!$data) {
             // Fallback or empty
             return [];
        }

        $windows = [];
        // Single item vs array check
        if (isset($data['MainWindowTitle'])) {
            $windows[] = $data['MainWindowTitle'];
        } else {
            foreach ($data as $item) {
                if (!empty($item['MainWindowTitle'])) {
                    $windows[] = $item['MainWindowTitle'];
                }
            }
        }
        
        // Remove duplicates and sort
        $windows = array_unique($windows);
        
        // Sanitize for JSON
        $windows = array_map(function($w) {
            // Some titles might come with HTML entities or weird encoding
            $w = html_entity_decode($w, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            
            if (function_exists('mb_convert_encoding')) {
                return mb_convert_encoding($w, 'UTF-8', 'UTF-8');
            } elseif (function_exists('iconv')) {
                return iconv('UTF-8', 'UTF-8//IGNORE', $w);
            }
            return $w;
        }, $windows);
        
        sort($windows);
        return array_values($windows);
    }
}

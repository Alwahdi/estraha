<?php

namespace App\Helpers;

class DeviceHelper
{
    public static function getClientIP()
    {
        $keys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 
                 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR'];
        
        foreach ($keys as $key) {
            if (isset($_SERVER[$key])) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    public static function parseUserAgent($ua = null)
    {
        $ua = $ua ?: ($_SERVER['HTTP_USER_AGENT'] ?? '');
        
        $device_type = 'desktop';
        $device_name = 'Unknown';
        $browser = 'Unknown';
        $os = 'Unknown';
        
        // Device Type
        if (preg_match('/mobile|android|iphone|ipad|ipod|blackberry|iemobile|opera mini/i', $ua)) {
            $device_type = 'mobile';
            if (preg_match('/tablet|ipad/i', $ua)) {
                $device_type = 'tablet';
            }
        }
        
        // Browser
        if (preg_match('/Chrome\/([0-9.]+)/i', $ua, $matches)) {
            $browser = 'Chrome ' . $matches[1];
        } elseif (preg_match('/Firefox\/([0-9.]+)/i', $ua, $matches)) {
            $browser = 'Firefox ' . $matches[1];
        } elseif (preg_match('/Safari\/([0-9.]+)/i', $ua, $matches)) {
            $browser = 'Safari ' . $matches[1];
        } elseif (preg_match('/Edge\/([0-9.]+)/i', $ua, $matches)) {
            $browser = 'Edge ' . $matches[1];
        } elseif (preg_match('/Opera\/([0-9.]+)/i', $ua, $matches)) {
            $browser = 'Opera ' . $matches[1];
        }
        
        // OS & Device Name
        if (preg_match('/Windows NT ([0-9.]+)/i', $ua, $matches)) {
            $os = 'Windows ' . $matches[1];
            $device_name = 'Windows PC';
        } elseif (preg_match('/Mac OS X ([0-9_]+)/i', $ua, $matches)) {
            $os = 'macOS ' . str_replace('_', '.', $matches[1]);
            $device_name = 'Mac';
        } elseif (preg_match('/Linux/i', $ua)) {
            $os = 'Linux';
            $device_name = 'Linux PC';
        } elseif (preg_match('/Android ([0-9.]+)/i', $ua, $matches)) {
            $os = 'Android ' . $matches[1];
            if (preg_match('/([A-Za-z0-9_-]+) Build/i', $ua, $device)) {
                $device_name = $device[1];
            } else {
                $device_name = 'Android Device';
            }
        } elseif (preg_match('/iPhone OS ([0-9_]+)/i', $ua, $matches)) {
            $os = 'iOS ' . str_replace('_', '.', $matches[1]);
            $device_name = 'iPhone';
        } elseif (preg_match('/iPad.*OS ([0-9_]+)/i', $ua, $matches)) {
            $os = 'iOS ' . str_replace('_', '.', $matches[1]);
            $device_name = 'iPad';
        }
        
        return [
            'device_type' => $device_type,
            'device_name' => $device_name,
            'browser' => $browser,
            'os' => $os
        ];
    }
}

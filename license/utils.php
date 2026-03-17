<?php
// Base32 (RFC4648) بسيط
function base32_encode_bin(string $data): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0; $i < strlen($data); $i++) {
        $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    for ($i = 0; $i < strlen($bits); $i += 5) {
        $chunk = substr($bits, $i, 5);
        if (strlen($chunk) < 5) $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

// Base64Url
function b64url_encode(string $bin): string {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}
function b64url_decode(string $b64url): string {
    $pad = strlen($b64url) % 4;
    if ($pad) $b64url .= str_repeat('=', 4 - $pad);
    return base64_decode(strtr($b64url, '-_', '+/'));
}

// تنسيق مجموعات كل 5 رموز
function group5(string $s): string {
    $s = strtoupper($s);
    return trim(chunk_split($s, 5, '-'), '-');
}

// الحصول على MAC أول واجهة فعّالة
function get_first_mac(): string {
    // استخدام cache لتجنب استدعاءات متكررة
    static $cached_mac = null;
    if ($cached_mac !== null) {
        return $cached_mac;
    }
    
    // التحقق من نظام التشغيل أولاً
    $isWindows = stripos(PHP_OS_FAMILY ?? PHP_OS, 'Windows') !== false;
    
    if ($isWindows) {
        // Windows: getmac
        $mac = @shell_exec('getmac /fo csv /nh 2>NUL');
        if ($mac) {
            // أول MAC صالح (XX-XX-XX-XX-XX-XX)
            foreach (explode("\n", $mac) as $line) {
                if (preg_match('/([0-9A-F]{2}(-[0-9A-F]{2}){5})/i', $line, $m)) {
                    $cached_mac = str_replace('-', ':', strtoupper($m[1]));
                    return $cached_mac;
                }
            }
        }
        
        // محاولة بديلة لـ Windows: PowerShell
        $psCmd = 'powershell -NoProfile -Command "$ErrorActionPreference=\'SilentlyContinue\'; Get-NetAdapter | Select-Object -First 1 -ExpandProperty MacAddress" 2>NUL';
        $mac = @shell_exec($psCmd);
        if ($mac) {
            $mac = trim($mac);
            if (!empty($mac) && preg_match('/^([0-9A-F]{2}([:-][0-9A-F]{2}){5})$/i', $mac)) {
                $cached_mac = str_replace('-', ':', strtoupper($mac));
                return $cached_mac;
            }
        }
    } else {
        // Linux
        $mac = @shell_exec("ip link 2>/dev/null | awk '/link\\/ether/{print \$2; exit}'");
        if ($mac) {
            $mac = trim($mac);
            if (!empty($mac)) {
                $cached_mac = $mac;
                return $mac;
            }
        }
        
        // محاولة بديلة: /sys/class/net (أسرع ولا يحتاج shell_exec)
        $interfaces = @glob('/sys/class/net/*/address');
        if ($interfaces) {
            foreach ($interfaces as $iface) {
                $mac = @trim(@file_get_contents($iface));
                if (!empty($mac) && preg_match('/^([0-9a-f]{2}([:-][0-9a-f]{2}){5})$/i', $mac)) {
                    $cached_mac = strtoupper($mac);
                    return $cached_mac;
                }
            }
        }
    }
    
    $cached_mac = 'UNKNOWN-MAC';
    return 'UNKNOWN-MAC';
}

// الحصول على جميع MACs الفعّالة
function get_all_macs(): array {
    static $cached_macs = null;
    if ($cached_macs !== null) {
        return $cached_macs;
    }

    $macs = [];
    $isWindows = stripos(PHP_OS_FAMILY ?? PHP_OS, 'Windows') !== false;

    if ($isWindows) {
        $raw = @shell_exec('getmac /fo csv /nh 2>NUL');
        if ($raw) {
            foreach (explode("\n", $raw) as $line) {
                if (preg_match('/([0-9A-F]{2}(-[0-9A-F]{2}){5})/i', $line, $m)) {
                    $macs[] = str_replace('-', ':', strtoupper($m[1]));
                }
            }
        }
        if (!$macs) {
            $psCmd = 'powershell -NoProfile -Command "$ErrorActionPreference=\'SilentlyContinue\'; Get-NetAdapter | Select-Object -ExpandProperty MacAddress" 2>NUL';
            $raw = @shell_exec($psCmd);
            if ($raw) {
                foreach (preg_split('/\r?\n/', trim($raw)) as $line) {
                    $line = trim($line);
                    if ($line && preg_match('/^([0-9A-F]{2}([:-][0-9A-F]{2}){5})$/i', $line)) {
                        $macs[] = str_replace('-', ':', strtoupper($line));
                    }
                }
            }
        }
    } else {
        $interfaces = @glob('/sys/class/net/*/address');
        if ($interfaces) {
            foreach ($interfaces as $iface) {
                $mac = @trim(@file_get_contents($iface));
                if (!empty($mac) && preg_match('/^([0-9a-f]{2}([:-][0-9a-f]{2}){5})$/i', $mac)) {
                    $macs[] = strtoupper(str_replace('-', ':', $mac));
                }
            }
        }
    }

    // تنظيف وإزالة قيم غير صالحة
    $macs = array_filter(array_map(function ($m) {
        $m = strtoupper(trim($m));
        if ($m === '' || $m === '00:00:00:00:00:00') return null;
        return $m;
    }, $macs));

    $macs = array_values(array_unique($macs));
    sort($macs);

    if (!$macs) {
        $macs = [get_first_mac()];
    }

    $cached_macs = $macs;
    return $macs;
}

// سيريال الهارد الرئيسي
function get_disk_serial(): string {
    // استخدام cache لتجنب استدعاءات متكررة
    static $cached_serial = null;
    if ($cached_serial !== null) {
        return $cached_serial;
    }
    
    // التحقق من نظام التشغيل أولاً
    $isWindows = stripos(PHP_OS_FAMILY ?? PHP_OS, 'Windows') !== false;
    
    if ($isWindows) {
        // Windows: wmic (الأولوية)
        $serial = @shell_exec('wmic diskdrive get serialnumber 2>NUL');
        if ($serial) {
            foreach (explode("\n", $serial) as $line) {
                $line = trim($line);
                // إزالة العناوين والسطور الفارغة
                if ($line && !preg_match('/serialnumber/i', $line)) {
                    $cached_serial = strtoupper(preg_replace('/[^A-Z0-9]/', '', $line));
                    if (!empty($cached_serial)) return $cached_serial;
                }
            }
        }
        
        // محاولة بديلة لـ Windows: PowerShell
        $psCmd = 'powershell -NoProfile -Command "$ErrorActionPreference=\'SilentlyContinue\'; Get-WmiObject Win32_DiskDrive | Select-Object -First 1 -ExpandProperty SerialNumber" 2>NUL';
        $serial = @shell_exec($psCmd);
        if ($serial) {
            $serial = trim($serial);
            if (!empty($serial)) {
                $cached_serial = $serial;
                return $serial;
            }
        }
    } else {
        // Linux: جرب lsblk ثم udevadm
        $serial = @shell_exec("lsblk -dn -o SERIAL 2>/dev/null | awk 'length>0{print; exit}'");
        if ($serial) {
            $serial = trim($serial);
            if (!empty($serial)) {
                $cached_serial = $serial;
                return $serial;
            }
        }

        // محاولة بديلة: استخدام df فقط على Linux
        $rootDev = @shell_exec("df / 2>/dev/null | tail -1 | awk '{print \$1}'");
        if ($rootDev) {
            $rootDev = trim($rootDev);
            if (!empty($rootDev)) {
                $udev = @shell_exec("udevadm info --query=property --name={$rootDev} 2>/dev/null | grep -E '^ID_SERIAL_SHORT=' | head -1 | cut -d= -f2");
                if ($udev) {
                    $udev = trim($udev);
                    if (!empty($udev)) {
                        $cached_serial = $udev;
                        return $udev;
                    }
                }
            }
        }
    }
    
    $cached_serial = 'UNKNOWN-DISK';
    return 'UNKNOWN-DISK';
}

// سيريال المعالج
function get_cpu_serial(): string {
    static $cached_cpu = null;
    if ($cached_cpu !== null) {
        return $cached_cpu;
    }

    $isWindows = stripos(PHP_OS_FAMILY ?? PHP_OS, 'Windows') !== false;

    if ($isWindows) {
        $cpu = @shell_exec('wmic cpu get ProcessorId 2>NUL');
        if ($cpu) {
            foreach (explode("\n", $cpu) as $line) {
                $line = trim($line);
                if ($line && !preg_match('/processorid/i', $line)) {
                    $cached_cpu = strtoupper(preg_replace('/[^A-Z0-9]/', '', $line));
                    if (!empty($cached_cpu)) return $cached_cpu;
                }
            }
        }
        $psCmd = 'powershell -NoProfile -Command "$ErrorActionPreference=\'SilentlyContinue\'; Get-CimInstance Win32_Processor | Select-Object -First 1 -ExpandProperty ProcessorId" 2>NUL';
        $cpu = @shell_exec($psCmd);
        if ($cpu) {
            $cpu = trim($cpu);
            if (!empty($cpu)) {
                $cached_cpu = $cpu;
                return $cpu;
            }
        }
    } else {
        // Linux/Unix: حاول Serial من cpuinfo أو product_uuid
        $cpu = @shell_exec("grep -m1 -i '^Serial\\|^ID' /proc/cpuinfo 2>/dev/null | awk '{print \$NF}'");
        if ($cpu) {
            $cpu = trim($cpu);
            if (!empty($cpu)) {
                $cached_cpu = $cpu;
                return $cpu;
            }
        }
        $uuid = @trim(@file_get_contents('/sys/class/dmi/id/product_uuid'));
        if (!empty($uuid)) {
            $cached_cpu = $uuid;
            return $uuid;
        }
    }

    $cached_cpu = 'UNKNOWN-CPU';
    return 'UNKNOWN-CPU';
}

// توليد كود الطلب (25 رمزًا على 5-5-5-5-5)
function generate_request_code(): string {
    $macs  = get_all_macs();
    $macStr = strtoupper(preg_replace('/[^0-9A-F:,]/', '', implode(',', $macs)));
    $disk  = strtoupper(preg_replace('/[^A-Z0-9]/', '', get_disk_serial()));
    $cpu   = strtoupper(preg_replace('/[^A-Z0-9]/', '', get_cpu_serial()));
    $host  = strtoupper(gethostname() ?: php_uname('n'));
    $base  = SALT . '|' . $macStr . '|' . $disk . '|' . $cpu . '|' . $host;
    $hash  = hash('sha256', $base, true);
    $b32   = base32_encode_bin($hash);        // أحرف A-Z و 2..7
    $code  = substr($b32, 0, 25);             // أول 25 رمز
    return group5($code);                      // 5-5-5-5-5
}

<?php

namespace App\Services\Live;

class ProcessService
{
    private $pidDir;

    public function __construct(string $pidDir = null)
    {
        $this->pidDir = $pidDir ?? 'c:/xampp/htdocs/estraha/live/logs/pids';
        if (!is_dir($this->pidDir)) @mkdir($this->pidDir, 0775, true);
    }

    public function isWindows(): bool
    {
        return strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
    }

    public function runCollect(string $cmd): array
    {
        $out = [];
        exec($cmd . ' 2>&1', $out);
        return $out;
    }

    public function isPidRunning(int $pid): bool
    {
        if ($pid <= 0) return false;
        
        if ($this->isWindows()) {
            $out = $this->runCollect("tasklist /FI " . escapeshellarg("PID eq $pid"));
            foreach ($out as $line) {
                if (preg_match('/\\b' . $pid . '\\b/', $line)) return true;
            }
            return false;
        } else {
            // Linux check
            return file_exists("/proc/$pid");
        }
    }

    public function killPid(int $pid): array
    {
        if ($pid <= 0) return [false, 'Invalid PID'];

        if ($this->isWindows()) {
            $out = $this->runCollect("taskkill /PID $pid /F /T");
            // Successful if no "ERROR:" in output or if verify via isPidRunning returns false
            if (!$this->isPidRunning($pid)) {
                return [true, "Stopped PID $pid"];
            }
            return [false, implode("\n", $out)];
        } else {
            // Linux kill
            exec("kill -9 $pid 2>&1", $out, $ret);
            if ($ret === 0) return [true, "Stopped PID $pid"];
            return [false, implode("\n", $out)];
        }
    }

    public function writePidFile(string $id, array $meta): void
    {
        $pidfile = $this->pidDir . "/{$id}.pid";
        @file_put_contents($pidfile, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function deletePidFile(string $id): void
    {
        $pidfile = $this->pidDir . "/{$id}.pid";
        if (file_exists($pidfile)) @unlink($pidfile);
    }
    
    public function getPidFromId(string $id): int
    {
        $pidfile = $this->pidDir . "/{$id}.pid";
        if (file_exists($pidfile)) {
            $json = @file_get_contents($pidfile);
            $data = json_decode($json, true);
            return (int)($data['pid'] ?? 0);
        }
        return 0;
    }

    public function startBackground(string $cmd, string $logOut, string $logErr): int
    {
        // Ensure directories for logs exist
        @mkdir(dirname($logOut), 0775, true);
        @mkdir(dirname($logErr), 0775, true);

        if ($this->isWindows()) {
            // Extract binary and arguments to avoid cmd.exe /c limitations with special chars (like &)
            $cmd = trim($cmd);
            if (strpos($cmd, '"') === 0) {
                $pos = strpos($cmd, '"', 1);
                $bin = substr($cmd, 1, $pos - 1);
                $args = trim(substr($cmd, $pos + 1));
            } else {
                $parts = explode(' ', $cmd, 2);
                $bin = $parts[0];
                $args = $parts[1] ?? '';
            }

            // Escape single quotes for PowerShell string literals
            $binPs = str_replace("'", "''", $bin);
            $argsPs = str_replace("'", "''", $args);
            $logOutPs = str_replace("'", "''", $logOut);
            $logErrPs = str_replace("'", "''", $logErr);
            
            $psScript = "(Start-Process -FilePath '$binPs' -ArgumentList '$argsPs' -RedirectStandardOutput '$logOutPs' -RedirectStandardError '$logErrPs' -WindowStyle Hidden -PassThru).Id";
            
            $u16 = mb_convert_encoding($psScript, 'UTF-16LE', 'UTF-8');
            $encoded = base64_encode($u16);
            
            $output = shell_exec("powershell -NoProfile -ExecutionPolicy Bypass -EncodedCommand $encoded");
            return (int)trim($output);
        } else {
            // Linux
            $full = "$cmd > " . escapeshellarg($logOut) . " 2> " . escapeshellarg($logErr) . " & echo $!";
            $pid = shell_exec($full);
            return (int)trim($pid);
        }
    }
    public function killBySearch(string $search): void
    {
        if ($this->isWindows()) {
            // Search for processes that match the search string in their command line
            // We use powershell to find and terminate
            $ps = "Get-CimInstance Win32_Process | Where-Object { \$_.CommandLine -like '*$search*' } | ForEach-Object { \$_.Terminate() }";
            $u16 = mb_convert_encoding($ps, 'UTF-16LE', 'UTF-8');
            $encoded = base64_encode($u16);
            shell_exec("powershell -NoProfile -ExecutionPolicy Bypass -EncodedCommand $encoded");
        } else {
            // Linux: pkill -f
            exec("pkill -9 -f " . escapeshellarg($search));
        }
    }
}

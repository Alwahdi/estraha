<?php

namespace App\Services\Live;

class NginxService
{
    private $processService;
    private $nginxBin;
    private $nginxPrefix;
    private $nginxConf;

    public function __construct(ProcessService $processService, $bin, $prefix, $conf)
    {
        $this->processService = $processService;
        $this->nginxBin = $bin;
        $this->nginxPrefix = $prefix;
        $this->nginxConf = $conf;
    }

    public function getNginxPid(): int
    {
        if ($this->processService->isWindows()) {
            // Check for both nginx.exe and nginx_x64.exe
            $names = ['nginx.exe', 'nginx_x64.exe'];
            foreach ($names as $name) {
                $out = $this->processService->runCollect('tasklist /FI "IMAGENAME eq ' . $name . '" /FO CSV /NH');
                foreach ($out as $line) {
                    $cols = str_getcsv($line);
                    if (isset($cols[0]) && strcasecmp($cols[0], $name) === 0) {
                        return (int)$cols[1];
                    }
                }
            }
        } else {
             // Linux logic (pgrep or pidfile)
             if (file_exists($this->nginxPrefix . '/logs/nginx.pid')) {
                 return (int)file_get_contents($this->nginxPrefix . '/logs/nginx.pid');
             }
        }
        return 0;
    }

    public function isRunning(): bool
    {
        return $this->getNginxPid() > 0;
    }

    public function start(): array
    {
        if ($this->isRunning()) {
            return ['ok' => true, 'msg' => 'Nginx is already running'];
        }

        // Check for custom starter in project root
        // nginxPrefix is .../estraha/nginx
        $projectRoot = dirname($this->nginxPrefix);
        $starter = $projectRoot . '/startNginxServer.exe';
        
        if (file_exists($starter)) {
            // Use custom starter
             if ($this->processService->isWindows()) {
                 pclose(popen('start /B "" ' . escapeshellarg($starter), "r"));
                 sleep(2); // Give it more time
                 return ['ok' => true, 'msg' => 'Custom Nginx Starter executed'];
             }
        }

        if (!file_exists($this->nginxBin)) {
            return ['ok' => false, 'msg' => 'Nginx binary not found'];
        }

        $cmd = 'start /B "" ' . escapeshellarg($this->nginxBin) . ' -p ' . escapeshellarg($this->nginxPrefix) . ' -c ' . escapeshellarg($this->nginxConf);
        
        if ($this->processService->isWindows()) {
             pclose(popen($cmd, "r"));
             sleep(1);
             if ($this->isRunning()) {
                 return ['ok' => true, 'msg' => 'Nginx started'];
             }
             return ['ok' => false, 'msg' => 'Failed to start Nginx'];
        } else {
             exec($cmd . ' > /dev/null 2>&1 &');
             sleep(1);
             return ['ok' => $this->isRunning(), 'msg' => $this->isRunning() ? 'Started' : 'Failed'];
        }
    }

    public function stop(): array
    {
        if ($this->processService->isWindows()) {
             // ... (existing stop logic)
             $cmd = 'taskkill /F /IM nginx.exe /IM nginx_x64.exe'; // Force kill both
             exec($cmd);
             return ['ok' => true, 'msg' => 'Nginx stopped'];
        } else {
             exec("pkill nginx");
             return ['ok' => true, 'msg' => 'Nginx stopped'];
        }
    }

    public function toggleStartup(bool $enable): bool
    {
        if (!$this->processService->isWindows()) return false;

        $startupPath = getenv('APPDATA') . '\Microsoft\Windows\Start Menu\Programs\Startup\StartNginx.lnk';
        
        if ($enable) {
            $linkTarget = $this->nginxBin;
            $linkDir = $this->nginxPrefix;
            
            // PS to create shortcut
            $ps = "\$w = New-Object -ComObject WScript.Shell; \$s = \$w.CreateShortcut('$startupPath'); \$s.TargetPath = '$linkTarget'; \$s.WorkingDirectory = '$linkDir'; \$s.Save()";
            $cmd = 'powershell -Command "' . $ps . '"';
            exec($cmd);
            return file_exists($startupPath);
        } else {
            if (file_exists($startupPath)) {
                unlink($startupPath);
            }
            return !file_exists($startupPath);
        }
    }
    
    public function isStartupEnabled(): bool
    {
        if (!$this->processService->isWindows()) return false;
        $startupPath = getenv('APPDATA') . '\Microsoft\Windows\Start Menu\Programs\Startup\StartNginx.lnk';
        return file_exists($startupPath);
    }
    
    public function generateConfig(array $options = []): bool
    {
        $templatePath = dirname($this->nginxConf, 2) . '/nginx_template.conf'; // Assuming estraha/nginx_template.conf
        // Or passed in? Let's assume it's at project root
        // If nginxConf is 'c:/.../nginx/conf/nginx.conf', then template is usually in project root 'c:/.../estraha/nginx_template.conf'
        // But we have $this->nginxPrefix = 'c:/.../nginx'. The template is in 'c:/.../estraha/nginx_template.conf'.
        
        // Let's deduce project root from nginxPrefix if standard layout
        // nginxPrefix = .../estraha/nginx
        // projectRoot = .../estraha
        $projectRoot = str_replace('\\', '/', dirname($this->nginxPrefix)); 
        $templateFile = $projectRoot . '/nginx_template.conf';
        
        if (!file_exists($templateFile)) {
             // Try inside nginx folder for legacy reasons
             $templateFile = $this->nginxPrefix . '/nginx_template.conf';
             if (!file_exists($templateFile)) {
                 // Try relative to this file
                 $templateFile = __DIR__ . '/../../../../nginx_template.conf';
                 if (!file_exists($templateFile)) return false;
             }
        }

        $tpl = file_get_contents($templateFile);
        
        // Data
        $rtmpPort = $options['rtmp_port'] ?? 1935;
        $httpPort = $options['http_port'] ?? 8080;
        // HLS Path must match StreamService hls_target, but Nginx 'root' means it appends /hls
        // so if StreamService writes to hotdocs/hls/$id, and request is /hls/$id,
        // root should be hotdocs.
        $hlsPath = str_replace('\\', '/', $projectRoot . '/hotdocs');
        $nginxRoot = str_replace('\\', '/', $this->nginxPrefix);
        
        // App Sections (Static "live" app for now)
        // If we want dynamic push, we add here. 
        // Currently template has {{APP_SECTIONS}}
        $appSection = "
        application live {
            live on;
            record off;
            # HLS Handled by FFmpeg writing to disk, not Nginx module here?
            # Existing logic uses FFmpeg purely for transcoding + HLS segmenting to file.
            # So Nginx RTMP just needs to ingest if we push to it?
            # Actually our FFmpeg command uses -f flv rtmp://... OR -f hls ...
            # If output is HLS, FFmpeg writes FILES directly. Nginx RTMP not needed for HLS playback!
            # Nginx RTMP only needed if we push RTMP to it.
            # But let's keep a default live app.
        }";
        
        if (!empty($options['apps'])) {
            $appSection = $options['apps'];
        }

        $tpl = str_replace('{{RTMP_PORT}}', $rtmpPort, $tpl);
        $tpl = str_replace('{{HTTP_PORT}}', $httpPort, $tpl);
        $tpl = str_replace('{{HLS_PATH}}', $hlsPath, $tpl);
        $tpl = str_replace('{{NGINX_ROOT}}', $nginxRoot, $tpl);
        $tpl = str_replace('{{APP_SECTIONS}}', $appSection, $tpl);
        
        // Write to conf/nginx.conf (absolute path from constructor)
        // Ensure dir exists
        $confDir = dirname($this->nginxConf);
        if(!is_dir($confDir)) mkdir($confDir, 0777, true);
        
        return (bool)file_put_contents($this->nginxConf, $tpl);
    }
}

<?php

namespace App\Services\Live;

class StreamService
{
    private $configFile;
    private $config;
    private $ffmpegService;
    private $processService;

    public function __construct(FFmpegService $ffmpegService, ProcessService $processService)
    {
        $this->ffmpegService = $ffmpegService;
        $this->processService = $processService;
        $this->configFile = 'c:/xampp/htdocs/estraha/live/stream_manager_config.json';
        $this->loadConfig();
    }

    private function loadConfig()
    {
        if (!file_exists($this->configFile)) {
            $this->config = ['channels' => []];
        } else {
            $json = @file_get_contents($this->configFile);
            $this->config = json_decode($json, true) ?: ['channels' => []];
        }
    }

    private function saveConfig()
    {
        $this->config['updated_at'] = time();
        @file_put_contents($this->configFile, json_encode($this->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public function getChannels(): array
    {
        $channels = [];
        foreach ($this->config['channels'] as $id => $ch) {
            $pid = (int)($ch['pid'] ?? 0);
            $alive = $this->processService->isPidRunning($pid);
            if (!$alive && $pid > 0) {
                 // Clean up if died unexpectedly
                 $ch['pid'] = 0;
                 $this->config['channels'][$id]['pid'] = 0;
                 $this->saveConfig();
            }
            $ch['alive'] = $alive;
            $channels[$id] = $ch;
        }
        return $channels;
    }

    public function startChannel(string $id, array $data): array
    {
        // 1. Check if running
        $current = $this->config['channels'][$id] ?? [];
        $pid = (int)($current['pid'] ?? 0);
        if ($this->processService->isPidRunning($pid)) {
            return ['ok' => false, 'msg' => 'Channel is already running'];
        }

        // 2. Prepare Config
        $input = [
            'type' => $data['input_type'] ?? 'device',
            'url' => $data['input_url'] ?? '',
            'file' => $data['input_file'] ?? '',
            'loop' => !empty($data['file_loop']),
            'video_name' => $data['video_name'] ?? '', // Window Title or Camera Name
            'audio_name' => $data['audio_name'] ?? '',
        ];

        $output = [
            'mode' => $data['out_mode'] ?? 'rtmp',
            'target' => $data['target'] ?? '',
            'hls_target' => "c:/xampp/htdocs/estraha/hotdocs/hls/$id/index.m3u8",
            'resolution' => $data['resolution'] ?? '1280:720',
            'fps' => (int)($data['fps'] ?? 30),
            'vbit' => $data['vbit'] ?? '2500k',
            'abit' => $data['abit'] ?? '128k',
            'preset' => $data['preset'] ?? 'veryfast',
        ];

        // Ensure HLS dir
        if ($output['mode'] === 'hls' || $output['mode'] === 'both') {
            $dir = dirname($output['hls_target']);
            if (!is_dir($dir)) mkdir($dir, 0775, true);
        }

        // 3. Build Command
        list($bin, $args) = $this->ffmpegService->buildCommand($input, $output, $id);
        
        // 4. Start Process
        $logOut = "c:/xampp/htdocs/estraha/live/logs/ffmpeg/{$id}.out.log";
        $logErr = "c:/xampp/htdocs/estraha/live/logs/ffmpeg/{$id}.err.log";
        
        $cmdFull = "$bin $args"; // Build raw command
        $pid = $this->processService->startBackground($cmdFull, $logOut, $logErr);
        
        // Wait briefly for PID
        sleep(1);
        
        // Saving
        $this->config['channels'][$id] = array_merge($current, $data, [
            'id' => $id,
            'pid' => $pid,
            'started_at' => time()
        ]);
        $this->saveConfig();

        if ($pid > 0) {
            $this->processService->writePidFile($id, ['id' => $id, 'pid' => $pid, 'ts' => time()]);
            return ['ok' => true, 'msg' => 'Channel started', 'pid' => $pid];
        }
        
        return ['ok' => false, 'msg' => 'Failed to start process'];
    }

    public function stopChannel(string $id): array
    {
        $ch = $this->config['channels'][$id] ?? [];
        $pid = (int)($ch['pid'] ?? 0);
        
        // Try kill process by PID
        if ($pid > 0) $this->processService->killPid($pid);
        
        // Robust fallback: search for ffmpeg processes with this channel id in their command line
        $this->processService->killBySearch("estraha_ch_$id");
        
        $this->config['channels'][$id]['pid'] = 0;
        $this->saveConfig();
        
        return ['ok' => true, 'msg' => 'Channel stopped'];
    }

    public function deleteChannel(string $id): array
    {
        $this->stopChannel($id);
        if (isset($this->config['channels'][$id])) {
            unset($this->config['channels'][$id]);
            $this->saveConfig();
        }
        $this->processService->deletePidFile($id);
        
        // Clean up HLS folder
        $dir = "c:/xampp/htdocs/estraha/hotdocs/hls/$id";
        if (is_dir($dir)) {
            // Recursive delete helper would be better, but simple for now
            array_map('unlink', glob("$dir/*.*"));
            @rmdir($dir);
        }

        return ['ok' => true, 'msg' => 'Channel deleted'];
    }

    public function getDevices(): array
    {
        return $this->ffmpegService->listDevices();
    }
}

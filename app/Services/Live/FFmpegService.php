<?php

namespace App\Services\Live;

class FFmpegService
{
    private $ffmpegBin;
    private $processService;

    public function __construct(ProcessService $processService, string $ffmpegBin)
    {
        $this->processService = $processService;
        $this->ffmpegBin = $ffmpegBin;
    }



    public function buildCommand(array $input, array $output, string $id): array
    {
        // 1. Build Input
        list($bin, $io) = $this->buildInput($input);
        
        // 2. Build Output
        $tail = $this->buildOutput($output, $id);
        
        // 3. Combine
        return [$bin, "$io $tail"];
    }

    private function buildInput(array $in): array
    {
        $bin = $this->ffmpegBin;
        $type = $in['type'] ?? 'device';

        if ($type === 'file') {
            $file = $in['file'] ?? '';
            $loop = !empty($in['loop']) ? ' -stream_loop -1' : '';
            $re = !empty($in['re']) ? ' -re' : '';
            return [$bin, "-y$loop$re -loglevel error -i " . escapeshellarg($file)];
        }

        if ($type === 'url') {
            $url = $in['url'] ?? '';
            $common = ' -reconnect 1 -reconnect_streamed 1 -reconnect_delay_max 10 -fflags +genpts';
            if (strpos($url, 'rtsp:') === 0) {
                 return [$bin, "-y $common -rtsp_transport tcp -i " . escapeshellarg($url)];
            }
            return [$bin, "-y $common -i " . escapeshellarg($url)];
        }

        if ($type === 'device' && $this->processService->isWindows()) {
             // UI sends "video=Name" or "video=@device_..." in video_name
             $vName = $in['video_name'] ?? '';
             $aName = $in['audio_name'] ?? '';
             
             $args = "-y -re -f dshow -rtbufsize 500M";
             
             // If vName already contains "video=", use it directly, else prepend
             if ($vName) {
                 $val = strpos($vName, 'video=') === 0 ? $vName : "video=$vName";
                 $args .= " -i " . escapeshellarg($val);
             }
             
             if ($aName) {
                 // Determine if we need another -i or append to previous? 
                 // dshow supports: -i video="...":audio="..." OR separate inputs
                 // Safer to use separate inputs if mixed, but standard is combined if possible.
                 // Let's use standard dshow syntax: -i video=...:audio=...
                 // BUT escapeshellarg breaks the colon. 
                 // So we must use separate -i if both present OR strict quoting.
                 // Simpler approach: 
                 $val = strpos($aName, 'audio=') === 0 ? $aName : "audio=$aName";
                 // If we already have video, we can try to append, but simpler to just add another input? 
                 // No, standard is: -i video="Camera":audio="Mic"
                 // To avoid escaping hell, let's use separate inputs which ffmpeg supports:
                 // -f dshow -i video="Camera" -f dshow -i audio="Mic"
                 $args = "-y -re -rtbufsize 500M";
                 if ($vName) {
                     $vVal = strpos($vName, 'video=') === 0 ? $vName : "video=$vName";
                     $args .= " -f dshow -i " . escapeshellarg($vVal);
                 }
                 if ($aName) {
                     $aVal = strpos($aName, 'audio=') === 0 ? $aName : "audio=$aName";
                     $args .= " -f dshow -i " . escapeshellarg($aVal);
                 }
             }
             
             return [$bin, $args];
        }

        if ($type === 'window' && $this->processService->isWindows()) {
             $winTitle = $in['video_name'] ?? '';
             // Use gdigrab for window capture
             $args = "-y -re -f gdigrab -framerate 30 -i title=" . escapeshellarg($winTitle);
             
             $aName = $in['audio_name'] ?? '';
             if ($aName === 'auto') {
                 $aName = $this->resolveAutoLoopback();
             }

             if ($aName) {
                 $aVal = strpos($aName, 'audio=') === 0 ? $aName : "audio=$aName";
                 $args .= " -f dshow -i " . escapeshellarg($aVal);
             }
             
             return [$bin, $args];
        }
    }

    private function resolveAutoLoopback(): string
    {
        $devices = $this->listDevices();
        $audioDevices = $devices['audio'] ?? [];
        
        // Priority keywords for loopback/system audio
        $keywords = ['cable', 'stereo mix', 'wave out', 'what u hear', 'loopback', 'voicemeeter', 'mix'];
        
        foreach ($keywords as $kw) {
            foreach ($audioDevices as $dev) {
                if (stripos($dev['name'], $kw) !== false) {
                    return $dev['id']; // This is e.g. "audio=CABLE Output..."
                }
            }
        }
        
        return ''; 
    }

    private function buildOutput(array $out, string $id): string
    {
        $mode = $out['mode'] ?? 'rtmp';
        $target = $out['target'] ?? '';
        
        $vbit = $out['vbit'] ?? '2500k';
        $abit = $out['abit'] ?? '128k';
        $fps = $out['fps'] ?? 30;
        $preset = $out['preset'] ?? 'veryfast';
        $tune = $out['tune'] ?? 'zerolatency';
        
        $c = " -c:v libx264 -preset $preset -tune $tune -b:v $vbit -maxrate $vbit -bufsize $vbit -r $fps -g " . ($fps * 2);
        $c .= " -metadata title=" . escapeshellarg("estraha_ch_$id"); // Marker for killBySearch
        $c .= " -c:a aac -b:a $abit -ar 44100";

        if ($mode === 'hls') {
             $hlsTime = $out['hls_time'] ?? 4;
             $hlsSize = $out['hls_list_size'] ?? 6;
             $hlsPath = $out['hls_target'] ?? "hls/$id/index.m3u8";
             return "$c -f hls -hls_time $hlsTime -hls_list_size $hlsSize -hls_flags delete_segments " . escapeshellarg($hlsPath);
        }

        return "$c -f flv " . escapeshellarg($target);
    }

    public function listDevices(): array
    {
        if (!$this->processService->isWindows()) {
             // For Linux/Mac, just return empty for now or implement if needed
             return ['video' => [], 'audio' => []];
        }

        $ff = escapeshellcmd($this->ffmpegBin);
        // Try multiple command variations like stream_manager.php does
        $cmds = [
            "cmd /c chcp 65001 >NUL & $ff -list_devices true -f dshow -i dummy 2>&1",
            "$ff -list_devices true -f dshow -i dummy 2>&1",
            // "$ff -list_devices true -f dshow -i dummy 2>&1", // Duplicate removed
        ];

        $finalVideo = [];
        $finalAudio = [];

        foreach ($cmds as $c) {
            $raw = [];
            exec($c, $raw);
            
            if (empty($raw)) continue;
            
            // Debug Log
            // $logPath = 'c:/xampp/htdocs/estraha/hotdocs/ffmpeg_debug.log';
            // file_put_contents($logPath, "--- CMD: $c ---\n" . implode("\n", $raw) . "\n\n", FILE_APPEND);

            $tmpV = [];
            $tmpA = [];
            $sv = [];
            $sa = [];
            $mode = '';

            // Parser 1: Standard Headers
            foreach ($raw as $ln) {
                $l = trim($ln);
                if (stripos($l, 'DirectShow video devices') !== false) { $mode = 'v'; continue; }
                if (stripos($l, 'DirectShow audio devices') !== false) { $mode = 'a'; continue; }
                
                if ($mode && preg_match('/"([^"]+)"/', $l, $m)) {
                    $name = $m[1];
                    if ($name === 'Alternative name') continue; // parse in next pass/line if needed

                    if ($mode === 'v') {
                        $idx = ($sv[$name] ?? -1) + 1;
                        $sv[$name] = $idx;
                        $tmpV[] = ['name' => $name, 'id' => "video=$name"];
                    } else {
                        $idx = ($sa[$name] ?? -1) + 1;
                        $sa[$name] = $idx;
                        $tmpA[] = ['name' => $name, 'id' => "audio=$name"];
                    }
                }
            }

            if (!empty($tmpV) || !empty($tmpA)) {
                $finalVideo = $tmpV;
                $finalAudio = $tmpA;
                break;
            }

            // Parser 2: Suffixed Output (video) (audio)
            $tmpV = [];
            $tmpA = [];
            $sv = [];
            $sa = [];
            
            foreach ($raw as $ln) {
                $l = trim($ln);
                // Regex for: "Device Name" (video) or (audio)
                if (preg_match('/"([^"]+)"\s+\((video|audio|none)\)/i', $l, $m)) {
                    $name = $m[1];
                    $k = strtolower($m[2]);
                    
                    if ($k === 'video') {
                        $idx = ($sv[$name] ?? -1) + 1;
                        $sv[$name] = $idx;
                        $tmpV[] = ['name' => $name, 'id' => "video=$name"];
                    } elseif ($k === 'audio') {
                        $idx = ($sa[$name] ?? -1) + 1;
                        $sa[$name] = $idx;
                        $tmpA[] = ['name' => $name, 'id' => "audio=$name"];
                    }
                }
            }

            if (!empty($tmpV) || !empty($tmpA)) {
                $finalVideo = $tmpV;
                $finalAudio = $tmpA;
                break;
            }
        }
        
        // Add monikers if possible (simplified for now, full logic in stream_manager is complex)
        // For now, return what we have
        
        return ['video' => $finalVideo, 'audio' => $finalAudio];
    }
}

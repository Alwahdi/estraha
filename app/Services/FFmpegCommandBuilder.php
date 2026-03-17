<?php
declare(strict_types=1);

namespace App\Services;

/**
 * FFmpegCommandBuilder
 * - Builds safe FFmpeg/ffplay commands for Windows streaming
 * - Escapes all arguments
 * - No inline shell fragments
 */
class FFmpegCommandBuilder
{
    private string $ffmpeg;
    private string $ffplay;

    public function __construct(string $ffmpegPath = 'ffmpeg', string $ffplayPath = 'ffplay')
    {
        $this->ffmpeg = $ffmpegPath !== '' ? $ffmpegPath : 'ffmpeg';
        $this->ffplay = $ffplayPath !== '' ? $ffplayPath : 'ffplay';
    }

    public function buildStreamCommand(array $opts): string
    {
        $fps = $this->clampInt($opts['fps'] ?? 30, 1, 120, 30);
        $gop = max(1, $fps * 2);
        $keyintMin = max(1, $fps);
        $vbit = $this->sanitizeBitrate((string)($opts['vbit'] ?? '2500k'));
        $abit = $this->sanitizeBitrate((string)($opts['abit'] ?? '128k'));
        $preset = $opts['preset'] ?? 'veryfast';
        $tune = $opts['tune'] ?? 'zerolatency';
        $audioDevice = (string)($opts['audio_device'] ?? '');

        $input = $this->buildVideoInput($opts);
        $audio = $this->buildAudioInput($audioDevice);
        $vf = $this->buildVideoFilter((string)($opts['resolution'] ?? ''));
        $output = $this->buildOutput($opts, $fps);

        $codec = sprintf(
            ' -c:v libx264 -preset %s -tune %s -g %d -keyint_min %d -pix_fmt yuv420p -b:v %s -maxrate %s -bufsize %s -r %d -c:a aac -b:a %s -ar 44100 -ac 2',
            escapeshellarg((string)$preset),
            escapeshellarg((string)$tune),
            $gop,
            $keyintMin,
            $vbit,
            $vbit,
            $this->scaleBufsize($vbit),
            $fps,
            $abit
        );

        return $this->escapeBin($this->ffmpeg) . ' -y -hide_banner -loglevel info' . $input . $audio . $vf . $codec . $output;
    }

    public function buildPreviewCommand(array $opts): string
    {
        $fps = $this->clampInt($opts['fps'] ?? 30, 1, 120, 30);
        $audioDevice = (string)($opts['audio_device'] ?? '');
        $input = $this->buildVideoInput($opts, $fps);
        $audio = $this->buildAudioInput($audioDevice);
        $vf = $this->buildVideoFilter((string)($opts['resolution'] ?? ''));
        $flags = ' -fflags nobuffer -flags low_delay -framedrop -sync video';
        return $this->escapeBin($this->ffplay) . ' -hide_banner -loglevel warning' . $flags . $input . $audio . $vf;
    }

    private function buildVideoInput(array $opts, ?int $fpsOverride = null): string
    {
        $mode = $this->sanitizeCaptureMode((string)($opts['capture_mode'] ?? 'window'));
        $title = (string)($opts['window_title'] ?? '');
        $title = $this->sanitizeWindowTitle($title);
        $fps = $fpsOverride ?? $this->clampInt($opts['fps'] ?? 30, 1, 120, 30);

        if ($mode === 'window') {
            return ' -f gdigrab -framerate ' . $fps . ' -i ' . escapeshellarg('title=' . $title);
        }

        $x = $this->clampInt($opts['offset_x'] ?? 0, 0, 100000, 0);
        $y = $this->clampInt($opts['offset_y'] ?? 0, 0, 100000, 0);
        $w = $this->clampInt($opts['width'] ?? 1280, 1, 100000, 1280);
        $h = $this->clampInt($opts['height'] ?? 720, 1, 100000, 720);

        if ($mode === 'fullscreen') {
            return ' -f gdigrab -framerate ' . $fps . ' -i desktop';
        }

        return ' -f gdigrab -framerate ' . $fps .
            ' -offset_x ' . $x . ' -offset_y ' . $y .
            ' -video_size ' . $w . 'x' . $h .
            ' -i desktop';
    }

    private function buildAudioInput(string $device): string
    {
        if ($device === '') return '';
        return ' -f dshow -thread_queue_size 1024 -i ' . escapeshellarg('audio=' . $device);
    }

    private function buildVideoFilter(string $resolution): string
    {
        $resolution = trim($resolution);
        if ($resolution === '' || !preg_match('/^\d+:\d+$/', $resolution)) {
            return '';
        }
        $res = str_replace(':', 'x', $resolution);
        return ' -vf ' . escapeshellarg('scale=' . $res);
    }

    private function buildOutput(array $opts, int $fps): string
    {
        $mode = $this->sanitizeOutputMode((string)($opts['output_mode'] ?? 'rtmp'));
        $target = (string)($opts['target'] ?? '');

        if ($mode === 'hls') {
            $hlsTime = $this->clampInt($opts['hls_time'] ?? 4, 1, 20, 4);
            $hlsList = $this->clampInt($opts['hls_list_size'] ?? 6, 2, 60, 6);
            $segPattern = (string)($opts['hls_segment_filename'] ?? '');
            $segArg = $segPattern !== '' ? ' -hls_segment_filename ' . escapeshellarg($segPattern) : '';
            return ' -f hls -hls_time ' . $hlsTime . ' -hls_list_size ' . $hlsList .
                ' -hls_flags delete_segments+independent_segments+program_date_time' .
                $segArg . ' ' . escapeshellarg($target);
        }

        return ' -f flv -flvflags no_duration_filesize ' . escapeshellarg($target);
    }

    private function sanitizeCaptureMode(string $val): string
    {
        $val = strtolower(trim($val));
        if (in_array($val, ['window', 'fullscreen', 'region'], true)) return $val;
        return 'window';
    }

    private function sanitizeOutputMode(string $val): string
    {
        $val = strtolower(trim($val));
        return in_array($val, ['rtmp', 'hls'], true) ? $val : 'rtmp';
    }

    private function sanitizeWindowTitle(string $val, int $maxLen = 200): string
    {
        $title = trim($val);
        $title = str_replace(["\r", "\n"], ' ', $title);
        $title = preg_replace('/[^\P{C}]+/u', '', $title);
        $title = str_replace('"', '', $title);
        if (strlen($title) > $maxLen) {
            $title = substr($title, 0, $maxLen);
        }
        return $title;
    }

    private function sanitizeBitrate(string $val, string $fallback = '2500k'): string
    {
        $val = strtolower(trim($val));
        if ($val === '') return $fallback;
        if (!preg_match('/^\d+(k|m)$/', $val)) return $fallback;
        return $val;
    }

    private function scaleBufsize(string $bitrate): string
    {
        $num = (int)preg_replace('/[^0-9]/', '', $bitrate);
        $unit = preg_match('/[mk]$/', $bitrate, $m) ? $m[0] : 'k';
        $buf = max(1, $num * 2);
        return $buf . $unit;
    }

    private function clampInt($val, int $min, int $max, int $default): int
    {
        $n = filter_var($val, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min, 'max_range'=>$max]]);
        return $n === false ? $default : (int)$n;
    }

    private function escapeBin(string $bin): string
    {
        return escapeshellcmd($bin);
    }
}

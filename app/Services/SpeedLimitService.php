<?php

namespace App\Services;

class SpeedLimitService
{
    /**
     * Stream a file with a speed limit and range support.
     * 
     * @param string $path Absolute path to the file
     * @param int|null $limitKBps Speed limit in KB/s (null for unlimited)
     * @param string $filename Name for the download attachment
     * @return void
     */
    public static function streamThrottled(string $path, ?int $limitKBps = null, string $filename = '')
    {
        if (!file_exists($path)) {
            http_response_code(404);
            die("File not found");
        }

        $size = filesize($path);
        $lastModified = filemtime($path);
        $etag = md5($lastModified . $path);
        $mimeType = \App\Helpers\MediaHelper::getMimeType($path);
        $filename = $filename ?: basename($path);

        // Clean any existing output buffers
        while (ob_get_level() > 0) ob_end_clean();

        // Open file
        $fp = @fopen($path, 'rb');
        if (!$fp) {
            http_response_code(500);
            die("Could not open file");
        }

        // Headers
        header('Content-Type: ' . $mimeType);
        header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
        header('Accept-Ranges: bytes');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
        header('ETag: "' . $etag . '"');
        header('Cache-Control: private, max-age=0, must-revalidate');

        // Range Support
        $start = 0;
        $end = $size - 1;

        if (isset($_SERVER['HTTP_RANGE'])) {
            $range = explode('=', $_SERVER['HTTP_RANGE'], 2)[1];
            if (strpos($range, ',') !== false) {
                header('HTTP/1.1 416 Requested Range Not Satisfiable');
                header("Content-Range: bytes $start-$end/$size");
                exit;
            }

            if ($range[0] === '-') {
                $start = $size - (int)substr($range, 1);
            } else {
                $range = explode('-', $range);
                $start = (int)$range[0];
                $end = (isset($range[1]) && is_numeric($range[1])) ? (int)$range[1] : $end;
            }

            $end = ($end > $size - 1) ? $size - 1 : $end;
            if ($start > $end || $start > $size - 1) {
                header('HTTP/1.1 416 Requested Range Not Satisfiable');
                header("Content-Range: bytes $start-$end/$size");
                exit;
            }

            header('HTTP/1.1 206 Partial Content');
            header("Content-Range: bytes $start-$end/$size");
            fseek($fp, $start);
        }

        $length = $end - $start + 1;
        header("Content-Length: " . $length);

        // Throttling Implementation
        // Chunk size: 64KB
        $chunkSize = 1024 * 64;
        $bytesSent = 0;
        $startTime = microtime(true);

        while (!feof($fp) && $bytesSent < $length && connection_status() === CONNECTION_NORMAL) {
            // Calculate remaining bytes to send
            $toRead = min($chunkSize, $length - $bytesSent);
            
            $data = fread($fp, $toRead);
            echo $data;
            flush();
            
            $bytesSent += strlen($data);

            // Apply Speed Limit
            if ($limitKBps !== null && $limitKBps > 0) {
                // Expected time to have spent for the bytes sent so far
                // (bytesSent / (limitKBps * 1024))
                $expectedTime = $bytesSent / ($limitKBps * 1024);
                $actualTime = microtime(true) - $startTime;

                if ($actualTime < $expectedTime) {
                    $sleepTime = ($expectedTime - $actualTime) * 1000000; // in microseconds
                    usleep((int)$sleepTime);
                }
            }

            set_time_limit(30); // Prevent PHP timeout
        }

        fclose($fp);
        exit;
    }
}

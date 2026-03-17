<?php
header('Content-Type: application/json');

error_reporting(E_ALL);
ini_set('display_errors', 0);

// Logging Setup
$logDir = __DIR__ . '/../live/logs/errors';
if (!is_dir($logDir)) {
    mkdir($logDir, 0777, true);
}
$errorLog = $logDir . '/errors.txt';

function logError($msg) {
    global $errorLog;
    $date = date('Y-m-d H:i:s');
    file_put_contents($errorLog, "[$date] $msg\n", FILE_APPEND);
}

// Log Incoming Request
logError("Request: " . print_r($_POST, true));

try {
    $id = $_POST['id'] ?? null;
    $action = $_POST['action'] ?? 'stop'; // 'stop', 'delete', 'stop_all'
    
    $stateFile = __DIR__ . '/../stream_state.json';
    $pidFile = __DIR__ . '/pid.txt'; // Legacy

    function deleteDirectory($dir) {
        if (!file_exists($dir)) {
            return true;
        }
        if (!is_dir($dir)) {
            return unlink($dir);
        }
        foreach (scandir($dir) as $item) {
            if ($item == '.' || $item == '..') {
                continue;
            }
            if (!deleteDirectory($dir . DIRECTORY_SEPARATOR . $item)) {
                return false;
            }
        }
        return rmdir($dir);
    }
    
    // Load State
    $currentStreams = [];
    if (file_exists($stateFile)) {
        $currentStreams = json_decode(file_get_contents($stateFile), true);
        if (isset($currentStreams['pid'])) {
             $legacyId = $currentStreams['id'] ?? 'ch1';
             $currentStreams = [$legacyId => $currentStreams];
        }
    }

    $idsToProcess = [];

    // Determine target IDs
    if ($action === 'stop_all') {
        $idsToProcess = array_keys($currentStreams);
    } elseif ($id) {
        // Stop specific
        $idsToProcess = [$id];
    } else {
        // Safety: Do NOT default to stop all anymore
        throw new Exception("Channel ID is required for action '$action'. Use 'stop_all' to stop everything.");
    }

    $pidsToKill = [];
    $modified = false;

    foreach ($idsToProcess as $targetId) {
        if (isset($currentStreams[$targetId])) {
            $pid = $currentStreams[$targetId]['pid'] ?? null;
            if ($pid) $pidsToKill[] = $pid;
            
            // Cleanup HLS Files
            $hlsDir = __DIR__ . '/../hotdocs/hls/' . $targetId;
            if (is_dir($hlsDir)) {
                 deleteDirectory($hlsDir);
            }

            if ($action === 'delete') {
                unset($currentStreams[$targetId]);
            } else {
                // Just Stop
                $currentStreams[$targetId]['pid'] = null;
                $currentStreams[$targetId]['status'] = 'stopped';
            }
            $modified = true;
        }
    }

    // Process Kill
    foreach ($pidsToKill as $pid) {
        $output = [];
        if ($pid) { // Ensure PID is not null before attempting to kill
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                exec("taskkill /F /T /PID $pid 2>&1", $output);
            } else {
                exec("kill -9 $pid 2>&1", $output);
            }
        }
    }

    // Save
    if ($modified) {
        if (empty($currentStreams) && $action === 'delete') {
            @unlink($stateFile);
            @unlink($pidFile);
        } else {
            file_put_contents($stateFile, json_encode($currentStreams, JSON_PRETTY_PRINT));
        }
    }

    echo json_encode(['ok' => true, 'msg' => "Action $action completed on " . count($idsToProcess) . " channels"]);

} catch (Exception $e) {
    logError("Exception: " . $e->getMessage());
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
}
?>


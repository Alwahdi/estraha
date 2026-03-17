<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
if (function_exists('opcache_invalidate')) {
    $appDir = __DIR__ . '/../app';
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appDir));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            opcache_invalidate($file->getPathname(), true);
        }
    }
}

use App\Core\Router;
use App\Core\Request;
use App\Core\Response;

// Start Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Load full bootstrap (Config, Constants, Functions, Autoloader)
require_once __DIR__ . '/../bootstrap.php';

// Security & Maintenance Check
\App\Services\SecurityService::check();

// Global Session Tracking
\App\Services\SessionService::update();

// Dispatch Request
$router = new Router(new Request(), new Response());

// Load Routes
require_once __DIR__ . '/../app/routes.php';

$response = $router->resolve();
if (is_string($response)) {
    echo $response;
}

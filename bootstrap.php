<?php
// PSR-4 Autoloader for App namespace
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $base_dir = __DIR__ . '/app/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) return;
    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    if (file_exists($file)) require_once $file;
});

$root = __DIR__;

require_once $root . '/config/config.php';

if (file_exists($root . '/theme.php')) {
    require_once $root . '/theme.php';
}

if (!function_exists('bootstrap_prepare_header_context')) {
    function bootstrap_prepare_header_context(): void {
        static $prepared = false;
        if ($prepared) {
            return;
        }
        $prepared = true;

        global $header_categories, $header_sections, $header_unread_messages_count;
        global $header_show_client_logout, $header_client_username;

        $header_categories = [];
        $header_sections = [];
        $header_unread_messages_count = 0;

        $header_show_client_logout = false;
        $header_client_username = null;
    }
}

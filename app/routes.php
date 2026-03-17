<?php

use App\Controllers\HomeController;
use App\Controllers\PlayerController;
use App\Controllers\StreamController;
use App\Controllers\RecentController;
use App\Controllers\FavoritesController;
use App\Controllers\Admin\AuthController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\SettingsController;
use App\Controllers\Admin\PathsController;
use App\Controllers\Admin\UsersController;
use App\Controllers\Admin\BlockingController;
use App\Controllers\Admin\MessagesController;
use App\Controllers\Admin\LogsController;
use App\Controllers\Admin\ThemesController;
use App\Controllers\Admin\BackupController;
use App\Controllers\Api\MediaController as ApiMediaController;
use App\Controllers\Admin\LiveController;

// Frontend
$router->get('/', [HomeController::class, 'index']);
$router->get('/estraha/public/', [HomeController::class, 'index']);
$router->get('/player', [PlayerController::class, 'index']);
$router->get('/stream', [StreamController::class, 'stream']);
$router->get('/recent', [RecentController::class, 'index']);
$router->get('/favorites', [FavoritesController::class, 'index']);
$router->get('/contact', [\App\Controllers\ContactController::class, 'index']);
$router->post('/contact', [\App\Controllers\ContactController::class, 'index']);

// Guest Auth
$router->get('/login', [\App\Controllers\ClientAuthController::class, 'login']);
$router->post('/login', [\App\Controllers\ClientAuthController::class, 'login']);
$router->get('/register', [\App\Controllers\ClientAuthController::class, 'register']);
$router->post('/register', [\App\Controllers\ClientAuthController::class, 'register']);
$router->get('/logout', [\App\Controllers\ClientAuthController::class, 'logout']);

// Admin Auth
$router->get('/admin/login', [AuthController::class, 'login']);
$router->post('/admin/login', [AuthController::class, 'login']);
$router->get('/admin/logout', [AuthController::class, 'logout']);

// Locked Path Auth
$router->get('/login-locked', [\App\Controllers\LockedAuthController::class, 'login']);
$router->post('/login-locked', [\App\Controllers\LockedAuthController::class, 'login']);

// Admin Panel
$router->get('/admin/dashboard', [DashboardController::class, 'index']);

// Live Broadcast
$router->get('/admin/live', [LiveController::class, 'index']);
$router->post('/admin/live/action', [LiveController::class, 'action']);
$router->get('/admin/live/action', [LiveController::class, 'action']);

// Settings
$router->get('/admin/settings', [SettingsController::class, 'index']);
$router->post('/admin/settings', [SettingsController::class, 'index']);
$router->get('/admin/file-control', [\App\Controllers\Admin\FileControlController::class, 'index']);
$router->post('/admin/file-control', [\App\Controllers\Admin\FileControlController::class, 'index']);
$router->get('/admin/statistics', [\App\Controllers\Admin\StatisticsController::class, 'index']);
$router->post('/admin/statistics/reset', [\App\Controllers\Admin\StatisticsController::class, 'reset']);

// Paths
$router->get('/admin/paths', [PathsController::class, 'index']);
$router->post('/admin/paths/add', [PathsController::class, 'add']);
$router->get('/admin/paths/toggle', [PathsController::class, 'toggle']);
$router->get('/admin/paths/delete', [PathsController::class, 'delete']);
$router->get('/admin/paths/scan', [PathsController::class, 'scan']);
$router->get('/admin/paths/browse', [PathsController::class, 'browse']);
$router->get('/admin/paths/search', [PathsController::class, 'searchFolders']);

// Users
$router->get('/admin/users/admins', [UsersController::class, 'admins']);
$router->post('/admin/users/admins/add', [UsersController::class, 'addAdmin']);
$router->get('/admin/users/admins/delete', [UsersController::class, 'deleteAdmin']);
$router->get('/admin/users/clients', [UsersController::class, 'clients']);
$router->post('/admin/users/clients/add', [UsersController::class, 'addClient']);
$router->post('/admin/users/clients/edit', [UsersController::class, 'editClient']);
$router->get('/admin/users/clients/toggle', [UsersController::class, 'toggleClient']);
$router->get('/admin/users/clients/delete', [UsersController::class, 'deleteClient']);
$router->get('/admin/users/active', [UsersController::class, 'active']);

// Locked Paths
$router->get('/admin/locked-paths', [\App\Controllers\Admin\LockedPathsController::class, 'index']);
$router->post('/admin/locked-paths/save', [\App\Controllers\Admin\LockedPathsController::class, 'save']);
$router->get('/admin/locked-paths/delete', [\App\Controllers\Admin\LockedPathsController::class, 'delete']);
$router->get('/admin/locked-paths/users', [\App\Controllers\Admin\LockedPathsController::class, 'getUsers']); // AJAX for users list if needed

// Blocking
$router->get('/admin/blocking', [BlockingController::class, 'index']);
$router->post('/admin/blocking/add', [BlockingController::class, 'add']);
$router->get('/admin/blocking/delete', [BlockingController::class, 'delete']);

// Messages
$router->get('/admin/messages', [MessagesController::class, 'index']);
$router->get('/admin/messages/view', [MessagesController::class, 'view']);
$router->get('/admin/messages/delete', [MessagesController::class, 'delete']);
$router->get('/admin/messages/read-all', [MessagesController::class, 'markAllRead']);

// Logs
$router->get('/admin/logs', [LogsController::class, 'index']);
$router->get('/admin/logs/clear', [LogsController::class, 'clear']);

// Themes
$router->get('/admin/themes', [ThemesController::class, 'index']);
$router->post('/admin/themes/add', [ThemesController::class, 'add']);
$router->get('/admin/themes/activate', [ThemesController::class, 'activate']);
$router->get('/admin/themes/delete', [ThemesController::class, 'delete']);

// Backup & Restore
$router->get('/admin/backup', [BackupController::class, 'index']);
$router->get('/admin/backup/create', [BackupController::class, 'create']);
$router->get('/admin/backup/restore', [BackupController::class, 'restore']);
$router->get('/admin/backup/delete', [BackupController::class, 'delete']);
$router->get('/admin/backup/download', [BackupController::class, 'download']);
$router->get('/admin/backup/export-settings', [BackupController::class, 'exportSettings']);
$router->post('/admin/backup/import-settings', [BackupController::class, 'importSettings']);

$router->get('/admin/backup/truncate', [BackupController::class, 'truncate']);

// API
$router->get('/api/paths', [ApiMediaController::class, 'getPaths']);
$router->get('/api/media', [ApiMediaController::class, 'index']);
$router->post('/api/views/increment', [\App\Controllers\Api\ViewsController::class, 'increment']);

// Admin Upload
$router->post('/admin/upload', [App\Controllers\Admin\UploadController::class, 'upload']);


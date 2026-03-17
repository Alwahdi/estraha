<?php
/**
 * Admin Layout Template
 * Variables expected: $pageTitle, $activePage, $content (the inner HTML)
 * This file is included by each admin view.
 */
$adminName = $_SESSION['admin_name'] ?? 'مدير';
$adminRole = $_SESSION['admin_role'] ?? 'admin';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'لوحة التحكم') ?> — إدارة الموقع</title>
    <link href="/estraha/public/assets/fonts/google/tajawal/font.css" rel="stylesheet">
    <link rel="stylesheet" href="/estraha/public/assets/fonts/fontawesome/all.min.css">
    <style>
        :root {
            --primary: #5D5CDE;
            --primary-hover: #4F46E5;
            --bg-dark: #020617;
            --bg-card: #0F172A;
            --bg-input: #1E293B;
            --text-primary: #F1F5F9;
            --text-secondary: #94A3B8;
            --text-muted: #64748B;
            --border: rgba(255,255,255,0.06);
            --success: #10B981;
            --warning: #F59E0B;
            --danger: #EF4444;
            --info: #3B82F6;
            --sidebar-width: 280px;
            --header-height: 60px;
        }

        /* 1. Reset & Base */
        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            font-family: 'Tajawal', sans-serif;
            background-color: var(--bg-dark);
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
            line-height: 1.5;
        }

        /* Scrollbar Styling */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #334155; border-radius: 3px; }
        ::-webkit-scrollbar-thumb:hover { background: #475569; }

        /* 2. Layout Structure */
        
        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width);
            background-color: var(--bg-card);
            border-left: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 1000;
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), visibility 0.3s;
            overflow-y: auto;
        }

        .sidebar-header {
            min-height: var(--header-height);
            padding: 0 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 12px;
            position: sticky;
            top: 0;
            background: var(--bg-card);
            z-index: 10;
        }

        .sidebar-logo {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, var(--primary), var(--primary-hover));
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(93, 92, 222, 0.3);
        }
        .sidebar-logo i { font-size: 18px; color: white; }

        .sidebar-brand { flex: 1; min-width: 0; }
        .sidebar-brand h2 {
            font-size: 16px;
            font-weight: 700;
            color: var(--text-primary);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sidebar-brand small { font-size: 11px; color: var(--text-muted); display: block; }

        .sidebar-nav {
            flex: 1;
            padding: 16px 12px;
        }

        .nav-section { margin-bottom: 24px; }
        .nav-section-title {
            font-size: 11px;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 0 12px;
            margin-bottom: 8px;
            opacity: 0.8;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border-radius: 10px;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s ease;
            margin-bottom: 4px;
        }

        .nav-item:active { transform: scale(0.98); }
        .nav-item:hover {
            background: rgba(255, 255, 255, 0.03);
            color: var(--text-primary);
        }
        .nav-item.active {
            background: rgba(93, 92, 222, 0.1);
            color: var(--primary);
        }

        .nav-item i {
            width: 20px;
            text-align: center;
            font-size: 16px;
        }

        .nav-item .badge {
            margin-right: auto;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            background: var(--danger);
            color: white;
            line-height: 1.4;
        }

        .sidebar-footer {
            padding: 16px 20px;
            border-top: 1px solid var(--border);
            background: var(--bg-card);
            position: sticky;
            bottom: 0;
        }
        .user-info { display: flex; align-items: center; gap: 12px; }
        .user-avatar {
            width: 40px;
            height: 40px;
            background: #334155;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            color: #E2E8F0;
        }
        .user-details { flex: 1; min-width: 0; }
        .user-details .name { 
            font-size: 14px; 
            font-weight: 600; 
            white-space: nowrap; 
            overflow: hidden; 
            text-overflow: ellipsis; 
        }
        .user-details .role { font-size: 11px; color: var(--text-muted); }

        .btn-logout {
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            border-radius: 8px;
            transition: all 0.2s;
            text-decoration: none;
        }
        .btn-logout:hover {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-right: var(--sidebar-width);
            padding: 24px 32px;
            width: 100%;
            max-width: 100%;
            transition: margin-right 0.3s ease;
        }

        .page-header { margin-bottom: 24px; }
        .page-header h1 {
            font-size: 24px;
            font-weight: 800;
            margin-bottom: 8px;
            line-height: 1.2;
        }
        .page-header p { color: var(--text-muted); font-size: 14px; }

        .breadcrumb {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            margin-bottom: 24px;
            font-size: 13px;
            color: var(--text-muted);
        }
        .breadcrumb a { color: var(--primary); text-decoration: none; }

        /* Cards */
        .card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .card-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border);
        }
        .card-title { font-size: 18px; font-weight: 700; margin: 0; }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 16px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 10px 30px -10px rgba(0,0,0,0.5); }
        .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            flex-shrink: 0;
        }
        .stat-icon.blue { background: rgba(59, 130, 246, 0.15); color: #3B82F6; }
        .stat-icon.green { background: rgba(16, 185, 129, 0.15); color: #10B981; }
        .stat-icon.purple { background: rgba(139, 92, 246, 0.15); color: #8B5CF6; }
        .stat-icon.orange { background: rgba(245, 158, 11, 0.15); color: #F59E0B; }
        .stat-icon.red { background: rgba(239, 68, 68, 0.15); color: #EF4444; }
        .stat-icon.cyan { background: rgba(6, 182, 212, 0.15); color: #06B6D4; }

        .stat-info { overflow: hidden; }
        .stat-info .label { font-size: 13px; color: var(--text-muted); margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .stat-info .value { font-size: 24px; font-weight: 800; line-height: 1.2; }

        /* Tables */
        .table-wrapper {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            margin-bottom: 16px;
            border-radius: 8px;
            border: 1px solid var(--border);
        }
        table { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 600px; }
        th, td {
            padding: 14px 16px;
            text-align: right;
            font-size: 14px;
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }
        th {
            background: rgba(255,255,255,0.02);
            color: var(--text-muted);
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            position: sticky;
            top: 0;
        }
        tr:last-child td { border-bottom: none; }
        tr:hover td { background: rgba(255,255,255,0.02); }

        /* Buttons & Components */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 0.6em 1.2em;
            border-radius: 8px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
            text-decoration: none;
            white-space: nowrap;
        }
        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { background: var(--primary-hover); transform: translateY(-1px); }
        .btn-success { background: var(--success); color: white; }
        .btn-success:hover { opacity: 0.9; }
        .btn-warning { background: var(--warning); color: #1E293B; }
        .btn-danger { background: var(--danger); color: white; }
        .btn-danger:hover { opacity: 0.9; }
        .btn-ghost { background: transparent; color: var(--text-secondary); border: 1px solid var(--border); }
        .btn-ghost:hover { background: rgba(255, 255, 255, 0.05); }
        .btn-sm { padding: 4px 10px; font-size: 12px; }
        .btn-icon { width: 36px; height: 36px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; }

        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-size: 14px; font-weight: 500; color: var(--text-secondary); margin-bottom: 8px; }
        .form-control {
            width: 100%;
            padding: 12px 14px;
            background: var(--bg-input);
            border: 1px solid var(--border);
            border-radius: 10px;
            color: var(--text-primary);
            font-family: inherit;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s;
            display: block;
        }
        .form-control:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(93, 92, 222, 0.1); }
        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748B' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: left 12px center;
            padding-left: 36px;
        }
        textarea.form-control { min-height: 100px; resize: vertical; }

        /* Alerts */
        .alert {
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 13px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .alert-success { background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.25); color: #6EE7B7; }
        .alert-error { background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.25); color: #FCA5A5; }
        .alert-info { background: rgba(59, 130, 246, 0.12); border: 1px solid rgba(59, 130, 246, 0.25); color: #93C5FD; }

        /* Badge */
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 8px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-success { background: rgba(16, 185, 129, 0.15); color: #10B981; }
        .badge-danger { background: rgba(239, 68, 68, 0.15); color: #EF4444; }
        .badge-warning { background: rgba(245, 158, 11, 0.15); color: #F59E0B; }
        .badge-info { background: rgba(59, 130, 246, 0.15); color: #3B82F6; }

        /* Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(4px);
            z-index: 1100;
            align-items: center;
            justify-content: center;
        }
        .modal-overlay.active { display: flex; }
        .modal {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 28px;
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
        }
        .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }
        .modal-header h3 { font-size: 18px; font-weight: 700; }
        .modal-close {
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            font-size: 18px;
        }

        /* Mobile Toggle */
        .mobile-toggle {
            display: none;
            position: fixed;
            top: 10px;
            right: 15px;
            z-index: 1001; /* Higher than sidebar z-index in closed state but handled via visibility */
            width: 40px;
            height: 40px;
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 10px;
            color: var(--text-primary);
            font-size: 20px;
            cursor: pointer;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
            padding: 0;
            -webkit-tap-highlight-color: transparent;
        }

        /* Responsive Media Queries */
        @media (max-width: 1024px) {
            :root { --sidebar-width: 240px; }
            .main-content { padding: 20px; }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-right: 0;
                padding: 16px;
                padding-top: 70px;
            }

            .sidebar {
                transform: translateX(100%);
                visibility: hidden;
                width: 280px;
                box-shadow: -5px 0 25px rgba(0,0,0,0.5);
            }
            
            .sidebar.open {
                transform: translateX(0);
                visibility: visible;
            }
            
            /* Backdrop Hack */
            .sidebar.open::before {
                content: '';
                position: fixed;
                top: 0;
                right: 0;
                bottom: 0;
                left: 0;
                width: 100vw;
                height: 100vh;
                background: rgba(0, 0, 0, 0.6);
                z-index: -1;
                transform: translateX(280px); /* Move backdrop back to cover screen */
                backdrop-filter: blur(2px);
            }

            .mobile-toggle { display: flex; }
            
            .card-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }
            .card-header .btn { width: 100%; }
            
            .page-header h1 { font-size: 20px; }
            .stats-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 425px) {
            .stat-card { padding: 16px; gap: 12px; }
            .stat-icon { width: 48px; height: 48px; font-size: 20px; }
            .stat-info .value { font-size: 20px; }
            .form-group label { font-size: 13px; }
            .form-control { padding: 10px; }
            .breadcrumb { font-size: 12px; }
        }
    </style>
</head>
<body>
    <!-- Mobile Toggle -->
    <button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-logo">
                <i class="fas fa-shield-alt"></i>
            </div>
            <div class="sidebar-brand">
                <h2>لوحة التحكم</h2>
                <small>نظام إدارة المحتوى</small>
            </div>
        </div>
        
        <nav class="sidebar-nav">
            <div class="nav-section">
                <div class="nav-section-title">رئيسي</div>
                <a href="/estraha/public/admin/dashboard" class="nav-item <?= ($activePage ?? '') === 'dashboard' ? 'active' : '' ?>">
                    <i class="fas fa-chart-pie"></i> الرئيسية
                </a>
                <a href="/estraha/public/admin/statistics" class="nav-item <?= ($activePage ?? '') === 'statistics' ? 'active' : '' ?>">
                    <i class="fas fa-chart-bar"></i> الإحصائيات
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">المحتوى</div>
                <a href="/estraha/public/admin/paths" class="nav-item <?= ($activePage ?? '') === 'paths' ? 'active' : '' ?>">
                    <i class="fas fa-folder-open"></i> المسارات
                </a>
                <a href="/estraha/public/admin/locked-paths" class="nav-item <?= ($activePage ?? '') === 'locked_paths' ? 'active' : '' ?>">
                    <i class="fas fa-lock"></i> المسارات المقفلة
                </a>
                <a href="/estraha/public/admin/live" class="nav-item <?= ($activePage ?? '') === 'live' ? 'active' : '' ?>">
                    <i class="fas fa-broadcast-tower"></i> البث المباشر
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">المستخدمون</div>
                <a href="/estraha/public/admin/users/admins" class="nav-item <?= ($activePage ?? '') === 'users' ? 'active' : '' ?>">
                    <i class="fas fa-users-cog"></i> المشرفون
                </a>
                <a href="/estraha/public/admin/users/clients" class="nav-item <?= ($activePage ?? '') === 'clients' ? 'active' : '' ?>">
                    <i class="fas fa-users"></i> المستخدمون
                </a>
                <a href="/estraha/public/admin/users/active" class="nav-item <?= ($activePage ?? '') === 'active_users' ? 'active' : '' ?>">
                    <i class="fas fa-signal"></i> المتواجدون
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">النظام</div>
                <a href="/estraha/public/admin/settings" class="nav-item <?= ($activePage ?? '') === 'settings' ? 'active' : '' ?>">
                    <i class="fas fa-cog"></i> الإعدادات
                </a>
                <a href="/estraha/public/admin/themes" class="nav-item <?= ($activePage ?? '') === 'themes' ? 'active' : '' ?>">
                    <i class="fas fa-palette"></i> الثيمات
                </a>
                <a href="/estraha/public/admin/file-control" class="nav-item <?= ($activePage ?? '') === 'file_control' ? 'active' : '' ?>">
                    <i class="fas fa-file-code"></i> التحكم بالملفات
                </a>
                <a href="/estraha/public/admin/blocking" class="nav-item <?= ($activePage ?? '') === 'blocking' ? 'active' : '' ?>">
                    <i class="fas fa-ban"></i> الحظر
                </a>
                <a href="/estraha/public/admin/messages" class="nav-item <?= ($activePage ?? '') === 'messages' ? 'active' : '' ?>">
                    <i class="fas fa-envelope"></i> الرسائل
                    <?php 
                    // Unread messages count
                    try {
                        $db = \App\Core\Database::getInstance()->getConnection();
                        $unreadCount = $db->query("SELECT COUNT(*) FROM messages WHERE status = 'new'")->fetchColumn();
                        if ($unreadCount > 0): ?>
                            <span class="badge"><?= $unreadCount ?></span>
                        <?php endif;
                    } catch (\Exception $e) {}
                    ?>
                </a>
                <a href="/estraha/public/admin/logs" class="nav-item <?= ($activePage ?? '') === 'logs' ? 'active' : '' ?>">
                    <i class="fas fa-history"></i> السجلات
                </a>
                <a href="/estraha/public/admin/backup" class="nav-item <?= ($activePage ?? '') === 'backup' ? 'active' : '' ?>">
                    <i class="fas fa-database"></i> النسخ الاحتياطي
                </a>
            </div>
        </nav>

        <div class="sidebar-footer">
            <div class="user-info">
                <div class="user-avatar">
                    <i class="fas fa-user"></i>
                </div>
                <div class="user-details">
                    <div class="name"><?= htmlspecialchars($adminName) ?></div>
                    <div class="role"><?= $adminRole === 'admin' ? 'مدير النظام' : 'مشرف' ?></div>
                </div>
                <a href="/estraha/public/admin/logout" class="btn-logout" title="تسجيل الخروج">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <?php
        // The page content is embedded here
        // Each view file sets the content before including this layout
        ?>

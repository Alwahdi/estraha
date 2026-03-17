<?php
/**
 * ملف شامل لتحميل جميع الأصول (CSS, JS, Font Awesome) لصفحات Live
 * تصميم عصري وجذاب - Media Server Theme
 */
if (!defined('LIVE_ASSETS_LOADED')) {
    define('LIVE_ASSETS_LOADED', true);

    // تحديد المسار النسبي - من live/ إلى assets/
    $assetsPrefix = '../assets/';
    $basePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR;

    // ============================================
    // Google Fonts - Amiri + Tajawal (Local)
    // ============================================
    $amiriPath = $basePath . 'fonts' . DIRECTORY_SEPARATOR . 'google' . DIRECTORY_SEPARATOR . 'amiri' . DIRECTORY_SEPARATOR . 'font.css';
    $tajawalPath = $basePath . 'fonts' . DIRECTORY_SEPARATOR . 'google' . DIRECTORY_SEPARATOR . 'tajawal' . DIRECTORY_SEPARATOR . 'font.css';
    $amiriFontPath = $basePath . 'fonts' . DIRECTORY_SEPARATOR . 'google' . DIRECTORY_SEPARATOR . 'amiri';
    $tajawalFontPath = $basePath . 'fonts' . DIRECTORY_SEPARATOR . 'google' . DIRECTORY_SEPARATOR . 'tajawal';
    $hasLocalAmiri = file_exists($amiriPath) && (glob($amiriFontPath . DIRECTORY_SEPARATOR . '*.{ttf,woff2}', GLOB_BRACE) ?: []);
    $hasLocalTajawal = file_exists($tajawalPath) && (glob($tajawalFontPath . DIRECTORY_SEPARATOR . '*.{ttf,woff2}', GLOB_BRACE) ?: []);
    if ($hasLocalAmiri): ?>
        <link href="<?= htmlspecialchars($assetsPrefix, ENT_QUOTES, 'UTF-8') ?>fonts/google/amiri/font.css" rel="stylesheet">
    <?php endif; ?>
    <?php if ($hasLocalTajawal): ?>
        <link href="<?= htmlspecialchars($assetsPrefix, ENT_QUOTES, 'UTF-8') ?>fonts/google/tajawal/font.css" rel="stylesheet">
    <?php endif; ?>

    <?php
    // ============================================
    // Font Awesome (Local with CDN fallback)
    // ============================================
    $fontAwesomePath = $basePath . 'fonts' . DIRECTORY_SEPARATOR . 'fontawesome' . DIRECTORY_SEPARATOR . 'all.min.css';
    if (file_exists($fontAwesomePath)): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($assetsPrefix, ENT_QUOTES, 'UTF-8') ?>fonts/fontawesome/all.min.css">
    <?php else: ?>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <?php endif; ?>

    <?php
    // ============================================
    // Tailwind CSS (Local with CDN fallback)
    // ============================================
    $tailwindPath = $basePath . 'js' . DIRECTORY_SEPARATOR . 'tailwind.js';
    if (file_exists($tailwindPath) && !defined('TAILWIND_LOADED')): ?>
        <script src="<?= htmlspecialchars($assetsPrefix, ENT_QUOTES, 'UTF-8') ?>js/tailwind.js"></script>
        <?php define('TAILWIND_LOADED', true); ?>
    <?php elseif (!defined('TAILWIND_LOADED')): ?>
        <script src="https://cdn.tailwindcss.com"></script>
        <?php define('TAILWIND_LOADED', true); ?>
    <?php endif; ?>

    <?php
    // ============================================
    // jQuery (Local with CDN fallback)
    // ============================================
    $jqueryPath = $basePath . 'js' . DIRECTORY_SEPARATOR . 'jquery.js';
    if (file_exists($jqueryPath) && !defined('JQUERY_LOADED')): ?>
        <script src="<?= htmlspecialchars($assetsPrefix, ENT_QUOTES, 'UTF-8') ?>js/jquery.js"></script>
        <?php define('JQUERY_LOADED', true); ?>
    <?php elseif (!defined('JQUERY_LOADED')): ?>
        <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
        <?php define('JQUERY_LOADED', true); ?>
    <?php endif; ?>
    
    <?php
    // ============================================
    // Stream Manager JS (Local)
    // ============================================
    $streamJsPath = __DIR__ . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'stream_manager.js';
    if (file_exists($streamJsPath)): ?>
        <script src="js/stream_manager.js?v=<?= filemtime($streamJsPath) ?>"></script>
    <?php endif; ?>

    <?php
    // ============================================
    // CSS الرئيسي الموحد
    // ============================================
    $mainCssPath = $basePath . 'css' . DIRECTORY_SEPARATOR . 'main.css';
    if (file_exists($mainCssPath)): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($assetsPrefix, ENT_QUOTES, 'UTF-8') ?>css/main.css?v=<?= filemtime($mainCssPath) ?>">
    <?php endif; ?>
    
    <?php
    // ============================================
    // CSS خاص بصفحة stream_manager
    // ============================================
    $streamCssPath = __DIR__ . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'stream_manager.css';
    if (file_exists($streamCssPath)): ?>
        <link rel="stylesheet" href="css/stream_manager.css?v=<?= filemtime($streamCssPath) ?>">
    <?php endif; ?>

    <style>
        /* CSS Variables للتصميم الموحد - Media Server Theme */
        :root {
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --primary-light: #818cf8;
            --primary-glow: rgba(99, 102, 241, 0.3);
            
            --secondary: #8b5cf6;
            --secondary-dark: #7c3aed;
            --secondary-light: #a78bfa;
            
            --accent: #ec4899;
            --accent-dark: #db2777;
            --accent-light: #f472b6;
            
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
            
            --bg-primary: #0a0a0f;
            --bg-secondary: #12121a;
            --bg-tertiary: #1a1a2e;
            --bg-card: rgba(26, 26, 46, 0.9);
            --bg-hover: rgba(99, 102, 241, 0.15);
            --bg-overlay: rgba(0, 0, 0, 0.85);
            
            --text-primary: #f1f5f9;
            --text-secondary: #cbd5e1;
            --text-muted: #94a3b8;
            --text-disabled: #64748b;
            
            --border-primary: rgba(99, 102, 241, 0.25);
            --border-secondary: rgba(139, 92, 246, 0.25);
            --border-hover: rgba(99, 102, 241, 0.5);
            --border-glow: rgba(99, 102, 241, 0.7);
            
            --font-family: 'Tajawal', 'Segoe UI', 'Roboto', system-ui, -apple-system, sans-serif;
            
            --shadow-sm: 0 2px 4px rgba(0, 0, 0, 0.1);
            --shadow-md: 0 4px 6px rgba(0, 0, 0, 0.15);
            --shadow-lg: 0 10px 15px rgba(0, 0, 0, 0.2);
            --shadow-xl: 0 20px 25px rgba(0, 0, 0, 0.25);
            --shadow-glow: 0 0 20px var(--primary-glow);
            --shadow-glow-lg: 0 0 40px var(--primary-glow);
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: var(--font-family);
            background: linear-gradient(135deg, var(--bg-primary) 0%, var(--bg-secondary) 25%, var(--bg-tertiary) 50%, var(--bg-secondary) 75%, var(--bg-primary) 100%);
            background-attachment: fixed;
            min-height: 100vh;
            margin: 0;
            padding: 0;
            color: var(--text-primary);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background: 
                radial-gradient(circle at 20% 50%, rgba(99, 102, 241, 0.08) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(139, 92, 246, 0.08) 0%, transparent 50%);
            pointer-events: none;
            z-index: 0;
        }

        /* Font Awesome Support */
        .fas, .far, .fab, .fal, .fad, .fa {
            font-family: "Font Awesome 6 Free", "Font Awesome 6 Brands", "Font Awesome 6 Pro";
            font-weight: 900;
            font-style: normal;
            display: inline-block;
        }
        
        .far {
            font-weight: 400;
        }
        
        .fab {
            font-family: "Font Awesome 6 Brands";
            font-weight: 400;
        }
    </style>
<?php } ?>

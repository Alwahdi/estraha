<?php
/**
 * Shared Frontend Layout
 * Includes Top Bar, Search, and Theme Support
 */
use App\Core\Database;
use App\Helpers\SettingsHelper;
use App\Helpers\PathHelper;

$siteName = $siteName ?? SettingsHelper::get('site_name', 'مكتبة الوسائط');
$activeTheme = $activeTheme ?? null;

// Get categories (root paths) for navigation
try {
    $db = Database::getInstance()->getConnection();
    if (!$activeTheme) {
        $activeTheme = $db->query("SELECT * FROM themes WHERE is_active = 1 LIMIT 1")->fetch();
    }
    $navPaths = $db->query("SELECT id, display_name, real_path, type FROM paths WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();
} catch (\Exception $e) {
    $navPaths = [];
}

// Extract configuration from active theme
$themeConfig = json_decode($activeTheme['config'] ?? '{}', true);
$c = $themeConfig['colors'] ?? [];
$f = $themeConfig['font'] ?? ['family' => 'Tajawal', 'weights' => '400,700'];
$d = $themeConfig['design'] ?? ['radius' => 'lg', 'button_style' => 'gradient', 'container_width' => 'full'];
$l = $themeConfig['logo'] ?? ['url' => '', 'height' => '40px', 'text' => $siteName, 'show_text' => 1];
$dir = $themeConfig['direction'] ?? ['site' => 'rtl'];
// Banner configuration
$h = $themeConfig['hero'] ?? ['enabled' => 0];
$bannerEnabled = SettingsHelper::get('enable_banner', '0') === '1' && !isset($_GET['dir']) && !isset($is_not_home);

$primaryColor = $c['primary'] ?? '#3b82f6';
$bgMain      = $c['background'] ?? '#020617';
$bgSurface   = $c['surface'] ?? '#0f172a';
$textMain    = $c['text_main'] ?? '#f8fafc';
$textMuted   = $c['text_muted'] ?? '#94a3b8';
$borderColor = $c['border'] ?? '#1e293b';
$accentColor = $c['accent'] ?? '#38bdf8';
$hoverColor  = $c['hover'] ?? '#1e3a8a';

// Radius Mapping
$radiusMap = ['none' => '0px', 'sm' => '4px', 'md' => '8px', 'lg' => '12px', 'xl' => '20px', 'full' => '999px'];
$radiusBase = $radiusMap[$d['radius'] ?? 'lg'] ?? '12px';

// Container Width
$maxWidth = '100%';
if (($d['container_width'] ?? '') === 'wide') $maxWidth = '1440px';
if (($d['container_width'] ?? '') === 'boxed') $maxWidth = '1200px';

?>
<!DOCTYPE html>
<html dir="<?= $dir['site'] ?? 'rtl' ?>" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($siteName) ?></title>
    <link rel="icon" href="/estraha/favicon.ico" type="image/x-icon">
    
    <!-- Dynamic Font Loading (Local Preferred) -->
    <?php
    $fontFamilyLower = strtolower($f['family']);
    $localFontCss = "/estraha/public/assets/fonts/google/{$fontFamilyLower}/font.css";
    $localFontPath = __DIR__ . "/../../public/assets/fonts/google/{$fontFamilyLower}/font.css";
    
    if (file_exists($localFontPath)): ?>
        <link rel="stylesheet" href="<?= $localFontCss ?>">
    <?php else: ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=<?= urlencode($f['family']) ?>:wght@<?= str_replace(' ', '', $f['weights']) ?>&display=swap" rel="stylesheet">
    <?php endif; ?>

    <!-- CSS Assets -->
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/estraha/public/assets/fonts/fontawesome/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css">
    <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
    
    <style>
        :root {
            --primary: <?= $primaryColor ?>;
            --secondary: <?= $c['secondary'] ?? '#6366f1' ?>;
            --accent: <?= $accentColor ?>;
            --bg-main: <?= $bgMain ?>;
            --bg-surface: <?= $bgSurface ?>;
            --text-main: <?= $textMain ?>;
            --text-muted: <?= $textMuted ?>;
            --border: <?= $borderColor ?>;
            --hover: <?= $hoverColor ?>;
            --focus: <?= $c['focus'] ?? '#60a5fa' ?>;
            
            --radius-base: <?= $radiusBase ?>;
            --radius-lg: <?= $radiusBase === '0px' ? '0px' : '16px' ?>;
            --glass: rgba(255, 255, 255, 0.03);
            --glass-border: rgba(255, 255, 255, 0.08);
            
            --font-family: '<?= $f['family'] ?>', sans-serif;
            --container-max: <?= $maxWidth ?>;
        }
        
        body {
            background-color: var(--bg-main);
            color: var(--text-main);
            font-family: var(--font-family);
            margin: 0;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        .container-custom {
            max-width: var(--container-max);
            margin: 0 auto;
            width: 100%;
            padding: 0 1.5rem;
        }

        /* Essential Styles */
        .glass-effect { background: var(--glass); backdrop-filter: blur(15px); border: 1px solid var(--glass-border); }
        .hover-lift { transition: all 0.3s ease; }
        .hover-lift:hover { transform: translateY(-8px) scale(1.02); }
        
        .dark-card { 
            background: var(--bg-surface); 
            border: 1px solid var(--border); 
            backdrop-filter: blur(10px); 
            border-radius: var(--radius-base);
            transition: all 0.3s ease;
        }
        .dark-card:hover { border-color: var(--primary); box-shadow: 0 20px 40px rgba(0,0,0,0.4); }
        
        .section-title {
            background: linear-gradient(135deg, var(--primary), var(--accent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-shadow: 0 0 30px rgba(var(--primary), 0.3);
        }

        /* Scrollbar */
        *::-webkit-scrollbar { width: 6px !important; height: 6px !important; }
        *::-webkit-scrollbar-track { background: rgba(0,0,0,.1); }
        *::-webkit-scrollbar-thumb { background: var(--primary); border-radius: 3px; }

        /* Navigation */
        .top-nav-container {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: var(--bg-main);
            border-bottom: 1px solid var(--border);
            box-shadow: 0 4px 20px rgba(0,0,0,0.2);
        }

        .main-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.75rem 1.5rem;
            gap: 1rem;
            max-width: var(--container-max);
            margin: 0 auto;
        }

        .nav-item-pill {
            white-space: nowrap;
            padding: 0.5rem 1rem;
            border-radius: var(--radius-base);
            font-size: 0.85rem;
            color: var(--text-muted);
            background: rgba(255,255,255,0.03);
            border: 1px solid var(--border);
            transition: all 0.2s;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .nav-item-pill:hover, .nav-item-pill.active {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
            transform: translateY(-1px);
        }

        .action-btn {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: var(--glass);
            border: 1px solid var(--border);
            color: var(--text-muted);
            transition: all 0.2s;
            text-decoration: none;
        }

        .action-btn:hover { background: var(--hover); color: var(--text-main); border-color: var(--primary); }
        
        @media (max-width: 768px) {
            .main-header {
                padding: 0.5rem 1rem;
                flex-wrap: wrap;
            }
            .logo-area {
                flex: 1;
                min-width: 0; /* allows truncation */
            }
            .logo-area a {
                max-width: 100%;
            }
            .header-actions {
                gap: 0.5rem;
            }
            .action-btn {
                width: 32px;
                height: 32px;
                font-size: 0.9rem;
            }
        }

        /* Custom Button Style */
        .btn-theme {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 0.75rem 1.5rem;
            border-radius: var(--radius-base);
            font-weight: 600;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            text-decoration: none;
        }
        
        <?php if (($d['button_style'] ?? 'gradient') === 'gradient'): ?>
        .btn-theme-primary { background: linear-gradient(135deg, var(--primary), var(--accent)); color: #fff; }
        .btn-theme-secondary { background: linear-gradient(135deg, var(--secondary), var(--primary)); color: #fff; }
        <?php elseif ($d['button_style'] === 'glass'): ?>
        .btn-theme-primary { background: rgba(255,255,255,0.1); border: 1px solid var(--primary); color: #fff; }
        .btn-theme-secondary { background: rgba(255,255,255,0.05); border: 1px solid var(--secondary); color: #fff; }
        <?php else: ?>
        .btn-theme-primary { background: var(--primary); color: #fff; }
        .btn-theme-secondary { background: var(--secondary); color: #fff; }
        <?php endif; ?>
        
        .btn-theme:hover { transform: translateY(-2px); opacity: 0.9; box-shadow: 0 10px 20px rgba(0,0,0,0.2); }

        /* Mobile Menu */
        .mobile-menu {
            position: fixed;
            top: 0;
            <?= ($dir['site'] ?? 'rtl') === 'rtl' ? 'right: -320px;' : 'left: -320px;' ?>
            width: 300px;
            height: 100vh;
            z-index: 2000;
            background: var(--bg-surface);
            border-<?= ($dir['site'] ?? 'rtl') === 'rtl' ? 'left' : 'right' ?>: 1px solid var(--border);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            padding: 2rem 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            visibility: hidden;
            box-shadow: 0 0 50px rgba(0,0,0,0.5);
        }

        .mobile-menu.active {
            <?= ($dir['site'] ?? 'rtl') === 'rtl' ? 'right: 0;' : 'left: 0;' ?>
            visibility: visible;
        }

        .mobile-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.6);
            backdrop-filter: blur(6px);
            z-index: 1999;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s;
        }

        .mobile-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .mobile-menu .nav-link {
            padding: 0.75rem 1rem;
            border-radius: var(--radius-base);
            color: var(--text-main);
            text-decoration: none;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            transition: all 0.2s;
        }

        .mobile-menu .nav-link:hover {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }

        .mobile-menu .menu-divider {
            height: 1px;
            background: var(--border);
            margin: 0.5rem 0;
        }

        /* Hero Section */
        .hero-banner {
            position: relative;
            height: <?= $h['height'] ?? '70vh' ?>;
            min-height: 400px;
            display: <?= $bannerEnabled ? 'flex' : 'none' ?>;
            align-items: center;
            justify-content: center;
            text-align: center;
            overflow: hidden;
            background: #000;
        }
        
        /* Cinematic Overlay Layer */
        .hero-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(0,0,0,0.3) 0%, rgba(0,0,0,0.8) 100%);
            z-index: 2;
            pointer-events: none;
        }
        
        .hero-bg {
            position: absolute;
            inset: 0;
            z-index: 1;
        }
        
        .hero-bg img { 
            width: 100%; 
            height: 100%; 
            object-fit: cover; 
            filter: brightness(0.7); 
        }

        .hero-content { 
            position: relative; 
            z-index: 10; 
            max-width: 900px; 
            padding: 2rem; 
            color: #ffffff;
            text-shadow: 0 4px 30px rgba(0,0,0,0.8);
        }

        /* Search Box */
        .search-container input {
            background: rgba(0,0,0,0.3);
            border: 1px solid var(--border);
            border-radius: var(--radius-base);
            color: var(--text-main);
            width: 100%;
            transition: all 0.3s;
        }
        .search-container input:focus { border-color: var(--primary); box-shadow: 0 0 0 2px rgba(var(--primary), 0.1); }

        @media (max-width: 1024px) {
            .search-container { width: auto; flex: 1; max-width: 400px; }
            .nav-scroll-area { display: none !important; }
        }

        @media (max-width: 768px) {
            .main-header { 
                flex-wrap: wrap !important; 
                padding: 0.75rem 1rem; 
                gap: 0.5rem;
            }
            .logo-area { 
                display: flex; 
                align-items: center; 
                order: 1;
                flex: 1;
                min-width: 0;
            }
            .header-actions { 
                order: 2;
                margin-right: auto; /* Push to left in RTL */
                display: flex;
                gap: 0.5rem;
            }
            
            .search-container { 
                width: 100% !important;
                flex: 0 0 100%;
                order: 3;
                margin-top: 0.5rem;
                display: none; 
                background: rgba(255,255,255,0.05); 
                padding: 0 1rem; 
                border-radius: var(--radius-base);
                border: 1px solid var(--border);
                align-items: center;
                height: 52px;
                gap: 0.75rem;
            }
            .search-container.active { display: flex !important; }
            .search-container input {
                background: transparent !important;
                border: none !important;
                padding: 0.5rem 0;
                font-size: 1rem;
                flex: 1;
                color: var(--text-main);
                outline: none !important;
            }
            .search-container .search-controls {
                display: flex;
                align-items: center;
                gap: 0.5rem;
                border-right: 1px solid var(--border);
                padding-right: 0.75rem;
                height: 24px;
            }
            .search-container .search-icon { 
                color: var(--text-muted);
                font-size: 1rem;
            }
            .search-container .close-btn { 
                color: var(--danger); 
                opacity: 0.8;
                padding: 0;
                border: none !important; 
                background: transparent !important; 
                font-size: 1.1rem;
                width: 24px;
                height: 24px;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .logo-area span { display: none; }
        }

        .nav-scroll-area::-webkit-scrollbar { display: none; }

        /* Ticker Styles */
        .ticker-wrap {
            width: 100%;
            overflow: hidden;
            background: <?= htmlspecialchars(\App\Helpers\SettingsHelper::get('ticker_bg_color', 'rgba(0,0,0,0.5)')) ?>;
            border-bottom: 1px solid var(--border);
            padding: 8px 0;
            z-index: 900;
        }
        .ticker {
            display: inline-block;
            white-space: nowrap;
            padding-right: 100%;
            animation: ticker linear infinite;
            color: <?= htmlspecialchars(\App\Helpers\SettingsHelper::get('ticker_text_color', 'var(--text-main)')) ?>;
        }
        @keyframes ticker {
            0% { transform: translate3d(100%, 0, 0); }
            100% { transform: translate3d(-100%, 0, 0); }
        }
    </style>
</head>
<body>
    <div class="mobile-overlay" id="mobileOverlay"></div>
    <div class="mobile-menu" id="mobileMenu">
        <div class="flex items-center justify-between mb-6">
            <span class="font-bold text-lg"><?= htmlspecialchars($siteName) ?></span>
            <button class="text-2xl" onclick="toggleMenu()">&times;</button>
        </div>
        <?php foreach ($navPaths as $path): ?>
            <a href="/estraha/public/?dir=<?= PathHelper::encrypt($path['real_path']) ?>" class="nav-link"><?= htmlspecialchars($path['display_name']) ?></a>
        <?php endforeach; ?>
        <div class="menu-divider"></div>
        <a href="/estraha/public/favorites" class="nav-link"><i class="fas fa-heart text-red-500"></i> المفضلة</a>
        <?php 
        $lsType = SettingsHelper::get('live_stream_type', 'builtin');
        $lsUrl = ($lsType === 'external') ? SettingsHelper::get('live_stream_external_url') : '/estraha/hotdocs/';
        if (!empty($lsUrl)): ?>
            <a href="<?= htmlspecialchars($lsUrl) ?>" class="nav-link"><i class="fas fa-satellite-dish text-purple-400"></i> البث المباشر</a>
        <?php endif; ?>
        <a href="/estraha/public/recent" class="nav-link"><i class="fas fa-clock text-blue-400"></i> المضاف حديثاً</a>
        <a href="/estraha/public/contact" class="nav-link"><i class="fas fa-envelope text-green-400"></i> راسلنا</a>
        
        <div class="menu-divider"></div>
        <?php if (!empty($_SESSION['user_id'])): ?>
            <div class="px-2 py-3 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-primary flex items-center justify-center text-white font-bold">
                    <?= mb_substr($_SESSION['user_name'] ?? $_SESSION['user_username'], 0, 1) ?>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-bold truncate"><?= htmlspecialchars($_SESSION['user_name'] ?? $_SESSION['user_username']) ?></p>
                    <p class="text-xs text-muted">عضو مسجل</p>
                </div>
            </div>
            <a href="/estraha/public/logout" class="nav-link text-red-400"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a>
        <?php elseif (!empty($_SESSION['admin_logged_in'])): ?>
            <a href="/estraha/public/admin/dashboard" class="nav-link text-primary"><i class="fas fa-tachometer-alt"></i> لوحة التحكم</a>
            <a href="/estraha/public/admin/logout" class="nav-link text-red-400"><i class="fas fa-sign-out-alt"></i> خروج المشرف</a>
        <?php else: ?>
            <a href="/estraha/public/login" class="nav-link"><i class="fas fa-sign-in-alt"></i> تسجيل الدخول</a>
            <?php if (\App\Helpers\SettingsHelper::get('enable_registration', '0') === '1'): ?>
                <a href="/estraha/public/register" class="nav-link"><i class="fas fa-user-plus"></i> إنشاء حساب</a>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="top-nav-container">
        <?php 
        $tickerText = SettingsHelper::get('ticker_text');
        if (SettingsHelper::get('ticker_enabled', '0') === '1' && !empty($tickerText)): ?>
            <div class="ticker-wrap">
                <div class="ticker" style="animation-duration: <?= (int)SettingsHelper::get('ticker_speed', 50) ?>s;">
                    <?= htmlspecialchars($tickerText) ?>
                </div>
            </div>
        <?php endif; ?>
        
        <header class="main-header">
            <div class="logo-area flex items-center gap-3">
                <button class="hamburger md:hidden p-2 text-xl hover:text-primary transition-colors" id="hamburgerBtn" aria-label="Menu">
                    <i class="fas fa-bars"></i>
                </button>
                <a href="/estraha/public/" class="flex items-center gap-2 text-white no-underline">
                    <div class="flex items-center justify-center bg-transparent" style="height: <?= $l['height'] ?>;">
                        <?php 
                            $siteLogo = SettingsHelper::get('site_logo');
                            $siteLogoUrl = \App\Helpers\MediaHelper::resolveUrl($siteLogo);
                            $logoUrl = !empty($l['url']) ? $l['url'] : (!empty($siteLogoUrl) && $siteLogoUrl !== \App\Helpers\MediaHelper::resolveUrl('') ? $siteLogoUrl : '/estraha/public/assets/images/folderdark.png'); 
                        ?>
                        <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Logo" style="height: 100%; width: auto; object-fit: contain;">
                    </div>
                    <?php if ($l['show_text']): ?>
                        <span class="font-bold text-lg" style="color: var(--text-main);"><?= htmlspecialchars($l['text'] ?: $siteName) ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <nav class="nav-scroll-area hidden md:flex items-center gap-2 flex-1 px-4 overflow-x-auto">
                <a href="/estraha/public/" class="nav-item-pill <?= !isset($_GET['dir']) ? 'active' : '' ?>">
                    <i class="fas fa-home"></i> الرئيسية
                </a>
                <?php foreach ($navPaths as $path): ?>
                    <?php 
                        $isActive = isset($_GET['dir']) && strpos(PathHelper::decrypt($_GET['dir']), $path['real_path']) !== false;
                        $icon = 'fa-folder'; 
                        if(strpos($path['display_name'], 'أفلام') !== false) $icon = 'fa-film';
                        elseif(strpos($path['display_name'], 'مسلسل') !== false) $icon = 'fa-tv';
                    ?>
                    <a href="/estraha/public/?dir=<?= PathHelper::encrypt($path['real_path']) ?>" class="nav-item-pill <?= $isActive ? 'active' : '' ?>">
                        <i class="fas <?= $icon ?>"></i> <?= htmlspecialchars($path['display_name']) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="search-container hidden md:flex items-center relative" id="searchContainer">
                <input type="text" id="search-input" class="md:pl-10 pr-4 py-2 outline-none" placeholder="ابحث...">
                <div class="md:contents flex items-center search-controls">
                    <i class="fas fa-search search-icon md:absolute md:left-3 text-muted pointer-events-none"></i>
                    <button class="md:hidden close-btn" onclick="toggleSearch()" title="إغلاق">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>

            <div class="header-actions flex items-center gap-3">
                <button class="md:hidden action-btn" onclick="toggleSearch()"><i class="fas fa-search"></i></button>
                <?php 
                $lsType = SettingsHelper::get('live_stream_type', 'builtin');
                $lsUrl = ($lsType === 'external') ? SettingsHelper::get('live_stream_external_url') : '/estraha/hotdocs/';
                if (!empty($lsUrl)): ?>
                    <a href="<?= htmlspecialchars($lsUrl) ?>" class="action-btn" title="البث المباشر"><i class="fas fa-satellite-dish"></i></a>
                <?php endif; ?>
                <a href="/estraha/public/favorites" class="action-btn" title="المفضلة"><i class="fas fa-heart"></i></a>
                <a href="/estraha/public/recent" class="action-btn" title="المضاف حديثاً"><i class="fas fa-clock"></i></a>
                <a href="/estraha/public/contact" class="action-btn" title="اتصل بنا"><i class="fas fa-envelope"></i></a>

                <?php if (!empty($_SESSION['user_id'])): ?>
                    <a href="/estraha/public/logout" class="action-btn text-red-400" title="خروج"><i class="fas fa-sign-out-alt"></i></a>
                <?php elseif (!empty($_SESSION['admin_logged_in'])): ?>
                    <a href="/estraha/public/admin/dashboard" class="action-btn text-primary" title="الإدارة"><i class="fas fa-cog"></i></a>
                <?php else: ?>
                    <a href="/estraha/public/login" class="action-btn" title="دخول"><i class="fas fa-user"></i></a>
                <?php endif; ?>
            </div>
        </header>
    </div>

    <?php if ($bannerEnabled): ?>
    <section class="hero-banner">
        <div class="hero-bg">
            <img src="<?= $h['image'] ?? 'https://images.unsplash.com/photo-1626814026160-2237a95fc5a0?auto=format&fit=crop&q=80&w=1920' ?>" alt="Hero">
        </div>
        <div class="hero-overlay"></div>
        <div class="hero-content">
            <h1 class="text-4xl md:text-6xl font-black mb-6 section-title"><?= htmlspecialchars(\App\Helpers\SettingsHelper::get('banner_title', $siteName)) ?></h1>
            <p class="text-lg md:text-xl opacity-90 mb-10 max-w-2xl mx-auto"><?= htmlspecialchars(\App\Helpers\SettingsHelper::get('banner_subtitle', 'استمتع بمشاهدة أحدث الأفلام والمسلسلات بجودة عالية وسرعة فائقة.')) ?></p>
            <div class="flex gap-4 justify-center">
                <a href="/estraha/public/recent" class="btn-theme btn-theme-primary">المضاف حديثاً</a>
                <a href="#content" class="btn-theme btn-theme-secondary">تصفح المكتبة</a>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <main class="container-custom" id="content">
        <div class="py-12">
            <?= $content ?>
        </div>
    </main>

    <footer class="footer mt-20 border-t" style="border-color: var(--border); background: var(--bg-surface); padding: 4rem 1.5rem;">
        <div class="max-w-7xl mx-auto flex flex-col items-center gap-4 text-center">
            <div class="opacity-80 text-sm">
                <span>&copy; <?= date('Y') ?> جميع الحقوق محفوظة لـ <?= htmlspecialchars($siteName) ?></span>
            </div>
            <div class="opacity-60 text-xs flex flex-col gap-1">
                <span>برمجة المهندس / صدام الورافي</span>
                <span>هاتف - 775815306</span>
            </div>
        </div>
    </footer>

    <script>
        const hamburgerBtn = document.getElementById('hamburgerBtn');
        const mobileMenu = document.getElementById('mobileMenu');
        const mobileOverlay = document.getElementById('mobileOverlay');
        const searchContainer = document.getElementById('searchContainer');

        function toggleMenu() {
            mobileMenu.classList.toggle('active');
            mobileOverlay.classList.toggle('active');
            document.body.style.overflow = mobileMenu.classList.contains('active') ? 'hidden' : '';
        }

        function toggleSearch() {
            const isActive = searchContainer.classList.toggle('active');
            if(isActive) {
                document.getElementById('search-input').focus();
            } else {
                document.getElementById('search-input').value = '';
                const results = document.getElementById('search-results');
                if(results) results.remove();
            }
        }

        hamburgerBtn.addEventListener('click', toggleMenu);
        mobileOverlay.addEventListener('click', toggleMenu);

        const searchInput = document.getElementById('search-input');
        if (searchInput) {
            searchInput.addEventListener('focus', () => searchInput.parentElement.classList.add('focused'));
            searchInput.addEventListener('blur', () => searchInput.parentElement.classList.remove('focused'));
        }
    </script>
    <script src="/estraha/public/assets/js/app.js"></script>
</body>
</html>


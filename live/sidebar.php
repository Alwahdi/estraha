<?php
/**
 * Sidebar لصفحة البث المباشر
 */
declare(strict_types=1);

if (!defined('LIVE_ROOT_URL')) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $projectBase = basename(dirname(__DIR__)); // "estraha"
    $LIVE_ROOT_URL = rtrim($scheme . '://' . $host . '/' . $projectBase . '/live', '/').'/';
    define('LIVE_ROOT_URL', $LIVE_ROOT_URL);
}

if (!defined('LIVE_SIDEBAR_EMITTED')):
    define('LIVE_SIDEBAR_EMITTED', true);
    
    $currentScript = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    if (!isset($active) || $active === '') {
        $active = preg_replace('/\.php$/i', '', $currentScript);
    }
    
    $brandTitle = isset($brandTitle) ? $brandTitle : 'إدارة البث المباشر';
?>
<style>
@import url('../assets/fonts/google/tajawal/font.css');
/* Font Awesome سيتم تحميله من assets_loader.php */

:root {
  --sidebar-width: 280px;
  --sidebar-collapsed-width: 80px;
  --sidebar-bg: #0f172a;
  --sidebar-bg-hover: #1e293b;
  --sidebar-border: #1e293b;
  --sidebar-text: #e2e8f0;
  --sidebar-text-muted: #94a3b8;
  --sidebar-active: #ef4444;
  --sidebar-active-bg: rgba(239, 68, 68, 0.15);
  --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.app-sidebar {
  position: fixed;
  top: 0;
  right: 0;
  height: 100vh;
  width: var(--sidebar-width);
  background: var(--sidebar-bg);
  border-left: 1px solid var(--sidebar-border);
  display: flex;
  flex-direction: column;
  z-index: 1000;
  transition: var(--transition);
  font-family: 'Tajawal', system-ui, -apple-system, sans-serif;
  overflow-y: auto;
  overflow-x: hidden;
  box-shadow: -4px 0 24px rgba(0, 0, 0, 0.3);
}

.app-sidebar::-webkit-scrollbar {
  width: 6px;
}

.app-sidebar::-webkit-scrollbar-track {
  background: transparent;
}

.app-sidebar::-webkit-scrollbar-thumb {
  background: var(--sidebar-border);
  border-radius: 3px;
}

.app-sidebar.collapsed {
  width: var(--sidebar-collapsed-width);
}

.sidebar-header {
  padding: 20px;
  border-bottom: 1px solid var(--sidebar-border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: 70px;
}

.sidebar-brand {
  display: flex;
  align-items: center;
  gap: 12px;
  text-decoration: none;
  color: var(--sidebar-text);
  font-weight: 700;
  font-size: 18px;
  transition: var(--transition);
}

.sidebar-brand:hover {
  color: var(--sidebar-active);
}

.sidebar-logo {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: linear-gradient(135deg, #ef4444, #f87171);
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-size: 20px;
  box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
  flex-shrink: 0;
}

.sidebar-brand-text {
  white-space: nowrap;
  overflow: hidden;
  transition: var(--transition);
}

.app-sidebar.collapsed .sidebar-brand-text {
  opacity: 0;
  width: 0;
}

.sidebar-toggle {
  background: transparent;
  border: 1px solid var(--sidebar-border);
  color: var(--sidebar-text-muted);
  width: 36px;
  height: 36px;
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: var(--transition);
  flex-shrink: 0;
}

.sidebar-toggle:hover {
  background: var(--sidebar-bg-hover);
  color: var(--sidebar-text);
  border-color: var(--sidebar-active);
}

.sidebar-nav {
  flex: 1;
  padding: 16px 12px;
  overflow-y: auto;
}

.sidebar-menu {
  list-style: none;
  padding: 0;
  margin: 0;
}

.sidebar-menu-item {
  margin-bottom: 4px;
}

.sidebar-menu-link {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 16px;
  color: var(--sidebar-text-muted);
  text-decoration: none;
  border-radius: 10px;
  transition: var(--transition);
  position: relative;
  font-weight: 500;
  font-size: 14px;
}

.sidebar-menu-link:hover {
  background: var(--sidebar-bg-hover);
  color: var(--sidebar-text);
  transform: translateX(-4px);
}

.sidebar-menu-link.active {
  background: var(--sidebar-active-bg);
  color: var(--sidebar-active);
  font-weight: 600;
}

.sidebar-menu-link.active::before {
  content: '';
  position: absolute;
  right: 0;
  top: 50%;
  transform: translateY(-50%);
  width: 3px;
  height: 60%;
  background: var(--sidebar-active);
  border-radius: 0 3px 3px 0;
}

.sidebar-menu-icon {
  width: 20px;
  height: 20px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
  flex-shrink: 0;
}

.sidebar-menu-text {
  white-space: nowrap;
  overflow: hidden;
  transition: var(--transition);
  flex: 1;
}

.app-sidebar.collapsed .sidebar-menu-text {
  opacity: 0;
  width: 0;
}

.sidebar-footer {
  padding: 16px;
  border-top: 1px solid var(--sidebar-border);
}

.sidebar-footer-link {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 16px;
  color: #ef4444;
  text-decoration: none;
  border-radius: 10px;
  transition: var(--transition);
  font-weight: 500;
  font-size: 14px;
}

.sidebar-footer-link:hover {
  background: rgba(239, 68, 68, 0.1);
  color: #f87171;
  transform: translateX(-4px);
}

.app-sidebar.collapsed .sidebar-footer-link span {
  opacity: 0;
  width: 0;
}

.main-content-wrapper {
  margin-right: var(--sidebar-width);
  transition: var(--transition);
  min-height: 100vh;
}

.app-sidebar.collapsed ~ .main-content-wrapper {
  margin-right: var(--sidebar-collapsed-width);
}

.sidebar-overlay {
  display: none;
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: rgba(0, 0, 0, 0.5);
  z-index: 999;
  backdrop-filter: blur(4px);
}

.sidebar-overlay.active {
  display: block;
}

@media (max-width: 1024px) {
  .app-sidebar {
    transform: translateX(100%);
  }
  
  .app-sidebar.mobile-open {
    transform: translateX(0);
  }
  
  .main-content-wrapper {
    margin-right: 0;
  }
  
  .sidebar-overlay.active {
    display: block;
  }
  
  .mobile-menu-btn {
    display: flex !important;
  }
}

@media (min-width: 1025px) {
  .sidebar-overlay {
    display: none !important;
  }
  
  .mobile-menu-btn {
    display: none !important;
  }
}

.mobile-menu-btn {
  position: fixed;
  top: 20px;
  right: 20px;
  z-index: 1001;
  background: var(--sidebar-bg);
  border: 1px solid var(--sidebar-border);
  color: var(--sidebar-text);
  width: 48px;
  height: 48px;
  border-radius: 12px;
  display: none;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
  transition: var(--transition);
}

.mobile-menu-btn:hover {
  background: var(--sidebar-bg-hover);
  transform: scale(1.05);
}

.mobile-menu-btn i {
  font-size: 20px;
}
</style>

<button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="القائمة">
  <i class="fa-solid fa-bars"></i>
</button>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="app-sidebar" id="appSidebar" dir="rtl">
  <div class="sidebar-header">
    <a href="<?php echo htmlspecialchars(LIVE_ROOT_URL.'stream_manager.php?view=settings', ENT_QUOTES, 'UTF-8'); ?>" class="sidebar-brand">
      <div class="sidebar-logo">
        <i class="fa-solid fa-video"></i>
      </div>
      <span class="sidebar-brand-text"><?php echo htmlspecialchars($brandTitle, ENT_QUOTES, 'UTF-8'); ?></span>
    </a>
    <button class="sidebar-toggle" id="sidebarToggle" aria-label="طي/إظهار القائمة">
      <i class="fa-solid fa-chevron-left"></i>
    </button>
  </div>

  <nav class="sidebar-nav">
    <ul class="sidebar-menu">
      <li class="sidebar-menu-item">
        <a href="<?php echo htmlspecialchars(LIVE_ROOT_URL.'stream_manager.php?view=stats', ENT_QUOTES, 'UTF-8'); ?>"
           class="sidebar-menu-link <?php echo ($active === 'stats') ? 'active' : ''; ?>">
          <span class="sidebar-menu-icon">
            <i class="fa-solid fa-chart-line"></i>
          </span>
          <span class="sidebar-menu-text">إحصائيات البث</span>
        </a>
      </li>
      <li class="sidebar-menu-item">
        <a href="<?php echo htmlspecialchars(LIVE_ROOT_URL.'stream_manager.php?view=settings', ENT_QUOTES, 'UTF-8'); ?>"
           class="sidebar-menu-link <?php echo ($active === 'settings') ? 'active' : ''; ?>">
          <span class="sidebar-menu-icon">
            <i class="fa-solid fa-sliders"></i>
          </span>
          <span class="sidebar-menu-text">إعدادات البث</span>
        </a>
      </li>
      <li class="sidebar-menu-item">
        <a href="<?php echo htmlspecialchars(LIVE_ROOT_URL.'stream_manager.php?view=create', ENT_QUOTES, 'UTF-8'); ?>"
           class="sidebar-menu-link <?php echo ($active === 'create') ? 'active' : ''; ?>">
          <span class="sidebar-menu-icon">
            <i class="fa-solid fa-circle-plus"></i>
          </span>
          <span class="sidebar-menu-text">إنشاء قناة جديدة</span>
        </a>
      </li>
      <li class="sidebar-menu-item">
        <a href="<?php echo htmlspecialchars(LIVE_ROOT_URL.'stream_manager.php?view=paths', ENT_QUOTES, 'UTF-8'); ?>"
           class="sidebar-menu-link <?php echo ($active === 'paths') ? 'active' : ''; ?>">
          <span class="sidebar-menu-icon">
            <i class="fa-solid fa-sitemap"></i>
          </span>
          <span class="sidebar-menu-text">مسارات البرامج</span>
        </a>
      </li>
      <li class="sidebar-menu-item">
        <a href="<?php echo htmlspecialchars(LIVE_ROOT_URL.'stream_manager.php?view=channels', ENT_QUOTES, 'UTF-8'); ?>"
           class="sidebar-menu-link <?php echo ($active === 'channels') ? 'active' : ''; ?>">
          <span class="sidebar-menu-icon">
            <i class="fa-solid fa-tower-broadcast"></i>
          </span>
          <span class="sidebar-menu-text">القنوات العاملة</span>
        </a>
      </li>
      <li class="sidebar-menu-item">
        <a href="<?php echo htmlspecialchars(LIVE_ROOT_URL.'stream_manager.php?view=logs', ENT_QUOTES, 'UTF-8'); ?>"
           class="sidebar-menu-link <?php echo ($active === 'logs') ? 'active' : ''; ?>">
          <span class="sidebar-menu-icon">
            <i class="fa-solid fa-file-lines"></i>
          </span>
          <span class="sidebar-menu-text">السجلات</span>
        </a>
      </li>
      <li class="sidebar-menu-item">
        <a href="<?php echo htmlspecialchars(LIVE_ROOT_URL.'../manager/index.php', ENT_QUOTES, 'UTF-8'); ?>"
           class="sidebar-menu-link">
          <span class="sidebar-menu-icon">
            <i class="fa-solid fa-arrow-right"></i>
          </span>
          <span class="sidebar-menu-text">لوحة التحكم</span>
        </a>
      </li>
    </ul>
  </nav>

  <div class="sidebar-footer">
    <a href="<?php echo htmlspecialchars(LIVE_ROOT_URL.'auth/logout.php', ENT_QUOTES, 'UTF-8'); ?>" class="sidebar-footer-link">
      <span class="sidebar-menu-icon">
        <i class="fa-solid fa-right-from-bracket"></i>
      </span>
      <span class="sidebar-menu-text">تسجيل الخروج</span>
    </a>
  </div>
</aside>

<div class="main-content-wrapper" id="mainContentWrapper">

<script>
(function() {
  'use strict';
  
  const sidebar = document.getElementById('appSidebar');
  const toggleBtn = document.getElementById('sidebarToggle');
  const mobileMenuBtn = document.getElementById('mobileMenuBtn');
  const overlay = document.getElementById('sidebarOverlay');
  
  if (toggleBtn) {
    toggleBtn.addEventListener('click', function() {
      sidebar.classList.toggle('collapsed');
      localStorage.setItem('liveSidebarCollapsed', sidebar.classList.contains('collapsed'));
    });
  }
  
  if (mobileMenuBtn) {
    mobileMenuBtn.addEventListener('click', function() {
      sidebar.classList.toggle('mobile-open');
      overlay.classList.toggle('active');
      document.body.style.overflow = sidebar.classList.contains('mobile-open') ? 'hidden' : '';
    });
  }
  
  if (overlay) {
    overlay.addEventListener('click', function() {
      sidebar.classList.remove('mobile-open');
      overlay.classList.remove('active');
      document.body.style.overflow = '';
    });
  }
  
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && window.innerWidth <= 1024) {
      sidebar.classList.remove('mobile-open');
      overlay.classList.remove('active');
      document.body.style.overflow = '';
    }
  });
  
  if (localStorage.getItem('liveSidebarCollapsed') === 'true' && window.innerWidth > 1024) {
    sidebar.classList.add('collapsed');
  }
  
  if (toggleBtn) {
    const updateToggleIcon = function() {
      const icon = toggleBtn.querySelector('i');
      if (sidebar.classList.contains('collapsed')) {
        icon.className = 'fa-solid fa-chevron-right';
      } else {
        icon.className = 'fa-solid fa-chevron-left';
      }
    };
    
    const observer = new MutationObserver(updateToggleIcon);
    observer.observe(sidebar, { attributes: true, attributeFilter: ['class'] });
    updateToggleIcon();
  }
  
  if (window.innerWidth <= 1024) {
    const links = sidebar.querySelectorAll('.sidebar-menu-link, .sidebar-footer-link');
    links.forEach(link => {
      link.addEventListener('click', function() {
        sidebar.classList.remove('mobile-open');
        overlay.classList.remove('active');
        document.body.style.overflow = '';
      });
    });
  }
})();
</script>

<?php endif; ?>


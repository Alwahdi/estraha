<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class ThemesController
{
    private $db;
    private $presets;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (empty($_SESSION['admin_logged_in'])) {
            header('Location: /estraha/public/admin/login');
            exit;
        }
        $this->db = Database::getInstance()->getConnection();
        
        $presetsPath = __DIR__ . '/../../Config/theme_presets.php';
        if (file_exists($presetsPath)) {
            $this->presets = require $presetsPath;
        } else {
            $this->presets = [];
        }
    }

    /**
     * Themes List + Detailed Configuration
     */
    public function index(Request $request, Response $response)
    {
        $themes = $this->db->query("SELECT * FROM themes ORDER BY is_active DESC, name ASC")->fetchAll();
        $activeTheme = $this->db->query("SELECT * FROM themes WHERE is_active = 1 LIMIT 1")->fetch();

        // If no active theme, use the first one or a default
        if (!$activeTheme && !empty($themes)) {
            $activeTheme = $themes[0];
        }

        return View::render('admin/themes', [
            'themes' => $themes,
            'activeTheme' => $activeTheme,
            'presets' => $this->presets,
            'defaults' => $this->getDefaultConfig(),
            'saved' => isset($_GET['saved']),
            'error' => $_GET['error'] ?? null,
        ]);
    }

    /**
     * Activate Theme
     */
    public function activate(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) {
            $response->redirect('/estraha/public/admin/themes');
            return;
        }

        // Deactivate all, then activate selected
        $this->db->exec("UPDATE themes SET is_active = 0");
        $this->db->prepare("UPDATE themes SET is_active = 1, updated_at = datetime('now','localtime') WHERE id = ?")->execute([$id]);

        // Also update settings
        $themeStmt = $this->db->prepare("SELECT name FROM themes WHERE id = ?");
        $themeStmt->execute([$id]);
        $theme = $themeStmt->fetch();
        if ($theme) {
            $this->db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('active_theme', ?)")->execute([$theme['name']]);
        }

        $this->logAction('theme_activate', "Activated theme ID: $id");
        $response->redirect('/estraha/public/admin/themes?saved=1');
    }

    /**
     * Save/Update Theme Configuration
     */
    public function add(Request $request, Response $response)
    {
        if ($request->getMethod() !== 'post') {
            $response->redirect('/estraha/public/admin/themes');
            return;
        }

        $data = $request->getBody();
        $name = trim($data['name'] ?? '');
        $id = intval($data['id'] ?? 0);
        $preset = $data['preset'] ?? 'custom';

        if (empty($name)) {
            $response->redirect('/estraha/public/admin/themes?error=' . urlencode('اسم الثيم مطلوب'));
            return;
        }

        // Build comprehensive config JSON
        $config = [
            'preset' => $preset,
            'colors' => [
                'background' => $data['background'] ?? '#0b1020',
                'surface'    => $data['surface'] ?? '#131a2a',
                'primary'    => $data['primary'] ?? '#3b82f6',
                'secondary'  => $data['secondary'] ?? '#6366f1',
                'accent'     => $data['accent'] ?? '#22d3ee',
                'border'     => $data['border'] ?? '#1f2a44',
                'hover'      => $data['hover'] ?? '#1a2238',
                'focus'      => $data['focus'] ?? '#93c5fd',
                'text_main'  => $data['text_main'] ?? '#f8fafc',
                'text_muted' => $data['text_muted'] ?? '#cbd5e1',
            ],
            'direction' => [
                'site'    => $data['dir_site'] ?? 'rtl',
                'files'   => $data['dir_files'] ?? 'auto',
                'folders' => $data['dir_folders'] ?? 'auto',
            ],
            'align' => [
                'titles'      => $data['align_titles'] ?? 'auto',
                'files'       => $data['align_files'] ?? 'auto',
                'folders'     => $data['align_folders'] ?? 'auto',
                'description' => $data['align_description'] ?? 'auto',
            ],
            'font' => [
                'family'  => $data['font_family'] ?? 'Tajawal',
                'weights' => $data['font_weights'] ?? '400,700',
            ],
            'logo' => [
                'url'       => $data['logo_url'] ?? '',
                'height'    => $data['logo_height'] ?? '40px',
                'text'      => $data['logo_text'] ?? '',
                'show_text' => isset($data['logo_show_text']) ? 1 : 0,
            ],
            'design' => [
                'radius'          => $data['design_radius'] ?? 'lg',
                'button_style'    => $data['design_button_style'] ?? 'gradient',
                'container_width' => $data['design_container_width'] ?? 'full',
            ],
            'hero' => [
                'enabled'      => isset($data['hero_enabled']) ? 1 : 0,
                'show_bg'      => isset($data['hero_show_bg']) ? 1 : 0,
                'show_content' => isset($data['hero_show_content']) ? 1 : 0,
                'height'       => $data['hero_height'] ?? '70vh',
            ]
        ];

        $configJson = json_encode($config, JSON_UNESCAPED_UNICODE);

        if ($id > 0) {
            // Update existing
            $this->db->prepare("UPDATE themes SET name = ?, config = ?, updated_at = datetime('now','localtime') WHERE id = ?")
                ->execute([$name, $configJson, $id]);
            $this->logAction('theme_update', "Updated theme: $name (ID: $id)");
        } else {
            // Insert new
            $this->db->prepare("INSERT INTO themes (name, config, is_active) VALUES (?, ?, 0)")
                ->execute([$name, $configJson]);
            $this->logAction('theme_add', "Added new theme: $name");
        }

        $response->redirect('/estraha/public/admin/themes?saved=1');
    }

    /**
     * Delete Theme (cannot delete active)
     */
    public function delete(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id > 0) {
            $check = $this->db->prepare("SELECT is_active FROM themes WHERE id = ?");
            $check->execute([$id]);
            $theme = $check->fetch();
            if ($theme && !$theme['is_active']) {
                $this->db->prepare("DELETE FROM themes WHERE id = ?")->execute([$id]);
                $this->logAction('theme_delete', "Deleted theme ID: $id");
            }
        }
        $response->redirect('/estraha/public/admin/themes?saved=1');
    }

    private function getDefaultConfig()
    {
        return [
            'preset' => 'custom',
            'colors' => [
                'background' => '#0b1020',
                'surface'    => '#131a2a',
                'primary'    => '#3b82f6',
                'secondary'  => '#6366f1',
                'accent'     => '#22d3ee',
                'border'     => '#1f2a44',
                'hover'      => '#1a2238',
                'focus'      => '#93c5fd',
                'text_main'  => '#f8fafc',
                'text_muted' => '#cbd5e1',
            ],
            'direction' => ['site' => 'rtl', 'files' => 'auto', 'folders' => 'auto'],
            'align' => ['titles' => 'auto', 'files' => 'auto', 'folders' => 'auto', 'description' => 'auto'],
            'font' => ['family' => 'Tajawal', 'weights' => '400,700'],
            'logo' => ['url' => '', 'height' => '40px', 'text' => 'مكتبة الوسائط', 'show_text' => 1],
            'design' => ['radius' => 'lg', 'button_style' => 'gradient', 'container_width' => 'full'],
            'hero' => ['enabled' => 1, 'show_bg' => 1, 'show_content' => 1, 'height' => '70vh']
        ];
    }

    private function logAction($action, $details)
    {
        $this->db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)")
            ->execute([$_SESSION['admin_id'] ?? 0, $action, $details, $_SERVER['REMOTE_ADDR'] ?? '']);
    }
}

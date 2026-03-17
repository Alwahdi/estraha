<?php
declare(strict_types=1);

/**
 * Theme Loader - Centralized Theme Engine (Client)
 * - Loads settings once per request
 * - Sanitizes inputs and prevents CSS injection
 * - Provides CSS variables and performance-friendly head output
 */

if (!defined('THEME_LOADER_INCLUDED')) {
    define('THEME_LOADER_INCLUDED', true);

    /**
     * Default configuration (fallback-safe).
     */
    function theme_default_config(): array
    {
        return [
            'version' => 1,
            'schema_version' => 1,
            'updated_at' => gmdate('c'),
            'scope' => 'global',
            'current' => [
                'preset' => 'blue-modern',
                'colors' => [],
                'direction' => [
                    'site' => 'rtl',
                    'files' => 'ltr',
                    'folders' => 'auto',
                ],
                'align' => [
                    'titles' => 'auto',
                    'files' => 'center',
                    'folders' => 'auto',
                    'description' => 'auto',
                ],
                'font_sizes' => [
                    'files' => 14,
                    'folders' => 15,
                ],
                'shadow' => [
                    'mode' => 'none',
                    'offset_x' => 0,
                    'offset_y' => 1,
                    'blur' => 2,
                    'opacity' => 0.35,
                ],
                'font' => [
                    'family' => 'Tajawal',
                    'weights' => '300;400;500;700;800;900',
                    'source' => 'google',
                ],
                'auto_dark' => [
                    'enabled' => true,
                    'preset' => 'pure-black',
                ],
                'logo' => [
                    'url' => '',
                    'height' => '40px',
                    'text' => 'الموقع', // Fallback text
                    'show_text' => true // Show text alongside logo?
                ],
                'design' => [
                    'radius' => 'lg', // none, sm, md, lg, xl, full
                    'button_style' => 'gradient', // flat, gradient, glass, outline
                    'container_width' => 'full', // full, boxed, wide
                ],
                'disabled' => [
                    'shadow' => false,
                    'alignment' => false,
                    'direction' => false,
                ],
            ],
            'presets' => [
                'blue-modern' => [
                    'name' => 'الأزرق العصري',
                    'colors' => [
                        'background' => '#0b1020',
                        'surface' => '#131a2a',
                        'primary' => '#3b82f6',
                        'secondary' => '#6366f1',
                        'accent' => '#22d3ee',
                        'border' => '#1f2a44',
                        'hover' => '#1a2238',
                        'focus' => '#93c5fd',
                        'text_main' => '#f8fafc',
                        'text_muted' => '#cbd5e1',
                    ],
                    'design' => [
                        'radius' => 'lg',
                        'button_style' => 'gradient',
                        'container_width' => 'full',
                    ],
                ],
                'dark-green' => [
                    'name' => 'الأخضر الداكن',
                    'colors' => [
                        'background' => '#0b1b14',
                        'surface' => '#10261c',
                        'primary' => '#16a34a',
                        'secondary' => '#22c55e',
                        'accent' => '#86efac',
                        'border' => '#1f3a2b',
                        'hover' => '#163122',
                        'focus' => '#86efac',
                        'text_main' => '#f0fdf4',
                        'text_muted' => '#bbf7d0',
                    ],
                    'design' => [
                        'radius' => 'md',
                        'button_style' => 'flat',
                        'container_width' => 'boxed',
                    ],
                ],
                'dark-brown' => [
                    'name' => 'البني الداكن',
                    'colors' => [
                        'background' => '#1a120c',
                        'surface' => '#24170f',
                        'primary' => '#b45309',
                        'secondary' => '#d97706',
                        'accent' => '#f59e0b',
                        'border' => '#3b2716',
                        'hover' => '#2f1f13',
                        'focus' => '#fbbf24',
                        'text_main' => '#fff7ed',
                        'text_muted' => '#fed7aa',
                    ],
                    'design' => [
                        'radius' => 'sm',
                        'button_style' => 'outline',
                        'container_width' => 'wide',
                    ],
                ],
                'pure-black' => [
                    'name' => 'أسود خالص',
                    'colors' => [
                        'background' => '#000000',
                        'surface' => '#0b0b0b',
                        'primary' => '#e11d48',
                        'secondary' => '#9333ea',
                        'accent' => '#f97316',
                        'border' => '#1f1f1f',
                        'hover' => '#111111',
                        'focus' => '#f97316',
                        'text_main' => '#f8fafc',
                        'text_muted' => '#94a3b8',
                    ],
                    'design' => [
                        'radius' => 'none',
                        'button_style' => 'flat',
                        'container_width' => 'full',
                    ],
                ],
                'clean-white' => [
                    'name' => 'أبيض نظيف',
                    'colors' => [
                        'background' => '#f8fafc',
                        'surface' => '#ffffff',
                        'primary' => '#2563eb',
                        'secondary' => '#4f46e5',
                        'accent' => '#0ea5e9',
                        'border' => '#e2e8f0',
                        'hover' => '#f1f5f9',
                        'focus' => '#93c5fd',
                        'text_main' => '#0f172a',
                        'text_muted' => '#475569',
                    ],
                    'design' => [
                        'radius' => 'lg',
                        'button_style' => 'glass',
                        'container_width' => 'boxed',
                    ],
                ],
                'ocean-night' => [
                    'name' => 'ليلة المحيط',
                    'colors' => [
                        'background' => '#071a2c', // Deep ocean navy
                        'surface' => '#0b2238', // Slightly lighter ocean blue
                        'primary' => '#0ea5e9', // Sky blue
                        'secondary' => '#22d3ee', // Cyan
                        'accent' => '#38bdf8', // Light sky blue
                        'border' => '#12314e',
                        'hover' => '#0f2a44',
                        'focus' => '#7dd3fc',
                        'text_main' => '#e0f2fe',
                        'text_muted' => '#bae6fd',
                    ],
                    'design' => [
                        'radius' => 'xl',
                        'button_style' => 'gradient',
                        'container_width' => 'wide',
                    ],
                ],
                'sunset-glow' => [
                    'name' => 'توهّج الغروب',
                    'colors' => [
                        'background' => '#1b0f1a', // Dark purple-black
                        'surface' => '#261124',
                        'primary' => '#f97316', // Orange
                        'secondary' => '#f43f5e', // Rose
                        'accent' => '#fb7185', // Soft pink
                        'border' => '#3b1b2f',
                        'hover' => '#2f1530',
                        'focus' => '#fdba74',
                        'text_main' => '#fff7ed',
                        'text_muted' => '#fecdd3',
                    ],
                    'design' => [
                        'radius' => 'full',
                        'button_style' => 'gradient',
                        'container_width' => 'full',
                    ],
                ],
                'emerald-glass' => [
                    'name' => 'زمردي زجاجي',
                    'colors' => [
                        'background' => '#0b1f1b',
                        'surface' => '#102a25',
                        'primary' => '#10b981',
                        'secondary' => '#34d399',
                        'accent' => '#6ee7b7',
                        'border' => '#1b3b34',
                        'hover' => '#15332c',
                        'focus' => '#a7f3d0',
                        'text_main' => '#ecfdf5',
                        'text_muted' => '#bbf7d0',
                    ],
                    'design' => [
                        'radius' => 'md',
                        'button_style' => 'glass',
                        'container_width' => 'boxed',
                    ],
                ],
                'royal-purple' => [
                    'name' => 'بنفسجي ملكي',
                    'colors' => [
                        'background' => '#140b2d',
                        'surface' => '#1b1038',
                        'primary' => '#8b5cf6',
                        'secondary' => '#a855f7',
                        'accent' => '#c084fc',
                        'border' => '#2b1850',
                        'hover' => '#221241',
                        'focus' => '#ddd6fe',
                        'text_main' => '#f5f3ff',
                        'text_muted' => '#ddd6fe',
                    ],
                    'design' => [
                        'radius' => 'lg',
                        'button_style' => 'gradient',
                        'container_width' => 'wide',
                    ],
                ],
                'graphite' => [
                    'name' => 'غرافيت',
                    'colors' => [
                        'background' => '#0f1115',
                        'surface' => '#171a21',
                        'primary' => '#64748b',
                        'secondary' => '#94a3b8',
                        'accent' => '#e2e8f0',
                        'border' => '#2b3240',
                        'hover' => '#1c2029',
                        'focus' => '#cbd5f5',
                        'text_main' => '#f8fafc',
                        'text_muted' => '#cbd5e1',
                    ],
                    'design' => [
                        'radius' => 'sm',
                        'button_style' => 'flat',
                        'container_width' => 'boxed',
                    ],
                ],
                'mint-cream' => [
                    'name' => 'نعناع كريمي',
                    'colors' => [
                        'background' => '#f0fdfa',
                        'surface' => '#ffffff',
                        'primary' => '#0f766e',
                        'secondary' => '#14b8a6',
                        'accent' => '#2dd4bf',
                        'border' => '#ccfbf1',
                        'hover' => '#ecfeff',
                        'focus' => '#99f6e4',
                        'text_main' => '#134e4a',
                        'text_muted' => '#0f766e',
                    ],
                    'design' => [
                        'radius' => 'xl',
                        'button_style' => 'glass',
                        'container_width' => 'boxed',
                    ],
                ],
                'new-year-night' => [
                    'name' => 'ليلة رأس السنة',
                    'colors' => [
                        'background' => '#0b0f1a',
                        'surface' => '#121826',
                        'primary' => '#fbbf24',
                        'secondary' => '#f59e0b',
                        'accent' => '#38bdf8',
                        'border' => '#1f2a44',
                        'hover' => '#162033',
                        'focus' => '#fde68a',
                        'text_main' => '#f8fafc',
                        'text_muted' => '#cbd5e1',
                    ],
                    'design' => [
                        'radius' => 'lg',
                        'button_style' => 'gradient',
                        'container_width' => 'full',
                    ],
                    'effects' => [
                        'snow' => true,
                        'snow_opacity' => 0.4,
                    ],
                ],
                'new-year-gold' => [
                    'name' => 'ذهبي رأس السنة',
                    'colors' => [
                        'background' => '#120f0a',
                        'surface' => '#1a150e',
                        'primary' => '#f59e0b',
                        'secondary' => '#fbbf24',
                        'accent' => '#f97316',
                        'border' => '#2b2217',
                        'hover' => '#221a12',
                        'focus' => '#fde68a',
                        'text_main' => '#fff7ed',
                        'text_muted' => '#fed7aa',
                    ],
                    'design' => [
                        'radius' => 'lg',
                        'button_style' => 'gradient',
                        'container_width' => 'full',
                    ],
                    'effects' => [
                        'snow' => true,
                        'snow_opacity' => 0.35,
                    ],
                ],
                'ramadan-kareem' => [
                    'name' => 'رمضان كريم',
                    'colors' => [
                        'background' => '#020617',
                        'surface' => '#0F172A',
                        'primary' => '#D4AF37',
                        'secondary' => '#C5A059',
                        'accent' => '#FFD700',
                        'border' => '#1E293B',
                        'hover' => '#111B2E',
                        'focus' => '#EAD69E',
                        'text_main' => '#f8fafc',
                        'text_muted' => '#EAD69E',
                    ],
                    'design' => [
                        'radius' => 'xl',
                        'button_style' => 'gradient',
                        'container_width' => 'wide',
                    ],
                    'effects' => [
                        'ramadan' => true,
                        'ramadan_opacity' => 0.35,
                        'ramadan_banner' => true,
                    ],
                ],
                'ramadan-kareem-2' => [
                    'name' => 'رمضان كريم 2',
                    'colors' => [
                        'background' => '#020617',
                        'surface' => '#0F172A',
                        'primary' => '#FBBF24',
                        'secondary' => '#C5A059',
                        'accent' => '#FBBF24',
                        'border' => '#1E293B',
                        'hover' => '#111B2E',
                        'focus' => '#EAD69E',
                        'text_main' => '#f8fafc',
                        'text_muted' => '#EAD69E',
                    ],
                    'design' => [
                        'radius' => 'xl',
                        'button_style' => 'gradient',
                        'container_width' => 'wide',
                    ],
                    'effects' => [
                        'ramadan2' => true,
                        'ramadan2_opacity' => 0.9,
                    ],
                ],
                'neon-cyan' => [
                    'name' => 'نيون سماوي',
                    'colors' => [
                        'background' => '#05060a',
                        'surface' => '#0b0f17',
                        'primary' => '#00f5ff',
                        'secondary' => '#00d4ff',
                        'accent' => '#22e3ff',
                        'border' => '#153042',
                        'hover' => '#0f1a2a',
                        'focus' => '#7df9ff',
                        'text_main' => '#e6fbff',
                        'text_muted' => '#b6f5ff',
                    ],
                    'design' => [
                        'radius' => 'md',
                        'button_style' => 'glass',
                        'container_width' => 'full',
                    ],
                ],
                'neon-purple' => [
                    'name' => 'نيون بنفسجي',
                    'colors' => [
                        'background' => '#08040f',
                        'surface' => '#120a1f',
                        'primary' => '#a855f7',
                        'secondary' => '#d946ef',
                        'accent' => '#f0abfc',
                        'border' => '#2b1540',
                        'hover' => '#1a0f2a',
                        'focus' => '#f5d0fe',
                        'text_main' => '#faf5ff',
                        'text_muted' => '#e9d5ff',
                    ],
                    'design' => [
                        'radius' => 'lg',
                        'button_style' => 'gradient',
                        'container_width' => 'boxed',
                    ],
                ],
                'neon-pink' => [
                    'name' => 'نيون وردي',
                    'colors' => [
                        'background' => '#0b0509',
                        'surface' => '#180a12',
                        'primary' => '#ff2dd4',
                        'secondary' => '#fb7185',
                        'accent' => '#f9a8d4',
                        'border' => '#351326',
                        'hover' => '#1f0d18',
                        'focus' => '#fecdd3',
                        'text_main' => '#fff0f6',
                        'text_muted' => '#fecdd3',
                    ],
                    'design' => [
                        'radius' => 'full',
                        'button_style' => 'gradient',
                        'container_width' => 'full',
                    ],
                ],
                'neon-green' => [
                    'name' => 'نيون أخضر',
                    'colors' => [
                        'background' => '#050a06',
                        'surface' => '#0b140d',
                        'primary' => '#22ff88',
                        'secondary' => '#10b981',
                        'accent' => '#6ee7b7',
                        'border' => '#173622',
                        'hover' => '#0f1f15',
                        'focus' => '#bbf7d0',
                        'text_main' => '#ecfdf5',
                        'text_muted' => '#bbf7d0',
                    ],
                    'design' => [
                        'radius' => 'none',
                        'button_style' => 'flat',
                        'container_width' => 'wide',
                    ],
                ],
            ],
        ];
    }

    function theme_config_path(): string
    {
        return __DIR__ . DIRECTORY_SEPARATOR . 'themes.json';
    }

    /**
     * Load config once per request with fallback.
     */
    function theme_load_config(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $defaults = theme_default_config();
        $path = theme_config_path();
        if (!file_exists($path)) {
            $cache = $defaults;
            return $cache;
        }

        $raw = @file_get_contents($path);
        if ($raw === false) {
            $cache = $defaults;
            return $cache;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $cache = $defaults;
            return $cache;
        }

        $merged = array_replace_recursive($defaults, $data);
        $merged = theme_sanitize_config($merged, $defaults);
        $cache = $merged;

        return $cache;
    }

    /**
     * Save config safely (atomic write).
     */
    function theme_save_config(array $config): bool
    {
        $path = theme_config_path();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $config['updated_at'] = gmdate('c');
        $encoded = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($encoded)) {
            return false;
        }

        $tmp = $path . '.tmp';
        if (@file_put_contents($tmp, $encoded, LOCK_EX) === false) {
            return false;
        }
        return @rename($tmp, $path);
    }

    function theme_get_presets(): array
    {
        $config = theme_load_config();
        return $config['presets'] ?? [];
    }

    function theme_get_font_options(): array
    {
        return [
            'Tajawal' => [
                'family' => 'Tajawal',
                'weights' => '300;400;500;700;800;900',
                'source' => 'google',
                'stack' => "Tajawal, 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
            'Cairo' => [
                'family' => 'Cairo',
                'weights' => '300;400;500;600;700;800;900',
                'source' => 'google',
                'stack' => "Cairo, 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
            'Almarai' => [
                'family' => 'Almarai',
                'weights' => '300;400;700;800',
                'source' => 'google',
                'stack' => "Almarai, 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
            'Changa' => [
                'family' => 'Changa',
                'weights' => '300;400;500;600;700;800',
                'source' => 'google',
                'stack' => "Changa, 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
            'Amiri' => [
                'family' => 'Amiri',
                'weights' => '400;700',
                'source' => 'google',
                'stack' => "Amiri, 'Times New Roman', serif",
            ],
            'Lemonada' => [
                'family' => 'Lemonada',
                'weights' => '300;400;500;600;700',
                'source' => 'google',
                'stack' => "Lemonada, 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
            'Reem Kufi' => [
                'family' => 'Reem Kufi',
                'weights' => '400;500;600;700',
                'source' => 'google',
                'stack' => "'Reem Kufi', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
            'Noto Kufi Arabic' => [
                'family' => 'Noto Kufi Arabic',
                'weights' => '300;400;500;600;700',
                'source' => 'google',
                'stack' => "'Noto Kufi Arabic', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
            'Inter' => [
                'family' => 'Inter',
                'weights' => '300;400;500;600;700;800',
                'source' => 'google',
                'stack' => "Inter, 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
            'Roboto' => [
                'family' => 'Roboto',
                'weights' => '300;400;500;700;900',
                'source' => 'google',
                'stack' => "Roboto, 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
            'System UI' => [
                'family' => 'System UI',
                'weights' => '',
                'source' => 'system',
                'stack' => "'Segoe UI', Tahoma, Geneva, Verdana, sans-serif",
            ],
        ];
    }

    function theme_sanitize_config(array $config, array $defaults): array
    {
        $config['version'] = (int)($config['version'] ?? $defaults['version']);
        $config['schema_version'] = (int)($config['schema_version'] ?? $defaults['schema_version']);
        $config['scope'] = ($config['scope'] ?? $defaults['scope']) === 'global' ? 'global' : 'global';

        $presets = $defaults['presets'];
        if (isset($config['presets']) && is_array($config['presets'])) {
            foreach ($config['presets'] as $slug => $preset) {
                if (!is_array($preset)) {
                    continue;
                }
                $presetName = is_string($preset['name'] ?? null) ? $preset['name'] : ($presets[$slug]['name'] ?? $slug);
                $colors = $preset['colors'] ?? [];
                $presets[$slug] = [
                    'name' => $presetName,
                    'colors' => theme_sanitize_colors($colors, $presets[$slug]['colors'] ?? []),
                    'design' => $preset['design'] ?? $presets[$slug]['design'] ?? [],
                ];
            }
        }
        $config['presets'] = $presets;

        $config['current'] = theme_sanitize_settings($config['current'] ?? [], $defaults['current'], $presets);

        return $config;
    }

    function theme_sanitize_settings(array $input, array $defaults, array $presets): array
    {
        $output = $defaults;
        $preset = is_string($input['preset'] ?? null) ? $input['preset'] : $defaults['preset'];
        if (!isset($presets[$preset]) && $preset !== 'custom') {
            $preset = $defaults['preset'];
        }
        $output['preset'] = $preset;

        $output['colors'] = theme_sanitize_colors($input['colors'] ?? [], $defaults['colors'] ?? []);

        $direction = $input['direction'] ?? [];
        $output['direction'] = [
            'site' => theme_validate_direction($direction['site'] ?? $defaults['direction']['site']),
            'files' => theme_validate_direction($direction['files'] ?? $defaults['direction']['files']),
            'folders' => theme_validate_direction($direction['folders'] ?? $defaults['direction']['folders']),
        ];

        $align = $input['align'] ?? [];
        $output['align'] = [
            'titles' => theme_validate_align($align['titles'] ?? $defaults['align']['titles']),
            'files' => theme_validate_align($align['files'] ?? $defaults['align']['files']),
            'folders' => theme_validate_align($align['folders'] ?? $defaults['align']['folders']),
            'description' => theme_validate_align($align['description'] ?? $defaults['align']['description']),
        ];

        $fontSizes = $input['font_sizes'] ?? [];
        $output['font_sizes'] = [
            'files' => theme_clamp_float($fontSizes['files'] ?? $defaults['font_sizes']['files'], 10, 32),
            'folders' => theme_clamp_float($fontSizes['folders'] ?? $defaults['font_sizes']['folders'], 10, 32),
        ];

        $shadow = $input['shadow'] ?? [];
        $output['shadow'] = [
            'mode' => theme_validate_shadow_mode($shadow['mode'] ?? $defaults['shadow']['mode']),
            'offset_x' => theme_clamp_float($shadow['offset_x'] ?? $defaults['shadow']['offset_x'], -5, 5),
            'offset_y' => theme_clamp_float($shadow['offset_y'] ?? $defaults['shadow']['offset_y'], -5, 5),
            'blur' => theme_clamp_float($shadow['blur'] ?? $defaults['shadow']['blur'], 0, 10),
            'opacity' => theme_clamp_float($shadow['opacity'] ?? $defaults['shadow']['opacity'], 0.05, 0.6),
        ];

        $font = $input['font'] ?? [];
        $fonts = theme_get_font_options();
        $family = is_string($font['family'] ?? null) ? $font['family'] : $defaults['font']['family'];
        if (!isset($fonts[$family])) {
            $family = $defaults['font']['family'];
        }
        $output['font'] = [
            'family' => $family,
            'weights' => is_string($font['weights'] ?? null) ? $font['weights'] : ($fonts[$family]['weights'] ?? $defaults['font']['weights']),
            'source' => $fonts[$family]['source'] ?? $defaults['font']['source'],
        ];

        $autoDark = $input['auto_dark'] ?? [];
        $presetKey = is_string($autoDark['preset'] ?? null) ? $autoDark['preset'] : $defaults['auto_dark']['preset'];
        if (!isset($presets[$presetKey])) {
            $presetKey = $defaults['auto_dark']['preset'];
        }
        $output['auto_dark'] = [
            'enabled' => filter_var($autoDark['enabled'] ?? $defaults['auto_dark']['enabled'], FILTER_VALIDATE_BOOLEAN),
            'preset' => $presetKey,
        ];

        $disabled = $input['disabled'] ?? [];
        $output['disabled'] = [
            'shadow' => filter_var($disabled['shadow'] ?? $defaults['disabled']['shadow'], FILTER_VALIDATE_BOOLEAN),
            'alignment' => filter_var($disabled['alignment'] ?? $defaults['disabled']['alignment'], FILTER_VALIDATE_BOOLEAN),
            'direction' => filter_var($disabled['direction'] ?? $defaults['disabled']['direction'], FILTER_VALIDATE_BOOLEAN),
        ];

        $design = $input['design'] ?? [];
        $output['design'] = [
            'radius' => theme_validate_radius_key((string)($design['radius'] ?? $defaults['design']['radius'])),
            'button_style' => theme_validate_button_style((string)($design['button_style'] ?? $defaults['design']['button_style'])),
            'container_width' => theme_validate_container_width((string)($design['container_width'] ?? $defaults['design']['container_width'])),
        ];

        $logo = $input['logo'] ?? [];
        $output['logo'] = [
            'url' => filter_var($logo['url'] ?? '', FILTER_SANITIZE_URL),
            'height' => (string)($logo['height'] ?? $defaults['logo']['height']),
            'text' => (string)($logo['text'] ?? $defaults['logo']['text']),
            'show_text' => filter_var($logo['show_text'] ?? $defaults['logo']['show_text'], FILTER_VALIDATE_BOOLEAN),
        ];

        return $output;
    }

    function theme_sanitize_colors(array $input, array $defaults): array
    {
        $keys = ['background', 'surface', 'primary', 'secondary', 'accent', 'border', 'hover', 'focus', 'text_main', 'text_muted'];
        $output = [];
        foreach ($keys as $key) {
            $value = $input[$key] ?? $defaults[$key] ?? '';
            $output[$key] = theme_sanitize_color((string)$value, (string)($defaults[$key] ?? ''));
        }
        return $output;
    }

    function theme_validate_direction(string $dir): string
    {
        $dir = strtolower(trim($dir));
        if (!in_array($dir, ['rtl', 'ltr', 'auto'], true)) {
            return 'auto';
        }
        return $dir;
    }

    function theme_validate_align(string $align): string
    {
        $align = strtolower(trim($align));
        if (!in_array($align, ['left', 'right', 'center', 'justify', 'auto'], true)) {
            return 'auto';
        }
        return $align;
    }

    function theme_validate_shadow_mode(string $mode): string
    {
        $mode = strtolower(trim($mode));
        if (!in_array($mode, ['none', 'light', 'medium', 'custom'], true)) {
            return 'none';
        }
        return $mode;
    }

    function theme_validate_radius_key(string $key): string
    {
        $key = strtolower(trim($key));
        if (!in_array($key, ['none', 'sm', 'md', 'lg', 'xl', 'full'], true)) {
            return 'lg';
        }
        return $key;
    }

    function theme_validate_button_style(string $style): string
    {
        $style = strtolower(trim($style));
        if (!in_array($style, ['flat', 'gradient', 'glass', 'outline'], true)) {
            return 'gradient';
        }
        return $style;
    }

    function theme_validate_container_width(string $width): string
    {
        $width = strtolower(trim($width));
        if (!in_array($width, ['full', 'boxed', 'wide'], true)) {
            return 'full';
        }
        return $width;
    }

    function theme_clamp_float($value, float $min, float $max): float
    {
        if (!is_numeric($value)) {
            return $min;
        }
        $float = (float)$value;
        if ($float < $min) return $min;
        if ($float > $max) return $max;
        return $float;
    }

    function theme_sanitize_color(string $value, string $fallback = ''): string
    {
        $value = trim($value);
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) {
            return strtolower($value);
        }
        if (preg_match('/^rgba?\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})(?:\s*,\s*(0|1|0?\.\d+))?\s*\)$/', $value, $m)) {
            $r = min(255, (int)$m[1]);
            $g = min(255, (int)$m[2]);
            $b = min(255, (int)$m[3]);
            $a = isset($m[4]) ? max(0.0, min(1.0, (float)$m[4])) : null;
            if ($a === null) {
                return "rgb({$r}, {$g}, {$b})";
            }
            return "rgba({$r}, {$g}, {$b}, {$a})";
        }
        return $fallback !== '' ? $fallback : '#000000';
    }

    function theme_hex_to_rgb(string $hex): array
    {
        $hex = trim($hex);
        if (preg_match('/^rgba?\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})/i', $hex, $m)) {
            return [
                min(255, (int)$m[1]),
                min(255, (int)$m[2]),
                min(255, (int)$m[3]),
            ];
        }
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $int = hexdec($hex);
        return [
            ($int >> 16) & 255,
            ($int >> 8) & 255,
            $int & 255,
        ];
    }

    function theme_rgb_to_hex(int $r, int $g, int $b): string
    {
        return sprintf('#%02x%02x%02x', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
    }

    function theme_luminance(string $hex): float
    {
        [$r, $g, $b] = theme_hex_to_rgb($hex);
        $rgb = [$r / 255, $g / 255, $b / 255];
        foreach ($rgb as $i => $v) {
            $rgb[$i] = $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
        }
        return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
    }

    function theme_is_dark(string $hex): bool
    {
        return theme_luminance($hex) < 0.5;
    }

    function theme_mix(string $hex1, string $hex2, float $ratio): string
    {
        $ratio = max(0.0, min(1.0, $ratio));
        [$r1, $g1, $b1] = theme_hex_to_rgb($hex1);
        [$r2, $g2, $b2] = theme_hex_to_rgb($hex2);
        $r = (int)round($r1 + ($r2 - $r1) * $ratio);
        $g = (int)round($g1 + ($g2 - $g1) * $ratio);
        $b = (int)round($b1 + ($b2 - $b1) * $ratio);
        return theme_rgb_to_hex($r, $g, $b);
    }

    function theme_adjust(string $hex, float $percent): string
    {
        [$r, $g, $b] = theme_hex_to_rgb($hex);
        $adjust = function (int $channel) use ($percent) {
            $delta = (int)round(255 * $percent);
            return max(0, min(255, $channel + $delta));
        };
        return theme_rgb_to_hex($adjust($r), $adjust($g), $adjust($b));
    }

    function theme_rgba(string $hex, float $alpha): string
    {
        [$r, $g, $b] = theme_hex_to_rgb($hex);
        $alpha = max(0.0, min(1.0, $alpha));
        return "rgba({$r}, {$g}, {$b}, {$alpha})";
    }

    function theme_compute_text_colors(array $colors): array
    {
        $bg = $colors['background'];
        $isDark = theme_is_dark($bg);
        $textMain = $colors['text_main'] ?: ($isDark ? '#f8fafc' : '#0f172a');
        $textMuted = $colors['text_muted'] ?: theme_mix($textMain, $bg, $isDark ? 0.35 : 0.45);
        return [
            'text_main' => theme_sanitize_color($textMain, $isDark ? '#f8fafc' : '#0f172a'),
            'text_muted' => theme_sanitize_color($textMuted, $isDark ? '#cbd5e1' : '#475569'),
        ];
    }

    /**
     * Build final active settings.
     */
    function theme_get_active_settings(): array
    {
        $config = theme_load_config();
        $presets = $config['presets'] ?? [];
        $current = $config['current'] ?? [];
        $presetKey = $current['preset'] ?? 'blue-modern';
        $preset = $presets[$presetKey] ?? ($presets['blue-modern'] ?? []);
        $presetColors = $preset['colors'] ?? [];
        $presetEffects = $preset['effects'] ?? [];
        // Enforce seasonal effects for specific presets (independent of stored config)
        if (in_array($presetKey, ['new-year-night', 'new-year-gold'], true)) {
            $presetEffects['snow'] = true;
            if (!isset($presetEffects['snow_opacity'])) {
                $presetEffects['snow_opacity'] = $presetKey === 'new-year-gold' ? 0.35 : 0.4;
            }
        }
        if (in_array($presetKey, ['ramadan-kareem'], true)) {
            $presetEffects['ramadan'] = true;
            if (!isset($presetEffects['ramadan_opacity'])) {
                $presetEffects['ramadan_opacity'] = 0.35;
            }
            if (!isset($presetEffects['ramadan_banner'])) {
                $presetEffects['ramadan_banner'] = true;
            }
        }
        if (in_array($presetKey, ['ramadan-kareem-2'], true)) {
            $presetEffects['ramadan2'] = true;
            if (!isset($presetEffects['ramadan2_opacity'])) {
                $presetEffects['ramadan2_opacity'] = 0.9;
            }
        }

        $colors = $presetColors;
        if (($current['preset'] ?? '') === 'custom') {
            $colors = array_replace($presetColors, $current['colors'] ?? []);
        }

        $colors = theme_sanitize_colors($colors, $presetColors);
        $textColors = theme_compute_text_colors($colors);
        $colors['text_main'] = $textColors['text_main'];
        $colors['text_muted'] = $textColors['text_muted'];

        // Fill missing derived colors
        $colors['border'] = $colors['border'] ?: theme_rgba($colors['primary'], 0.35);
        $colors['hover'] = $colors['hover'] ?: theme_rgba($colors['primary'], 0.12);
        $colors['focus'] = $colors['focus'] ?: theme_rgba($colors['primary'], 0.5);

        $design = $preset['design'] ?? [];
        if (($current['preset'] ?? '') !== 'custom') {
            $design = array_replace($preset['design'] ?? [], $current['design'] ?? []);
        } else {
            $design = $current['design'] ?? $preset['design'] ?? [];
        }

        $settings = $current;
        $settings['colors'] = $colors;
        $settings['design'] = $design;
        $settings['preset_name'] = $preset['name'] ?? $presetKey;
        $settings['effects'] = $presetEffects;

        return $settings;
    }

    /**
     * Build CSS variables from settings.
     */
    function theme_build_css_vars(array $settings, bool $colorsOnly = false): string
    {
        $colors = $settings['colors'] ?? [];
        $background = $colors['background'] ?? '#0b1020';
        $surface = $colors['surface'] ?? '#131a2a';
        $primary = $colors['primary'] ?? '#3b82f6';
        $secondary = $colors['secondary'] ?? '#6366f1';
        $accent = $colors['accent'] ?? '#22d3ee';
        $border = $colors['border'] ?? theme_rgba($primary, 0.35);
        $hover = $colors['hover'] ?? theme_rgba($primary, 0.12);
        $focus = $colors['focus'] ?? theme_rgba($primary, 0.5);
        $textMain = $colors['text_main'] ?? '#f8fafc';
        $textMuted = $colors['text_muted'] ?? '#cbd5e1';

        $surface2 = theme_mix($background, $surface, 0.6);
        $primaryLight = theme_adjust($primary, 0.12);
        $primaryDark = theme_adjust($primary, -0.12);
        $secondaryLight = theme_adjust($secondary, 0.12);
        $secondaryDark = theme_adjust($secondary, -0.12);
        $colorScheme = theme_is_dark($background) ? 'dark' : 'light';

        $vars = [
            '--theme-bg' => $background,
            '--theme-surface' => $surface,
            '--theme-surface-2' => $surface2,
            '--theme-primary' => $primary,
            '--theme-secondary' => $secondary,
            '--theme-accent' => $accent,
            '--theme-border' => $border,
            '--theme-hover' => $hover,
            '--theme-focus' => $focus,
            '--theme-text-main' => $textMain,
            '--theme-text-muted' => $textMuted,
            '--theme-color-scheme' => $colorScheme,
            '--primary' => $primary,
            '--primary-glow' => theme_rgba($primary, 0.3),
            '--color-primary' => $primary,
            '--color-dark' => $background,
            '--color-darker' => $surface,
            '--primary-light' => $primaryLight,
            '--primary-dark' => $primaryDark,
            '--secondary' => $secondary,
            '--secondary-light' => $secondaryLight,
            '--secondary-dark' => $secondaryDark,
            '--accent' => $accent,
            '--bg-primary' => $background,
            '--bg-secondary' => $surface,
            '--bg-tertiary' => $surface2,
            '--bg-hover' => $hover,
            '--border-primary' => $border,
            '--border-hover' => $focus,
            '--text-primary' => $textMain,
            '--text-secondary' => $textMuted,
            '--text-muted' => $textMuted,
        ];

        if ($colorsOnly) {
            return theme_vars_to_css($vars);
        }

        $direction = $settings['direction'] ?? [];
        $align = $settings['align'] ?? [];
        $shadow = $settings['shadow'] ?? [];
        $disabled = $settings['disabled'] ?? [];
        $font = $settings['font'] ?? [];
        $effects = $settings['effects'] ?? [];

        $fontStack = theme_font_stack($font['family'] ?? 'Tajawal');
        $fontSizes = $settings['font_sizes'] ?? [];
        $filesSize = theme_clamp_float($fontSizes['files'] ?? 14, 10, 32);
        $foldersSize = theme_clamp_float($fontSizes['folders'] ?? 15, 10, 32);
        $shadowValue = theme_compute_text_shadow($background, $shadow, $disabled['shadow'] ?? false);
        $cardShadow = theme_compute_box_shadow($background, $shadow, $disabled['shadow'] ?? false, 1.0);
        $cardShadowHover = theme_compute_box_shadow($background, $shadow, $disabled['shadow'] ?? false, 1.4);

        $snowEnabled = !empty($effects['snow']);
        $snowOpacity = isset($effects['snow_opacity']) ? (float)$effects['snow_opacity'] : 0.35;
        $snowOpacity = max(0.1, min(0.8, $snowOpacity));
        $ramadanEnabled = !empty($effects['ramadan']);
        $ramadanOpacity = isset($effects['ramadan_opacity']) ? (float)$effects['ramadan_opacity'] : 0.35;
        $ramadanOpacity = max(0.1, min(0.8, $ramadanOpacity));
        $ramadanBanner = !empty($effects['ramadan_banner']);
        $ramadan2Enabled = !empty($effects['ramadan2']);
        $ramadan2Opacity = isset($effects['ramadan2_opacity']) ? (float)$effects['ramadan2_opacity'] : 0.9;
        $ramadan2Opacity = max(0.1, min(1, $ramadan2Opacity));

        $vars = array_merge($vars, [
            '--theme-dir' => theme_direction_to_css($direction['site'] ?? 'auto'),
            '--theme-dir-files' => theme_direction_to_css($direction['files'] ?? 'auto'),
            '--theme-dir-folders' => theme_direction_to_css($direction['folders'] ?? 'auto'),
            '--theme-unicode-bidi-files' => theme_bidi_mode($direction['files'] ?? 'auto'),
            '--theme-unicode-bidi-folders' => theme_bidi_mode($direction['folders'] ?? 'auto'),
            '--theme-align-title' => theme_align_to_css($align['titles'] ?? 'auto'),
            '--theme-align-files' => theme_align_to_css($align['files'] ?? 'auto'),
            '--theme-align-folders' => theme_align_to_css($align['folders'] ?? 'auto'),
            '--theme-align-description' => theme_align_to_css($align['description'] ?? 'auto'),
            '--theme-text-shadow' => $shadowValue,
            '--theme-card-shadow' => $cardShadow,
            '--theme-card-shadow-hover' => $cardShadowHover,
            '--theme-font-family' => $fontStack,
            '--theme-font-size-files' => $filesSize . 'px',
            '--theme-font-size-folders' => $foldersSize . 'px',
            '--font-family' => $fontStack,
            '--theme-snow' => $snowEnabled ? 1 : 0,
            '--theme-snow-opacity' => (string)$snowOpacity,
            '--theme-snow-canvas' => $snowEnabled ? 1 : 0,
            '--theme-ramadan' => $ramadanEnabled ? 1 : 0,
            '--theme-ramadan-opacity' => (string)$ramadanOpacity,
            '--theme-ramadan-banner' => $ramadanBanner ? 1 : 0,
            '--theme-ramadan2' => $ramadan2Enabled ? 1 : 0,
            '--theme-ramadan2-opacity' => (string)$ramadan2Opacity,
        ]);

        // --- Design & Layout Variables ---
        $design = $settings['design'] ?? [];
        $logo = $settings['logo'] ?? [];
        
        // Radius mapping
        $radiusMap = [
            'none' => '0px',
            'sm' => '0.125rem',
            'md' => '0.375rem',
            'lg' => '0.5rem',
            'xl' => '0.75rem',
            'full' => '9999px',
        ];
        $radiusKey = $design['radius'] ?? 'lg';
        $radiusVal = $radiusMap[$radiusKey] ?? '0.5rem';
        
        $vars['--radius-base'] = $radiusVal;
        $vars['--radius-sm'] = ($radiusKey === 'none' ? '0px' : ($radiusKey === 'full' ? '9999px' : '0.125rem'));
        $vars['--radius-md'] = ($radiusKey === 'none' ? '0px' : ($radiusKey === 'full' ? '9999px' : '0.375rem'));
        $vars['--radius-lg'] = $radiusVal;
        $vars['--radius-xl'] = ($radiusKey === 'none' ? '0px' : ($radiusKey === 'full' ? '9999px' : '0.75rem'));
        
        // Container
        $containerMap = [
            'full' => '100%',
            'wide' => '1440px',
            'boxed' => '1200px',
        ];
        $containerKey = $design['container_width'] ?? 'full';
        $vars['--container-max-width'] = ($containerMap[$containerKey] ?? '100%');
        
        // Button Style
        $vars['--btn-style'] = ($design['button_style'] ?? 'gradient');

        // Logo
        if (!empty($logo['url'])) {
            $vars['--logo-url'] = "url('{$logo['url']}')";
        }

        // --- Legacy Variable Mapping (for index.php & main.css compatibility) ---
        $vars['--color-primary'] = $primary;
        $vars['--color-dark'] = $background;
        $vars['--color-darker'] = $surface;
        $vars['--color-accent-light'] = theme_rgba($primary, 0.4);
        $vars['--color-accent-border'] = theme_rgba($primary, 0.6);
        $vars['--color-text-light'] = $textMain;
        
        // Additional mappings for main.css consistency
        $vars['--primary-glow'] = theme_rgba($primary, 0.3);
        $vars['--border-glow'] = theme_rgba($primary, 0.6);
        $vars['--shadow-glow'] = "0 0 20px " . theme_rgba($primary, 0.3);

        if ($disabled['alignment'] ?? false) {
            $vars['--theme-align-title'] = 'start';
            $vars['--theme-align-files'] = 'start';
            $vars['--theme-align-folders'] = 'start';
            $vars['--theme-align-description'] = 'start';
        }

        if ($disabled['direction'] ?? false) {
            $vars['--theme-dir'] = 'rtl';
            $vars['--theme-dir-files'] = 'ltr';
            $vars['--theme-dir-folders'] = 'rtl';
            $vars['--theme-unicode-bidi-files'] = 'plaintext';
            $vars['--theme-unicode-bidi-folders'] = 'plaintext';
        }

        return theme_vars_to_css($vars);
    }

    function theme_vars_to_css(array $vars): string
    {
        $pairs = [];
        foreach ($vars as $key => $value) {
            $pairs[] = $key . ':' . $value;
        }
        return implode(';', $pairs);
    }

    function theme_direction_to_css(string $direction): string
    {
        if ($direction === 'rtl' || $direction === 'ltr') {
            return $direction;
        }
        // AUTO: infer from language header (server-side fallback)
        $lang = strtolower(trim($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        if (preg_match('/^(ar|he|fa|ur|ps|dv)/', $lang)) {
            return 'rtl';
        }
        return 'ltr';
    }

    function theme_align_to_css(string $align): string
    {
        if (in_array($align, ['left', 'right', 'center', 'justify'], true)) {
            return $align;
        }
        return 'start';
    }

    function theme_bidi_mode(string $direction): string
    {
        return $direction === 'auto' ? 'plaintext' : 'isolate';
    }

    function theme_compute_text_shadow(string $background, array $shadow, bool $disabled): string
    {
        if ($disabled) {
            return 'none';
        }
        $mode = $shadow['mode'] ?? 'none';
        if ($mode === 'none') {
            return 'none';
        }
        $lum = theme_luminance($background);
        $autoAlpha = max(0.2, min(0.6, 0.2 + (1 - $lum) * 0.35));
        $alpha = $shadow['opacity'] ?? $autoAlpha;
        $alpha = max(0.2, min(0.6, (float)$alpha));
        $color = theme_rgba('#000000', $alpha);
        $offsetX = $shadow['offset_x'] ?? 0;
        $offsetY = $shadow['offset_y'] ?? 1;
        $blur = $shadow['blur'] ?? 2;

        if ($mode === 'light') {
            $offsetY = 1;
            $blur = 2;
        } elseif ($mode === 'medium') {
            $offsetY = 2;
            $blur = 4;
        }

        return "{$offsetX}px {$offsetY}px {$blur}px {$color}";
    }

    function theme_compute_box_shadow(string $background, array $shadow, bool $disabled, float $scale = 1.0): string
    {
        if ($disabled) {
            return 'none';
        }
        $mode = $shadow['mode'] ?? 'none';
        if ($mode === 'none') {
            return 'none';
        }
        $lum = theme_luminance($background);
        $autoAlpha = max(0.2, min(0.6, 0.2 + (1 - $lum) * 0.35));
        $alpha = $shadow['opacity'] ?? $autoAlpha;
        $alpha = max(0.2, min(0.6, (float)$alpha));
        $offsetX = (float)($shadow['offset_x'] ?? 0);
        $offsetY = (float)($shadow['offset_y'] ?? 1);
        $blur = (float)($shadow['blur'] ?? 2);

        if ($mode === 'light') {
            $offsetY = 1;
            $blur = 3;
        } elseif ($mode === 'medium') {
            $offsetY = 2;
            $blur = 6;
        }

        $offsetX *= $scale;
        $offsetY *= $scale;
        $blur *= $scale;
        $alpha = min(0.6, $alpha * (0.9 + ($scale - 1) * 0.3));

        $color = theme_rgba('#000000', $alpha);
        return "{$offsetX}px {$offsetY}px {$blur}px {$color}";
    }

    function theme_font_stack(string $family): string
    {
        $fonts = theme_get_font_options();
        if (isset($fonts[$family])) {
            return $fonts[$family]['stack'];
        }
        return $fonts['Tajawal']['stack'];
    }

    function theme_build_google_font_url(string $family, string $weights): string
    {
        $familyParam = str_replace(' ', '+', $family);
        $weights = trim(str_replace(' ', '', $weights));
        $weightsParam = $weights !== '' ? ':wght@' . $weights : '';
        return "https://fonts.googleapis.com/css2?family={$familyParam}{$weightsParam}&display=swap";
    }

    /**
     * Render critical theme head tags.
     */
    function theme_render_head(string $assetsPrefix = 'assets/'): void
    {
        if (defined('THEME_HEAD_RENDERED')) {
            return;
        }
        define('THEME_HEAD_RENDERED', true);

        $assetsPrefix = rtrim($assetsPrefix, '/\\') . '/';
        $baseCssPath = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'base.css';
        if (file_exists($baseCssPath)) {
            $ver = (string)filemtime($baseCssPath);
            $href = htmlspecialchars($assetsPrefix . 'css/base.css?v=' . $ver, ENT_QUOTES, 'UTF-8');
            echo '<link rel="preload" as="style" href="' . $href . '">' . PHP_EOL;
            echo '<link rel="stylesheet" href="' . $href . '">' . PHP_EOL;
        }

        $settings = theme_get_active_settings();
        $cssVars = theme_build_css_vars($settings);
        echo '<style id="theme-vars">:root{' . $cssVars . '}</style>' . PHP_EOL;

        // Apply data attributes for CSS targeting of design styles
        $design = $settings['design'] ?? [];
        $btnStyle = $design['button_style'] ?? 'gradient';
        $radiusKey = $design['radius'] ?? 'lg';
        echo '<script>
            (function(){
                var apply = function(){
                    document.body.setAttribute("data-btn-style", "' . addslashes((string)$btnStyle) . '");
                    document.body.setAttribute("data-radius-style", "' . addslashes((string)$radiusKey) . '");
                };
                if (document.body) apply();
                else document.addEventListener("DOMContentLoaded", apply);
            })();
        </script>' . PHP_EOL;

        $autoDark = $settings['auto_dark'] ?? [];
        if (!empty($autoDark['enabled'])) {
            $config = theme_load_config();
            $presetKey = $autoDark['preset'] ?? 'pure-black';
            $preset = $config['presets'][$presetKey] ?? null;
            if (is_array($preset)) {
                $darkSettings = $settings;
                $darkSettings['colors'] = $preset['colors'];
                $darkVars = theme_build_css_vars($darkSettings, true);
                echo '<style id="theme-auto-dark">@media (prefers-color-scheme: dark){:root{' . $darkVars . '}}</style>' . PHP_EOL;
            }
        }

        // Snow canvas for seasonal themes
        $effects = $settings['effects'] ?? [];
        if (!empty($effects['snow'])) {
            $snowOpacity = isset($effects['snow_opacity']) ? (float)$effects['snow_opacity'] : 0.4;
            $snowOpacity = max(0.1, min(0.8, $snowOpacity));
            echo '<script>
                (function(){
                    if (window.__themeSnowInit) return;
                    window.__themeSnowInit = true;
                    function initSnowCanvas(){
                        var existing = document.getElementById("snow-canvas");
                        if (existing) return;
                        var canvas = document.createElement("canvas");
                        canvas.id = "snow-canvas";
                        document.body.appendChild(canvas);
                        var ctx = canvas.getContext("2d");
                        var width, height, snowflakes;
                        function resize(){
                            width = window.innerWidth;
                            height = window.innerHeight;
                            canvas.width = width;
                            canvas.height = height;
                            snowflakes = Array.from({length: 80}, function(){
                                return {
                                    x: Math.random() * width,
                                    y: Math.random() * height,
                                    r: Math.random() * 2 + 1,
                                    s: Math.random() * 1 + 0.5
                                };
                            });
                        }
                        function draw(){
                            ctx.clearRect(0, 0, width, height);
                            ctx.fillStyle = "rgba(255, 255, 255, ' . $snowOpacity . ')";
                            ctx.beginPath();
                            for (var i = 0; i < snowflakes.length; i++) {
                                var f = snowflakes[i];
                                ctx.moveTo(f.x, f.y);
                                ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
                                f.y += f.s;
                                if (f.y > height) f.y = -5;
                            }
                            ctx.fill();
                            requestAnimationFrame(draw);
                        }
                        window.addEventListener("resize", resize);
                        resize();
                        draw();
                    }
                    if (document.readyState === "loading") {
                        document.addEventListener("DOMContentLoaded", initSnowCanvas);
                    } else {
                        initSnowCanvas();
                    }
                })();
            </script>' . PHP_EOL;
        }

        // Ramadan overlay + banner
        if (!empty($effects['ramadan'])) {
            $bannerText = 'رمضان كريم';
            $showBanner = !empty($effects['ramadan_banner']);
            echo '<script>
                (function(){
                    if (window.__themeRamadanInit) return;
                    window.__themeRamadanInit = true;
                    function initRamadan(){
                        if (!document.body.hasAttribute("data-ramadan")) {
                            document.body.setAttribute("data-ramadan", "1");
                        }
                        if (!document.querySelector(".theme-ramadan-overlay")) {
                            var overlay = document.createElement("div");
                            overlay.className = "theme-ramadan-overlay";
                            document.body.appendChild(overlay);
                        }
                        if (!document.querySelector(".theme-ramadan-stars")) {
                            var stars = document.createElement("div");
                            stars.className = "theme-ramadan-stars";
                            document.body.appendChild(stars);
                        }
                        if (!document.querySelector(".theme-ramadan-pattern")) {
                            var pattern = document.createElement("div");
                            pattern.className = "theme-ramadan-pattern";
                            document.body.appendChild(pattern);
                        }
                        if (' . ($showBanner ? 'true' : 'false') . ' && !document.querySelector(".theme-ramadan-banner")) {
                            var banner = document.createElement("div");
                            banner.className = "theme-ramadan-banner";
                            banner.textContent = "' . $bannerText . '";
                            document.body.appendChild(banner);
                        }
                    }
                    if (document.readyState === "loading") {
                        document.addEventListener("DOMContentLoaded", initRamadan);
                    } else {
                        initRamadan();
                    }
                })();
            </script>' . PHP_EOL;
        }

        // Ramadan Kareem 2 effects (stars, moon, lanterns)
        if (!empty($effects['ramadan2'])) {
            echo '<script>
                (function(){
                    if (window.__themeRamadan2Init) return;
                    window.__themeRamadan2Init = true;
                    function initRamadan2(){
                        if (!document.body.hasAttribute("data-ramadan2")) {
                            document.body.setAttribute("data-ramadan2", "1");
                        }
                        if (!document.querySelector(".theme-ramadan2-stars")) {
                            var stars = document.createElement("div");
                            stars.className = "theme-ramadan2-stars";
                            var starCount = 150;
                            for (var i = 0; i < starCount; i++) {
                                var star = document.createElement("div");
                                star.className = "theme-ramadan2-star";
                                var size = (Math.random() * 3 + 1) + "px";
                                star.style.width = size;
                                star.style.height = size;
                                star.style.left = (Math.random() * 100) + "%";
                                star.style.top = (Math.random() * 100) + "%";
                                star.style.setProperty("--duration", (Math.random() * 3 + 2) + "s");
                                stars.appendChild(star);
                            }
                            document.body.appendChild(stars);
                        }
                        if (!document.querySelector(".theme-ramadan2-moon")) {
                            var moon1 = document.createElement("div");
                            moon1.className = "theme-ramadan2-moon";
                            document.body.appendChild(moon1);

                            var moon2 = document.createElement("div");
                            moon2.className = "theme-ramadan2-moon theme-ramadan2-moon--secondary";
                            document.body.appendChild(moon2);

                            var moon3 = document.createElement("div");
                            moon3.className = "theme-ramadan2-moon theme-ramadan2-moon--tertiary";
                            document.body.appendChild(moon3);
                        }
                        if (!document.querySelector(".theme-ramadan2-lanterns")) {
                            var lanterns = document.createElement("div");
                            lanterns.className = "theme-ramadan2-lanterns";
                            var lanternData = [
                                { swing: "4s", top: "0px" },
                                { swing: "5.5s", top: "20px" },
                                { swing: "3.5s", top: "-10px" },
                                { swing: "6s", top: "0px", hideOnMobile: true }
                            ];
                            lanternData.forEach(function(item){
                                var lantern = document.createElement("div");
                                lantern.className = "theme-ramadan2-lantern" + (item.hideOnMobile ? " theme-ramadan2-lantern--desktop" : "");
                                lantern.style.setProperty("--swing-time", item.swing);
                                lantern.style.top = item.top;
                                var flame = document.createElement("div");
                                flame.className = "theme-ramadan2-flame";
                                lantern.appendChild(flame);
                                lanterns.appendChild(lantern);
                            });
                            document.body.appendChild(lanterns);
                        }
                    }
                    if (document.readyState === "loading") {
                        document.addEventListener("DOMContentLoaded", initRamadan2);
                    } else {
                        initRamadan2();
                    }
                })();
            </script>' . PHP_EOL;
        }

        $font = $settings['font'] ?? [];
        $fonts = theme_get_font_options();
        $family = $font['family'] ?? 'Tajawal';
        if (isset($fonts[$family]) && $fonts[$family]['source'] === 'google') {
            $familyFolder = strtolower($family);
            $localCssPath = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'google' . DIRECTORY_SEPARATOR . $familyFolder . DIRECTORY_SEPARATOR . 'font.css';
            if (file_exists($localCssPath)) {
                $href = htmlspecialchars($assetsPrefix . 'fonts/google/' . $familyFolder . '/font.css', ENT_QUOTES, 'UTF-8');
                echo '<link rel="stylesheet" href="' . $href . '">' . PHP_EOL;
                return;
            }
            $weights = $font['weights'] ?? $fonts[$family]['weights'];
            $url = theme_build_google_font_url($family, $weights);
            $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . PHP_EOL;
            echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . PHP_EOL;
            echo '<link rel="preload" as="style" href="' . $safeUrl . '">' . PHP_EOL;
            echo '<link rel="stylesheet" href="' . $safeUrl . '">' . PHP_EOL;
        }
    }

    /**
     * Optional helper for header attributes.
     */
    function theme_get_direction_attr(): string
    {
        $settings = theme_get_active_settings();
        $direction = $settings['direction']['site'] ?? 'auto';
        return theme_direction_to_css($direction);
    }
}


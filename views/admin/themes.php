<?php $pageTitle = 'إدارة الثيمات'; $activePage = 'themes'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<?php
$activeThemeConfig = json_decode($activeTheme['config'] ?? '{}', true);
$c = array_merge($defaults['colors'], $activeThemeConfig['colors'] ?? []);
$d = array_merge($defaults['design'], $activeThemeConfig['design'] ?? []);
$dir = array_merge($defaults['direction'], $activeThemeConfig['direction'] ?? []);
$al = array_merge($defaults['align'], $activeThemeConfig['align'] ?? []);
$f = array_merge($defaults['font'], $activeThemeConfig['font'] ?? []);
$l = array_merge($defaults['logo'], $activeThemeConfig['logo'] ?? []);
$h = array_merge($defaults['hero'], $activeThemeConfig['hero'] ?? []);
?>

<style>
    .theme-layout { display: grid; grid-template-columns: 1fr 360px; gap: 24px; }
    .theme-section { background: var(--bg-secondary); border: 1px solid var(--border); border-radius: 16px; padding: 20px; margin-bottom: 24px; }
    .theme-section-title { margin: 0 0 16px; font-size: 1.1rem; color: var(--text-primary); display: flex; align-items: center; gap: 8px; }
    .settings-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 16px; }
    .form-group label { display: block; margin-bottom: 6px; font-size: 0.85rem; color: var(--text-muted); }
    .color-input-wrapper { display: flex; align-items: center; gap: 8px; background: var(--bg-primary); padding: 4px 8px; border-radius: 8px; border: 1px solid var(--border); }
    .color-input-wrapper input[type="color"] { width: 30px; height: 30px; border: none; background: none; cursor: pointer; padding: 0; }
    .color-input-wrapper span { font-family: monospace; font-size: 0.8rem; flex: 1; text-transform: uppercase; }
    
    .theme-preview-sticky { position: sticky; top: 90px; }
    #themePreview { background: var(--theme-bg, #0b1020); color: var(--theme-text-main, #f8fafc); border-radius: 16px; padding: 20px; border: 1px solid var(--theme-border, #1f2a44); box-shadow: 0 10px 30px rgba(0,0,0,0.3); overflow: hidden; }
    .preview-surface { background: var(--theme-surface, #131a2a); border: 1px solid var(--theme-border, #1f2a44); border-radius: var(--radius-lg, 12px); padding: 16px; }
    .preview-button { padding: 8px 16px; border-radius: var(--radius-base, 8px); border: none; font-size: 0.85rem; font-weight: 600; cursor: default; }
    .preview-button.primary { background: var(--theme-primary, #3b82f6); color: #fff; }
    .preview-button.secondary { background: var(--theme-secondary, #6366f1); color: #fff; }
    
    .preset-card { border: 2px solid var(--border); border-radius: 12px; padding: 12px; cursor: pointer; transition: all 0.2s; position: relative; }
    .preset-card:hover { border-color: var(--primary); transform: translateY(-2px); }
    .preset-card.active { border-color: var(--primary); background: rgba(93, 92, 222, 0.05); }
    .preset-colors { display: flex; gap: 4px; margin-top: 8px; }
    .color-dot { width: 12px; height: 12px; border-radius: 50%; border: 1px solid rgba(255,255,255,0.1); }
    
    @media (max-width: 1100px) {
        .theme-layout { grid-template-columns: 1fr; }
        .theme-preview-sticky { position: static; }
    }
</style>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;margin-bottom:30px;">
    <div>
        <h1>نظام الثيمات المتطور</h1>
        <p>تحكم كامل بمظهر الموقع، الألوان، الخطوط، وتجربة المستخدم</p>
    </div>
    <div style="display:flex;gap:12px;">
        <button type="submit" form="themeForm" class="btn btn-primary"><i class="fas fa-save"></i> حفظ التغييرات</button>
        <a href="/estraha/public/admin/themes" class="btn btn-ghost">إلغاء</a>
    </div>
</div>

<?php if (!empty($saved)): ?>
    <div class="alert alert-success" style="margin-bottom:24px;"><i class="fas fa-check-circle"></i> تم حفظ إعدادات الثيم بنجاح</div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-error" style="margin-bottom:24px;"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="theme-layout">
    <!-- Settings Form -->
    <div class="theme-settings">
        <form id="themeForm" method="POST" action="/estraha/public/admin/themes/add">
            <input type="hidden" name="id" value="<?= $activeTheme['id'] ?? 0 ?>">
            <input type="hidden" name="preset" id="activePresetInput" value="<?= $activeThemeConfig['preset'] ?? 'custom' ?>">

            <!-- Theme Identity -->
            <div class="theme-section">
                <h3 class="theme-section-title"><i class="fas fa-id-card text-blue-500"></i> هوية الثيم</h3>
                <div class="form-group">
                    <label>اسم الثيم</label>
                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($activeTheme['name'] ?? 'ثيم مخصص') ?>" required>
                </div>
            </div>

            <!-- Presets Selection -->
            <div class="theme-section">
                <h3 class="theme-section-title"><i class="fas fa-magic text-yellow-500"></i> القوالب الجاهزة</h3>
                <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(160px, 1fr));gap:12px;">
                    <?php foreach ($presets as $key => $p): ?>
                        <div class="preset-card <?= ($activeThemeConfig['preset'] ?? '') === $key ? 'active' : '' ?>" 
                             data-preset-key="<?= $key ?>" 
                             onclick="applyPreset('<?= $key ?>')">
                            <div style="font-weight:600;font-size:0.85rem;"><?= htmlspecialchars($p['name']) ?></div>
                            <div class="preset-colors">
                                <?php foreach (['primary', 'secondary', 'accent', 'background', 'surface'] as $col): ?>
                                    <span class="color-dot" style="background:<?= $p['colors'][$col] ?>"></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="preset-card <?= ($activeThemeConfig['preset'] ?? 'custom') === 'custom' ? 'active' : '' ?>" 
                         data-preset-key="custom" 
                         onclick="selectCustom()">
                        <div style="font-weight:600;font-size:0.85rem;">مخصص (Custom)</div>
                        <div style="font-size:0.7rem;color:var(--text-muted);margin-top:4px;">تعديل حر للألوان</div>
                    </div>
                </div>
            </div>


            <!-- Colors -->
            <div class="theme-section">
                <h3 class="theme-section-title"><i class="fas fa-palette text-purple-500"></i> لوحة الألوان</h3>
                <div class="settings-grid">
                    <?php 
                    $colorLabels = [
                        'background' => 'الخلفية', 'surface' => 'السطح/البطاقات',
                        'primary' => 'الأساسي', 'secondary' => 'الثانوي',
                        'accent' => 'التمييز', 'border' => 'الحدود',
                        'hover' => 'التحويم', 'focus' => 'التركيز',
                        'text_main' => 'النص الأساسي', 'text_muted' => 'النص الثانوي'
                    ];
                    foreach ($colorLabels as $key => $label): ?>
                        <div class="form-group">
                            <label><?= $label ?></label>
                            <div class="color-input-wrapper">
                                <input type="color" name="<?= $key ?>" value="<?= $c[$key] ?>" oninput="updatePreview()">
                                <span class="hex-value"><?= $c[$key] ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Typography -->
            <div class="theme-section">
                <h3 class="theme-section-title"><i class="fas fa-font text-pink-500"></i> الخطوط (Google Fonts)</h3>
                <div class="settings-grid">
                    <div class="form-group">
                        <label>خط الموقع</label>
                        <select name="font_family" class="form-control" onchange="updatePreview()">
                            <?php foreach (['Tajawal', 'Cairo', 'Almarai', 'IBM Plex Sans Arabic', 'Roboto', 'Inter'] as $font): ?>
                                <option value="<?= $font ?>" <?= $f['family'] === $font ? 'selected' : '' ?>><?= $font ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>أوزان الخط (مفصولة بفاصلة)</label>
                        <input type="text" name="font_weights" class="form-control" value="<?= htmlspecialchars($f['weights']) ?>" placeholder="400,700" oninput="updatePreview()">
                    </div>
                </div>
            </div>

            <!-- Layout & Design -->
            <div class="theme-section">
                <h3 class="theme-section-title"><i class="fas fa-pencil-ruler text-green-500"></i> التصميم والاتجاه</h3>
                <div class="settings-grid">
                    <div class="form-group">
                        <label>انحناء الحواف</label>
                        <select name="design_radius" class="form-control" onchange="updatePreview()">
                            <option value="none" <?= $d['radius'] === 'none' ? 'selected' : '' ?>>بدون (Square)</option>
                            <option value="sm" <?= $d['radius'] === 'sm' ? 'selected' : '' ?>>صغير</option>
                            <option value="md" <?= $d['radius'] === 'md' ? 'selected' : '' ?>>متوسط</option>
                            <option value="lg" <?= $d['radius'] === 'lg' ? 'selected' : '' ?>>كبير</option>
                            <option value="xl" <?= $d['radius'] === 'xl' ? 'selected' : '' ?>>كبير جداً</option>
                            <option value="full" <?= $d['radius'] === 'full' ? 'selected' : '' ?>>دائري (Pill)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>نمط الأزرار</label>
                        <select name="design_button_style" class="form-control" onchange="updatePreview()">
                            <option value="flat" <?= $d['button_style'] === 'flat' ? 'selected' : '' ?>>مسطح</option>
                            <option value="gradient" <?= $d['button_style'] === 'gradient' ? 'selected' : '' ?>>متدرج</option>
                            <option value="glass" <?= $d['button_style'] === 'glass' ? 'selected' : '' ?>>زجاجي</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>عرض الموقع</label>
                        <select name="design_container_width" class="form-control" onchange="updatePreview()">
                            <option value="full" <?= $d['container_width'] === 'full' ? 'selected' : '' ?>>كامل الشاشة</option>
                            <option value="wide" <?= $d['container_width'] === 'wide' ? 'selected' : '' ?>>عريض (1440px)</option>
                            <option value="boxed" <?= $d['container_width'] === 'boxed' ? 'selected' : '' ?>>مؤطر (1200px)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>اتجاه الموقع</label>
                        <select name="dir_site" class="form-control" onchange="updatePreview()">
                            <option value="rtl" <?= $dir['site'] === 'rtl' ? 'selected' : '' ?>>RTL (عربي)</option>
                            <option value="ltr" <?= $dir['site'] === 'ltr' ? 'selected' : '' ?>>LTR (English)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Logo & Brand -->
            <div class="theme-section">
                <h3 class="theme-section-title"><i class="fas fa-star text-orange-500"></i> الشعار والعلامة التجارية</h3>
                <div class="settings-grid">
                    <div class="form-group" style="grid-column: span 2;">
                        <label>رابط الشعار (URL)</label>
                        <div class="input-group" style="display:flex;gap:8px;">
                            <input type="text" id="logo_url" name="logo_url" class="form-control" value="<?= htmlspecialchars($l['url']) ?>" placeholder="/estraha/public/assets/logo.png" dir="ltr">
                            <button type="button" class="btn btn-secondary" onclick="document.getElementById('upload_logo').click()">
                                <i class="fas fa-upload"></i> رفع
                            </button>
                            <input type="file" id="upload_logo" style="display:none" accept="image/*" onchange="uploadImage(this, 'logo_url')">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>نص الموقع</label>
                        <input type="text" name="logo_text" class="form-control" value="<?= htmlspecialchars($l['text']) ?>">
                    </div>
                    <div class="form-group">
                        <label>ارتفاع الشعار</label>
                        <input type="text" name="logo_height" class="form-control" value="<?= htmlspecialchars($l['height']) ?>" placeholder="40px">
                    </div>
                    <div class="form-group" style="grid-column: span 2; display: flex; align-items: center; gap: 10px; margin-top: 10px;">
                        <input type="checkbox" name="logo_show_text" id="logoTextCheck" <?= $l['show_text'] ? 'checked' : '' ?>>
                        <label for="logoTextCheck" style="margin-bottom:0;">إظهار النص بجانب الشعار</label>
                    </div>
                </div>
            </div>

            <!-- Hero Section -->
            <div class="theme-section">
                <h3 class="theme-section-title"><i class="fas fa-image text-indigo-500"></i> البنر الرئيسي (Hero Section)</h3>
                <div class="settings-grid">
                    <div class="form-group">
                        <input type="checkbox" name="hero_enabled" id="heroEnabled" <?= $h['enabled'] ? 'checked' : '' ?> onchange="updatePreview()">
                        <label for="heroEnabled" style="display:inline-block;margin-right:8px;">تفعيل البنر</label>
                    </div>
                    <div class="form-group">
                        <input type="checkbox" name="hero_show_bg" id="heroBg" <?= $h['show_bg'] ? 'checked' : '' ?> onchange="updatePreview()">
                        <label for="heroBg" style="display:inline-block;margin-right:8px;">إظهار صورة الخلفية</label>
                    </div>
                    <div class="form-group">
                        <label>ارتفاع البنر</label>
                        <select name="hero_height" class="form-control" onchange="updatePreview()">
                            <option value="50vh" <?= $h['height'] === '50vh' ? 'selected' : '' ?>>صغير (50%)</option>
                            <option value="70vh" <?= $h['height'] === '70vh' ? 'selected' : '' ?>>متوسط (70%)</option>
                            <option value="100vh" <?= $h['height'] === '100vh' ? 'selected' : '' ?>>كامل (100%)</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <div style="margin-top: 20px; display: flex; gap: 12px;">
                <button type="submit" class="btn btn-primary btn-lg" style="flex:1;"><i class="fas fa-save"></i> حفظ الثيم وتطبيقه</button>
                <button type="button" class="btn btn-ghost" onclick="resetDefaults()"><i class="fas fa-undo"></i> استعادة الافتراضي</button>
            </div>
        </form>
    </div>

    <!-- Live Preview -->
    <div class="theme-preview">
        <div class="theme-preview-sticky">
            <h3 style="margin-bottom:16px;font-size:1rem;color:var(--text-muted);"><i class="fas fa-eye"></i> معاينة حيّة</h3>
            
            <div id="themePreview">
                <!-- Preview Navigation -->
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;padding-bottom:12px;border-bottom:1px solid var(--theme-border, #1f2a44);">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <div style="width:24px;height:24px;background:var(--theme-primary, #3b82f6);border-radius:4px;"></div>
                        <span style="font-weight:700;font-size:0.9rem;">اسم الموقع</span>
                    </div>
                    <div style="display:flex;gap:12px;font-size:0.75rem;opacity:0.8;">
                        <span>الرئيسية</span>
                        <span>أفلام</span>
                        <span>مسلسلات</span>
                    </div>
                </div>

                <!-- Preview Content -->
                <div id="previewHero" style="height:60px;background:linear-gradient(rgba(0,0,0,0.5), rgba(0,0,0,0.5)), url('https://images.unsplash.com/photo-1574267432553-4b4628081c31?auto=format&fit=crop&q=80&w=400') center/cover;border-radius:8px;margin-bottom:20px;display:flex;align-items:center;justify-content:center;font-weight:bold;font-size:0.8rem;">
                    البنر الرئيسي (Hero Section)
                </div>

                <div class="preview-surface">
                    <h4 style="margin:0 0 8px;font-size:1rem;">عنوان تجريبي</h4>
                    <p style="margin:0 0 16px;font-size:0.8rem;color:var(--theme-text-muted, #cbd5e1);line-height:1.5;">هذا النص للمعاينة، يمكنك رؤية تناسق الألوان وسهولة القراءة.</p>
                    
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;">
                        <div style="background:rgba(0,0,0,0.2);padding:10px;border-radius:var(--radius-base, 8px);border:1px solid var(--theme-border, #1f2a44);">
                            <div style="width:100%;aspect-ratio:16/9;background:#000;border-radius:4px;margin-bottom:6px;"></div>
                            <div style="height:8px;width:70%;background:var(--theme-text-main, #f8fafc);border-radius:4px;margin-bottom:4px;"></div>
                            <div style="height:6px;width:40%;background:var(--theme-text-muted, #cbd5e1);border-radius:4px;"></div>
                        </div>
                        <div style="background:rgba(0,0,0,0.2);padding:10px;border-radius:var(--radius-base, 8px);border:1px solid var(--theme-border, #1f2a44);">
                            <div style="width:100%;aspect-ratio:16/9;background:#000;border-radius:4px;margin-bottom:6px;"></div>
                            <div style="height:8px;width:60%;background:var(--theme-text-main, #f8fafc);border-radius:4px;margin-bottom:4px;"></div>
                            <div style="height:6px;width:30%;background:var(--theme-text-muted, #cbd5e1);border-radius:4px;"></div>
                        </div>
                    </div>

                    <div style="display:flex;gap:8px;">
                        <button class="preview-button primary">زر أساسي</button>
                        <button class="preview-button secondary">زر ثانوي</button>
                    </div>
                </div>
                
                <div style="margin-top:20px;padding-top:12px;border-top:1px solid var(--theme-border, #1f2a44);text-align:center;font-size:0.7rem;color:var(--theme-text-muted, #cbd5e1);">
                    جميع الحقوق محفوظة &copy; 2026
                </div>
            </div>
            
            <div style="margin-top:16px;padding:12px;background:rgba(255,165,0,0.1);border-radius:12px;border:1px solid rgba(255,165,0,0.2);font-size:0.8rem;color:orange;">
                <i class="fas fa-info-circle"></i> المعاينة تقريبية، قد تختلف بعض العناصر بشكل طفيف عند التطبيق النهائي.
            </div>
        </div>
    </div>
</div>

<script>
    const presets = <?= json_encode($presets) ?>;
    const defaults = <?= json_encode($defaults) ?>;
    const form = document.getElementById('themeForm');
    const preview = document.getElementById('themePreview');
    const previewHero = document.getElementById('previewHero');
    const activePresetInput = document.getElementById('activePresetInput');

    function updatePreview() {
        const formData = new FormData(form);
        const data = {};
        formData.forEach((value, key) => data[key] = value);

        // Update hex text values
        document.querySelectorAll('.color-input-wrapper').forEach(wrapper => {
            const input = wrapper.querySelector('input');
            const span = wrapper.querySelector('.hex-value');
            if (input && span) span.textContent = input.value;
        });

        // Set CSS Variables on preview element
        preview.style.setProperty('--theme-bg', data.background);
        preview.style.setProperty('--theme-surface', data.surface);
        preview.style.setProperty('--theme-primary', data.primary);
        preview.style.setProperty('--theme-secondary', data.secondary);
        preview.style.setProperty('--theme-accent', data.accent);
        preview.style.setProperty('--theme-border', data.border);
        preview.style.setProperty('--theme-text-main', data.text_main);
        preview.style.setProperty('--theme-text-muted', data.text_muted);
        
        // Font
        preview.style.fontFamily = `'${data.font_family}', sans-serif`;

        // Design
        const radiusMap = { 'none': '0px', 'sm': '4px', 'md': '8px', 'lg': '12px', 'xl': '20px', 'full': '999px' };
        preview.style.setProperty('--radius-base', radiusMap[data.design_radius] || '12px');
        preview.style.setProperty('--radius-lg', radiusMap[data.design_radius] || '12px');
        
        // Button style
        const primaryBtn = preview.querySelector('.preview-button.primary');
        const secondaryBtn = preview.querySelector('.preview-button.secondary');
        if (data.design_button_style === 'gradient') {
            primaryBtn.style.background = `linear-gradient(135deg, ${data.primary}, ${data.accent})`;
            secondaryBtn.style.background = `linear-gradient(135deg, ${data.secondary}, ${data.primary})`;
        } else if (data.design_button_style === 'glass') {
            primaryBtn.style.background = 'rgba(255,255,255,0.1)';
            primaryBtn.style.border = `1px solid ${data.primary}`;
            secondaryBtn.style.background = 'rgba(255,255,255,0.05)';
            secondaryBtn.style.border = `1px solid ${data.secondary}`;
        } else {
            primaryBtn.style.background = data.primary;
            secondaryBtn.style.background = data.secondary;
        }

        // Hero
        previewHero.style.display = document.getElementById('heroEnabled').checked ? 'flex' : 'none';
        previewHero.style.background = document.getElementById('heroBg').checked 
            ? "linear-gradient(rgba(0,0,0,0.5), rgba(0,0,0,0.5)), url('https://images.unsplash.com/photo-1574267432553-4b4628081c31?auto=format&fit=crop&q=80&w=400') center/cover"
            : 'rgba(0,0,0,0.3)';
    }

    function applyPreset(key) {
        if (!presets[key]) return;
        const p = presets[key];
        
        // Set colors
        for (const [col, val] of Object.entries(p.colors)) {
            const input = form.querySelector(`[name="${col}"]`);
            if (input) input.value = val;
        }

        // Set design
        if (p.design) {
            for (const [key, val] of Object.entries(p.design)) {
                const select = form.querySelector(`[name="design_${key}"]`);
                if (select) select.value = val;
            }
        }

        activePresetInput.value = key;
        document.querySelectorAll('.preset-card').forEach(c => c.classList.remove('active'));
        document.querySelector(`.preset-card[data-preset-key="${key}"]`).classList.add('active');
        
        updatePreview();
    }

    function selectCustom() {
        activePresetInput.value = 'custom';
        document.querySelectorAll('.preset-card').forEach(c => c.classList.remove('active'));
        document.querySelector('.preset-card[data-preset-key="custom"]').classList.add('active');
    }

    function resetDefaults() {
        if (!confirm('هل أنت متأكد من استعادة الإعدادات الافتراضية؟')) return;
        
        // Apply defaults
        const d = defaults;
        for (const [col, val] of Object.entries(d.colors)) {
            const input = form.querySelector(`[name="${col}"]`);
            if (input) input.value = val;
        }
        
        // Reset selectors
        form.querySelector('[name="font_family"]').value = d.font.family;
        form.querySelector('[name="design_radius"]').value = d.design.radius;
        form.querySelector('[name="design_button_style"]').value = d.design.button_style;
        form.querySelector('[name="design_container_width"]').value = d.design.container_width;
        
        selectCustom();
        updatePreview();
    }

    // Initialize
    document.addEventListener('DOMContentLoaded', () => {
        updatePreview();
        // Set listeners for color changes to mark as custom
        form.querySelectorAll('input[type="color"], select, input[type="text"]').forEach(input => {
            input.addEventListener('change', (e) => {
                if (!e.target.closest('.preset-card')) selectCustom();
            });
        });
    });

    async function uploadImage(input, targetId) {
        if (!input.files || !input.files[0]) return;

        const file = input.files[0];
        const formData = new FormData();
        formData.append('file', file);

        const btn = input.previousElementSibling;
        const originalText = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الرفع...';
        btn.disabled = true;

        try {
            const response = await fetch('/estraha/public/admin/upload', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();

            if (response.ok && data.url) {
                document.getElementById(targetId).value = data.url;
                alert('تم الرفع بنجاح! لا تنسى حفظ التغييرات.');
                updatePreview();
            } else {
                console.error('Upload failed:', data);
                alert('فشل الرفع: ' + (data.error || 'حدث خطأ غير معروف'));
            }
        } catch (error) {
            console.error('Error:', error);
            alert('حدث خطأ أثناء الاتصال بالخادم: ' + error.message);
        } finally {
            btn.innerHTML = originalText;
            btn.disabled = false;
            input.value = ''; // Reset input
        }
    }
</script>

    </main>
</body>
</html>


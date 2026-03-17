<?php $pageTitle = 'الإعدادات'; $activePage = 'settings'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header">
    <h1>إعدادات الموقع</h1>
    <p>تكوين إعدادات الموقع العامة</p>
</div>

<?php if (!empty($saved)): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> تم حفظ الإعدادات بنجاح</div>
<?php endif; ?>

<form method="POST" action="/estraha/public/admin/settings">

    <!-- General Settings -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="fas fa-globe" style="color:var(--primary);margin-left:6px;"></i> إعدادات عامة</div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="form-group">
                <label>اسم الموقع</label>
                <input type="text" name="site_name" class="form-control" value="<?= htmlspecialchars($settings['site_name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>شعار الموقع (رابط)</label>
                <div class="input-group" style="display:flex;gap:8px;">
                    <input type="text" id="site_logo" name="site_logo" class="form-control" value="<?= htmlspecialchars($settings['site_logo'] ?? '') ?>" dir="ltr" placeholder="assets/images/logo.png">
                    <button type="button" class="btn btn-secondary" onclick="document.getElementById('upload_site_logo').click()">
                        <i class="fas fa-upload"></i> رفع
                    </button>
                    <input type="file" id="upload_site_logo" style="display:none" accept="image/*" onchange="uploadImage(this, 'site_logo')">
                </div>
            </div>
            <div class="form-group">
                <label>شعار المشغل (رابط)</label>
                <div class="input-group" style="display:flex;gap:8px;">
                    <input type="text" id="player_logo" name="player_logo" class="form-control" value="<?= htmlspecialchars($settings['player_logo'] ?? '') ?>" dir="ltr" placeholder="assets/images/player-logo.png">
                    <button type="button" class="btn btn-secondary" onclick="document.getElementById('upload_player_logo').click()">
                        <i class="fas fa-upload"></i> رفع
                    </button>
                    <input type="file" id="upload_player_logo" style="display:none" accept="image/*" onchange="uploadImage(this, 'player_logo')">
                </div>
            </div>
            <div class="form-group">
                <label>مفتاح TMDB API</label>
                <input type="text" name="tmdb_api_key" class="form-control" value="<?= htmlspecialchars($settings['tmdb_api_key'] ?? '') ?>" dir="ltr">
            </div>
            <div class="form-group">
                <label>نوع البث المباشر</label>
                <select name="live_stream_type" class="form-control" onchange="toggleLiveStreamURL(this.value)">
                    <option value="builtin" <?= ($settings['live_stream_type'] ?? 'builtin') === 'builtin' ? 'selected' : '' ?>>البث المدمج بالاستراحة</option>
                    <option value="external" <?= ($settings['live_stream_type'] ?? '') === 'external' ? 'selected' : '' ?>>رابط خارجي</option>
                </select>
            </div>
            <div class="form-group" id="live_stream_url_group" style="display: <?= ($settings['live_stream_type'] ?? 'builtin') === 'external' ? 'block' : 'none' ?>;">
                <label>رابط البث الخارجي</label>
                <input type="text" name="live_stream_external_url" class="form-control" value="<?= htmlspecialchars($settings['live_stream_external_url'] ?? '') ?>" dir="ltr" placeholder="https://external-stream.com">
            </div>
        </div>
    </div>

    <script>
    function toggleLiveStreamURL(value) {
        document.getElementById('live_stream_url_group').style.display = (value === 'external') ? 'block' : 'none';
    }
    function toggleBannerSettings(value) {
        document.getElementById('banner_settings_group').style.display = (value === '1') ? 'grid' : 'none';
    }
    function toggleDownloadSettings(value) {
        document.getElementById('download_settings_group').style.display = (value === '1') ? 'contents' : 'none';
    }
    function toggleSpeedLimitInput(value) {
        document.getElementById('speed_limit_input_group').style.display = (value === '1') ? 'block' : 'none';
    }
    </script>

    <!-- Player Settings -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="fas fa-play-circle" style="color:#8B5CF6;margin-left:6px;"></i> إعدادات المشغل</div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="form-group">
                <label>المشغل الافتراضي</label>
                <select name="default_player" class="form-control">
                    <option value="plyr" <?= ($settings['default_player'] ?? 'plyr') === 'plyr' ? 'selected' : '' ?>>Plyr (الافتراضي)</option>
                    <option value="videojs" <?= ($settings['default_player'] ?? '') === 'videojs' ? 'selected' : '' ?>>Video.js</option>
                    <option value="flowplayer" <?= ($settings['default_player'] ?? '') === 'flowplayer' ? 'selected' : '' ?>>Flowplayer</option>
                    <option value="theoplayer" <?= ($settings['default_player'] ?? '') === 'theoplayer' ? 'selected' : '' ?>>THEOPlayer</option>
                    <option value="jwplayer" <?= ($settings['default_player'] ?? '') === 'jwplayer' ? 'selected' : '' ?>>JWPlayer</option>
                    <option value="brightcove" <?= ($settings['default_player'] ?? '') === 'brightcove' ? 'selected' : '' ?>>Brightcove</option>
                    <option value="mux" <?= ($settings['default_player'] ?? '') === 'mux' ? 'selected' : '' ?>>Mux Player</option>
                    <option value="kaltura" <?= ($settings['default_player'] ?? '') === 'kaltura' ? 'selected' : '' ?>>Kaltura</option>
                    <option value="hlsjs" <?= ($settings['default_player'] ?? '') === 'hlsjs' ? 'selected' : '' ?>>hls.js (Native)</option>
                    <option value="dashjs" <?= ($settings['default_player'] ?? '') === 'dashjs' ? 'selected' : '' ?>>dash.js</option>
                    <option value="jplayer" <?= ($settings['default_player'] ?? '') === 'jplayer' ? 'selected' : '' ?>>jPlayer</option>
                    <option value="cloudinary" <?= ($settings['default_player'] ?? '') === 'cloudinary' ? 'selected' : '' ?>>Cloudinary</option>
                    <option value="mediaelement" <?= ($settings['default_player'] ?? '') === 'mediaelement' ? 'selected' : '' ?>>Mediaelement.js</option>
                    <option value="clappr" <?= ($settings['default_player'] ?? '') === 'clappr' ? 'selected' : '' ?>>Clappr</option>
                    <option value="html5" <?= ($settings['default_player'] ?? '') === 'html5' ? 'selected' : '' ?>>HTML5 البسيط</option>
                </select>
            </div>
            <div class="form-group">
                <label>السماح بالتحميل</label>
                <select name="enable_download" class="form-control" onchange="toggleDownloadSettings(this.value)">
                    <option value="1" <?= ($settings['enable_download'] ?? '1') === '1' ? 'selected' : '' ?>>نعم</option>
                    <option value="0" <?= ($settings['enable_download'] ?? '1') === '0' ? 'selected' : '' ?>>لا</option>
                </select>
            </div>
            <div id="download_settings_group" style="display: <?= ($settings['enable_download'] ?? '1') === '1' ? 'contents' : 'none' ?>;">
                <div class="form-group">
                    <label>تحديد سرعة التحميل</label>
                    <select name="download_speed_limit_enabled" class="form-control" onchange="toggleSpeedLimitInput(this.value)">
                        <option value="0" <?= ($settings['download_speed_limit_enabled'] ?? '0') === '0' ? 'selected' : '' ?>>غير محدود</option>
                        <option value="1" <?= ($settings['download_speed_limit_enabled'] ?? '0') === '1' ? 'selected' : '' ?>>تحديد السرعة</option>
                    </select>
                </div>
                <div class="form-group" id="speed_limit_input_group" style="display: <?= ($settings['download_speed_limit_enabled'] ?? '0') === '1' ? 'block' : 'none' ?>;">
                    <label>سرعة التحميل (KB/s)</label>
                    <input type="number" name="download_speed_limit" class="form-control" value="<?= htmlspecialchars($settings['download_speed_limit'] ?? '512') ?>" min="1" placeholder="مثلاً: 512">
                    <div class="form-hint">مثال: 1024 تعادل 1MB/s</div>
                </div>
            </div>
            <div class="form-group">
                <label>تفعيل TMDB</label>
                <select name="enable_tmdb" class="form-control">
                    <option value="1" <?= ($settings['enable_tmdb'] ?? '1') === '1' ? 'selected' : '' ?>>نعم</option>
                    <option value="0" <?= ($settings['enable_tmdb'] ?? '1') === '0' ? 'selected' : '' ?>>لا</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Access & Security -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="fas fa-shield-alt" style="color:var(--success);margin-left:6px;"></i> الوصول والأمان</div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="form-group">
                <label>قفل الموقع</label>
                <select name="site_locked" class="form-control">
                    <option value="0" <?= ($settings['site_locked'] ?? '0') === '0' ? 'selected' : '' ?>>مفتوح</option>
                    <option value="1" <?= ($settings['site_locked'] ?? '0') === '1' ? 'selected' : '' ?>>مقفل</option>
                </select>
            </div>
            <div class="form-group">
                <label>رسالة القفل</label>
                <input type="text" name="site_lock_message" class="form-control" value="<?= htmlspecialchars($settings['site_lock_message'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>وضع الصيانة</label>
                <select name="maintenance_mode" class="form-control">
                    <option value="0" <?= ($settings['maintenance_mode'] ?? '0') === '0' ? 'selected' : '' ?>>معطل</option>
                    <option value="1" <?= ($settings['maintenance_mode'] ?? '0') === '1' ? 'selected' : '' ?>>مفعل</option>
                </select>
            </div>
            <div class="form-group">
                <label>رسالة الصيانة</label>
                <input type="text" name="maintenance_message" class="form-control" value="<?= htmlspecialchars($settings['maintenance_message'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>التسجيل</label>
                <select name="enable_registration" class="form-control">
                    <option value="0" <?= ($settings['enable_registration'] ?? '0') === '0' ? 'selected' : '' ?>>معطل</option>
                    <option value="1" <?= ($settings['enable_registration'] ?? '0') === '1' ? 'selected' : '' ?>>مفعل</option>
                </select>
            </div>
            <div class="form-group">
                <label>الموافقة التلقائية على المستخدمين</label>
                <select name="auto_approve_users" class="form-control">
                    <option value="0" <?= ($settings['auto_approve_users'] ?? '0') === '0' ? 'selected' : '' ?>>لا</option>
                    <option value="1" <?= ($settings['auto_approve_users'] ?? '0') === '1' ? 'selected' : '' ?>>نعم</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Features -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="fas fa-puzzle-piece" style="color:var(--warning);margin-left:6px;"></i> الميزات</div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
            <div class="form-group">
                <label>مدة علامة "جديد" (بالأيام)</label>
                <input type="number" name="new_content_days" class="form-control" value="<?= htmlspecialchars($settings['new_content_days'] ?? '7') ?>" min="0" max="365">
                <div class="form-hint">0 لتعطيل العلامة</div>
            </div>
            <div class="form-group">
                <label>شريط الأخبار</label>
                <select name="ticker_enabled" class="form-control">
                    <option value="0" <?= ($settings['ticker_enabled'] ?? '0') === '0' ? 'selected' : '' ?>>معطل</option>
                    <option value="1" <?= ($settings['ticker_enabled'] ?? '0') === '1' ? 'selected' : '' ?>>مفعل</option>
                </select>
            </div>
            <div class="form-group" style="grid-column: span 2;">
                <label>نص شريط الأخبار</label>
                <textarea name="ticker_text" class="form-control" rows="3" placeholder="اكتب الأخبار هنا..."><?= htmlspecialchars($settings['ticker_text'] ?? '') ?></textarea>
            </div>
            <div class="form-group">
                <label>سرعة الشريط</label>
                <input type="number" name="ticker_speed" class="form-control" value="<?= htmlspecialchars($settings['ticker_speed'] ?? '50') ?>" min="10" max="200">
            </div>
            <div class="form-group">
                <label>لون خلفية الشريط</label>
                <input type="color" name="ticker_bg_color" class="form-control" value="<?= htmlspecialchars($settings['ticker_bg_color'] ?? '#000000') ?>" style="height: 38px; padding: 2px;">
            </div>
            <div class="form-group">
                <label>لون نص الشريط</label>
                <input type="color" name="ticker_text_color" class="form-control" value="<?= htmlspecialchars($settings['ticker_text_color'] ?? '#ffffff') ?>" style="height: 38px; padding: 2px;">
            </div>
            <div class="form-group">
                <label>عرض الصور المتحركة (Carousel)</label>
                <select name="enable_carousel" class="form-control">
                    <option value="0" <?= ($settings['enable_carousel'] ?? '0') === '0' ? 'selected' : '' ?>>معطل</option>
                    <option value="1" <?= ($settings['enable_carousel'] ?? '0') === '1' ? 'selected' : '' ?>>مفعل</option>
                </select>
            </div>
            <div class="form-group">
                <label>البانر</label>
                <select name="enable_banner" class="form-control" onchange="toggleBannerSettings(this.value)">
                    <option value="0" <?= ($settings['enable_banner'] ?? '0') === '0' ? 'selected' : '' ?>>معطل</option>
                    <option value="1" <?= ($settings['enable_banner'] ?? '0') === '1' ? 'selected' : '' ?>>مفعل</option>
                </select>
            </div>
            <div id="banner_settings_group" style="display: <?= ($settings['enable_banner'] ?? '0') === '1' ? 'grid' : 'none' ?>; grid-column: span 2; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div class="form-group">
                    <label>عنوان البانر</label>
                    <input type="text" name="banner_title" class="form-control" value="<?= htmlspecialchars($settings['banner_title'] ?? '') ?>" placeholder="مثلاً: استراحة الأفلام">
                </div>
                <div class="form-group">
                    <label>وصف البانر</label>
                    <input type="text" name="banner_subtitle" class="form-control" value="<?= htmlspecialchars($settings['banner_subtitle'] ?? '') ?>" placeholder="مثلاً: استمتع بمشاهدة أحدث الأفلام">
                </div>
            </div>
            <div class="form-group">
                <label>دعم url.txt</label>
                <select name="url_txt_enabled" class="form-control">
                    <option value="1" <?= ($settings['url_txt_enabled'] ?? '1') === '1' ? 'selected' : '' ?>>مفعل</option>
                    <option value="0" <?= ($settings['url_txt_enabled'] ?? '1') === '0' ? 'selected' : '' ?>>معطل</option>
                </select>
            </div>
            <div class="form-group">
                <label>هدف فتح url.txt</label>
                <select name="url_txt_target" class="form-control">
                    <option value="_blank" <?= ($settings['url_txt_target'] ?? '_blank') === '_blank' ? 'selected' : '' ?>>نافذة جديدة</option>
                    <option value="_self" <?= ($settings['url_txt_target'] ?? '_blank') === '_self' ? 'selected' : '' ?>>نفس النافذة</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Theme -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="fas fa-palette" style="color:#EC4899;margin-left:6px;"></i> الثيم النشط</div>
        </div>
        <div class="form-group">
            <label>الثيم</label>
            <select name="active_theme" class="form-control" style="max-width:300px;">
                <option value="dark_cinema" <?= ($settings['active_theme'] ?? 'dark_cinema') === 'dark_cinema' ? 'selected' : '' ?>>سينمائي داكن</option>
                <option value="light_modern" <?= ($settings['active_theme'] ?? 'dark_cinema') === 'light_modern' ? 'selected' : '' ?>>عصري فاتح</option>
            </select>
        </div>
    </div>

    <div style="position:sticky;bottom:0;background:var(--bg-dark);padding:16px 0;border-top:1px solid var(--border);display:flex;gap:12px;">
        <button type="submit" class="btn btn-primary" style="padding:12px 32px;font-size:15px;">
            <i class="fas fa-save"></i> حفظ الإعدادات
        </button>
    </div>
</form>

    </main>

<script>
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
            alert('تم الرفع بنجاح! لا تنسى حفظ الإعدادات.');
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
</body>
</html>

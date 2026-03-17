/**
 * JavaScript لصفحة stream_manager.php
 * جميع الوظائف لضمان عمل الصفحة بشكل صحيح
 */

// ===== Toast System =====
function showToast(msg, type = 'info', title = '', timeout = 4000) {
  try {
    const box = document.getElementById('toastBox');
    if (!box) {
      console.error('Toast box not found');
      alert(msg); // Fallback
      return;
    }

    const el = document.createElement('div');
    const icons = {
      success: 'fas fa-check-circle',
      error: 'fas fa-times-circle',
      warning: 'fas fa-exclamation-triangle',
      info: 'fas fa-info-circle'
    };

    const iconClass = icons[type] || icons.info;
    const toastType = type === 'success' ? 'success' : type === 'error' ? 'error' : type === 'warning' ? 'warning' : 'info';

    el.className = `toast ${toastType}`;
    el.innerHTML = `
      <i class="${iconClass} toast-icon"></i>
      <div class="toast-content">
        ${title ? `<div class="toast-title">${title}</div>` : ''}
        <div class="toast-msg">${msg}</div>
      </div>
      <i class="fas fa-times toast-close" onclick="this.closest('.toast').classList.remove('show'); this.closest('.toast').classList.add('hide');"></i>
    `;

    box.appendChild(el);
    requestAnimationFrame(() => el.classList.add('show'));

    setTimeout(() => {
      el.classList.remove('show');
      el.classList.add('hide');
      el.addEventListener('transitionend', () => el.remove(), { once: true });
    }, timeout);
  } catch (e) {
    console.error('Error showing toast:', e);
    alert(msg); // Fallback
  }
}

// ===== Fetch Helpers =====
async function post(api, data = {}, timeout = 30000) {
  try {
    // إنشاء AbortController للـ timeout
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), timeout);
    
    const res = await fetch('?api=' + api, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(data),
      signal: controller.signal
    });
    
    clearTimeout(timeoutId);
    
    if (!res.ok) {
      throw new Error('Network response was not ok: ' + res.status);
    }
    const json = await res.json();
    return json;
  } catch (error) {
    if (error.name === 'AbortError') {
      console.error('POST Timeout:', api);
      return { ok: false, msg: 'انتهت مهلة الاتصال - قد تستغرق العملية وقتاً أطول' };
    }
    console.error('POST Error:', error);
    return { ok: false, msg: 'خطأ في الاتصال: ' + error.message };
  }
}

async function postJson(api, data = {}, timeout = 30000) {
  try {
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), timeout);
    const res = await fetch('?api=' + api, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
      signal: controller.signal
    });
    clearTimeout(timeoutId);
    if (!res.ok) {
      throw new Error('Network response was not ok: ' + res.status);
    }
    return await res.json();
  } catch (error) {
    if (error.name === 'AbortError') {
      console.error('postJson Timeout:', api);
      return { ok: false, msg: 'انتهت مهلة الاتصال' };
    }
    console.error('postJson Error:', error);
    return { ok: false, msg: 'خطأ في الاتصال: ' + error.message };
  }
}

async function get(api) {
  try {
    const res = await fetch('?api=' + api, { cache: 'no-store' });
    if (!res.ok) {
      throw new Error('Network response was not ok: ' + res.status);
    }
    const text = await res.text();
    if (!text) {
      return { ok: false, msg: 'Empty response from server' };
    }
    try {
      return JSON.parse(text);
    } catch (e) {
      console.error('GET JSON parse error:', text);
      return { ok: false, msg: 'Invalid JSON from server' };
    }
  } catch (error) {
    console.error('GET Error:', error);
    return { ok: false, msg: 'خطأ في الاتصال: ' + error.message };
  }
}

// ===== Actions =====
async function savePaths() {
  try {
    const ffmpegEl = document.getElementById('ffmpeg_path');
    const nginxBinEl = document.getElementById('nginx_bin');
    const nginxPrefixEl = document.getElementById('nginx_prefix');
    const nginxConfEl = document.getElementById('nginx_conf');

    if (!ffmpegEl || !nginxBinEl || !nginxPrefixEl || !nginxConfEl) {
      showToast('خطأ: لم يتم العثور على حقول الإدخال', 'error', 'خطأ');
      return;
    }

    const payload = {
      ffmpeg_path: ffmpegEl.value.trim(),
      nginx_bin: nginxBinEl.value.trim(),
      nginx_prefix: nginxPrefixEl.value.trim(),
      nginx_conf: nginxConfEl.value.trim(),
      auto_restart_enabled: document.getElementById('auto_restart_enabled')?.checked ?? true,
      restart_delay_seconds: document.getElementById('restart_delay_seconds')?.value || 5,
      max_restart_attempts: document.getElementById('max_restart_attempts')?.value || 5,
      health_stale_seconds: document.getElementById('health_stale_seconds')?.value || 15,
      hls_base_dir: document.getElementById('hls_base_dir')?.value || '',
      hls_time: document.getElementById('hls_time_default')?.value || 4,
      hls_list_size: document.getElementById('hls_list_size_default')?.value || 6
    };

    showToast('جاري حفظ المسارات...', 'info', 'جاري');
    const r = await postJson('save_paths', payload);
    showToast(
      r.ok ? 'تم حفظ المسارات بنجاح' : ('فشل حفظ المسارات: ' + (r.msg || '')),
      r.ok ? 'success' : 'error',
      r.ok ? 'نجح' : 'خطأ'
    );
  } catch (error) {
    console.error('savePaths Error:', error);
    showToast('خطأ في حفظ المسارات: ' + error.message, 'error', 'خطأ');
  }
}

async function testFF() {
  try {
    showToast('جاري اختبار FFmpeg...', 'info', 'جاري');
    const r = await get('test_ffmpeg');
    const el = document.getElementById('ffTest');
    if (el) {
      el.textContent =
        (r.ok ? 'FFmpeg OK ✅' : 'تعذّر التحقق ❌') +
        (r.out ? '\n' + (Array.isArray(r.out) ? r.out.join('\n') : r.out) : '');
    }
    showToast(
      r.ok ? 'FFmpeg يعمل بشكل سليم' : ('تعذّر التحقق من FFmpeg: ' + (r.msg || '')),
      r.ok ? 'success' : 'error',
      r.ok ? 'نجح' : 'خطأ'
    );
  } catch (error) {
    console.error('testFF Error:', error);
    showToast('خطأ في اختبار FFmpeg: ' + error.message, 'error', 'خطأ');
  }
}

async function nginxStart() {
  try {
    const btn = document.getElementById('nginxStartBtn');
    const stopBtn = document.getElementById('nginxStopBtn');
    
    if (btn) {
      btn.disabled = true;
      const originalHTML = btn.innerHTML;
      btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري التشغيل...';
      
      showToast('جاري تشغيل Nginx...', 'info', 'جاري');
      
      // استخدام timeout أقصر (8 ثوان) للـ nginx_start
      const r = await post('nginx_start', {}, 8000);
      
      const ngMsgEl = document.getElementById('ngMsg');
      if (ngMsgEl) {
        if (r.ok) {
          ngMsgEl.textContent = '✅ ' + (r.msg || 'تم تشغيل Nginx بنجاح');
          ngMsgEl.style.color = '#10b981';
          ngMsgEl.style.fontWeight = '600';
        } else {
          ngMsgEl.textContent = '❌ خطأ: ' + (r.msg || 'فشل التشغيل');
          ngMsgEl.style.color = '#ef4444';
          ngMsgEl.style.fontWeight = '600';
        }
      }
      
      showToast(
        r.ok ? (r.msg || 'Nginx بدأ العمل بنجاح ✅') : 'فشل تشغيل Nginx: ' + (r.msg || ''),
        r.ok ? 'success' : 'error',
        r.ok ? 'نجح' : 'خطأ'
      );
      
      btn.disabled = false;
      btn.innerHTML = originalHTML;
      
      if (stopBtn) {
        stopBtn.disabled = false;
      }
    } else {
      // Fallback إذا لم يوجد الزر
      showToast('جاري تشغيل Nginx...', 'info', 'جاري');
      
      // استخدام timeout أقصر (8 ثوان) للـ nginx_start
      const r = await post('nginx_start', {}, 8000);
      
      const ngMsgEl = document.getElementById('ngMsg');
      if (ngMsgEl) {
        ngMsgEl.textContent = r.ok ? '✅ ' + (r.msg || 'تم تشغيل Nginx') : '❌ خطأ: ' + (r.msg || '');
        ngMsgEl.style.color = r.ok ? '#10b981' : '#ef4444';
      }
      showToast(
        r.ok ? (r.msg || 'Nginx بدأ العمل بنجاح ✅') : 'فشل تشغيل Nginx: ' + (r.msg || ''),
        r.ok ? 'success' : 'error',
        r.ok ? 'نجح' : 'خطأ'
      );
    }
  } catch (error) {
    console.error('nginxStart Error:', error);
    showToast('خطأ في تشغيل Nginx: ' + error.message, 'error', 'خطأ');
    const btn = document.getElementById('nginxStartBtn');
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = '<i class="fas fa-play"></i> تشغيل Nginx';
    }
    const ngMsgEl = document.getElementById('ngMsg');
    if (ngMsgEl) {
      ngMsgEl.textContent = '❌ خطأ: ' + error.message;
      ngMsgEl.style.color = '#ef4444';
    }
  }
}

async function nginxStop() {
  try {
    const btn = document.getElementById('nginxStopBtn');
    const startBtn = document.getElementById('nginxStartBtn');
    
    if (btn) {
      btn.disabled = true;
      const originalHTML = btn.innerHTML;
      btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإيقاف...';
      
      showToast('جاري إيقاف Nginx...', 'info', 'جاري');
      
      const r = await post('nginx_stop', {});
      
      const ngMsgEl = document.getElementById('ngMsg');
      if (ngMsgEl) {
        if (r.ok) {
          ngMsgEl.textContent = '⏹️ تم إيقاف Nginx بنجاح';
          ngMsgEl.style.color = '#f59e0b';
          ngMsgEl.style.fontWeight = '600';
        } else {
          ngMsgEl.textContent = '❌ خطأ: ' + (r.msg || 'فشل الإيقاف');
          ngMsgEl.style.color = '#ef4444';
          ngMsgEl.style.fontWeight = '600';
        }
      }
      
      showToast(
        r.ok ? 'Nginx تم إيقافه بنجاح ⏹️' : 'فشل إيقاف Nginx: ' + (r.msg || ''),
        r.ok ? 'success' : 'error',
        r.ok ? 'نجح' : 'خطأ'
      );
      
      btn.disabled = false;
      btn.innerHTML = originalHTML;
      
      if (startBtn) {
        startBtn.disabled = false;
      }
    } else {
      // Fallback إذا لم يوجد الزر
      showToast('جاري إيقاف Nginx...', 'info', 'جاري');
      const r = await post('nginx_stop', {});
      const ngMsgEl = document.getElementById('ngMsg');
      if (ngMsgEl) {
        ngMsgEl.textContent = r.ok ? '⏹️ تم إيقاف Nginx' : '❌ خطأ: ' + (r.msg || '');
        ngMsgEl.style.color = r.ok ? '#f59e0b' : '#ef4444';
      }
      showToast(
        r.ok ? 'Nginx تم إيقافه بنجاح ⏹️' : 'فشل إيقاف Nginx: ' + (r.msg || ''),
        r.ok ? 'success' : 'error',
        r.ok ? 'نجح' : 'خطأ'
      );
    }
  } catch (error) {
    console.error('nginxStop Error:', error);
    showToast('خطأ في إيقاف Nginx: ' + error.message, 'error', 'خطأ');
    const btn = document.getElementById('nginxStopBtn');
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = '<i class="fas fa-stop"></i> إيقاف Nginx';
    }
  }
}

async function refreshDevices() {
  try {
    const st = document.getElementById('devStatus');
    if (st) st.textContent = 'جارِ التحديث...';

    const r = await get('devices');
    if (r.ok) {
      const vs = document.getElementById('video_name');
      const as = document.getElementById('audio_name');
      if (vs) {
        vs.innerHTML = '<option value="">— اختر —</option>';
        if (Array.isArray(r.video)) {
          r.video.forEach((it) => {
            const o = document.createElement('option');
            o.value = it.name || '';
            o.textContent = it.label || it.name || '';
            vs.appendChild(o);
          });
        }
      }
      if (as) {
        as.innerHTML = '<option value="">— بدون صوت —</option>';
        if (Array.isArray(r.audio)) {
          r.audio.forEach((it) => {
            const o = document.createElement('option');
            o.value = it.name || '';
            o.textContent = it.label || it.name || '';
            as.appendChild(o);
          });
        }
      }
      const osApiEl = document.getElementById('osApi');
      if (osApiEl) osApiEl.textContent = r.os_api || '';
      if (st) st.textContent = 'تم';
      showToast('تم تحديث قائمة الأجهزة بنجاح', 'success', 'نجح');
    } else {
      if (st) st.textContent = 'خطأ';
      showToast('تعذّر تحديث الأجهزة: ' + (r.msg || ''), 'error', 'خطأ');
    }
  } catch (error) {
    console.error('refreshDevices Error:', error);
    showToast('خطأ في تحديث الأجهزة: ' + error.message, 'error', 'خطأ');
  }
}

function toggleInputMode() {
  try {
    const inputTypeEl = document.getElementById('input_type');
    if (!inputTypeEl) return;

    const t = inputTypeEl.value;
    const isUrl = t === 'url';
    const isFile = t === 'file';
    const isFolder = t === 'folder';
    const isDevice = t === 'device';
    const isScreen = t === 'screen';

    const deviceBox = document.getElementById('deviceBox');
    const urlBox = document.getElementById('urlBox');
    const rtspBox = document.getElementById('rtspBox');
    const fileBox = document.getElementById('fileBox');
    const folderBox = document.getElementById('folderBox');
    const screenRegionBox = document.getElementById('screenRegionBox');
    const videoDeviceBox = document.getElementById('videoDeviceBox');

    if (deviceBox) deviceBox.classList.toggle('hidden', !(isDevice || isScreen));
    if (urlBox) urlBox.classList.toggle('hidden', !isUrl);
    if (fileBox) fileBox.classList.toggle('hidden', !isFile);
    if (folderBox) folderBox.classList.toggle('hidden', !isFolder);
    if (screenRegionBox) screenRegionBox.classList.toggle('hidden', !isScreen);
    if (videoDeviceBox) videoDeviceBox.classList.toggle('hidden', isScreen);

    const inputUrlEl = document.getElementById('input_url');
    if (rtspBox && inputUrlEl) {
      const url = (inputUrlEl.value || '').trim().toLowerCase();
      rtspBox.classList.toggle('hidden', !(isUrl && url.startsWith('rtsp://')));
    }
  } catch (error) {
    console.error('toggleInputMode Error:', error);
  }
}

function toggleOutputMode() {
  try {
    const modeEl = document.getElementById('out_mode');
    const mode = modeEl ? modeEl.value : 'rtmp';
    const showHls = (mode === 'hls' || mode === 'both');
    const hlsTimingBox = document.getElementById('hlsTimingBox');
    const hlsOutputBox = document.getElementById('hlsOutputBox');
    if (hlsTimingBox) hlsTimingBox.classList.toggle('hidden', !showHls);
    if (hlsOutputBox) hlsOutputBox.classList.toggle('hidden', !showHls);
  } catch (error) {
    console.error('toggleOutputMode Error:', error);
  }
}

// جعل جميع الوظائف متاحة في النطاق العام
window.showToast = showToast;
window.post = post;
window.postJson = postJson;
window.get = get;
window.savePaths = savePaths;
window.testFF = testFF;
window.nginxStart = nginxStart;
window.nginxStop = nginxStop;
window.refreshDevices = refreshDevices;
window.toggleInputMode = toggleInputMode;
window.toggleOutputMode = toggleOutputMode;

// ===== Monitor Handling =====
const MonitorManager = (() => {
  let monitors = [];
  let activeId = 'monitor1';

  function getHeuristicMonitors() {
    const dpr = window.devicePixelRatio || 1;
    const width = Math.round(screen.width * dpr);
    const height = Math.round(screen.height * dpr);
    const list = [{
      id: 'monitor1',
      label: `Monitor 1 (${width}x${height})`,
      width,
      height,
      offsetX: 0,
      offsetY: 0
    }];

    // Heuristic for wide desktops: split into two monitors
    if (width >= height * 1.8) {
      const half = Math.round(width / 2);
      list[0].width = half;
      list[0].label = `Monitor 1 (${half}x${height})`;
      list.push({
        id: 'monitor2',
        label: `Monitor 2 (${width - half}x${height})`,
        width: width - half,
        height,
        offsetX: half,
        offsetY: 0
      });
    }
    return list;
  }

  function loadMonitors() {
    const stored = localStorage.getItem('sm_monitors');
    if (stored) {
      try {
        monitors = JSON.parse(stored) || [];
      } catch (_) {
        monitors = [];
      }
    }
    if (!Array.isArray(monitors) || monitors.length === 0) {
      monitors = getHeuristicMonitors();
    }
    render();
  }

  function render() {
    const sel = document.getElementById('monitor_select');
    if (!sel) return;
    sel.innerHTML = '';
    monitors.forEach(m => {
      const opt = document.createElement('option');
      opt.value = m.id;
      opt.textContent = m.label;
      sel.appendChild(opt);
    });
    sel.value = activeId && monitors.find(m => m.id === activeId) ? activeId : monitors[0]?.id;
    activeId = sel.value;
  }

  function getActive() {
    return monitors.find(m => m.id === activeId) || monitors[0];
  }

  function onMonitorChange() {
    const sel = document.getElementById('monitor_select');
    if (sel) activeId = sel.value;
    if (window.CaptureModes) CaptureModes.onMonitorChange();
  }

  function detectPrimary() {
    monitors = getHeuristicMonitors();
    activeId = monitors[0]?.id || 'monitor1';
    localStorage.setItem('sm_monitors', JSON.stringify(monitors));
    render();
    if (window.CaptureModes) CaptureModes.onMonitorChange();
  }

  function addManual() {
    const name = prompt('اسم الشاشة', `Monitor ${monitors.length + 1}`);
    if (!name) return;
    const width = parseInt(prompt('العرض', '1920') || '1920', 10);
    const height = parseInt(prompt('الطول', '1080') || '1080', 10);
    const offsetX = parseInt(prompt('Offset X', '0') || '0', 10);
    const offsetY = parseInt(prompt('Offset Y', '0') || '0', 10);
    monitors.push({
      id: `monitor${monitors.length + 1}`,
      label: `${name} (${width}x${height})`,
      width,
      height,
      offsetX,
      offsetY
    });
    localStorage.setItem('sm_monitors', JSON.stringify(monitors));
    render();
  }

  async function saveToServer() {
    const payload = monitors.map(m => ({
      id: m.id,
      name: m.label || m.id,
      x: m.offsetX || 0,
      y: m.offsetY || 0,
      width: m.width,
      height: m.height
    }));
    await postJson('save_monitors', { monitors: payload });
  }

  function init() {
    loadMonitors();
  }

  return { loadMonitors, getActive, onMonitorChange, detectPrimary, addManual, saveToServer, init };
})();
window.MonitorManager = MonitorManager;

// ===== Capture Mode Logic =====
const CaptureModes = (() => {
  function setInputs(values) {
    const fields = ['offset_x','offset_y','width','height'];
    fields.forEach(k => {
      const el = document.getElementById(k);
      if (el && values[k] !== undefined) el.value = values[k];
    });
  }

  function getMonitorMeta() {
    const m = MonitorManager.getActive();
    return m ? { id: m.id, width: m.width, height: m.height, offsetX: m.offsetX, offsetY: m.offsetY } : null;
  }

  function onModeChange() {
    const mode = document.getElementById('capture_mode')?.value || 'custom';
    if (mode === 'fullscreen') {
      const m = MonitorManager.getActive();
      if (m) setInputs({ offset_x: m.offsetX, offset_y: m.offsetY, width: m.width, height: m.height });
    } else if (mode === 'window') {
      applyWindowPreset();
    }
  }

  function onMonitorChange() {
    const mode = document.getElementById('capture_mode')?.value || 'custom';
    if (mode !== 'custom') onModeChange();
  }

  function applyWindowPreset() {
    const preset = document.getElementById('window_preset')?.value || '1280x720';
    const m = MonitorManager.getActive();
    if (!m) return;
    let width = 1280;
    let height = 720;
    if (preset === '1920x1080') { width = 1920; height = 1080; }
    if (preset === 'pip') { width = 640; height = 360; }

    // Centered offsets; PiP uses bottom-right with padding
    let offsetX = m.offsetX + Math.max(0, Math.round((m.width - width) / 2));
    let offsetY = m.offsetY + Math.max(0, Math.round((m.height - height) / 2));
    if (preset === 'pip') {
      const pad = 20;
      offsetX = m.offsetX + Math.max(0, m.width - width - pad);
      offsetY = m.offsetY + Math.max(0, m.height - height - pad);
    }
    setInputs({ offset_x: offsetX, offset_y: offsetY, width, height });
  }

  return { onModeChange, onMonitorChange, applyWindowPreset, getMonitorMeta };
})();
window.CaptureModes = CaptureModes;

// ===== Overlay UI =====
const RegionOverlay = (() => {
  let isDragging = false;
  let isOpen = false;
  let start = { x: 0, y: 0 };
  let rect = { x: 0, y: 0, w: 0, h: 0 };
  let lastCoords = null;
  let activePointerId = null;
  const supportsPointer = typeof window !== 'undefined' && 'PointerEvent' in window;

  const overlay = () =>
    document.querySelector('#captureOverlay[tabindex]') ||
    document.querySelector('#captureOverlay');
  const selection = () => {
    const ov = overlay();
    return ov ? ov.querySelector('.capture-selection') : document.querySelector('#captureSelection');
  };
  const confirmModal = () =>
    document.querySelector('#captureConfirmModal.capture-modal') ||
    document.getElementById('captureConfirmModal');
  const confirmText = () => {
    const modal = confirmModal();
    return modal ? modal.querySelector('#captureConfirmText') : document.getElementById('captureConfirmText');
  };

  function open() {
    const ov = overlay();
    if (!ov) return;
    if (isOpen) return;
    isOpen = true;
    document.body.style.overflow = 'hidden';
    document.body.classList.add('capture-lock');
    document.body.appendChild(ov);
    ov.classList.remove('hidden');
    ov.classList.add('open');
    ov.style.display = 'block';
    ov.style.background = 'rgba(0, 0, 0, 0.55)';
    ov.style.position = 'fixed';
    ov.style.inset = '0';
    ov.style.zIndex = '2147483647';
    ov.style.pointerEvents = 'auto';
    ov.setAttribute('aria-hidden', 'false');
    ov.focus();
    if (supportsPointer) {
      ov.addEventListener('pointerdown', onPointerDown);
      window.addEventListener('pointermove', onPointerMove);
      window.addEventListener('pointerup', onPointerUp);
      window.addEventListener('pointercancel', onPointerUp);
    } else {
      ov.addEventListener('mousedown', onMouseDown);
      window.addEventListener('mousemove', onMouseMove);
      window.addEventListener('mouseup', onMouseUp);
    }
    window.addEventListener('keydown', onKeyDown);
  }

  function closeOverlay() {
    const ov = overlay();
    if (!ov) return;
    isOpen = false;
    document.body.style.overflow = '';
    document.body.classList.remove('capture-lock');
    ov.classList.add('hidden');
    ov.classList.remove('open');
    ov.style.display = 'none';
    ov.setAttribute('aria-hidden', 'true');
    const sel = selection();
    if (sel) sel.style.display = 'none';
    if (supportsPointer) {
      ov.removeEventListener('pointerdown', onPointerDown);
      window.removeEventListener('pointermove', onPointerMove);
      window.removeEventListener('pointerup', onPointerUp);
      window.removeEventListener('pointercancel', onPointerUp);
    } else {
      ov.removeEventListener('mousedown', onMouseDown);
      window.removeEventListener('mousemove', onMouseMove);
      window.removeEventListener('mouseup', onMouseUp);
    }
    window.removeEventListener('keydown', onKeyDown);
    activePointerId = null;
  }

  function onKeyDown(e) {
    if (e.key === 'Escape') {
      cancelSelection();
    }
  }

  function onMouseDown(e) {
    if (e.button !== 0) return;
    e.preventDefault();
    isDragging = true;
    start = { x: e.clientX, y: e.clientY };
    rect = { x: e.clientX, y: e.clientY, w: 0, h: 0 };
    const sel = selection();
    if (sel) {
      sel.style.display = 'block';
      sel.style.left = `${rect.x}px`;
      sel.style.top = `${rect.y}px`;
      sel.style.width = '0px';
      sel.style.height = '0px';
    }
  }

  function onMouseMove(e) {
    if (!isDragging) return;
    updateRect(e.clientX, e.clientY);
  }

  function onMouseUp() {
    if (!isDragging) return;
    isDragging = false;
    syncRectFromSelection();
    if (rect.w < 2 || rect.h < 2) {
      showToast('يجب تحديد مساحة صالحة', 'warning');
      return;
    }
    showConfirm();
  }

  function onPointerDown(e) {
    if (e.button !== 0) return;
    e.preventDefault();
    activePointerId = e.pointerId;
    const ov = overlay();
    if (ov && ov.setPointerCapture) {
      ov.setPointerCapture(e.pointerId);
    }
    isDragging = true;
    start = { x: e.clientX, y: e.clientY };
    rect = { x: e.clientX, y: e.clientY, w: 0, h: 0 };
    const sel = selection();
    if (sel) {
      sel.style.display = 'block';
      sel.style.left = `${rect.x}px`;
      sel.style.top = `${rect.y}px`;
      sel.style.width = '0px';
      sel.style.height = '0px';
    }
  }

  function onPointerMove(e) {
    if (!isDragging) return;
    if (activePointerId !== null && e.pointerId !== activePointerId) return;
    updateRect(e.clientX, e.clientY);
  }

  function onPointerUp(e) {
    if (!isDragging) return;
    if (activePointerId !== null && e.pointerId !== activePointerId) return;
    isDragging = false;
    const ov = overlay();
    if (ov && ov.releasePointerCapture && activePointerId !== null) {
      ov.releasePointerCapture(activePointerId);
    }
    activePointerId = null;
    syncRectFromSelection();
    if (rect.w < 2 || rect.h < 2) {
      showToast('يجب تحديد مساحة صالحة', 'warning');
      return;
    }
    showConfirm();
  }

  function updateRect(clientX, clientY) {
    const x = Math.min(clientX, start.x);
    const y = Math.min(clientY, start.y);
    const w = Math.abs(clientX - start.x);
    const h = Math.abs(clientY - start.y);
    rect = { x, y, w, h };
    const sel = selection();
    if (sel) {
      sel.style.left = `${x}px`;
      sel.style.top = `${y}px`;
      sel.style.width = `${w}px`;
      sel.style.height = `${h}px`;
    }
  }

  function syncRectFromSelection() {
    const sel = selection();
    if (!sel) return;
    const bounds = sel.getBoundingClientRect();
    if (bounds.width > 0 && bounds.height > 0) {
      rect = {
        x: bounds.left,
        y: bounds.top,
        w: bounds.width,
        h: bounds.height
      };
    }
  }

  function calcScreenCoords() {
    const dpr = window.devicePixelRatio || 1;
    syncRectFromSelection();
    // Approximate screen origin for the viewport; handles zoom/DPI gracefully
    const chromeX = Math.max(0, (window.outerWidth - window.innerWidth) / 2);
    const chromeY = Math.max(0, window.outerHeight - window.innerHeight);
    const screenLeft = typeof window.screenX === 'number' ? window.screenX : (window.screenLeft || 0);
    const screenTop = typeof window.screenY === 'number' ? window.screenY : (window.screenTop || 0);
    const viewportLeft = screenLeft + chromeX;
    const viewportTop = screenTop + chromeY;
    const absX = Math.round((viewportLeft + rect.x) * dpr);
    const absY = Math.round((viewportTop + rect.y) * dpr);
    const absW = Math.round(rect.w * dpr);
    const absH = Math.round(rect.h * dpr);

    const monitor = MonitorManager.getActive();
    const offsetX = monitor ? Math.max(0, absX - monitor.offsetX) : absX;
    const offsetY = monitor ? Math.max(0, absY - monitor.offsetY) : absY;
    return { offset_x: offsetX, offset_y: offsetY, width: absW, height: absH };
  }

  function showConfirm() {
    const coords = calcScreenCoords();
    const modal = confirmModal();
    lastCoords = coords;
    // Populate inputs immediately so user sees values even before confirm
    applySelectionToInputs(coords);
    if (confirmText()) {
      confirmText().textContent =
      `offset_x=${coords.offset_x}, offset_y=${coords.offset_y}, width=${coords.width}, height=${coords.height}`;
    }
    if (modal) {
      modal.classList.remove('hidden');
    }
    closeOverlay();
  }

  function applySelectionToInputs(coords) {
    const offsetXEl = document.getElementById('offset_x');
    const offsetYEl = document.getElementById('offset_y');
    const widthEl = document.getElementById('width');
    const heightEl = document.getElementById('height');
    const modeEl = document.getElementById('capture_mode');
    if (offsetXEl) offsetXEl.value = coords.offset_x;
    if (offsetYEl) offsetYEl.value = coords.offset_y;
    if (widthEl) widthEl.value = coords.width;
    if (heightEl) heightEl.value = coords.height;
    if (modeEl) modeEl.value = 'custom';
  }

  function confirmSelection() {
    const coords = lastCoords || calcScreenCoords();
    if (coords.width <= 0 || coords.height <= 0) {
      showToast('منطقة غير صالحة', 'error');
      return;
    }
    applySelectionToInputs(coords);

    const channelId = document.getElementById('ch_id')?.value || '';
    if (channelId) {
      const meta = CaptureModes.getMonitorMeta();
      postJson('save_region', {
        channel: channelId,
        capture_mode: 'custom',
        monitor: MonitorManager.getActive()?.id || 'monitor1',
        monitor_x: meta?.offsetX ?? 0,
        monitor_y: meta?.offsetY ?? 0,
        monitor_width: meta?.width ?? 1920,
        monitor_height: meta?.height ?? 1080,
        ...coords
      });
    }
    cancelSelection();
  }

  function redoSelection() {
    lastCoords = null;
    cancelSelection();
    open();
  }

  function cancelSelection() {
    const modal = confirmModal();
    if (modal) modal.classList.add('hidden');
    lastCoords = null;
    closeOverlay();
  }

  return { open, confirmSelection, redoSelection, cancelSelection };
})();
window.RegionOverlay = RegionOverlay;

function safeOpenRegionOverlay() {
  if (window.RegionOverlay && typeof RegionOverlay.open === 'function') {
    RegionOverlay.open();
    return;
  }
  if (typeof showToast !== 'undefined') {
    showToast('تحميل أداة تحديد المنطقة لم يكتمل', 'error');
  } else {
    alert('تحميل أداة تحديد المنطقة لم يكتمل');
  }
}
window.safeOpenRegionOverlay = safeOpenRegionOverlay;

// ===== Preset Management =====
const Presets = (() => {
  function currentChannel() {
    return document.getElementById('ch_id')?.value || '';
  }

  function buildPresetFromUI() {
    const meta = CaptureModes.getMonitorMeta();
    return {
      capture_mode: document.getElementById('capture_mode')?.value || 'custom',
      monitor: MonitorManager.getActive()?.id || 'monitor1',
      monitor_x: meta?.offsetX ?? 0,
      monitor_y: meta?.offsetY ?? 0,
      monitor_width: meta?.width ?? 1920,
      monitor_height: meta?.height ?? 1080,
      offset_x: parseInt(document.getElementById('offset_x')?.value || 0, 10),
      offset_y: parseInt(document.getElementById('offset_y')?.value || 0, 10),
      width: parseInt(document.getElementById('width')?.value || 1280, 10),
      height: parseInt(document.getElementById('height')?.value || 720, 10),
      vbit: document.getElementById('vbit')?.value || '2500k',
      fps: parseInt(document.getElementById('fps')?.value || 30, 10),
      audio_name: document.getElementById('audio_name')?.value || ''
    };
  }

  function applyPreset(preset) {
    if (!preset) return;
    document.getElementById('capture_mode').value = preset.capture_mode || 'custom';
    if (preset.monitor) {
      const sel = document.getElementById('monitor_select');
      if (sel) sel.value = preset.monitor;
    }
    document.getElementById('offset_x').value = preset.offset_x ?? 0;
    document.getElementById('offset_y').value = preset.offset_y ?? 0;
    document.getElementById('width').value = preset.width ?? 1280;
    document.getElementById('height').value = preset.height ?? 720;
    if (preset.fps) document.getElementById('fps').value = preset.fps;
    if (preset.vbit) document.getElementById('vbit').value = preset.vbit;
    if (preset.audio_name) {
      const audio = document.getElementById('audio_name');
      if (audio) audio.value = preset.audio_name;
    }
    CaptureModes.onModeChange();
  }

  function renderList(presets) {
    const box = document.getElementById('presetList');
    if (!box) return;
    box.innerHTML = '';
    const names = Object.keys(presets || {});
    if (names.length === 0) {
      box.innerHTML = '<div class="subtle">لا توجد Presets محفوظة</div>';
      return;
    }
    names.forEach(name => {
      const item = document.createElement('div');
      item.className = 'preset-item';
      item.innerHTML = `
        <span>${name}</span>
        <div class="flex items-center gap-2">
          <button class="btn btn-sm btn-outline">Load</button>
          <button class="btn btn-sm btn-danger">Delete</button>
        </div>
      `;
      const buttons = item.querySelectorAll('button');
      buttons[0].addEventListener('click', async () => {
        applyPreset(presets[name]);
        const channel = currentChannel();
        if (channel) {
          await postJson('save_region', {
            channel,
            capture_mode: presets[name].capture_mode || 'custom',
            monitor: presets[name].monitor || 'monitor1',
            monitor_x: presets[name].monitor_x ?? 0,
            monitor_y: presets[name].monitor_y ?? 0,
            monitor_width: presets[name].monitor_width ?? 1920,
            monitor_height: presets[name].monitor_height ?? 1080,
            offset_x: presets[name].offset_x,
            offset_y: presets[name].offset_y,
            width: presets[name].width,
            height: presets[name].height,
            vbit: presets[name].vbit || '2500k',
            fps: presets[name].fps || 30
          });
        }
      });
      buttons[1].addEventListener('click', async () => {
        if (!confirm(`حذف Preset ${name} ؟`)) return;
        await postJson('delete_preset', { channel: currentChannel(), name });
        load();
      });
      box.appendChild(item);
    });
  }

  async function load() {
    const channel = currentChannel();
    if (!channel) return;
    const res = await get('list_presets&channel=' + encodeURIComponent(channel));
    if (res.ok) renderList(res.presets || {});
  }

  async function saveCurrent() {
    const channel = currentChannel();
    const name = (document.getElementById('preset_name')?.value || '').trim();
    if (!channel || !name) {
      showToast('حدد قناة واسم preset', 'warning');
      return;
    }
    const preset = buildPresetFromUI();
    const existing = await get('list_presets&channel=' + encodeURIComponent(channel));
    let overwrite = false;
    if (existing.ok && existing.presets && existing.presets[name]) {
      const confirmOverwrite = confirm(`استبدال Preset "${name}"؟`);
      if (!confirmOverwrite) return;
      overwrite = true;
    }
    await postJson('save_preset', { channel, name, overwrite, ...preset });
    showToast('تم حفظ الـ preset', 'success');
    load();
  }

  return { load, saveCurrent };
})();
window.Presets = Presets;

// ===== Preview Frame =====
const PreviewFrame = (() => {
  function getPreviewModal() {
    return document.querySelector('#previewModal.capture-modal') || document.getElementById('previewModal');
  }

  function getPreviewImage(modal) {
    if (modal) {
      return modal.querySelector('#previewImage') || modal.querySelector('img');
    }
    return document.getElementById('previewImage');
  }

  function openPreviewWindow(imgUrl) {
    const w = window.open('', '_blank', 'width=960,height=540,resizable=yes,scrollbars=no');
    if (!w) {
      showToast('تم حظر نافذة المعاينة من المتصفح', 'warning');
      return false;
    }
    const doc = w.document;
    doc.open();
    doc.write(`<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Preview Frame</title>
  <style>
    html, body { margin: 0; padding: 0; width: 100%; height: 100%; background: #0b1220; color: #e2e8f0; }
    .wrap { display: flex; align-items: center; justify-content: center; height: 100%; }
    img { max-width: 100%; max-height: 100%; object-fit: contain; }
  </style>
</head>
<body>
  <div class="wrap">
    <img src="${imgUrl}" alt="Preview frame" />
  </div>
</body>
</html>`);
    doc.close();
    return true;
  }

  async function capture() {
    const channel = document.getElementById('ch_id')?.value || '';
    if (!channel) {
      showToast('اختر قناة أولاً', 'warning');
      return;
    }
    const payload = {
      channel,
      offset_x: document.getElementById('offset_x')?.value || 0,
      offset_y: document.getElementById('offset_y')?.value || 0,
      width: document.getElementById('width')?.value || 1280,
      height: document.getElementById('height')?.value || 720
    };
    const r = await postJson('preview_frame', payload, 45000);
    if (!r.ok) {
      showToast(r.msg || 'فشل المعاينة', 'error');
      return;
    }
    const modal = getPreviewModal();
    const img = getPreviewImage(modal);
    const imgUrl = r.url + '?t=' + Date.now();
    if (!openPreviewWindow(imgUrl)) {
      if (img) img.src = imgUrl;
      if (modal) modal.classList.remove('hidden');
    }
  }

  function close() {
    const modal = getPreviewModal();
    if (modal) modal.classList.add('hidden');
  }
  return { capture, close };
})();
window.PreviewFrame = PreviewFrame;

// إضافة event listeners عند تحميل الصفحة
document.addEventListener('DOMContentLoaded', function () {
  console.log('Stream Manager JS loaded');

  // Hide legacy duplicate overlays/modals that can block interaction
  const dedupeById = (id) => {
    const nodes = Array.from(document.querySelectorAll(`#${id}`));
    if (nodes.length === 0) return;
    const primary =
      nodes.find((node) => node.hasAttribute('tabindex')) ||
      nodes.find((node) => node.classList.contains('hidden')) ||
      nodes[0];
    nodes.forEach((node) => {
      if (node !== primary) {
        node.style.display = 'none';
        node.setAttribute('aria-hidden', 'true');
      }
    });
  };
  dedupeById('captureOverlay');
  dedupeById('captureConfirmModal');
  dedupeById('previewModal');
  const legacyRegionModal = document.getElementById('regionConfirmModal');
  if (legacyRegionModal) {
    legacyRegionModal.style.display = 'none';
    legacyRegionModal.setAttribute('aria-hidden', 'true');
  }
  const confirmModal = document.getElementById('captureConfirmModal');
  if (confirmModal) {
    const buttons = confirmModal.querySelectorAll('button');
    if (buttons[0]) buttons[0].addEventListener('click', () => RegionOverlay.confirmSelection());
    if (buttons[1]) buttons[1].addEventListener('click', () => RegionOverlay.redoSelection());
    if (buttons[2]) buttons[2].addEventListener('click', () => RegionOverlay.cancelSelection());
  }
  document.getElementById('confirmRegionBtn')?.addEventListener('click', () => RegionOverlay.confirmSelection());
  document.getElementById('redoRegionBtn')?.addEventListener('click', () => RegionOverlay.redoSelection());
  document.getElementById('cancelRegionBtn')?.addEventListener('click', () => RegionOverlay.cancelSelection());

  // إضافة listener لـ input_url
  const inputUrlEl = document.getElementById('input_url');
  if (inputUrlEl) {
    inputUrlEl.addEventListener('input', function () {
      const url = (this.value || '').trim().toLowerCase();
      const rtspBox = document.getElementById('rtspBox');
      if (rtspBox) {
        rtspBox.classList.toggle('hidden', !url.startsWith('rtsp://'));
      }
    });
  }

  // استدعاء toggleInputMode
  toggleInputMode();
  toggleOutputMode();
  MonitorManager.loadMonitors();
  CaptureModes.onModeChange();
  Presets.load();

  // تحسين التنقل - التأكد من أن الروابط تعمل بشكل صحيح
  const links = document.querySelectorAll('a[href]');
  links.forEach(link => {
    link.addEventListener('click', function(e) {
      const href = this.getAttribute('href');
      // إذا كان الرابط خارجي أو يحتوي على #، اترك السلوك الافتراضي
      if (href.startsWith('http') || href.startsWith('#') || href.startsWith('javascript:')) {
        return;
      }
      // إذا كان الرابط نسبي، تأكد من أنه يعمل بشكل صحيح
      if (href && !href.startsWith('http')) {
        // يمكن إضافة تحميل سلس هنا إذا لزم الأمر
        console.log('Navigating to:', href);
      }
    });
  });

  // تحسين تجربة المستخدم - إضافة تأثيرات hover للروابط
  const navLinks = document.querySelectorAll('.sidebar-menu-link, .sidebar-footer-link');
  navLinks.forEach(link => {
    link.addEventListener('mouseenter', function() {
      this.style.transform = 'translateX(-4px)';
    });
    link.addEventListener('mouseleave', function() {
      this.style.transform = 'translateX(0)';
    });
  });

  console.log('All functions initialized');
});


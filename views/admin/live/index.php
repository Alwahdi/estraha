<?php
$pageTitle = 'البث المباشر (Direct Stream Control)';
$activePage = 'live';
include __DIR__ . '/../layout.php';
?>

<style>
    :root {
        --glass-bg: rgba(15, 23, 42, 0.6);
        --glass-border: rgba(255, 255, 255, 0.08);
        --glass-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.3);
        --accent-gradient: linear-gradient(135deg, #6366f1 0%, #a855f7 100%);
        --text-main: #f8fafc;
        --text-secs: #94a3b8;
        --success-glow: 0 0 20px rgba(16, 185, 129, 0.3);
        --danger-glow: 0 0 20px rgba(239, 68, 68, 0.3);
    }

    body {
        background-color: #020617; /* Deep workspace background */
        font-family: 'Tajawal', sans-serif;
    }

    /* Layout & Grid */
    .live-dashboard {
        display: grid;
        grid-template-columns: 380px 1fr;
        gap: 24px;
        margin-top: 20px;
    }

    @media (max-width: 1024px) {
        .live-dashboard {
            grid-template-columns: 1fr;
        }
    }

    /* Mobile Improvements */
    @media (max-width: 768px) {
        .live-dashboard {
            display: flex;
            flex-direction: column-reverse; /* Show Monitor (Main) on top of Controls (Sidebar) */
            gap: 16px;
        }
        
        .glass-card {
            padding: 16px; /* Smaller padding on mobile */
        }
        
        .card-header-styled {
            margin-bottom: 16px;
        }
        
        .btn-modern {
            padding: 10px 16px; /* Slightly smaller buttons */
            font-size: 0.9rem;
        }
        
        /* Adjust Channel Grid for Mobile */
        .channels-grid-container {
            grid-template-columns: repeat(2, 1fr); /* Force 2 cols on mobile */
            gap: 10px;
        }
        
        /* Typography adjustments */
        .text-title { font-size: 1.25rem; padding-top: 40px; /* Avoid overlap with burger menu */ }
        .text-subtitle { font-size: 0.85rem; }
        
        .mb-5 { margin-bottom: 1.5rem; } /* Reduce header gap on mobile */

        /* Force Sidebar Logic Fix */
        .sidebar {
            transition: transform 0.3s ease-in-out;
            z-index: 1000 !important;
        }
    }
    
    /* Ensure Sidebar hides correctly on mobile (overriding layout.php potential issues) */
    @media (max-width: 768px) {
        .sidebar {
            transform: translateX(100%) !important;
            visibility: hidden;
            transition: transform 0.3s ease-in-out, visibility 0.3s;
        }
        .sidebar.open {
            transform: translateX(0) !important;
            visibility: visible;
        }
    }

    /* Glassmorphism Cards */
    .glass-card {
        background: var(--glass-bg);
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        border: 1px solid var(--glass-border);
        border-radius: 20px;
        padding: 24px;
        box-shadow: var(--glass-shadow);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }
    
    .glass-card:hover {
        border-color: rgba(255, 255, 255, 0.12);
    }

    .d-flex { display: flex; }
    .flex-column { flex-direction: column; }
    .flex-wrap { flex-wrap: wrap; }
    .justify-content-between { justify-content: space-between; }
    .align-items-center { align-items: center; }
    .align-items-end { align-items: flex-end; }
    .gap-1 { gap: 4px; }
    .gap-2 { gap: 8px; }
    .gap-3 { gap: 16px; }
    .gap-4 { gap: 24px; }
    .w-100 { width: 100%; }
    .mb-1 { margin-bottom: 4px; }
    .mb-2 { margin-bottom: 8px; }
    .mb-3 { margin-bottom: 16px; }
    .mb-4 { margin-bottom: 24px; }
    .mb-5 { margin-bottom: 3rem; }
    .mt-2 { margin-top: 8px; }
    .mt-3 { margin-top: 16px; }
    .mt-4 { margin-top: 24px; }
    .p-0 { padding: 0 !important; }
    .p-2 { padding: 8px; }
    .p-3 { padding: 16px; }
    .p-4 { padding: 24px; }
    .pt-2 { padding-top: 8px; }
    .pb-2 { padding-bottom: 8px; }
    .px-1 { padding-left: 4px; padding-right: 4px; }
    .px-2 { padding-left: 8px; padding-right: 8px; }
    .px-3 { padding-left: 16px; padding-right: 16px; }
    .py-1 { padding-top: 4px; padding-bottom: 4px; }
    .py-2 { padding-top: 8px; padding-bottom: 8px; }
    .me-2 { margin-right: 8px; }
    .ms-1 { margin-left: 4px; }
    .rounded { border-radius: 8px; }
    .rounded-3 { border-radius: 12px; }
    .border { border: 1px solid var(--glass-border); }
    .text-center { text-align: center; }
    .text-white { color: #fff; }
    .text-muted { color: var(--text-secs); }
    .text-success { color: #10b981; }
    .text-danger { color: #ef4444; }
    .text-warning { color: #f59e0b; }
    .text-primary { color: #6366f1; }
    .text-info { color: #3b82f6; }
    .bg-success { background-color: #10b981; }
    .bg-danger { background-color: #ef4444; }
    .bg-secondary { background-color: #64748b; }
    .badge { padding: 4px 8px; border-radius: 4px; font-weight: 700; }
    
    /* Layout Helpers */
    .row { display: flex; flex-wrap: wrap; margin-right: -12px; margin-left: -12px; }
    .col-12 { width: 100%; padding-right: 12px; padding-left: 12px; }
    .flex-grow-1 { flex-grow: 1; }
    
    .card-header-styled {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        border-bottom: 1px solid var(--glass-border);
        padding-bottom: 12px;
    }

    .card-header-styled h5 {
        margin: 0;
        font-weight: 700;
        color: var(--text-main);
        font-size: 1.1rem;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    /* Modern Form Elements */
    .form-label {
        color: var(--text-secs);
        font-size: 0.9rem;
        margin-bottom: 8px;
        font-weight: 500;
        display: block;
    }

    .modern-input, .modern-select {
        width: 100%;
        background: rgba(30, 41, 59, 0.5);
        border: 1px solid var(--glass-border);
        color: var(--text-main);
        padding: 12px 16px;
        border-radius: 12px;
        font-family: inherit;
        font-size: 0.95rem;
        transition: all 0.2s ease;
        outline: none;
    }

    .modern-input:focus, .modern-select:focus {
        border-color: #6366f1;
        box-shadow: 0 0 0 2px rgba(99, 102, 241, 0.2);
        background: rgba(30, 41, 59, 0.8);
    }

    .modern-select {
        appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='24' height='24' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 12px center; /* RTL support? adjusted below */
        padding-left: 40px; /* Space for chevron left if LTR, but we are RTL usually */
    }
    /* RTL adjustment for select chevron */
    html[dir="rtl"] .modern-select {
        background-position: left 12px center;
        padding-left: 16px;
        padding-right: 16px;
    }

    /* Buttons */
    .btn-modern {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 12px 24px;
        border-radius: 12px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        border: none;
        font-size: 0.95rem;
    }

    .btn-primary-glow {
        background: var(--accent-gradient);
        color: white;
        box-shadow: 0 4px 15px rgba(99, 102, 241, 0.4);
            margin: 10px;
    }
    .btn-primary-glow:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(99, 102, 241, 0.5);
    }
    .btn-primary-glow:active { transform: translateY(0); }

    .btn-danger-glow {
        background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        color: white;
        box-shadow: 0 4px 15px rgba(239, 68, 68, 0.4);
    }
    .btn-danger-glow:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(239, 68, 68, 0.5);
    }

    .btn-secondary-soft {
        background: rgba(255, 255, 255, 0.05);
        color: var(--text-main);
        border: 1px solid var(--glass-border);
    }
    .btn-secondary-soft:hover {
        background: rgba(255, 255, 255, 0.1);
        border-color: rgba(255, 255, 255, 0.2);
    }

    /* Monitor */
    .monitor-frame {
        background: #000;
        border-radius: 16px;
        border: 2px solid #1e293b;
        position: relative;
        overflow: hidden;
        aspect-ratio: 16/9;
        box-shadow: inset 0 0 50px rgba(0,0,0,0.5);
    }
    .monitor-frame video {
        width: 100%;
        height: 100%;
        object-fit: contain;
    }
    .monitor-overlay {
        position: absolute;
        top: 10px;
        left: 10px;
        background: rgba(0, 0, 0, 0.6);
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 10px;
        color: #fff;
        backdrop-filter: blur(4px);
    }
    .rec-dot {
        width: 10px;
        height: 10px;
        background: #ef4444;
        border-radius: 50%;
        display: inline-block;
        margin-left: 5px;
        animation: pulse 1.5s infinite;
    }
    @keyframes pulse { 0% { opacity: 1; } 50% { opacity: 0.4; } 100% { opacity: 1; } }

    /* Console */
    .console-container {
        font-family: 'JetBrains Mono', 'Consolas', monospace;
        background: #0f111a;
        border: 1px solid #1e293b;
        border-radius: 12px;
        padding: 16px;
        height: 200px;
        overflow-y: auto;
        color: #4ade80;
        font-size: 0.8rem;
        line-height: 1.5;
    }
    .console-line { margin-bottom: 4px; border-bottom: 1px solid rgba(255,255,255,0.02); padding-bottom: 2px; }
    
    /* Channel Cards Grid */
    .channels-grid-container {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
        gap: 16px;
    }
    .channel-unit {
        background: rgba(30, 41, 59, 0.3);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: 12px;
        padding: 16px;
        text-align: center;
        transition: all 0.2s;
        cursor: pointer;
        position: relative;
        overflow: hidden;
    }
    .channel-unit:hover {
        background: rgba(30, 41, 59, 0.6);
        transform: translateY(-2px);
    }
    .channel-unit.active {
        border-color: #10b981;
        background: rgba(16, 185, 129, 0.05);
        box-shadow: 0 0 20px rgba(16, 185, 129, 0.1);
    }
    .channel-unit .status-indicator {
        position: absolute;
        top: 8px;
        right: 8px;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #334155;
    }
    .channel-unit.active .status-indicator {
        background: #10b981;
        box-shadow: 0 0 8px #10b981;
    }

    /* Utilities */
    .text-title { color: var(--text-main); font-weight: 700; font-size: 1.5rem; margin-bottom: 0.5rem; }
    .text-subtitle { color: var(--text-secs); font-size: 0.95rem; }
    .status-badge {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.5px;
        text-transform: uppercase;
    }
    .bg-dark-soft { background: rgba(0,0,0,0.2); }
    .d-none { display: none !important; }
    
    /* Custom Scrollbar */
    ::-webkit-scrollbar { width: 8px; }
    ::-webkit-scrollbar-track { background: rgba(0,0,0,0.1); }
    ::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.1); border-radius: 4px; }
    ::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,0.2); }

    /* Icons alignment */
    .icon-box { width: 24px; text-align: center; display: inline-block; }
</style>

<!-- Header Section -->
<div class="row mb-5 fade-in">
    <div class="col-12 d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
            <h1 class="text-title"><i class="fas fa-broadcast-tower text-primary me-2"></i> نظام البث المباشر (PRO)</h1>
            <p class="text-subtitle">وحدة التحكم المركزية للبث والنوافذ - OBS Web Interface</p>
        </div>
        <div class="d-flex gap-3 align-items-center bg-dark-soft p-2 rounded-3 border border-secondary border-opacity-10">
         
           
        </div>
    </div>
</div>

<div class="live-dashboard">
    <!-- Sidebar Controls -->
    <div class="d-flex flex-column gap-4">
        
        <!-- Server Control -->


        <!-- Channel Configuration -->
        <div class="glass-card">
            <div class="card-header-styled">
                <h5><i class="fas fa-sliders-h text-warning icon-box"></i> إعدادات البث</h5>
            </div>
            
            <form id="stream-form">
                <!-- Channel ID -->
                <div class="mb-4">
                    <label class="form-label">القناة المستهدفة</label>
                    <select class="modern-select" id="channel_id">
                        <?php for($i=1; $i<=10; $i++): ?>
                            <option value="ch<?=$i?>">القناة <?=$i?> (Channel <?=$i?>)</option>
                        <?php endfor; ?>
                    </select>
                </div>

                <!-- Input Type -->
                <div class="mb-4">
                    <label class="form-label">نوع المصدر (Source)</label>
                    <select class="modern-select" id="input_type" onchange="toggleInputs()">
                        <option value="window">capture Application (Natives)</option>
                        <option value="file">Video File (MP4/MKV)</option>
                        <option value="link">Network Stream (HLS/RTMP)</option>
                        <option value="device">Webcam / Capture Card</option>
                    </select>
                </div>

                <!-- DYNAMIC INPUTS START -->
                <div class="p-3 mb-4 rounded-3 bg-dark-soft border border-white border-opacity-10">
                    
                    <!-- Window Input -->
                    <div id="input-window" class="mb-0">
                        <label class="form-label d-flex justify-content-between">
                            اختر النافذة
                            <button type="button" class="btn btn-sm text-primary p-0" onclick="refreshWindows()" title="Refresh Windows">
                                <i class="fas fa-sync fa-spin-hover"></i>
                            </button>
                        </label>
                        <select class="modern-select mb-3" id="window_title">
                            <option value="">جارِ البحث عن نوافذ...</option>
                        </select>
                        <div class="form-check form-switch align-items-center d-flex gap-2">
                            <input class="form-check-input" type="checkbox" id="window_audio_capture" checked>
                            <label class="form-check-label text-secs small" for="window_audio_capture">التقاط صوت النظام (System Audio)</label>
                        </div>
                    </div>

                    <!-- File Input -->
                    <div id="input-file" class="d-none">
                        <label class="form-label">مسار الملف (Full Path)</label>
                        <input type="text" class="modern-input" id="file_path" placeholder="C:/Media/movie.mp4">
                    </div>

                    <!-- Link Input -->
                    <div id="input-link" class="d-none">
                        <label class="form-label">رابط البث (Stream URL)</label>
                        <input type="text" class="modern-input" id="link_url" placeholder="http://server.com/live.m3u8">
                    </div>

                    <!-- Device Input -->
                    <div id="input-device" class="d-none">
                         <div class="mb-3">
                            <label class="form-label d-flex justify-content-between">
                                الكاميرا (Video)
                                <button type="button" class="btn btn-sm text-primary p-0" onclick="refreshDevices()"><i class="fas fa-sync"></i></button>
                            </label>
                            <select class="modern-select" id="video_device">
                                <option value="">Loading...</option>
                            </select>
                         </div>
                         <div>
                            <label class="form-label">الميكروفون (Audio)</label>
                            <select class="modern-select" id="audio_device_input">
                                <option value="">Loading...</option>
                            </select>
                         </div>
                    </div>
                </div>
                <!-- DYNAMIC INPUTS END -->

                <!-- Global Audio Override -->
                <div class="mb-4" id="global-audio-container">
                    <label class="form-label">مصدر صوت إضافي (Mixing)</label>
                    <select class="modern-select" id="audio_device">
                        <option value="">No Extra Audio</option>
                        <option value="virtual">Virtual Audio Cable</option>
                        <option value="mic">Default Microphone</option>
                    </select>
                </div>

                <!-- Quality -->
                <div class="mb-4">
                    <label class="form-label">دقة البث (Output Quality)</label>
                    <select class="modern-select" id="quality_preset">
                        <option value="720p">HD 720p (Sport/Gaming - 3000k)</option>
                        <option value="1080p">FHD 1080p (High Quality - 5000k)</option>
                        <option value="480p">SD 480p (Low Bandwidth - 1500k)</option>
                    </select>
                </div>

                <!-- Action Buttons -->
                <div class="d-grid gap-3">
                    <button type="button" onclick="startStream()" class="btn-modern btn-primary-glow w-100">
                        <i class="fas fa-satellite-dish"></i> بدء البث (Start Stream)
                    </button>
                    <button type="button" onclick="stopStream()" class="btn-modern btn-danger-glow w-100">
                        <i class="fas fa-stop-circle"></i> إيقاف البث (Stop)
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Main Workspace -->
    <div class="d-flex flex-column gap-4">
        
        <!-- Preview Monitor -->
        <div class="glass-card p-0 overflow-hidden">
            <div class="p-4 pb-2 d-flex justify-content-between align-items-center">
                <h5 class="m-0 text-white"><i class="fas fa-desktop me-2"></i> معاينة (Live Preview)</h5>
                <span class="badge bg-success bg-opacity-25 text-success border border-success border-opacity-25 px-3 py-2" id="current-channel-badge">CH1</span>
            </div>
            <div class="p-4 pt-2">
                <div class="monitor-frame">
                    <video id="hls-player" controls muted playsinline></video>
                    <div id="offline-msg" class="d-flex w-100 h-100 align-items-center justify-content-center flex-column text-muted">
                        <i class="fas fa-video-slash fa-3x mb-3 opacity-50"></i>
                        <span>SIGNAL LOST / OFFLINE</span>
                    </div>
                    <div class="monitor-overlay">
                        <span class="rec-dot"></span> LIVE
                    </div>
                </div>
                
                <div class="d-flex justify-content-between mt-3 text-secondary small px-1">
                    <span id="stream-stats" class="d-flex align-items-center gap-2"><i class="fas fa-wave-square"></i> Bitrate: 0 kbps</span>
                    <span id="stream-time" class="font-monospace">00:00:00</span>
                </div>
            </div>
        </div>

        <!-- Channels Grid -->
        <div class="glass-card">
            <div class="card-header-styled">
                <h5><i class="fas fa-layer-group text-primary icon-box"></i> القنوات النشطة</h5>
            </div>
            <div id="channels-grid" class="channels-grid-container">
                <div class="text-center p-4 text-muted w-100">Loading active channels...</div>
            </div>
        </div>

        <!-- System Logs -->
        <div class="glass-card flex-grow-1">
            <div class="card-header-styled mb-2 border-0 pb-0">
                <h5><i class="fas fa-terminal text-success icon-box"></i> سجل العمليات (Terminal)</h5>
                <button class="btn btn-sm btn-link text-muted text-decoration-none" onclick="document.getElementById('console').innerHTML='Ready...'">
                    <i class="fas fa-eraser"></i> Clear
                </button>
            </div>
            <div id="console" class="console-container">
                <div class="console-line">[System] Console Ready... awaiting commands.</div>
            </div>
        </div>
        
    </div>
</div>

<!-- Essential Scripts Preservation -->
<script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
<script>
// Configuration
const API_BASE = '/estraha';
const ENDPOINTS = {
    start: API_BASE + '/scripts/start_stream.php',
    stop: API_BASE + '/scripts/stop_stream.php',
    status: API_BASE + '/scripts/stream_status.php',
    devices: API_BASE + '/scripts/get_devices.php',
    channels: API_BASE + '/scripts/get_channels.php',
    general_api: '/estraha/public/admin/live/action' 
};

// State
let streamPid = 0;
let statusInterval = null;

document.addEventListener('DOMContentLoaded', () => {
    refreshWindows();
    refreshDevices();
    refreshChannels(); 
    checkStatus();
    statusInterval = setInterval(() => {
        checkStatus();
        refreshChannels(); 
    }, 2000);
});

// --- Channels ---
async function refreshChannels() {
    const grid = document.getElementById('channels-grid');
    const res = await api(ENDPOINTS.channels);
    
    if (res.ok && res.channels) {
        grid.innerHTML = '';
        if (Object.keys(res.channels).length === 0) {
            grid.innerHTML = '<div class="text-center w-100 text-muted py-4">No active broadcasts currently running.</div>';
            return;
        }
        
        for (const [id, info] of Object.entries(res.channels)) {
            const isRun = info.status === 'live';
            const badgeClass = isRun ? 'bg-success' : 'bg-secondary';
            const statusText = isRun ? 'LIVE' : 'STOPPED';
            
            const div = document.createElement('div');
            div.className = 'channel-unit ' + (isRun ? 'active' : '');
            
            let html = `
                <div class="status-indicator"></div>
                <h6 class="text-white mb-1 font-weight-bold" style="letter-spacing:1px">${id.toUpperCase()}</h6>
                <div class="badge ${badgeClass} mb-3" style="font-size:10px">${statusText}</div>
                
                <div class="d-flex justify-content-center gap-2 mt-2">
            `;
            
            if (isRun) {
                html += `<button class="btn btn-sm btn-warning py-1 px-2 rounded" title="Stop"
                          onclick="event.stopPropagation(); stopStream('${id}', 'stop')">
                          <i class="fas fa-stop"></i>
                         </button>`;
            }
            
            html += `<button class="btn btn-sm btn-danger py-1 px-2 rounded" title="Delete"
                      onclick="event.stopPropagation(); stopStream('${id}', 'delete')">
                      <i class="fas fa-trash"></i>
                     </button>`;
            
            html += `</div>`;
            
            div.innerHTML = html;
            div.onclick = () => {
                document.getElementById('channel_id').value = id;
                checkStatus(); 
                if (isRun) {
                    loadPlayer(id);
                }
            };
            grid.appendChild(div);
        }
    }
}

async function api(url, data = {}) {
    let body;
    if (data instanceof FormData) {
        body = data;
    } else {
        const fd = new FormData();
        for (const k in data) fd.append(k, data[k]);
        body = fd;
    }
    try {
        const res = await fetch(url, { method: 'POST', body: body });
        return await res.json();
    } catch (e) {
        log('API Error: ' + e.message, 'error');
        return { ok: false, msg: e.message };
    }
}

function log(msg, type='info') {
    const consoleDiv = document.getElementById('console');
    const color = type === 'error' ? '#ef4444' : (type === 'success' ? '#10b981' : '#4ade80');
    const time = new Date().toLocaleTimeString();
    consoleDiv.innerHTML += `<div class="console-line" style="color:${color}"><span style="opacity:0.5">[${time}]</span> ${msg}</div>`;
    consoleDiv.scrollTop = consoleDiv.scrollHeight;
}

// --- Devices ---
async function refreshDevices() {
    log('Scanning system devices...');
    const res = await api(ENDPOINTS.devices);
    
    if (res.ok && res.devices) {
        window.videoDevices = res.devices.video || [];
        window.audioDevices = res.devices.audio || [];
        log(`Scan Complete: ${window.videoDevices.length} Cameras, ${window.audioDevices.length} Mics found.`, 'success');
        updateDeviceSelects();
    } else {
        log('Failed to enumerate devices.', 'error');
    }
}

function updateDeviceSelects() {
    const vSel = document.getElementById('video_device');
    const aSelInput = document.getElementById('audio_device_input'); 
    
    if (vSel) vSel.innerHTML = '<option value="">-- No Camera Selected --</option>';
    if (aSelInput) aSelInput.innerHTML = '<option value="">-- No Mic Selected --</option>';
    
    if (window.videoDevices && vSel) {
        window.videoDevices.forEach(d => {
             const opt = document.createElement('option');
             opt.value = d.id; 
             opt.text = d.name;
             vSel.appendChild(opt);
        });
    }
    
    if (window.audioDevices && aSelInput) {
        window.audioDevices.forEach(d => {
             const opt = document.createElement('option');
             opt.value = d.id;
             opt.text = d.name;
             aSelInput.appendChild(opt);
        });
    }
}

// --- Windows ---
async function refreshWindows() {
    const sel = document.getElementById('window_title');
    sel.innerHTML = '<option>Refreshing...</option>';
    
    const res = await api(ENDPOINTS.general_api, { action: 'get_windows' });
    
    sel.innerHTML = '';
    if (res.ok && res.windows && res.windows.length > 0) {
        res.windows.forEach(win => {
            const opt = document.createElement('option');
            opt.value = win;
            opt.text = win;
            sel.appendChild(opt);
        });
        log('Active windows list updated.');
    } else {
        sel.innerHTML = '<option value="">No capture-able windows found</option>';
    }
}

function toggleInputs() {
    const type = document.getElementById('input_type').value;
    
    document.getElementById('input-window').classList.add('d-none');
    document.getElementById('input-file').classList.add('d-none');
    document.getElementById('input-link').classList.add('d-none');
    document.getElementById('input-device').classList.add('d-none');

    if (type === 'window') document.getElementById('input-window').classList.remove('d-none');
    if (type === 'file') document.getElementById('input-file').classList.remove('d-none');
    if (type === 'link') document.getElementById('input-link').classList.remove('d-none');
    if (type === 'device') document.getElementById('input-device').classList.remove('d-none');
}

// --- Stream Control ---
async function startStream() {
    const type = document.getElementById('input_type').value;
    const data = {
        input_type: type,
        id: document.getElementById('channel_id').value,
        window: document.getElementById('window_title').value,
        video_name: document.getElementById('video_device').value,
        audio_name: document.getElementById('audio_device_input').value,
        input_file: document.getElementById('file_path').value,
        input_url: document.getElementById('link_url').value,
        display_name: document.getElementById('display_name') ? document.getElementById('display_name').value : '',
        image: document.getElementById('image_url') ? document.getElementById('image_url').value : ''
    };

    const btn = event.target; // Note: Ensure event is passed or accessible
    btn.disabled = true;
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Initializing...';
    
    log(`Initializing stream sequence (${type})...`);

    const res = await api(ENDPOINTS.start, data);
    
    btn.disabled = false;
    btn.innerHTML = originalText;
    
    if (res.ok) {
        log(`Stream Successfully Launched! PID: ${res.pid}`, 'success');
        streamPid = res.pid;
        checkStatus();
        loadPlayer(data.id);
    } else {
        log(`Startup Failed: ${res.msg}`, 'error');
    }
}

async function stopStream(id = null, action = 'stop') {
    if (!id) {
        id = document.getElementById('channel_id').value;
    }

    if (!id) {
        alert("Please select a channel ID");
        return;
    }

    const actionText = action === 'delete' ? 'DELETE' : 'STOP';
    if(!confirm(`Confirm ${actionText} action for channel ${id}?`)) return;
    
    log(`Sending ${actionText} signal to ${id}...`);
    const data = { action: action, id: id };
    
    const res = await api(ENDPOINTS.stop, data);
    
    if (res.ok) {
        log(`Channel ${id} has been ${action}ed.`, 'warning');
        if (id === document.getElementById('channel_id').value) {
            streamPid = 0;
            document.getElementById('stream-stats').innerHTML = '<i class="fas fa-power-off"></i> Offline';
        }
        refreshChannels(); 
    } else {
        log('Stop Operation Failed: ' + res.msg, 'error');
    }
}

// --- Status & Logs ---
async function checkStatus() {
    const channelId = document.getElementById('channel_id').value || 'ch1';
    document.getElementById('current-channel-badge').innerText = channelId.toUpperCase();
    
    const url = ENDPOINTS.status + '?id=' + channelId;
    
    try {
        const res = await fetch(url); 
        const json = await res.json();
        
        const statsText = document.getElementById('stream-stats');
        
        if (json.ok) {
            if (json.status === 'running') {
                streamPid = json.pid;
                statsText.innerHTML = `<span class="text-success"><i class="fas fa-circle fa-beat-fade small"></i> Broadcasting (PID: ${streamPid})</span>`;
            } else {
                statsText.innerHTML = '<span class="text-muted"><i class="fas fa-ban"></i> Offline</span>';
            }

            if (json.logs) {
                const c = document.getElementById('console');
                // We just append new logs ideally, but here we replace for simplicity as per original
                // To keep the console look, we can wrap logs in spans
                c.innerText = json.logs; 
                c.scrollTop = c.scrollHeight;
            }
        }
    } catch (e) {
        console.log("Status check failed", e);
    }
}

// HLS Player
let hls = null;
function loadPlayer(id) {
    const video = document.getElementById('hls-player');
    const msg = document.getElementById('offline-msg');
    const src = `/estraha/hotdocs/hls/${id}/index.m3u8`; 
    
    // Reset UI
    msg.style.display = 'none';

    if(Hls.isSupported()) {
        if(hls) hls.destroy();
        
        hls = new Hls({
            enableWorker: true,
            lowLatencyMode: true,
        });
        
        hls.loadSource(src);
        hls.attachMedia(video);
        
        hls.on(Hls.Events.MANIFEST_PARSED, function() {
            video.muted = true; 
            video.play().catch(e => console.log('Autoplay blocked', e));
        });

        hls.on(Hls.Events.ERROR, function(event, data) {
            console.warn('HLS Error:', data);
            if (data.fatal) {
                switch(data.type) {
                case Hls.ErrorTypes.NETWORK_ERROR:
                    console.log("fatal network error encountered, try to recover");
                    hls.startLoad();
                    break;
                case Hls.ErrorTypes.MEDIA_ERROR:
                    console.log("fatal media error encountered, try to recover");
                    hls.recoverMediaError();
                    break;
                default:
                    hls.destroy();
                    msg.style.display = 'flex';
                    break;
                }
            }
        });
    } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
        video.src = src;
        video.play();
    }
}
</script>

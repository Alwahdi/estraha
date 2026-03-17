/**
 * Estraha Media CMS - Frontend Logic
 * Restored original design with dark cards, badges, thumbnails.
 */

document.addEventListener('DOMContentLoaded', () => {
    initializeApp();
    initSearch();
    initFavorites();
    initBackgroundScan();
});

const API_ROOT = '/estraha/public/api.php';

/**
 * Background Scanner Trigger
 */
function initBackgroundScan() {
    // Only run if not recently scanned in this session
    if (sessionStorage.getItem('last_scan_trigger')) {
        const lastScan = parseInt(sessionStorage.getItem('last_scan_trigger'));
        if (Date.now() - lastScan < 300000) return; // 5 mins throttle in session
    }

    // Delay scan to not affect initial page load performance
    setTimeout(() => {
        fetch(`${API_ROOT}?action=background_scan`)
            .then(res => res.json())
            .then(data => {
                if (data.added_count > 0) {
                    console.log(`[Scanner] Added ${data.added_count} new items.`);
                    // Optionally notify user or refresh "Recent Items" if on homepage
                    if (window.location.pathname.endsWith('index.php') || window.location.pathname === '/estraha/public/') {
                        // Refresh recent swiper if needed
                    }
                }
                sessionStorage.setItem('last_scan_trigger', Date.now());
            })
            .catch(err => console.error('[Scanner] Background scan failed:', err));
    }, 3000); // 3 seconds delay
}

// Favorites Storage Helper
const mediaStorage = {
    getStorage() {
        return JSON.parse(localStorage.getItem('mediaStorage')) || {
            favorites: { files: [], folders: [] },
            watchLater: { files: [], folders: [] }
        };
    },
    saveStorage(data) {
        localStorage.setItem('mediaStorage', JSON.stringify(data));
        window.dispatchEvent(new CustomEvent('storageUpdated'));
    },
    toggleFavorite(item) {
        const storage = this.getStorage();
        const isFolder = item.type === 'folder' || item.file_ext === 'folder';
        const key = isFolder ? 'folders' : 'files';
        const path = item.encrypted_path;
        const index = storage.favorites[key].findIndex(i => i.encrypted_path === path);

        if (index === -1) storage.favorites[key].push(item);
        else storage.favorites[key].splice(index, 1);

        this.saveStorage(storage);
        return index === -1;
    },
    isFavorite(path, type) {
        const storage = this.getStorage();
        const key = type === 'folder' ? 'folders' : 'files';
        return storage.favorites[key].some(i => i.encrypted_path === path);
    },
    toggleWatchLater(item) {
        const storage = this.getStorage();
        const isFolder = item.type === 'folder' || item.file_ext === 'folder';
        const key = isFolder ? 'folders' : 'files';
        const path = item.encrypted_path;
        const index = (storage.watchLater?.[key] || []).findIndex(i => i.encrypted_path === path);

        if (!storage.watchLater) storage.watchLater = { files: [], folders: [] };

        if (index === -1) storage.watchLater[key].push(item);
        else storage.watchLater[key].splice(index, 1);

        this.saveStorage(storage);
        return index === -1;
    },
    isWatchLater(path, type) {
        const storage = this.getStorage();
        if (!storage.watchLater) return false;
        const key = type === 'folder' ? 'folders' : 'files';
        return storage.watchLater[key].some(i => i.encrypted_path === path);
    },
    getFavorites() { return this.getStorage().favorites; },
    getWatchLater() { return this.getStorage().watchLater || { files: [], folders: [] }; }
};

// Export to window for global access (e.g. from SSR views)
window.mediaStorage = mediaStorage;

async function initializeApp() {
    const container = document.getElementById('app-container');
    if (!container) return;

    // Clear loading skeleton
    container.innerHTML = '';

    // 1. Load Recent Items Carousel
    await loadRecentCarousel(container);

    // 2. Render Single Content Grid (Merged View)
    // We create a single section for "All Media" or "Library"
    const section = createSection({ id: 'all', name: 'المكتبة', type: 'folder' });
    container.appendChild(section);

    // Load merged content (no path_id = merged folders only)
    await loadSectionContent(null, section);
}

// Helper to load content - updated to handle null pathId (merged)
async function loadSectionContent(pathId, sectionElement) {
    const grid = sectionElement.querySelector('.media-grid');
    if (!grid) return;

    const endpoint = pathId ? `?action=media&path_id=${pathId}&limit=100` : `?action=media&limit=100`;

    try {
        const data = await fetchAPI(endpoint);

        if (data.items && data.items.length > 0) {
            grid.innerHTML = '';

            // Separate folders and files
            const folders = data.items.filter(i => i.type === 'folder' || i.file_ext === 'folder');
            const files = data.items.filter(i => i.type !== 'folder' && i.file_ext !== 'folder');

            folders.forEach(item => {
                const card = createFolderCard(item);
                if (card) grid.appendChild(card);
            });

            files.forEach(item => {
                const card = createFileCard(item);
                if (card) grid.appendChild(card);
            });
        } else {
            grid.innerHTML = `
                <div class="col-span-full text-center py-12">
                    <div class="inline-flex items-center justify-center w-16 h-16 mb-3 rounded-full bg-gray-800/50 border border-gray-700">
                        <i class="fas fa-inbox text-3xl text-gray-500"></i>
                    </div>
                    <p class="text-gray-500">لا توجد عناصر حالياً</p>
                </div>`;
        }
    } catch (e) {
        console.error(`Failed to load content`, e);
        if (grid) grid.innerHTML = `<div class="col-span-full text-red-500 text-xs py-4">خطأ في تحميل المحتوى</div>`;
    }
}

// ============================================
// RECENT ITEMS CAROUSEL (Swiper 3D)
// ============================================
async function loadRecentCarousel(container) {
    try {
        const data = await fetchAPI('?action=recent&limit=20');
        // Handle both {items:[...]} and flat [...] response formats
        const rawItems = Array.isArray(data) ? data : (data && data.items ? data.items : []);
        if (rawItems.length === 0) return;

        // Filter files only (no folders)
        let items = rawItems.filter(i => i.type !== 'folder');
        if (items.length === 0) return;

        // Duplicate for smooth Swiper loop (need at least 10)
        while (items.length < 10) {
            items = items.concat(items);
        }

        const section = document.createElement('section');
        section.id = 'recent_items';
        section.className = 'mb-12';
        section.innerHTML = `
            <div class="flex items-center mb-6">
                <div class="flex items-center space-x-4 space-x-reverse">
                    <div class="p-2 rounded-2xl floating-icon shadow-lg" style="background: linear-gradient(135deg, #3b82f6, #06b6d4); border: 1px solid rgba(59,130,246,.5);">
                        <i class="fas fa-clock text-white text-[16px]"></i>
                    </div>
                    <h2 class="text-[20px] md:text-2xl lg:text-3xl font-bold section-title">المضاف حديثاً</h2>
                </div>
                <div class="flex-1 mx-6">
                    <div class="h-px bg-gradient-to-r from-gray-600 via-gray-500 to-transparent"></div>
                </div>
            </div>
            <div class="swiper recentSwiper w-full py-8">
                <div class="swiper-wrapper"></div>
                <div class="swiper-pagination"></div>
            </div>
        `;

        const wrapper = section.querySelector('.swiper-wrapper');
        items.forEach(item => {
            const badge = getFileBadge(item.type, getExtension(item.filename));
            const link = item.type === 'folder'
                ? `/estraha/public/?dir=${encodeURIComponent(item.encrypted_path)}`
                : `/estraha/public/player?file=${encodeURIComponent(item.encrypted_path)}`;

            const slide = document.createElement('div');
            slide.className = 'swiper-slide';
            slide.style.cssText = 'width: 200px; aspect-ratio: 2/3;';

            const hasThumbnail = item.thumbnail && item.thumbnail !== '' && !item.thumbnail.includes('folderdark');

            slide.innerHTML = `
                <a href="${link}" class="block w-full h-full rounded-xl overflow-hidden shadow-2xl relative group cursor-pointer">
                    ${isNew(item) ? `<span class="absolute top-3 left-3 z-20 px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1">
                        <i class="fas fa-sparkles text-[8px]"></i> جديد
                    </span>` : ''}
                    <div class="w-full h-full bg-gradient-to-br from-gray-900 via-gray-800 to-black flex items-center justify-center">
                        ${hasThumbnail && item.type !== 'folder'
                    ? `<img src="${item.thumbnail}" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                               <div class="absolute inset-0 items-center justify-center" style="display:none;">
                                   <i class="fas ${badge.icon} text-5xl ${badge.textColor} opacity-60"></i>
                               </div>`
                    : (item.type === 'folder' ? '' : `<i class="fas ${badge.icon} text-5xl ${badge.textColor} opacity-60"></i>`)
                }

                    </div>
                    <div class="absolute inset-0 bg-gradient-to-t from-black/90 via-transparent to-transparent opacity-80"></div>
                    <div class="absolute bottom-0 left-0 right-0 p-4">
                        <h3 class="text-white font-bold truncate text-sm mb-1" dir="auto">${escapeHtml(item.filename)}</h3>
                        <div class="flex justify-between items-center">
                            <span class="text-[10px] bg-primary/80 px-2 py-0.5 rounded text-white" style="background: rgba(93,92,222,.8);">${escapeHtml(item.path_name || '')}</span>
                            <span class="text-[10px] text-gray-300">${item.formatted_size || ''}</span>
                        </div>
                    </div>
                </a>
            `;
            wrapper.appendChild(slide);
        });

        container.appendChild(section);

        // Initialize Swiper
        if (typeof Swiper !== 'undefined') {
            new Swiper('.recentSwiper', {
                effect: 'coverflow',
                grabCursor: true,
                centeredSlides: true,
                slidesPerView: 'auto',
                loop: true,
                autoplay: { delay: 3000, disableOnInteraction: false },
                coverflowEffect: {
                    rotate: 30,
                    stretch: 0,
                    depth: 200,
                    modifier: 1,
                    slideShadows: true
                },
                pagination: { el: '.swiper-pagination', clickable: true },
                breakpoints: {
                    320: { slidesPerView: 2 },
                    640: { slidesPerView: 3 },
                    1024: { slidesPerView: 4 },
                    1280: { slidesPerView: 5 }
                }
            });
        }
    } catch (e) {
        console.error('Failed to load recent carousel:', e);
    }
}

// ============================================
// LIVE SEARCH
// ============================================
function initSearch() {
    const input = document.getElementById('search-input');
    if (!input) return;

    let debounceTimer = null;
    let resultsEl = null;

    input.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        const query = input.value.trim();

        if (query.length < 2) {
            removeSearchResults();
            return;
        }

        debounceTimer = setTimeout(() => performSearch(query), 400);
    });

    input.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            input.value = '';
            removeSearchResults();
        }
    });

    // Close search on click outside
    document.addEventListener('click', (e) => {
        if (!e.target.closest('#search-input') && !e.target.closest('#search-results')) {
            removeSearchResults();
        }
    });

    function removeSearchResults() {
        const el = document.getElementById('search-results');
        if (el) el.remove();
    }

    async function performSearch(query) {
        removeSearchResults();

        resultsEl = document.createElement('div');
        resultsEl.id = 'search-results';
        resultsEl.className = 'absolute left-0 right-0 top-full mt-2 rounded-xl overflow-hidden shadow-2xl z-[101] max-h-[75vh] overflow-y-auto';
        resultsEl.style.cssText = 'background: var(--bg-surface); backdrop-filter: blur(25px); -webkit-backdrop-filter: blur(25px); border: 1px solid var(--border); border-top: 2px solid var(--primary);';

        resultsEl.innerHTML = `
            <div class="p-4 text-center text-gray-400">
                <i class="fas fa-spinner fa-spin ml-2"></i> جاري البحث...
            </div>
        `;

        // Insert into search container
        const searchContainer = input.closest('.search-container') || input.closest('.relative');
        if (searchContainer) {
            searchContainer.appendChild(resultsEl);
        }

        try {
            const data = await fetchAPI(`?action=search&q=${encodeURIComponent(query)}&limit=15`);

            if (!data.items || data.items.length === 0) {
                resultsEl.innerHTML = `
                    <div class="p-6 text-center">
                        <i class="fas fa-search text-3xl text-gray-600 mb-3"></i>
                        <p class="text-gray-400">لا توجد نتائج لـ "${escapeHtml(query)}"</p>
                    </div>
                `;
                return;
            }

            resultsEl.innerHTML = `
                <div class="p-3 border-b border-gray-800">
                    <span class="text-xs text-gray-500">${data.total} نتيجة</span>
                </div>
            `;

            data.items.forEach(item => {
                const badge = getFileBadge(item.type, getExtension(item.filename));
                const link = item.type === 'folder'
                    ? `/estraha/public/?dir=${encodeURIComponent(item.encrypted_path)}`
                    : `/estraha/public/player?file=${encodeURIComponent(item.encrypted_path)}`;

                const resultItem = document.createElement('a');
                resultItem.href = link;
                resultItem.className = 'flex items-center gap-4 p-4 hover:bg-white/5 transition-colors border-b border-white/5';
                resultItem.innerHTML = `
                    <div class="flex-shrink-0 w-14 h-14 rounded-xl ${badge.bgClass} flex items-center justify-center overflow-hidden relative shadow-lg">
                        ${item.thumbnail
                        ? `<img src="${item.thumbnail}" class="w-full h-full object-cover absolute inset-0" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">`
                        : ''
                    }
                        <div class="w-full h-full items-center justify-center ${item.thumbnail ? 'hidden' : 'flex'}">
                            <i class="fas ${badge.icon} text-white text-sm"></i>
                        </div>
                    </div>

                    <div class="flex-1 min-w-0">
                        <h4 class="text-sm font-medium text-gray-200 truncate" dir="auto">${escapeHtml(item.filename)}</h4>
                        <div class="flex items-center gap-2 text-xs text-gray-500">
                            <span>${escapeHtml(item.path_name || '')}</span>
                            ${item.formatted_size ? `<span>· ${item.formatted_size}</span>` : ''}
                        </div>
                    </div>
                `;
                resultsEl.appendChild(resultItem);
            });
        } catch (e) {
            console.error('Search failed:', e);
            resultsEl.innerHTML = `<div class="p-4 text-center text-red-400">خطأ في البحث</div>`;
        }
    }
}

function createSection(path) {
    const section = document.createElement('section');
    section.className = 'mb-12 section-container';
    section.dataset.pathId = path.id;

    const icon = getIconForType(path.type || 'folder');

    section.innerHTML = `
        <div class="flex items-center mb-8">
            <div class="flex items-center space-x-4 space-x-reverse">
                <div class="p-2 dark-icon rounded-2xl floating-icon shadow-lg">
                    <i class="fas fa-${icon} text-gray-300 text-[16px]"></i>
                </div>
                <h2 class="text-[20px] md:text-2xl lg:text-3xl font-bold section-title">${escapeHtml(path.name)}</h2>
            </div>
            <div class="flex-1 mx-6">
                <div class="h-px bg-gradient-to-r from-gray-600 via-gray-500 to-transparent"></div>
            </div>
        </div>
        <div class="media-grid grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4 md:gap-6" id="grid-${path.id}">
            ${generateSkeletons(6)}
        </div>
    `;
    return section;
}

async function loadSectionContent(pathId, sectionElement) {
    const grid = sectionElement.querySelector('.media-grid');
    const endpoint = pathId ? `?action=media&path_id=${pathId}&limit=48` : `?action=media&limit=48`;

    try {
        const data = await fetchAPI(endpoint);

        if (data.items && data.items.length > 0) {
            grid.innerHTML = '';

            // Separate folders and files
            const folders = data.items.filter(i => i.file_ext === 'folder');
            const files = data.items.filter(i => i.file_ext !== 'folder');

            folders.forEach(item => {
                const card = createFolderCard(item);
                if (card) grid.appendChild(card);
            });

            files.forEach(item => {
                const card = createFileCard(item);
                if (card) grid.appendChild(card);
            });
        } else {
            grid.innerHTML = `
                <div class="col-span-full text-center py-12">
                    <div class="inline-flex items-center justify-center w-16 h-16 mb-3 rounded-full bg-gray-800/50 border border-gray-700">
                        <i class="fas fa-inbox text-3xl text-gray-500"></i>
                    </div>
                    <p class="text-gray-500">لا توجد عناصر</p>
                </div>`;
        }
    } catch (e) {
        console.error(`Failed to load content`, e);
        if (grid) grid.innerHTML = `<div class="col-span-full text-red-500 text-xs py-4">خطأ في تحميل المحتوى</div>`;
    }
}

function createFolderCard(item) {
    const template = document.getElementById('folder-card-template');
    if (!template) return createFolderCardFallback(item);

    const clone = template.content.cloneNode(true);
    const card = clone.querySelector('.folder-card');

    // Name
    const nameEl = clone.querySelector('.js-folder-name');
    if (nameEl) {
        nameEl.textContent = item.filename || 'مجلد';
        nameEl.title = item.filename || '';
    }

    // Link
    const link = clone.querySelector('.js-folder-link');
    if (link) {
        link.href = `/estraha/public/?dir=${encodeURIComponent(item.encrypted_path)}`;
    }

    // Badge and Icon logic for folders removed per user request (folders show no icon)


    // Favorite Toggle
    const favBtn = clone.querySelector('.js-folder-favorite');
    if (favBtn) {
        const isFav = mediaStorage.isFavorite(item.encrypted_path, 'folder');
        favBtn.classList.toggle('text-red-500', isFav);
    }

    // Watch Later Toggle
    const watchBtn = clone.querySelector('.js-folder-watch-later');
    if (watchBtn) {
        const isWatch = mediaStorage.isWatchLater(item.encrypted_path, 'folder');
        watchBtn.classList.toggle('text-blue-500', isWatch);
    }

    // Thumbnail
    const thumb = clone.querySelector('.js-folder-thumb');
    if (thumb) {
        thumb.src = item.thumbnail || '/estraha/public/assets/images/folderdark.png';
        thumb.style.display = 'block';
    }


    if (isNew(item)) {
        const badge = clone.querySelector('.js-new-badge');
        if (badge) badge.style.display = 'flex';
    } else if (isUpdated(item)) {
        const badge = clone.querySelector('.js-updated-badge');
        if (badge) badge.style.display = 'flex';
    }

    return clone;
}

function createFileCard(item) {
    const template = document.getElementById('file-card-template');
    if (!template) return createFileCardFallback(item);

    const clone = template.content.cloneNode(true);

    // Name
    const nameEl = clone.querySelector('.js-file-name');
    if (nameEl) {
        nameEl.textContent = item.filename || 'ملف';
        nameEl.title = item.filename || '';
    }

    // Link
    const link = clone.querySelector('.js-file-link');
    if (link) {
        link.href = `/estraha/public/player?file=${encodeURIComponent(item.encrypted_path)}`;
    }

    // File type badge
    const info = item.info || { icon: 'fa-file', bg: 'bg-gray-600/80', textColor: 'text-gray-400', label: 'ملف' };
    const badgeEl = clone.querySelector('.js-file-badge');
    const badgeIcon = clone.querySelector('.js-file-badge-icon');
    if (badgeEl) {
        badgeEl.className = `js-file-badge p-2 ${info.bg || 'bg-gray-600/80'} backdrop-blur-sm rounded-full shadow-lg border border-white/10`;
        badgeEl.title = info.label;
    }
    if (badgeIcon) {
        badgeIcon.className = `js-file-badge-icon fas ${info.icon} text-white text-sm`;
    }

    // Favorite Toggle
    const favBtn = clone.querySelector('.js-file-favorite');
    if (favBtn) {
        const isFav = mediaStorage.isFavorite(item.encrypted_path, 'file');
        favBtn.classList.toggle('text-red-500', isFav);
    }

    // Watch Later Toggle
    const watchBtn = clone.querySelector('.js-file-watch-later');
    if (watchBtn) {
        const isWatch = mediaStorage.isWatchLater(item.encrypted_path, 'file');
        watchBtn.classList.toggle('text-blue-500', isWatch);
    }

    // Thumbnail
    const thumb = clone.querySelector('.js-file-thumb');
    const thumbFallback = clone.querySelector('.js-file-thumb-fallback');
    const fallbackIcon = clone.querySelector('.js-fallback-icon');
    if (item.thumbnail && item.thumbnail !== '') {
        if (thumb) {
            thumb.src = item.thumbnail;
            thumb.alt = item.filename || 'File';
            thumb.style.display = 'block';
            thumb.onerror = function () {
                this.style.display = 'none';
                if (thumbFallback) {
                    thumbFallback.style.display = 'flex';
                    if (fallbackIcon) fallbackIcon.className = `js-fallback-icon fas ${info.icon} text-6xl ${info.color || 'text-gray-500'} drop-shadow-2xl`;
                }
            };
        }
    } else {
        if (thumb) thumb.style.display = 'none';
        if (thumbFallback) {
            thumbFallback.style.display = 'flex';
            if (fallbackIcon) fallbackIcon.className = `js-fallback-icon fas ${info.icon} text-6xl ${info.color || 'text-gray-500'} drop-shadow-2xl`;
        }
    }

    // Meta info
    const meta = clone.querySelector('.js-file-meta');
    if (meta) {
        meta.textContent = item.formatted_size || '';
    }
    if (meta) {
        let parts = [];
        if (item.formatted_size) parts.push(item.formatted_size);
        if (item.views > 0) parts.push(`<i class="far fa-eye"></i> ${item.views}`);
        if (item.duration) parts.push(formatDuration(item.duration));
        meta.innerHTML = parts.join(' · ');
    }

    // New/Updated badges
    if (isNew(item)) {
        const badge = clone.querySelector('.js-new-badge');
        if (badge) badge.style.display = 'flex';
    } else if (isUpdated(item)) {
        const badge = clone.querySelector('.js-updated-badge');
        if (badge) badge.style.display = 'flex';
    }

    return clone;
}

// ============================================
// HELPERS
// ============================================

function getFileBadge(type, ext) {
    const videoExts = ['mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'm4v', 'mpg', 'mpeg', 'ts'];
    const audioExts = ['mp3', 'm4a', 'wav', 'flac', 'ogg', 'wma', 'aac', 'opus'];

    if (type === 'video' || videoExts.includes(ext)) {
        return { icon: 'fa-video', label: 'فيديو', bgClass: 'bg-red-500/80 border-red-400/50', textColor: 'text-red-400' };
    }
    if (type === 'audio' || audioExts.includes(ext)) {
        return { icon: 'fa-music', label: 'صوت', bgClass: 'bg-blue-500/80 border-blue-400/50', textColor: 'text-blue-400' };
    }
    if (ext === 'pdf') {
        return { icon: 'fa-file-pdf', label: 'PDF', bgClass: 'bg-red-600/80 border-red-500/50', textColor: 'text-red-400' };
    }
    if (ext === 'apk') {
        return { icon: 'fa-mobile-alt', label: 'APK', bgClass: 'bg-green-600/80 border-green-500/50', textColor: 'text-green-400' };
    }
    if (ext === 'exe') {
        return { icon: 'fa-cog', label: 'EXE', bgClass: 'bg-blue-600/80 border-blue-500/50', textColor: 'text-blue-400' };
    }
    if (ext === 'url') {
        return { icon: 'fa-link', label: 'رابط', bgClass: 'bg-purple-500/80 border-purple-400/50', textColor: 'text-purple-400' };
    }
    return { icon: 'fa-file', label: 'ملف', bgClass: 'bg-gray-600/80 border-gray-500/50', textColor: 'text-gray-400' };
}

function getExtension(filename) {
    if (!filename) return '';
    // Fix: Handle filenames with multiple dots correctly, but we just want the last part
    const parts = filename.split('.');
    if (parts.length === 1) return ''; // No extension
    return parts.pop().toLowerCase();
}

function isNew(item) {
    // Use API flag first, then fall back to date check
    if (item.is_new !== undefined) return !!item.is_new;
    if (!item.created_at) return false;
    const created = new Date(item.created_at);
    const now = new Date();
    const diffDays = (now - created) / (1000 * 60 * 60 * 24);
    return diffDays <= 7;
}

function isUpdated(item) {
    // If explicit flag from API (from PHP helper)
    if (item.is_updated !== undefined) return !!item.is_updated;

    // Fallback logic for client-side if needed (checking date)
    // "Updated" usually implies updated_at > created_at significantly
    if (!item.updated_at || !item.created_at) return false;

    const created = new Date(item.created_at);
    const updated = new Date(item.updated_at);
    const diffMs = Math.abs(updated - created);

    // If < 1 minute diff, treat as same
    if (diffMs < 60000) return false;

    const now = new Date();
    // Check if updated within last week (default)
    const diffDays = (now - updated) / (1000 * 60 * 60 * 24);

    return diffDays <= 7;
}

function getIconForType(type) {
    const map = {
        'movie': 'film',
        'series': 'tv',
        'audio': 'music',
        'channel': 'broadcast-tower',
        'folder': 'folder-open'
    };
    return map[type] || 'folder-open';
}

async function fetchAPI(endpoint) {
    const res = await fetch(API_ROOT + endpoint);
    return await res.json();
}

function generateSkeletons(count) {
    return Array(count).fill(0).map(() => `
        <div class="h-[280px] md:h-[320px] dark-card overflow-hidden rounded-2xl">
            <div class="h-[70%] skeleton rounded-t-2xl"></div>
            <div class="h-[30%] p-4 space-y-2">
                <div class="skeleton h-4 w-3/4 rounded"></div>
                <div class="skeleton h-3 w-1/2 rounded"></div>
            </div>
        </div>
    `).join('');
}

function formatDuration(seconds) {
    if (!seconds || seconds <= 0) return '';
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    if (h > 0) return `${h}:${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`;
    return `${m}:${s.toString().padStart(2, '0')}`;
}

function escapeHtml(str) {
    if (!str) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

// Fallback card creators (if templates not found)
function createFolderCardFallback(item) {
    const div = document.createElement('div');
    div.innerHTML = `
        <a href="/estraha/public/?dir=${encodeURIComponent(item.encrypted_path)}" 
           class="block h-[280px] md:h-[320px] card dark-card overflow-hidden transition-all duration-500 hover-lift group relative">
            <div class="absolute z-30 top-3 right-3">
                <div class="p-2 bg-yellow-500/80 border-yellow-400/50 backdrop-blur-sm rounded-full shadow-lg border">
                    <i class="fas fa-folder text-white text-sm"></i>
                </div>
            </div>
            <div class="h-[70%] bg-gradient-to-br from-gray-900 via-gray-800 to-black rounded-t-2xl flex items-center justify-center">
                <i class="fas fa-folder text-7xl text-yellow-500"></i>
            </div>
            <div class="h-[30%] p-4 pt-3 bg-black/40">
                <h3 class="font-semibold text-sm group-hover:text-primary transition-all line-clamp-2">${escapeHtml(item.filename)}</h3>
            </div>
        </a>`;
    return div.firstElementChild;
}

function createFileCardFallback(item) {
    const badge = getFileBadge(item.type, getExtension(item.filename));
    const div = document.createElement('div');
    div.innerHTML = `
        <a href="/estraha/public/player?file=${encodeURIComponent(item.encrypted_path)}" 
           class="block h-[280px] md:h-[320px] card dark-card overflow-hidden transition-all duration-500 hover-lift group relative">
            <div class="absolute z-30 top-3 right-3">
                <div class="p-2 ${badge.bgClass} backdrop-blur-sm rounded-full shadow-lg border">
                    <i class="fas ${badge.icon} text-white text-sm"></i>
                </div>
            </div>
            <div class="h-[70%] bg-gradient-to-br from-gray-900 via-gray-800 to-black rounded-t-2xl flex items-center justify-center">
                <i class="fas ${badge.icon} text-6xl ${badge.textColor}"></i>
            </div>
            <div class="h-[30%] p-4 pt-3 bg-black/40">
                <h3 class="font-semibold text-sm group-hover:text-primary transition-all line-clamp-2">${escapeHtml(item.filename)}</h3>
                <div class="text-xs text-gray-400 mt-1">${item.formatted_size || ''}</div>
            </div>
        </a>`;
    return div.firstElementChild;
}

function initFavorites() {
    document.addEventListener('click', (e) => {
        const favBtn = e.target.closest('.js-folder-favorite, .js-file-favorite');
        const watchBtn = e.target.closest('.js-folder-watch-later, .js-file-watch-later');

        if (!favBtn && !watchBtn) return;

        e.preventDefault();
        e.stopPropagation();

        const btn = favBtn || watchBtn;
        const isFolder = btn.classList.contains('js-folder-favorite') || btn.classList.contains('js-folder-watch-later');
        const card = btn.closest('.card, .group, .folder-card');
        const link = card ? card.querySelector('a') : null;

        if (!link) {
            console.error('Link not found for favorite item');
            return;
        }

        const url = new URL(link.href, window.location.origin);
        // Robustly get path from URL params
        const encrypted_path = url.searchParams.get('dir') || url.searchParams.get('file');

        // Robustly get filename
        let filename = 'عنصر';
        const nameEl = card.querySelector('.js-folder-name, .js-file-name, h3, h4');
        if (nameEl) filename = nameEl.textContent.trim();

        // Robustly get thumbnail
        let thumbnail = '';
        const img = card.querySelector('img');
        if (img && img.src && !img.src.includes('data:image')) {
            thumbnail = img.src;
        }

        const item = {
            encrypted_path: encrypted_path,
            filename: filename,
            type: isFolder ? 'folder' : 'file',
            file_ext: isFolder ? 'folder' : getExtension(filename),
            thumbnail: thumbnail
        };

        // Add info object for rendering
        item.info = {
            label: isFolder ? 'مجلد' : 'ملف',
            icon: isFolder ? 'fa-folder' : 'fa-file'
        };

        // Try to scrape info if available
        const iconEl = card.querySelector('.js-folder-icon, .js-file-badge-icon');
        if (iconEl) {
            // Extract icon class
            const classes = iconEl.className.split(' ');
            const faIcon = classes.find(c => c.startsWith('fa-'));
            if (faIcon) item.info.icon = faIcon;
        }

        if (favBtn) {
            const nowFav = mediaStorage.toggleFavorite(item);
            favBtn.classList.toggle('text-red-500', nowFav);
            // Animate
            if (nowFav) {
                const i = favBtn.querySelector('i');
                if (i) {
                    i.classList.add('fa-beat');
                    setTimeout(() => i.classList.remove('fa-beat'), 1000);
                }
            }
        } else {
            const nowWatch = mediaStorage.toggleWatchLater(item);
            watchBtn.classList.toggle('text-blue-500', nowWatch);
            // Animate
            if (nowWatch) {
                const i = watchBtn.querySelector('i');
                if (i) {
                    i.classList.add('fa-spin');
                    setTimeout(() => i.classList.remove('fa-spin'), 1000);
                }
            }
        }
    });

    // Update buttons state on load
    window.addEventListener('storageUpdated', updateButtonsState);
    // Initial update
    updateButtonsState();
}

function updateButtonsState() {
    document.querySelectorAll('.js-folder-favorite, .js-file-favorite').forEach(btn => {
        const card = btn.closest('.card, .group, .folder-card');
        const link = card ? card.querySelector('a') : null;
        if (!link) return;
        const url = new URL(link.href, window.location.origin);
        const path = url.searchParams.get('dir') || url.searchParams.get('file');
        if (!path) return;

        const type = btn.classList.contains('js-folder-favorite') ? 'folder' : 'file';
        btn.classList.toggle('text-red-500', mediaStorage.isFavorite(path, type));
    });

    document.querySelectorAll('.js-folder-watch-later, .js-file-watch-later').forEach(btn => {
        const card = btn.closest('.card, .group, .folder-card');
        const link = card ? card.querySelector('a') : null;
        if (!link) return;
        const url = new URL(link.href, window.location.origin);
        const path = url.searchParams.get('dir') || url.searchParams.get('file');
        if (!path) return;

        const type = btn.classList.contains('js-folder-watch-later') ? 'folder' : 'file';
        btn.classList.toggle('text-blue-500', mediaStorage.isWatchLater(path, type));
    });
}

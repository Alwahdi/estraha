/**
 * Carousel Manager - نظام الشريط المتحرك للعناصر الجديدة
 */
class CarouselManager {
    constructor(containerId, items, options = {}) {
        this.container = document.getElementById(containerId);
        if (!this.container) return;
        
        this.items = items || [];
        this.options = {
            autoplay: options.autoplay !== false,
            autoplayInterval: options.autoplayInterval || 5000,
            itemsPerView: options.itemsPerView || 4,
            gap: options.gap || 16,
            direction: options.direction || 'right', // 'right' أو 'left'
            ...options
        };
        
        this.currentIndex = 0;
        this.autoplayTimer = null;
        this.init();
    }
    
    init() {
        if (this.items.length === 0) {
            this.container.style.display = 'none';
            return;
        }
        
        this.render();
        this.setupEventListeners();
        
        if (this.options.autoplay) {
            this.startAutoplay();
        }
    }
    
    render() {
        this.container.innerHTML = '';
        
        // إنشاء wrapper للعناصر
        const wrapper = document.createElement('div');
        wrapper.className = 'carousel-wrapper relative overflow-hidden rounded-2xl';
        wrapper.style.height = '320px';
        
        // إنشاء track للعناصر
        const track = document.createElement('div');
        track.className = 'carousel-track flex transition-transform duration-500 ease-in-out';
        this.track = track; // حفظ المرجع
        this.updateTrackPosition();
        
        // Preload الصور المرئية أولاً (الأولى 4-5 صور)
        this.preloadVisibleImages();
        track.style.width = `${(this.items.length / this.options.itemsPerView) * 100}%`;
        
        // إضافة العناصر
        this.items.forEach((item, index) => {
            const slide = this.createSlide(item, index);
            slide.style.flex = `0 0 ${100 / this.items.length}%`;
            slide.style.paddingRight = `${this.options.gap}px`;
            track.appendChild(slide);
        });
        
        wrapper.appendChild(track);
        
        // أزرار التنقل
        const prevBtn = document.createElement('button');
        prevBtn.className = 'carousel-prev absolute right-4 top-1/2 -translate-y-1/2 z-10 p-3 bg-black/50 hover:bg-black/70 rounded-full text-white transition-all duration-300 hover:scale-110 backdrop-blur-sm';
        prevBtn.innerHTML = '<i class="fas fa-chevron-right"></i>';
        prevBtn.onclick = () => this.prev();
        
        const nextBtn = document.createElement('button');
        nextBtn.className = 'carousel-next absolute left-4 top-1/2 -translate-y-1/2 z-10 p-3 bg-black/50 hover:bg-black/70 rounded-full text-white transition-all duration-300 hover:scale-110 backdrop-blur-sm';
        nextBtn.innerHTML = '<i class="fas fa-chevron-left"></i>';
        nextBtn.onclick = () => this.next();
        
        wrapper.appendChild(prevBtn);
        wrapper.appendChild(nextBtn);
        
        // مؤشرات الصفحات
        const indicators = document.createElement('div');
        indicators.className = 'carousel-indicators flex justify-center gap-2 mt-4';
        const totalPages = Math.ceil(this.items.length / this.options.itemsPerView);
        for (let i = 0; i < totalPages; i++) {
            const indicator = document.createElement('button');
            indicator.className = `w-2 h-2 rounded-full transition-all duration-300 ${
                i === Math.floor(this.currentIndex / this.options.itemsPerView) 
                    ? 'bg-primary w-8' 
                    : 'bg-gray-600'
            }`;
            indicator.onclick = () => this.goToPage(i);
            indicators.appendChild(indicator);
        }
        
        this.container.appendChild(wrapper);
        this.container.appendChild(indicators);
        
        this.track = track;
        this.updateIndicators();
        
        // Preload الصور المرئية أولاً (الأولى 4-5 صور)
        this.preloadVisibleImages();
    }
    
    preloadVisibleImages() {
        // Preload الصور المرئية أولاً (الأولى 4-5 صور)
        const visibleCount = Math.min(this.options.itemsPerView, this.items.length);
        for (let i = 0; i < visibleCount; i++) {
            const item = this.items[i];
            if (item && item.thumbnail) {
                const img = new Image();
                img.src = item.thumbnail;
            }
        }
    }
    
    createSlide(item, index) {
        const slide = document.createElement('div');
        slide.className = 'carousel-slide h-full';
        
        const isFolder = item.hasOwnProperty('items_count');
        const isSection = item.type === 'section';
        const isImage = item.type === 'image';
        const isFile = item.type === 'file';
        let link = '#';
        
        // استخدام الرابط الموجود إذا كان متوفراً (الأولوية للرابط الجاهز)
        if (item.link && (isSection || isImage || isFile)) {
            link = item.link;
        } else if (isSection && item.path) {
            // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
            link = `index.php?path=${item.path}`;
        } else if (isImage && item.link) {
            link = item.link;
        } else if (isFolder) {
            // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
            link = `index.php?path=${item.path || ''}`;
        } else if (isFile || item.full_path) {
            // بناء الرابط من full_path إذا لم يكن هناك link جاهز
            const filePath = item.full_path || '';
            const fileExt = (item.ext || '').toLowerCase();
            if (fileExt === 'url' && item.link) {
                // ملف URL - استخدم الرابط المباشر
                link = item.link;
            } else if (fileExt === 'pdf' || fileExt === 'txt') {
                // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
                link = `pdf_viewer.php?file=${filePath}`;
            } else if (fileExt === 'exe') {
                // EXE - رابط تحميل مباشر
                // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
                link = `download.php?file=${filePath}`;
            } else if (fileExt === 'apk') {
                // APK - يفتح عبر player.php
                // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
                link = `player.php?file=${filePath}`;
            } else {
                // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
                link = `player.php?file=${filePath}`;
            }
        }
        
        // تحديد نوع الملف
        const ext = (item.ext || '').toLowerCase();
        let fileTypeIcon = 'fa-file', fileTypeLabel = 'ملف', fileTypeColor = 'text-gray-300', fileTypeBadge = '';
        
        if (['mp4', 'avi', 'mkv', 'mov', 'wmv', 'flv', 'webm', 'ts'].includes(ext)) {
            fileTypeIcon = 'fa-video'; 
            fileTypeLabel = 'فيديو'; 
            fileTypeColor = 'text-red-400';
            fileTypeBadge = '<span class="absolute top-3 right-3 z-20 px-2 py-1 bg-red-500/80 backdrop-blur-sm rounded-full shadow-lg border border-red-400/50 flex items-center gap-1" title="فيديو"><i class="fas fa-video text-xs text-white"></i><span class="text-[9px] text-white hidden sm:inline">فيديو</span></span>';
        } else if (['mp3', 'wav', 'ogg', 'flac', 'aac', 'm4a', 'wma'].includes(ext)) {
            fileTypeIcon = 'fa-music'; 
            fileTypeLabel = 'صوت'; 
            fileTypeColor = 'text-blue-400';
            fileTypeBadge = '<span class="absolute top-3 right-3 z-20 px-2 py-1 bg-blue-500/80 backdrop-blur-sm rounded-full shadow-lg border border-blue-400/50 flex items-center gap-1" title="صوت"><i class="fas fa-music text-xs text-white"></i><span class="text-[9px] text-white hidden sm:inline">صوت</span></span>';
        } else if (ext === 'pdf') {
            fileTypeIcon = 'fa-file-pdf'; 
            fileTypeLabel = 'PDF'; 
            fileTypeColor = 'text-red-500';
            fileTypeBadge = '<span class="absolute top-3 right-3 z-20 px-2 py-1 bg-red-600/80 backdrop-blur-sm rounded-full shadow-lg border border-red-500/50 flex items-center gap-1" title="PDF"><i class="fas fa-file-pdf text-xs text-white"></i><span class="text-[9px] text-white hidden sm:inline">PDF</span></span>';
        } else if (ext === 'apk') {
            fileTypeIcon = 'fa-android';
            fileTypeIconClass = 'fa'; // استخدام fa بدلاً من fas
            fileTypeLabel = 'APK';
            fileTypeColor = 'text-green-400';
            fileTypeBadge = '<span class="absolute top-3 right-3 z-20 px-2 py-1 bg-green-600/80 backdrop-blur-sm rounded-full shadow-lg border border-green-500/50 flex items-center gap-1" title="APK"><i class="fa fa-android text-xs text-white"></i><span class="text-[9px] text-white hidden sm:inline">APK</span></span>';
        } else if (ext === 'exe') {
            fileTypeIcon = 'fa-solid fa-gear'; 
            fileTypeLabel = 'EXE'; 
            fileTypeColor = 'text-blue-400';
            fileTypeBadge = '<span class="absolute top-3 right-3 z-20 px-2 py-1 bg-blue-600/80 backdrop-blur-sm rounded-full shadow-lg border border-blue-500/50 flex items-center gap-1" title="EXE"><i class="fa-solid fa-gear text-xs text-white"></i><span class="text-[9px] text-white hidden sm:inline">EXE</span></span>';
        } else if (['txt', 'doc', 'docx'].includes(ext)) {
            fileTypeIcon = 'fa-file-alt'; 
            fileTypeLabel = 'نص'; 
            fileTypeColor = 'text-gray-300';
            fileTypeBadge = '<span class="absolute top-3 right-3 z-20 px-2 py-1 bg-gray-600/80 backdrop-blur-sm rounded-full shadow-lg border border-gray-500/50 flex items-center gap-1" title="ملف نصي"><i class="fas fa-file-alt text-xs text-white"></i><span class="text-[9px] text-white hidden sm:inline">نص</span></span>';
        } else if (ext === 'url') {
            fileTypeIcon = 'fa-link'; 
            fileTypeLabel = 'رابط'; 
            fileTypeColor = 'text-purple-400';
            fileTypeBadge = '<span class="absolute top-3 right-3 z-20 px-2 py-1 bg-purple-500/80 backdrop-blur-sm rounded-full shadow-lg border border-purple-400/50 flex items-center gap-1" title="رابط"><i class="fas fa-link text-xs text-white"></i><span class="text-[9px] text-white hidden sm:inline">رابط</span></span>';
        } else {
            fileTypeBadge = '<span class="absolute top-3 right-3 z-20 px-2 py-1 bg-gray-600/80 backdrop-blur-sm rounded-full shadow-lg border border-gray-500/50 flex items-center gap-1" title="ملف"><i class="fas fa-file text-xs text-white"></i><span class="text-[9px] text-white hidden sm:inline">ملف</span></span>';
        }
        
        // تحديد الصورة المصغرة الافتراضية حسب نوع الملف
        // الحصول على اسم المجلد الأساسي من المسار الحالي
        const getBasePath = () => {
            const path = window.location.pathname;
            const parts = path.split('/').filter(p => p);
            if (parts.length > 0) {
                return '/' + parts[0];
            }
            return '';
        };
        
        const basePath = getBasePath();
        
        let defaultThumbnail = '';
        if (isFolder || isSection) {
            defaultThumbnail = basePath + '/assets/images/folderdark.png';
        } else if (isFile) {
            if (['mp4', 'avi', 'mkv', 'mov', 'wmv', 'flv', 'webm', 'ts'].includes(ext)) {
                defaultThumbnail = basePath + '/assets/images/image_7.jpg'; // فيديو
            } else if (['mp3', 'wav', 'ogg', 'flac', 'aac', 'm4a', 'wma'].includes(ext)) {
                defaultThumbnail = basePath + '/assets/images/image_4.jpg'; // صوت
            } else if (ext === 'pdf') {
                defaultThumbnail = basePath + '/assets/images/folderdark.png'; // PDF
            } else if (ext === 'apk') {
                defaultThumbnail = basePath + '/assets/images/apk.png'; // APK
            } else if (ext === 'exe') {
                defaultThumbnail = basePath + '/assets/images/folderdark.png'; // EXE
            } else if (ext === 'url') {
                defaultThumbnail = basePath + '/assets/images/live.png'; // URL
            } else {
                defaultThumbnail = basePath + '/assets/images/folderdark.png'; // ملفات أخرى
            }
        } else {
            defaultThumbnail = basePath + '/assets/images/folderdark.png';
        }
        
        // معالجة الصورة المصغرة - التأكد من أن المسار صحيح
        let thumbnail = item.thumbnail || defaultThumbnail;
        
        // معالجة خاصة للصور من نوع 'image'
        if (isImage && thumbnail) {
            // إذا كانت الصورة لا تبدأ بـ http أو https، تأكد من المسار الصحيح
            if (!thumbnail.startsWith('http://') && !thumbnail.startsWith('https://')) {
                if (!thumbnail.startsWith('/')) {
                    // مسار نسبي - أضف المسار الأساسي
                    thumbnail = basePath + '/' + thumbnail;
                } else if (!thumbnail.startsWith(basePath)) {
                    // يبدأ بـ / ولكن لا يحتوي على المسار الأساسي
                    thumbnail = basePath + thumbnail;
                }
            }
        } else if (thumbnail && !thumbnail.startsWith('http://') && !thumbnail.startsWith('https://')) {
            // للملفات الأخرى
            if (!thumbnail.startsWith('/')) {
                thumbnail = basePath + '/' + thumbnail;
            } else if (!thumbnail.startsWith(basePath)) {
                thumbnail = basePath + thumbnail;
            }
        }
        
        // تحديد إذا كان رابط خارجي (URL)
        const isExternalUrl = (ext === 'url' && link && (link.startsWith('http://') || link.startsWith('https://')));
        
        slide.innerHTML = `
            <a href="${link}" ${isExternalUrl ? 'target="_blank" rel="noopener"' : ''} class="block h-full group" style="display: flex; flex-direction: column; height: 100%;">
                <div class="h-[70%] bg-gradient-to-br from-gray-900 via-gray-800 to-black rounded-t-2xl overflow-hidden relative" style="min-height: 70%; position: relative; width: 100%;">
                    ${thumbnail ? `
                        <div class="relative w-full h-full" style="min-height: 100%;">
                            <div class="absolute inset-0 bg-gradient-to-br from-gray-800 to-gray-900 animate-pulse" id="placeholder-${index}" style="display: block;"></div>
                            <img 
                                loading="${index < this.options.itemsPerView ? 'eager' : 'lazy'}"
                                fetchpriority="${index < this.options.itemsPerView ? 'high' : 'low'}"
                                decoding="async"
                                src="${thumbnail}" 
                                alt="${item.name}"
                                class="absolute inset-0 w-full h-full object-cover object-center transition-all duration-300 group-hover:scale-110 relative z-10"
                                style="opacity: 0; width: 100% !important; height: 100% !important; min-width: 100% !important; min-height: 100% !important; max-width: 100% !important; max-height: 100% !important; object-fit: cover !important; object-position: center !important;"
                                onload="this.style.opacity='1'; this.style.width='100%'; this.style.height='100%'; this.style.objectFit='cover'; this.style.objectPosition='center'; const placeholder = document.getElementById('placeholder-${index}'); if(placeholder) placeholder.style.display='none';"
                                onerror="this.style.display='none'; const placeholder = document.getElementById('placeholder-${index}'); if(placeholder) placeholder.style.display='none'; this.nextElementSibling.style.display='flex';"
                            >
                            <div style="display:none;" class="w-full h-full flex items-center justify-center bg-gradient-to-br from-gray-900 via-gray-800 to-black absolute inset-0 z-20">
                                <i class="${isFolder ? 'fas fa-folder' : ((typeof fileTypeIconClass !== 'undefined' && fileTypeIconClass === 'fa') ? 'fa ' + fileTypeIcon : 'fas ' + fileTypeIcon)} text-6xl ${fileTypeColor}"></i>
                            </div>
                        </div>
                        <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent z-30"></div>
                    ` : `
                        <div class="w-full h-full flex items-center justify-center bg-gradient-to-br from-gray-900 via-gray-800 to-black">
                            <i class="${isFolder ? 'fas fa-folder' : ((typeof fileTypeIconClass !== 'undefined' && fileTypeIconClass === 'fa') ? 'fa ' + fileTypeIcon : 'fas ' + fileTypeIcon)} text-6xl ${fileTypeColor}"></i>
                        </div>
                    `}
                    ${item.is_new ? `
                        <span class="absolute top-3 left-3 px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1 z-20">
                            <i class="fas fa-sparkles text-[8px]"></i>
                            جديد
                        </span>
                    ` : ''}
                    ${!item.is_new && !isFolder && !isSection && !isImage ? fileTypeBadge : ''}
                    ${isSection ? `
                        <span class="absolute top-3 right-3 z-20 px-2 py-1 bg-purple-500/80 backdrop-blur-sm rounded-full shadow-lg border border-purple-400/50 flex items-center gap-1" title="قسم">
                            <i class="fas fa-folder text-xs text-white"></i>
                            <span class="text-[9px] text-white hidden sm:inline">قسم</span>
                        </span>
                    ` : ''}
                    ${isImage ? `
                        <span class="absolute top-3 right-3 z-20 px-2 py-1 bg-pink-500/80 backdrop-blur-sm rounded-full shadow-lg border border-pink-400/50 flex items-center gap-1" title="صورة إعلانية">
                            <i class="fas fa-image text-xs text-white"></i>
                            <span class="text-[9px] text-white hidden sm:inline">إعلان</span>
                        </span>
                    ` : ''}
                </div>
                <div class="h-[30%] p-4 bg-gradient-to-r from-gray-900/80 to-black/80 backdrop-blur-sm">
                    <h3 class="font-semibold text-sm truncate group-hover:text-primary transition-colors duration-300" title="${item.name}">
                        ${item.name}
                    </h3>
                    <div class="text-xs text-gray-400 mt-1">
                        ${isFolder ? `${item.items_count} عنصر` : item.size || ''}
                    </div>
                </div>
            </a>
        `;
        
        return slide;
    }
    
    setupEventListeners() {
        // Swipe support للشاشات اللمسية
        let startX = 0;
        let currentX = 0;
        let isDragging = false;
        
        if (this.track) {
            this.track.addEventListener('touchstart', (e) => {
                startX = e.touches[0].clientX;
                isDragging = true;
            });
            
            this.track.addEventListener('touchmove', (e) => {
                if (!isDragging) return;
                currentX = e.touches[0].clientX;
            });
            
            this.track.addEventListener('touchend', () => {
                if (!isDragging) return;
                isDragging = false;
                const diff = startX - currentX;
                if (Math.abs(diff) > 50) {
                    if (diff > 0) this.next();
                    else this.prev();
                }
            });
        }
    }
    
    next() {
        const maxIndex = Math.max(0, this.items.length - this.options.itemsPerView);
        this.currentIndex = Math.min(this.currentIndex + this.options.itemsPerView, maxIndex);
        this.update();
        this.resetAutoplay();
    }
    
    prev() {
        this.currentIndex = Math.max(0, this.currentIndex - this.options.itemsPerView);
        this.update();
        this.resetAutoplay();
    }
    
    goToPage(page) {
        this.currentIndex = page * this.options.itemsPerView;
        this.update();
        this.resetAutoplay();
    }
    
    update() {
        if (this.track) {
            const translateX = (this.currentIndex / this.items.length) * 100;
            if (this.options.direction === 'left') {
                this.track.style.transform = `translateX(${translateX}%)`;
            } else {
                this.track.style.transform = `translateX(-${translateX}%)`;
            }
        }
        this.updateIndicators();
    }
    
    updateIndicators() {
        const indicators = this.container.querySelectorAll('.carousel-indicators button');
        const currentPage = Math.floor(this.currentIndex / this.options.itemsPerView);
        indicators.forEach((indicator, index) => {
            if (index === currentPage) {
                indicator.classList.add('bg-primary', 'w-8');
                indicator.classList.remove('bg-gray-600');
            } else {
                indicator.classList.remove('bg-primary', 'w-8');
                indicator.classList.add('bg-gray-600');
            }
        });
    }
    
    updateTrackPosition() {
        if (!this.track) return;
        const translateValue = this.currentIndex * (100 / this.options.itemsPerView);
        if (this.options.direction === 'left') {
            this.track.style.transform = `translateX(${translateValue}%)`;
        } else {
            this.track.style.transform = `translateX(-${translateValue}%)`;
        }
    }
    
    startAutoplay() {
        this.autoplayTimer = setInterval(() => {
            const maxIndex = Math.max(0, this.items.length - this.options.itemsPerView);
            if (this.options.direction === 'left') {
                // للاتجاه يسار: نتحرك للخلف
                if (this.currentIndex <= 0) {
                    this.currentIndex = maxIndex;
                } else {
                    this.prev();
                }
            } else {
                // للاتجاه يمين: نتحرك للأمام (الافتراضي)
                if (this.currentIndex >= maxIndex) {
                    this.currentIndex = 0;
                } else {
                    this.next();
                }
            }
        }, this.options.autoplayInterval);
    }
    
    stopAutoplay() {
        if (this.autoplayTimer) {
            clearInterval(this.autoplayTimer);
            this.autoplayTimer = null;
        }
    }
    
    resetAutoplay() {
        this.stopAutoplay();
        if (this.options.autoplay) {
            this.startAutoplay();
        }
    }
}


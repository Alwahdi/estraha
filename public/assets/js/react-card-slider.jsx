/**
 * React Card Slider Component
 * مكون بطاقات منزلقة باستخدام React.js
 */

const { useState, useEffect, useRef } = React;

// مكون البطاقة الواحدة
const Card = ({ item, index, basePath }) => {
    const [imageLoaded, setImageLoaded] = useState(false);
    const [imageError, setImageError] = useState(false);
    
    const isFolder = item.hasOwnProperty('items_count');
    const isSection = item.type === 'section';
    const isImage = item.type === 'image';
    const isFile = item.type === 'file';
    
    // تحديد الرابط
    let link = '#';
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
        const filePath = item.full_path || '';
        const fileExt = (item.ext || '').toLowerCase();
        if (fileExt === 'url' && item.link) {
            link = item.link;
        } else if (fileExt === 'pdf' || fileExt === 'txt') {
            // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
            link = `pdf_viewer.php?file=${filePath}`;
        } else if (fileExt === 'exe') {
            // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
            link = `download.php?file=${filePath}`;
        } else if (fileExt === 'apk') {
            // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
            link = `player.php?file=${filePath}`;
        } else {
            // المسار المشفر (base64url) آمن للاستخدام مباشرة في URL
            link = `player.php?file=${filePath}`;
        }
    }
    
    // تحديد نوع الملف والأيقونة
    const ext = (item.ext || '').toLowerCase();
    let fileTypeIcon = 'fa-file';
    let fileTypeLabel = 'ملف';
    let fileTypeColor = 'text-gray-300';
    let fileTypeBadge = '';
    
    if (['mp4', 'avi', 'mkv', 'mov', 'wmv', 'flv', 'webm', 'ts'].includes(ext)) {
        fileTypeIcon = 'fa-video';
        fileTypeLabel = 'فيديو';
        fileTypeColor = 'text-red-400';
        fileTypeBadge = (
            <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-red-500/80 backdrop-blur-sm rounded-full shadow-lg border border-red-400/50 flex items-center gap-1" title="فيديو">
                <i className="fas fa-video text-xs text-white"></i>
                <span className="text-[9px] text-white hidden sm:inline">فيديو</span>
            </span>
        );
    } else if (['mp3', 'wav', 'ogg', 'flac', 'aac', 'm4a', 'wma'].includes(ext)) {
        fileTypeIcon = 'fa-music';
        fileTypeLabel = 'صوت';
        fileTypeColor = 'text-blue-400';
        fileTypeBadge = (
            <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-blue-500/80 backdrop-blur-sm rounded-full shadow-lg border border-blue-400/50 flex items-center gap-1" title="صوت">
                <i className="fas fa-music text-xs text-white"></i>
                <span className="text-[9px] text-white hidden sm:inline">صوت</span>
            </span>
        );
    } else if (ext === 'pdf') {
        fileTypeIcon = 'fa-file-pdf';
        fileTypeLabel = 'PDF';
        fileTypeColor = 'text-red-500';
        fileTypeBadge = (
            <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-red-600/80 backdrop-blur-sm rounded-full shadow-lg border border-red-500/50 flex items-center gap-1" title="PDF">
                <i className="fas fa-file-pdf text-xs text-white"></i>
                <span className="text-[9px] text-white hidden sm:inline">PDF</span>
            </span>
        );
    } else if (ext === 'apk') {
        fileTypeIcon = 'fa-android';
        fileTypeLabel = 'APK';
        fileTypeColor = 'text-green-400';
        fileTypeBadge = (
            <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-green-600/80 backdrop-blur-sm rounded-full shadow-lg border border-green-500/50 flex items-center gap-1" title="APK">
                <i className="fa fa-android text-xs text-white"></i>
                <span className="text-[9px] text-white hidden sm:inline">APK</span>
            </span>
        );
    } else if (ext === 'exe') {
        fileTypeIcon = 'fa-solid fa-gear';
        fileTypeLabel = 'EXE';
        fileTypeColor = 'text-blue-400';
        fileTypeBadge = (
            <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-blue-600/80 backdrop-blur-sm rounded-full shadow-lg border border-blue-500/50 flex items-center gap-1" title="EXE">
                <i className="fa-solid fa-gear text-xs text-white"></i>
                <span className="text-[9px] text-white hidden sm:inline">EXE</span>
            </span>
        );
    } else if (['txt', 'doc', 'docx'].includes(ext)) {
        fileTypeIcon = 'fa-file-alt';
        fileTypeLabel = 'نص';
        fileTypeColor = 'text-gray-300';
        fileTypeBadge = (
            <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-gray-600/80 backdrop-blur-sm rounded-full shadow-lg border border-gray-500/50 flex items-center gap-1" title="ملف نصي">
                <i className="fas fa-file-alt text-xs text-white"></i>
                <span className="text-[9px] text-white hidden sm:inline">نص</span>
            </span>
        );
    } else if (ext === 'url') {
        fileTypeIcon = 'fa-link';
        fileTypeLabel = 'رابط';
        fileTypeColor = 'text-purple-400';
        fileTypeBadge = (
            <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-purple-500/80 backdrop-blur-sm rounded-full shadow-lg border border-purple-400/50 flex items-center gap-1" title="رابط">
                <i className="fas fa-link text-xs text-white"></i>
                <span className="text-[9px] text-white hidden sm:inline">رابط</span>
            </span>
        );
    } else {
        fileTypeBadge = (
            <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-gray-600/80 backdrop-blur-sm rounded-full shadow-lg border border-gray-500/50 flex items-center gap-1" title="ملف">
                <i className="fas fa-file text-xs text-white"></i>
                <span className="text-[9px] text-white hidden sm:inline">ملف</span>
            </span>
        );
    }
    
    // تحديد الصورة المصغرة الافتراضية
    const getBasePath = () => {
        const path = window.location.pathname;
        const parts = path.split('/').filter(p => p);
        if (parts.length > 0) {
            return '/' + parts[0];
        }
        return '';
    };
    
    const base = basePath || getBasePath();
    let defaultThumbnail = '';
    
    if (isFolder || isSection) {
        defaultThumbnail = base + '/assets/images/folderdark.png';
    } else if (isFile) {
        if (['mp4', 'avi', 'mkv', 'mov', 'wmv', 'flv', 'webm', 'ts'].includes(ext)) {
            defaultThumbnail = base + '/assets/images/image_7.jpg';
        } else if (['mp3', 'wav', 'ogg', 'flac', 'aac', 'm4a', 'wma'].includes(ext)) {
            defaultThumbnail = base + '/assets/images/image_4.jpg';
        } else if (ext === 'pdf') {
            defaultThumbnail = base + '/assets/images/folderdark.png';
        } else if (ext === 'apk') {
            defaultThumbnail = base + '/assets/images/apk.png';
        } else if (ext === 'exe') {
            defaultThumbnail = base + '/assets/images/folderdark.png';
        } else if (ext === 'url') {
            defaultThumbnail = base + '/assets/images/live.png';
        } else {
            defaultThumbnail = base + '/assets/images/folderdark.png';
        }
    } else {
        defaultThumbnail = base + '/assets/images/folderdark.png';
    }
    
    let thumbnail = item.thumbnail || defaultThumbnail;
    
    // معالجة مسار الصورة
    if (isImage && thumbnail) {
        if (!thumbnail.startsWith('http://') && !thumbnail.startsWith('https://')) {
            if (!thumbnail.startsWith('/')) {
                thumbnail = base + '/' + thumbnail;
            } else if (!thumbnail.startsWith(base)) {
                thumbnail = base + thumbnail;
            }
        }
    } else if (thumbnail && !thumbnail.startsWith('http://') && !thumbnail.startsWith('https://')) {
        if (!thumbnail.startsWith('/')) {
            thumbnail = base + '/' + thumbnail;
        } else if (!thumbnail.startsWith(base)) {
            thumbnail = base + thumbnail;
        }
    }
    
    const isExternalUrl = (ext === 'url' && link && (link.startsWith('http://') || link.startsWith('https://')));
    
    return (
        <div className="carousel-slide h-full flex-shrink-0" style={{ width: 'calc(25% - 12px)', paddingRight: '16px' }}>
            <a 
                href={link} 
                target={isExternalUrl ? '_blank' : undefined}
                rel={isExternalUrl ? 'noopener' : undefined}
                className="block h-full group"
                style={{ display: 'flex', flexDirection: 'column', height: '100%' }}
            >
                <div className="h-[70%] bg-gradient-to-br from-gray-900 via-gray-800 to-black rounded-t-2xl overflow-hidden relative" style={{ minHeight: '70%', position: 'relative', width: '100%' }}>
                    {thumbnail ? (
                        <div className="relative w-full h-full" style={{ minHeight: '100%' }}>
                            {!imageLoaded && (
                                <div className="absolute inset-0 bg-gradient-to-br from-gray-800 to-gray-900 animate-pulse"></div>
                            )}
                            <img
                                loading={index < 4 ? 'eager' : 'lazy'}
                                fetchPriority={index < 4 ? 'high' : 'low'}
                                decoding="async"
                                src={thumbnail}
                                alt={item.name}
                                className="absolute inset-0 w-full h-full object-cover object-center transition-all duration-300 group-hover:scale-110 relative z-10"
                                style={{ 
                                    opacity: imageLoaded ? 1 : 0,
                                    width: '100%',
                                    height: '100%',
                                    minWidth: '100%',
                                    minHeight: '100%'
                                }}
                                onLoad={() => setImageLoaded(true)}
                                onError={() => {
                                    setImageError(true);
                                    setImageLoaded(true);
                                }}
                            />
                            {imageError && (
                                <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-gray-900 via-gray-800 to-black absolute inset-0 z-20">
                                    <i className={`${isFolder ? 'fas fa-folder' : (fileTypeIcon.includes('fa-android') ? 'fa ' + fileTypeIcon : 'fas ' + fileTypeIcon)} text-6xl ${fileTypeColor}`}></i>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-gray-900 via-gray-800 to-black">
                            <i className={`${isFolder ? 'fas fa-folder' : (fileTypeIcon.includes('fa-android') ? 'fa ' + fileTypeIcon : 'fas ' + fileTypeIcon)} text-6xl ${fileTypeColor}`}></i>
                        </div>
                    )}
                    <div className="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent z-30"></div>
                    
                    {item.is_new && (
                        <span className="absolute top-3 left-3 px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1 z-20">
                            <i className="fas fa-sparkles text-[8px]"></i>
                            جديد
                        </span>
                    )}
                    {!item.is_new && !isFolder && !isSection && !isImage && fileTypeBadge}
                    {isSection && (
                        <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-purple-500/80 backdrop-blur-sm rounded-full shadow-lg border border-purple-400/50 flex items-center gap-1" title="قسم">
                            <i className="fas fa-folder text-xs text-white"></i>
                            <span className="text-[9px] text-white hidden sm:inline">قسم</span>
                        </span>
                    )}
                    {isImage && (
                        <span className="absolute top-3 right-3 z-20 px-2 py-1 bg-pink-500/80 backdrop-blur-sm rounded-full shadow-lg border border-pink-400/50 flex items-center gap-1" title="صورة إعلانية">
                            <i className="fas fa-image text-xs text-white"></i>
                            <span className="text-[9px] text-white hidden sm:inline">إعلان</span>
                        </span>
                    )}
                </div>
                <div className="h-[30%] p-4 bg-gradient-to-r from-gray-900/80 to-black/80 backdrop-blur-sm">
                    <h3 className="font-semibold text-sm truncate group-hover:text-primary transition-colors duration-300" title={item.name}>
                        {item.name}
                    </h3>
                    <div className="text-xs text-gray-400 mt-1">
                        {isFolder ? `${item.items_count} عنصر` : item.size || ''}
                    </div>
                </div>
            </a>
        </div>
    );
};

// المكون الرئيسي للشريط المتحرك
const CardSlider = ({ items, options = {} }) => {
    const [currentIndex, setCurrentIndex] = useState(0);
    const [isDragging, setIsDragging] = useState(false);
    const [startX, setStartX] = useState(0);
    const [currentX, setCurrentX] = useState(0);
    const trackRef = useRef(null);
    const autoplayTimerRef = useRef(null);
    
    const {
        autoplay = true,
        autoplayInterval = 5000,
        itemsPerView = 4,
        gap = 16,
        direction = 'right'
    } = options;
    
    const maxIndex = Math.max(0, items.length - itemsPerView);
    
    useEffect(() => {
        if (autoplay) {
            startAutoplay();
        }
        return () => {
            if (autoplayTimerRef.current) {
                clearInterval(autoplayTimerRef.current);
            }
        };
    }, [autoplay, autoplayInterval, direction, currentIndex, maxIndex]);
    
    const startAutoplay = () => {
        if (autoplayTimerRef.current) {
            clearInterval(autoplayTimerRef.current);
        }
        
        autoplayTimerRef.current = setInterval(() => {
            if (direction === 'left') {
                if (currentIndex <= 0) {
                    setCurrentIndex(maxIndex);
                } else {
                    setCurrentIndex(prev => Math.max(0, prev - itemsPerView));
                }
            } else {
                if (currentIndex >= maxIndex) {
                    setCurrentIndex(0);
                } else {
                    setCurrentIndex(prev => Math.min(maxIndex, prev + itemsPerView));
                }
            }
        }, autoplayInterval);
    };
    
    const next = () => {
        setCurrentIndex(prev => Math.min(maxIndex, prev + itemsPerView));
        if (autoplay) {
            startAutoplay();
        }
    };
    
    const prev = () => {
        setCurrentIndex(prev => Math.max(0, prev - itemsPerView));
        if (autoplay) {
            startAutoplay();
        }
    };
    
    const goToPage = (page) => {
        setCurrentIndex(page * itemsPerView);
        if (autoplay) {
            startAutoplay();
        }
    };
    
    const handleTouchStart = (e) => {
        setIsDragging(true);
        setStartX(e.touches[0].clientX);
    };
    
    const handleTouchMove = (e) => {
        if (!isDragging) return;
        setCurrentX(e.touches[0].clientX);
    };
    
    const handleTouchEnd = () => {
        if (!isDragging) return;
        setIsDragging(false);
        const diff = startX - currentX;
        if (Math.abs(diff) > 50) {
            if (diff > 0) {
                next();
            } else {
                prev();
            }
        }
    };
    
    if (!items || items.length === 0) {
        return null;
    }
    
    const translateX = direction === 'left' 
        ? (currentIndex / items.length) * 100 
        : -(currentIndex / items.length) * 100;
    
    const totalPages = Math.ceil(items.length / itemsPerView);
    const currentPage = Math.floor(currentIndex / itemsPerView);
    
    return (
        <div className="relative overflow-hidden rounded-2xl" style={{ height: '320px' }}>
            <div
                ref={trackRef}
                className="flex transition-transform duration-500 ease-in-out h-full"
                style={{
                    transform: `translateX(${translateX}%)`,
                    width: `${(items.length / itemsPerView) * 100}%`
                }}
                onTouchStart={handleTouchStart}
                onTouchMove={handleTouchMove}
                onTouchEnd={handleTouchEnd}
            >
                {items.map((item, index) => (
                    <Card key={index} item={item} index={index} />
                ))}
            </div>
            
            {/* أزرار التنقل */}
            <button
                onClick={prev}
                className="carousel-prev absolute right-4 top-1/2 -translate-y-1/2 z-10 p-3 bg-black/50 hover:bg-black/70 rounded-full text-white transition-all duration-300 hover:scale-110 backdrop-blur-sm"
            >
                <i className="fas fa-chevron-right"></i>
            </button>
            
            <button
                onClick={next}
                className="carousel-next absolute left-4 top-1/2 -translate-y-1/2 z-10 p-3 bg-black/50 hover:bg-black/70 rounded-full text-white transition-all duration-300 hover:scale-110 backdrop-blur-sm"
            >
                <i className="fas fa-chevron-left"></i>
            </button>
            
            {/* مؤشرات الصفحات */}
            <div className="carousel-indicators flex justify-center gap-2 mt-4">
                {Array.from({ length: totalPages }).map((_, index) => (
                    <button
                        key={index}
                        onClick={() => goToPage(index)}
                        className={`w-2 h-2 rounded-full transition-all duration-300 ${
                            index === currentPage
                                ? 'bg-primary w-8'
                                : 'bg-gray-600'
                        }`}
                    />
                ))}
            </div>
        </div>
    );
};

// تصدير المكون للاستخدام
window.CardSlider = CardSlider;


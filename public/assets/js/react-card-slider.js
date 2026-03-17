/**
 * React Card Slider Component
 * مكون بطاقات منزلقة باستخدام React.js
 */

// مكون البطاقة الواحدة
const Card = ({ item, index, basePath, itemsPerView = 3, gap = 16 }) => {
    const [imageLoaded, setImageLoaded] = React.useState(false);
    const [imageError, setImageError] = React.useState(false);
    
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
    let fileTypeBadge = null;
    
    if (['mp4', 'avi', 'mkv', 'mov', 'wmv', 'flv', 'webm', 'ts'].includes(ext)) {
        fileTypeIcon = 'fa-video';
        fileTypeLabel = 'فيديو';
        fileTypeColor = 'text-red-400';
        fileTypeBadge = React.createElement('span', {
            className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-red-500/80 backdrop-blur-sm rounded-full shadow-lg border border-red-400/50 flex items-center gap-1',
            title: 'فيديو'
        }, [
            React.createElement('i', { key: 'icon', className: 'fas fa-video text-xs text-white' }),
            React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'فيديو')
        ]);
    } else if (['mp3', 'wav', 'ogg', 'flac', 'aac', 'm4a', 'wma'].includes(ext)) {
        fileTypeIcon = 'fa-music';
        fileTypeLabel = 'صوت';
        fileTypeColor = 'text-blue-400';
        fileTypeBadge = React.createElement('span', {
            className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-blue-500/80 backdrop-blur-sm rounded-full shadow-lg border border-blue-400/50 flex items-center gap-1',
            title: 'صوت'
        }, [
            React.createElement('i', { key: 'icon', className: 'fas fa-music text-xs text-white' }),
            React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'صوت')
        ]);
    } else if (ext === 'pdf') {
        fileTypeIcon = 'fa-file-pdf';
        fileTypeLabel = 'PDF';
        fileTypeColor = 'text-red-500';
        fileTypeBadge = React.createElement('span', {
            className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-red-600/80 backdrop-blur-sm rounded-full shadow-lg border border-red-500/50 flex items-center gap-1',
            title: 'PDF'
        }, [
            React.createElement('i', { key: 'icon', className: 'fas fa-file-pdf text-xs text-white' }),
            React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'PDF')
        ]);
    } else if (ext === 'apk') {
        fileTypeIcon = 'fa-android';
        fileTypeLabel = 'APK';
        fileTypeColor = 'text-green-400';
        fileTypeBadge = React.createElement('span', {
            className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-green-600/80 backdrop-blur-sm rounded-full shadow-lg border border-green-500/50 flex items-center gap-1',
            title: 'APK'
        }, [
            React.createElement('i', { key: 'icon', className: 'fa fa-android text-xs text-white' }),
            React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'APK')
        ]);
    } else if (ext === 'exe') {
        fileTypeIcon = 'fa-solid fa-gear';
        fileTypeLabel = 'EXE';
        fileTypeColor = 'text-blue-400';
        fileTypeBadge = React.createElement('span', {
            className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-blue-600/80 backdrop-blur-sm rounded-full shadow-lg border border-blue-500/50 flex items-center gap-1',
            title: 'EXE'
        }, [
            React.createElement('i', { key: 'icon', className: 'fa-solid fa-gear text-xs text-white' }),
            React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'EXE')
        ]);
    } else if (['txt', 'doc', 'docx'].includes(ext)) {
        fileTypeIcon = 'fa-file-alt';
        fileTypeLabel = 'نص';
        fileTypeColor = 'text-gray-300';
        fileTypeBadge = React.createElement('span', {
            className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-gray-600/80 backdrop-blur-sm rounded-full shadow-lg border border-gray-500/50 flex items-center gap-1',
            title: 'ملف نصي'
        }, [
            React.createElement('i', { key: 'icon', className: 'fas fa-file-alt text-xs text-white' }),
            React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'نص')
        ]);
    } else if (ext === 'url') {
        fileTypeIcon = 'fa-link';
        fileTypeLabel = 'رابط';
        fileTypeColor = 'text-purple-400';
        fileTypeBadge = React.createElement('span', {
            className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-purple-500/80 backdrop-blur-sm rounded-full shadow-lg border border-purple-400/50 flex items-center gap-1',
            title: 'رابط'
        }, [
            React.createElement('i', { key: 'icon', className: 'fas fa-link text-xs text-white' }),
            React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'رابط')
        ]);
    } else {
        fileTypeBadge = React.createElement('span', {
            className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-gray-600/80 backdrop-blur-sm rounded-full shadow-lg border border-gray-500/50 flex items-center gap-1',
            title: 'ملف'
        }, [
            React.createElement('i', { key: 'icon', className: 'fas fa-file text-xs text-white' }),
            React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'ملف')
        ]);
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
    
    const iconClass = isFolder 
        ? 'fas fa-folder' 
        : (fileTypeIcon.includes('fa-android') ? 'fa ' + fileTypeIcon : 'fas ' + fileTypeIcon);
    
    const cardWidth = `calc(${100 / itemsPerView}% - ${(gap * (itemsPerView - 1)) / itemsPerView}px)`;
    
    return React.createElement('div', {
        className: 'carousel-slide h-full flex-shrink-0',
        style: { width: cardWidth, paddingRight: `${gap}px` }
    }, [
        React.createElement('a', {
            key: 'link',
            href: link,
            target: isExternalUrl ? '_blank' : undefined,
            rel: isExternalUrl ? 'noopener' : undefined,
            className: 'block h-full group',
            style: { display: 'flex', flexDirection: 'column', height: '100%' }
        }, [
            React.createElement('div', {
                key: 'image-container',
                className: 'h-[70%] bg-gradient-to-br from-gray-900 via-gray-800 to-black rounded-t-2xl overflow-hidden relative',
                style: { minHeight: '70%', position: 'relative', width: '100%' }
            }, [
                thumbnail ? React.createElement('div', {
                    key: 'thumbnail-wrapper',
                    className: 'relative w-full h-full',
                    style: { minHeight: '100%' }
                }, [
                    !imageLoaded && React.createElement('div', {
                        key: 'placeholder',
                        className: 'absolute inset-0 bg-gradient-to-br from-gray-800 to-gray-900 animate-pulse'
                    }),
                    React.createElement('img', {
                        key: 'image',
                        loading: index < 4 ? 'eager' : 'lazy',
                        fetchPriority: index < 4 ? 'high' : 'low',
                        decoding: 'async',
                        src: thumbnail,
                        alt: item.name,
                        className: 'absolute inset-0 w-full h-full object-cover object-center transition-all duration-300 group-hover:scale-110 relative z-10',
                        style: {
                            opacity: imageLoaded ? 1 : 0,
                            width: '100%',
                            height: '100%',
                            minWidth: '100%',
                            minHeight: '100%'
                        },
                        onLoad: () => setImageLoaded(true),
                        onError: () => {
                            setImageError(true);
                            setImageLoaded(true);
                        }
                    }),
                    imageError && React.createElement('div', {
                        key: 'error-fallback',
                        className: 'w-full h-full flex items-center justify-center bg-gradient-to-br from-gray-900 via-gray-800 to-black absolute inset-0 z-20'
                    }, React.createElement('i', { className: `${iconClass} text-6xl ${fileTypeColor}` }))
                ]) : React.createElement('div', {
                    key: 'no-thumbnail',
                    className: 'w-full h-full flex items-center justify-center bg-gradient-to-br from-gray-900 via-gray-800 to-black'
                }, React.createElement('i', { className: `${iconClass} text-6xl ${fileTypeColor}` })),
                React.createElement('div', {
                    key: 'gradient-overlay',
                    className: 'absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent z-30'
                }),
                item.is_new && React.createElement('span', {
                    key: 'new-badge',
                    className: 'absolute top-3 left-3 px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1 z-20'
                }, [
                    React.createElement('i', { key: 'sparkle', className: 'fas fa-sparkles text-[8px]' }),
                    ' جديد'
                ]),
                !item.is_new && !isFolder && !isSection && !isImage && fileTypeBadge,
                isSection && React.createElement('span', {
                    key: 'section-badge',
                    className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-purple-500/80 backdrop-blur-sm rounded-full shadow-lg border border-purple-400/50 flex items-center gap-1',
                    title: 'قسم'
                }, [
                    React.createElement('i', { key: 'icon', className: 'fas fa-folder text-xs text-white' }),
                    React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'قسم')
                ]),
                isImage && React.createElement('span', {
                    key: 'image-badge',
                    className: 'absolute top-3 right-3 z-20 px-2 py-1 bg-pink-500/80 backdrop-blur-sm rounded-full shadow-lg border border-pink-400/50 flex items-center gap-1',
                    title: 'صورة إعلانية'
                }, [
                    React.createElement('i', { key: 'icon', className: 'fas fa-image text-xs text-white' }),
                    React.createElement('span', { key: 'label', className: 'text-[9px] text-white hidden sm:inline' }, 'إعلان')
                ])
            ]),
            React.createElement('div', {
                key: 'info',
                className: 'h-[30%] p-4 bg-gradient-to-r from-gray-900/80 to-black/80 backdrop-blur-sm'
            }, [
                React.createElement('h3', {
                    key: 'title',
                    className: 'font-semibold text-sm truncate group-hover:text-primary transition-colors duration-300',
                    title: item.name
                }, item.name),
                React.createElement('div', {
                    key: 'meta',
                    className: 'text-xs text-gray-400 mt-1'
                }, isFolder ? `${item.items_count} عنصر` : item.size || '')
            ])
        ])
    ]);
};

// المكون الرئيسي للشريط المتحرك
const CardSlider = ({ items, options = {} }) => {
    const [currentIndex, setCurrentIndex] = React.useState(0);
    const [isDragging, setIsDragging] = React.useState(false);
    const [startX, setStartX] = React.useState(0);
    const [currentX, setCurrentX] = React.useState(0);
    const trackRef = React.useRef(null);
    const autoplayTimerRef = React.useRef(null);
    
    const {
        autoplay = true,
        autoplayInterval = 5000,
        itemsPerView = 3,
        gap = 16,
        direction = 'right'
    } = options;
    
    const maxIndex = Math.max(0, items.length - itemsPerView);
    
    // دالة startAutoplay باستخدام useCallback لتجنب إعادة الإنشاء
    const startAutoplay = React.useCallback(() => {
        if (autoplayTimerRef.current) {
            clearInterval(autoplayTimerRef.current);
        }
        
        if (!autoplay) return;
        
        autoplayTimerRef.current = setInterval(() => {
            setCurrentIndex(prevIndex => {
                if (direction === 'left') {
                    if (prevIndex <= 0) {
                        return maxIndex;
                    } else {
                        return Math.max(0, prevIndex - itemsPerView);
                    }
                } else {
                    if (prevIndex >= maxIndex) {
                        return 0;
                    } else {
                        return Math.min(maxIndex, prevIndex + itemsPerView);
                    }
                }
            });
        }, autoplayInterval);
    }, [autoplay, autoplayInterval, direction, itemsPerView, maxIndex]);
    
    React.useEffect(() => {
        if (autoplay && items.length > 0) {
            startAutoplay();
        }
        return () => {
            if (autoplayTimerRef.current) {
                clearInterval(autoplayTimerRef.current);
                autoplayTimerRef.current = null;
            }
        };
    }, [autoplay, startAutoplay, items.length]);
    
    const next = () => {
        setCurrentIndex(prev => {
            const newIndex = Math.min(maxIndex, prev + itemsPerView);
            // إعادة تشغيل autoplay بعد التغيير
            setTimeout(() => {
                if (autoplay) {
                    startAutoplay();
                }
            }, 100);
            return newIndex;
        });
    };
    
    const prev = () => {
        setCurrentIndex(prev => {
            const newIndex = Math.max(0, prev - itemsPerView);
            // إعادة تشغيل autoplay بعد التغيير
            setTimeout(() => {
                if (autoplay) {
                    startAutoplay();
                }
            }, 100);
            return newIndex;
        });
    };
    
    const goToPage = (page) => {
        setCurrentIndex(page * itemsPerView);
        // إعادة تشغيل autoplay بعد التغيير
        setTimeout(() => {
            if (autoplay) {
                startAutoplay();
            }
        }, 100);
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
    
    return React.createElement('div', {
        className: 'relative overflow-hidden rounded-2xl',
        style: { height: '320px' }
    }, [
        React.createElement('div', {
            key: 'track',
            ref: trackRef,
            className: 'flex transition-transform duration-500 ease-in-out h-full',
            style: {
                transform: `translateX(${translateX}%)`,
                width: `${(items.length / itemsPerView) * 100}%`
            },
            onTouchStart: handleTouchStart,
            onTouchMove: handleTouchMove,
            onTouchEnd: handleTouchEnd
        }, items.map((item, index) => 
            React.createElement(Card, { key: index, item, index, itemsPerView, gap })
        )),
        React.createElement('button', {
            key: 'prev-btn',
            onClick: prev,
            className: 'carousel-prev absolute right-4 top-1/2 -translate-y-1/2 z-10 p-3 bg-black/50 hover:bg-black/70 rounded-full text-white transition-all duration-300 hover:scale-110 backdrop-blur-sm'
        }, React.createElement('i', { className: 'fas fa-chevron-right' })),
        React.createElement('button', {
            key: 'next-btn',
            onClick: next,
            className: 'carousel-next absolute left-4 top-1/2 -translate-y-1/2 z-10 p-3 bg-black/50 hover:bg-black/70 rounded-full text-white transition-all duration-300 hover:scale-110 backdrop-blur-sm'
        }, React.createElement('i', { className: 'fas fa-chevron-left' })),
        React.createElement('div', {
            key: 'indicators',
            className: 'carousel-indicators flex justify-center gap-2 mt-4'
        }, Array.from({ length: totalPages }).map((_, index) =>
            React.createElement('button', {
                key: index,
                onClick: () => goToPage(index),
                className: `w-2 h-2 rounded-full transition-all duration-300 ${
                    index === currentPage
                        ? 'bg-primary w-8'
                        : 'bg-gray-600'
                }`
            })
        ))
    ]);
};

// تصدير المكون للاستخدام
window.CardSlider = CardSlider;


/**
 * نظام Loading Screen محسّن للأداء
 * يظهر شاشة تحميل جذابة مع Blur يظهر تفاصيل الموقع
 */

(function() {
    'use strict';

    // منع التكرار - التحقق من أن الملف لم يتم تحميله مسبقاً
    if (window.__loadingScreenInitialized) {
        // إذا كان الملف محملاً مسبقاً، إخفاء أي loading screen موجودة
        const existingScreen = document.getElementById('page-loading-screen');
        if (existingScreen) {
            existingScreen.classList.add('hidden', 'fade-out');
            existingScreen.style.display = 'none';
            existingScreen.style.visibility = 'hidden';
            existingScreen.style.opacity = '0';
            existingScreen.style.pointerEvents = 'none';
        }
        return;
    }
    window.__loadingScreenInitialized = true;
    
    // Flag لتتبع ما إذا كانت loading screen مخفية
    let loadingScreenHidden = false;

    // إنشاء شاشة Loading ديناميكياً
    function createLoadingScreen() {
        // التحقق من وجود الشاشة مسبقاً
        if (document.getElementById('page-loading-screen')) {
            return document.getElementById('page-loading-screen');
        }

        const loadingScreen = document.createElement('div');
        loadingScreen.id = 'page-loading-screen';
        
        // محتوى الشاشة
        loadingScreen.innerHTML = `
            <div class="loading-content">
                <div class="loading-logo">
                    <i class="fas fa-spinner"></i>
                </div>
                <div class="loading-spinner"></div>
                <div class="loading-text">
                    يرجى الانتظار
                    <div class="loading-dots">
                        <span></span>
                        <span></span>
                        <span></span>
                    </div>
                </div>
                <div class="loading-progress-bar"></div>
            </div>
        `;

        // إضافة الشاشة إلى body أو head إذا لم يكن body موجوداً بعد
        if (document.body) {
            document.body.insertBefore(loadingScreen, document.body.firstChild);
        } else {
            // إذا لم يكن body موجوداً بعد، نضيفها إلى head مؤقتاً
            document.head.appendChild(loadingScreen);
            // نقلها إلى body عندما يصبح متاحاً
            const moveToBody = () => {
                if (document.body && loadingScreen.parentNode === document.head) {
                    document.body.insertBefore(loadingScreen, document.body.firstChild);
                }
            };
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', moveToBody, { once: true });
            } else {
                moveToBody();
            }
        }

        return loadingScreen;
    }

    // نسخ خلفية الموقع للعرض في Blur
    function capturePageBackground() {
        const loadingScreen = document.getElementById('page-loading-screen');
        if (!loadingScreen) return;

        // محاولة التقاط خلفية body
        const body = document.body;
        const html = document.documentElement;
        
        // جلب خلفية body أو html
        const bodyStyle = window.getComputedStyle(body);
        const htmlStyle = window.getComputedStyle(html);
        
        // تحديد الخلفية الأفضل
        let background = bodyStyle.backgroundImage || htmlStyle.backgroundImage;
        let backgroundColor = bodyStyle.backgroundColor || htmlStyle.backgroundColor;
        
        if (background && background !== 'none') {
            loadingScreen.style.backgroundImage = background;
            loadingScreen.style.backgroundSize = bodyStyle.backgroundSize || 'cover';
            loadingScreen.style.backgroundPosition = bodyStyle.backgroundPosition || 'center';
        }
        
        if (backgroundColor && backgroundColor !== 'rgba(0, 0, 0, 0)' && backgroundColor !== 'transparent') {
            loadingScreen.style.backgroundColor = backgroundColor;
        }
    }

    // إخفاء شاشة Loading
    function hideLoadingScreen() {
        const loadingScreen = document.getElementById('page-loading-screen');
        if (!loadingScreen) return;

        // التحقق من أن الشاشة لم يتم إخفاؤها بالفعل
        if (loadingScreen.classList.contains('hidden') || loadingScreenHidden) {
            return;
        }

        loadingScreenHidden = true; // وضع flag

        // إضافة class للإخفاء مع تأثير
        loadingScreen.classList.add('fade-out');
        
        // إزالة الشاشة بعد انتهاء الانتقال
        setTimeout(() => {
            loadingScreen.classList.add('hidden');
            loadingScreen.style.display = 'none';
            loadingScreen.style.visibility = 'hidden';
            loadingScreen.style.opacity = '0';
            loadingScreen.style.pointerEvents = 'none';
            loadingScreen.style.zIndex = '-1';
        }, 300); // تقليل الوقت من 600 إلى 300
    }

    // إظهار شاشة Loading
    function showLoadingScreen() {
        // إذا كانت loading screen مخفية بالفعل، لا نعيد إظهارها
        if (loadingScreenHidden) {
            return;
        }
        
        const loadingScreen = document.getElementById('page-loading-screen') || createLoadingScreen();
        if (!loadingScreen) return;

        loadingScreenHidden = false; // إعادة تعيين flag
        loadingScreen.classList.remove('hidden', 'fade-out');
        loadingScreen.style.display = 'flex';
        loadingScreen.style.opacity = '1';
        loadingScreen.style.visibility = 'visible';
        loadingScreen.style.pointerEvents = 'auto';
        loadingScreen.style.zIndex = '9999';
        
        // التقاط خلفية الصفحة
        setTimeout(capturePageBackground, 100);
    }

    // التحقق من جاهزية الصفحة
    function checkPageReady() {
        // التحقق من تحميل DOM
        if (document.readyState === 'loading') {
            return Promise.resolve(false);
        }

        // التحقق من تحميل جميع الموارد المهمة
        const images = document.querySelectorAll('img[loading="lazy"]');
        let loadedImages = 0;
        let totalImages = images.length;

        if (totalImages === 0) {
            return Promise.resolve(true);
        }

        return new Promise((resolve) => {
            // إذا لم تكن هناك صور، إرجاع true فوراً
            if (totalImages === 0) {
                resolve(true);
                return;
            }

            // التحقق من الصور المحملة مسبقاً
            images.forEach((img) => {
                if (img.complete || img.naturalWidth > 0) {
                    loadedImages++;
                }
            });

            // إذا كانت جميع الصور محملة، إرجاع true فوراً
            if (loadedImages >= totalImages) {
                resolve(true);
                return;
            }

            // إضافة event listeners للصور غير المحملة
            let resolved = false;
            const checkComplete = () => {
                if (resolved) return;
                loadedImages++;
                if (loadedImages >= totalImages) {
                    resolved = true;
                    resolve(true);
                }
            };

            images.forEach((img) => {
                if (!img.complete && img.naturalWidth === 0) {
                    img.addEventListener('load', checkComplete, { once: true });
                    img.addEventListener('error', checkComplete, { once: true });
                }
            });

            // timeout بعد ثانيتين كحد أقصى - تقليل الوقت
            setTimeout(() => {
                if (!resolved) {
                    resolved = true;
                    resolve(true);
                }
            }, 2000);
        });
    }


    // دالة لإخفاء loading screen بشكل قوي
    function forceHideLoadingScreen() {
        const loadingScreen = document.getElementById('page-loading-screen');
        if (loadingScreen) {
            loadingScreenHidden = true; // وضع flag
            loadingScreen.classList.add('hidden', 'fade-out');
            loadingScreen.style.display = 'none';
            loadingScreen.style.visibility = 'hidden';
            loadingScreen.style.opacity = '0';
            loadingScreen.style.pointerEvents = 'none';
            loadingScreen.style.zIndex = '-1';
        }
    }

    // معالج زر الرجوع - إخفاء loading screen فوراً عند الرجوع
    window.addEventListener('popstate', function() {
        forceHideLoadingScreen();
    });

    // معالج pageshow - يعمل عند الرجوع من cache
    window.addEventListener('pageshow', function(event) {
        // إخفاء فوري في جميع الحالات
        forceHideLoadingScreen();
        
        // إخفاء مرة أخرى بعد تأخير قصير للتأكد
        setTimeout(() => {
            forceHideLoadingScreen();
        }, 50);
        
        // إخفاء مرة ثالثة بعد تأخير أطول للتأكد الكامل
        setTimeout(() => {
            forceHideLoadingScreen();
        }, 200);
    });

    // معالج قبل مغادرة الصفحة - إخفاء loading screen
    window.addEventListener('beforeunload', function() {
        forceHideLoadingScreen();
    });

    // تهيئة عند تحميل الصفحة (مرة واحدة فقط)
    let initialized = false;
    function initializeOnce() {
        // إخفاء أي loading screen موجودة أولاً (في حالة الرجوع)
        forceHideLoadingScreen();
        
        if (initialized) {
            // إذا كان الكود محملاً مسبقاً، إخفاء loading screen فقط
            forceHideLoadingScreen();
            return;
        }
        initialized = true;
        
        // التحقق من أن الصفحة ليست صفحة فتح ملفات - loading screen تظهر فقط عند تحميل الصفحة الأولى
        const currentPage = window.location.pathname.toLowerCase();
        const excludedPages = ['player.php', 'pdf_viewer.php', 'download.php', 'stream.php'];
        const isExcludedPage = excludedPages.some(page => currentPage.includes(page));
        
        if (isExcludedPage) {
            // إخفاء أي loading screen موجودة
            forceHideLoadingScreen();
            return; // لا ننشئ loading screen في صفحات فتح الملفات
        }
        
        // التحقق من أن الصفحة ليست من cache (عند الرجوع)
        // إذا كانت الصفحة من cache، لا نعرض loading screen
        let isBackForward = false;
        
        if (performance.navigation && performance.navigation.type === 2) {
            // type 2 = back/forward navigation
            isBackForward = true;
        }
        
        // التحقق من performance API الحديث
        if (performance.getEntriesByType) {
            try {
                const navEntries = performance.getEntriesByType('navigation');
                if (navEntries.length > 0 && navEntries[0].type === 'back_forward') {
                    isBackForward = true;
                }
            } catch (e) {
                // تجاهل الأخطاء
            }
        }
        
        // إذا كانت الصفحة من cache أو عند الرجوع، إخفاء loading screen وعدم إنشائها
        if (isBackForward) {
            forceHideLoadingScreen();
            return;
        }
        
        // إذا كانت الصفحة محملة بالفعل (من cache أو عند الرجوع)، لا نعرض loading screen
        if (document.readyState === 'complete' || document.readyState === 'interactive') {
            // الصفحة محملة بالفعل، إخفاء أي loading screen موجودة
            forceHideLoadingScreen();
            return;
        }
        
        // إنشاء loading screen فوراً - تظهر بسرعة
        // فقط إذا لم تكن مخفية بالفعل
        if (!loadingScreenHidden && !document.getElementById('page-loading-screen')) {
            createLoadingScreen();
            loadingScreenHidden = false; // إعادة تعيين flag عند الإنشاء
        }
        
        // التقاط خلفية الصفحة بعد تحميل DOM (بسرعة)
        const captureBg = () => {
            setTimeout(capturePageBackground, 10);
        };
        
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', captureBg, { once: true });
        } else {
            captureBg();
        }
        
        // إخفاء الشاشة عند تحميل الصفحة
        const hideOnLoad = async () => {
            try {
                // إذا كانت الصفحة محملة بالفعل (من cache)، إخفاء فوراً
                if (document.readyState === 'complete') {
                    forceHideLoadingScreen();
                    return;
                }
                
                // انتظار تحميل DOM مع timeout
                if (document.readyState === 'loading') {
                    await Promise.race([
                        new Promise(resolve => {
                            document.addEventListener('DOMContentLoaded', resolve, { once: true });
                        }),
                        new Promise(resolve => setTimeout(resolve, 2000)) // timeout بعد ثانيتين
                    ]);
                }

                // انتظار تحميل الصفحة بالكامل مع timeout
                if (document.readyState !== 'complete') {
                    await Promise.race([
                        new Promise(resolve => {
                            window.addEventListener('load', resolve, { once: true });
                        }),
                        new Promise(resolve => setTimeout(resolve, 3000)) // timeout بعد 3 ثوانٍ
                    ]);
                }

                // انتظار تحميل الصور مع timeout قصير
                try {
                    await Promise.race([
                        checkPageReady(),
                        new Promise(resolve => setTimeout(resolve, 2000)) // timeout بعد ثانيتين
                    ]);
                } catch (e) {
                    // تجاهل الأخطاء في تحميل الصور
                }

                // إخفاء فوري بدون تأخير
                hideLoadingScreen();
            } catch (error) {
                // في حالة أي خطأ، إخفاء loading screen على أي حال
                console.error('Error in hideOnLoad:', error);
                forceHideLoadingScreen();
            }
        };

        // إضافة timeout إضافي كحماية - إخفاء loading screen بعد 5 ثوانٍ على الأكثر
        setTimeout(() => {
            const loadingScreen = document.getElementById('page-loading-screen');
            if (loadingScreen && !loadingScreen.classList.contains('hidden')) {
                forceHideLoadingScreen();
            }
        }, 5000);

        hideOnLoad().catch(err => {
            console.error('hideOnLoad error:', err);
            forceHideLoadingScreen(); // إخفاء على أي حال
        });
    }
    
    // تهيئة فوراً - تظهر loading بسرعة
    initializeOnce();
    
    // معالج إضافي لضمان إخفاء loading screen عند الرجوع
    // يعمل بعد تحميل الصفحة مباشرة
    if (document.readyState === 'complete' || document.readyState === 'interactive') {
        // الصفحة محملة بالفعل، إخفاء loading screen فوراً
        setTimeout(() => {
            forceHideLoadingScreen();
        }, 50);
    }
    
    // معالج DOMContentLoaded إضافي
    document.addEventListener('DOMContentLoaded', function() {
        // التحقق من أن الصفحة ليست جديدة (من cache)
        let shouldHide = false;
        
        if (performance.navigation && performance.navigation.type === 2) {
            shouldHide = true;
        }
        
        // التحقق من performance API الحديث
        if (performance.getEntriesByType) {
            try {
                const navEntries = performance.getEntriesByType('navigation');
                if (navEntries.length > 0 && navEntries[0].type === 'back_forward') {
                    shouldHide = true;
                }
            } catch (e) {
                // تجاهل الأخطاء
            }
        }
        
        if (shouldHide) {
            forceHideLoadingScreen();
        }
        
        // إخفاء loading screen بعد تحميل DOM مباشرة (حماية إضافية)
        setTimeout(() => {
            if (document.readyState === 'complete' || document.readyState === 'interactive') {
                const loadingScreen = document.getElementById('page-loading-screen');
                if (loadingScreen && !loadingScreen.classList.contains('hidden')) {
                    // إذا كانت الصفحة محملة بالفعل، إخفاء loading screen
                    hideLoadingScreen();
                }
            }
        }, 100);
    }, { once: true });
    
    // معالج window.load إضافي - إخفاء loading screen عند تحميل الصفحة بالكامل
    window.addEventListener('load', function() {
        setTimeout(() => {
            forceHideLoadingScreen();
        }, 100);
    }, { once: true });

    // تصدير الدوال للاستخدام الخارجي (اختياري)
    window.PageLoader = {
        show: showLoadingScreen,
        hide: hideLoadingScreen,
        toggle: function() {
            const screen = document.getElementById('page-loading-screen');
            if (screen && screen.classList.contains('hidden')) {
                showLoadingScreen();
            } else {
                hideLoadingScreen();
            }
        }
    };
})();


/**
 * AJAX Navigation System - تحسين سرعة التنقل بين الصفحات
 */
(function() {
    'use strict';
    
    let isNavigating = false;
    let navigationCache = new Map();
    const MAX_CACHE_SIZE = 50;
    
    // تهيئة AJAX Navigation
    function initAjaxNavigation() {
        // ربط جميع الروابط الداخلية - استخدام capture phase
        document.addEventListener('click', handleLinkClick, true);
        
        // دعم زر الرجوع
        window.addEventListener('popstate', handlePopState);
        
        // Prefetch للروابط عند hover
        document.addEventListener('mouseenter', handleLinkHover, true);
        
        // تهيئة التاريخ الأولي
        if (!window.history.state) {
            window.history.replaceState({ url: window.location.href }, '', window.location.href);
        }
        
        console.log('AJAX Navigation initialized');
    }
    
    // معالجة النقر على الروابط
    function handleLinkClick(e) {
        const link = e.target.closest('a[href]');
        if (!link) {
            // التحقق من أن النقر ليس على زر البحث
            const searchButton = e.target.closest('#searchButton, button[id*="search"]');
            if (searchButton) {
                return; // تجاهل أزرار البحث
            }
            return;
        }
        
        const href = link.getAttribute('href');
        
        // تجاهل الروابط الخارجية والروابط الخاصة
        if (!href || 
            href.startsWith('http') || 
            href.startsWith('//') ||
            href.startsWith('javascript:') ||
            href.startsWith('mailto:') ||
            href.startsWith('tel:') ||
            href.startsWith('#') ||
            link.hasAttribute('target') ||
            link.hasAttribute('download') ||
            e.ctrlKey || e.metaKey || e.shiftKey) {
            return;
        }
        
        // التحقق من data-no-ajax أولاً - إيقاف فوري قبل أي معالجة
        if (link.hasAttribute('data-no-ajax')) {
            // إيقاف جميع event listeners الأخرى
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            // استخدام window.location مباشرة للتنقل الطبيعي
            window.location.href = href;
            return;
        }
        
        // تجاهل روابط player.php و stream.php و download.php
        if (href.includes('player.php') || href.includes('stream.php') || href.includes('download.php')) {
            e.stopImmediatePropagation();
            return;
        }
        
        // تجاهل روابط البحث (تحتوي على ?search= أو &search=)
        if (href.includes('?search=') || href.includes('&search=') || href.includes('search.php')) {
            e.stopImmediatePropagation();
            return;
        }
        
        // تجاهل روابط المفضلة والرسائل والصفحات الخاصة - تحقق شامل
        const excludedPages = [
            'favorites.php', 
            'message.php', 
            'messages.php',
            'manager/',
            'live/',
            'auth/'
        ];
        
        for (const page of excludedPages) {
            if (href.includes(page)) {
                // إيقاف جميع event listeners الأخرى
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                // استخدام window.location مباشرة للتنقل الطبيعي
                window.location.href = href;
                return;
            }
        }
        
        // تجاهل النماذج (forms) - خاصة نماذج البحث
        if (link.closest('form')) {
            return;
        }
        
        // تجاهل الروابط داخل حاوية البحث
        if (link.closest('#searchResults, .search-container, [id*="search"]')) {
            return;
        }
        
        // تجاهل الروابط داخل قوائم dropdown
        if (link.closest('.dropdown-menu, .dropdown-menuCat, .dropdown-menuCat-mobile, .dropdown')) {
            return;
        }
        
        // تجاهل الروابط داخل بطاقات المجلدات والملفات في صفحة المفضلة - السماح بالتنقل الطبيعي
        if (link.closest('.folder-card, .file-card')) {
            // السماح بالتنقل الطبيعي للروابط داخل البطاقات
            e.stopImmediatePropagation();
            return;
        }
        
        // تجاهل الروابط في شريط التنقل الرئيسي (nav) - للصفحات الخاصة
        const navElement = link.closest('nav');
        if (navElement) {
            // تجاهل جميع الروابط في nav التي ليست index.php
            if (href.includes('.php') && !href.includes('index.php')) {
                // إيقاف فوري - السماح بالتنقل الطبيعي
                e.stopImmediatePropagation();
                return;
            }
            // تجاهل روابط index.php في nav إذا كانت تحتوي على query parameters خاصة
            if (href.includes('index.php') && (href.includes('category=') || href.includes('?path='))) {
                // السماح فقط لروابط index.php البسيطة في nav
                if (href !== 'index.php' && !href.match(/^index\.php$/)) {
                    // إيقاف فوري - السماح بالتنقل الطبيعي
                    e.stopImmediatePropagation();
                    return;
                }
            }
        }
        
        // تجاهل إذا كان التنقل قيد التنفيذ
        if (isNavigating) {
            e.preventDefault();
            return;
        }
        
        e.preventDefault();
        e.stopPropagation();
        navigateTo(href);
    }
    
    // التنقل إلى صفحة جديدة
    function navigateTo(url) {
        if (isNavigating) return;
        isNavigating = true;
        
        // إظهار مؤشر التحميل
        showLoadingIndicator();
        
        // محاولة استخدام الكاش أولاً
        if (navigationCache.has(url)) {
            const cached = navigationCache.get(url);
            renderPage(cached.html, cached.title, url);
            updateHistory(url);
            isNavigating = false;
            hideLoadingIndicator();
            return;
        }
        
        // جلب الصفحة الجديدة
        fetch(url, {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html'
            },
            cache: 'default',
            credentials: 'same-origin'
        })
        .then(response => {
            // التحقق من نوع المحتوى
            const contentType = response.headers.get('content-type');
            if (contentType && !contentType.includes('text/html')) {
                throw new Error('Not HTML content');
            }
            
            if (!response.ok) {
                throw new Error('Network response was not ok: ' + response.status);
            }
            return response.text();
        })
        .then(html => {
            // التحقق من أن HTML صالح
            if (!html || html.trim().length === 0) {
                throw new Error('Empty response');
            }
            
            // استخراج العنوان من HTML
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            
            // التحقق من وجود أخطاء في parsing
            const parserError = doc.querySelector('parsererror');
            if (parserError) {
                throw new Error('HTML parsing error');
            }
            
            const title = doc.querySelector('title')?.textContent || document.title;
            
            // حفظ في الكاش
            if (navigationCache.size >= MAX_CACHE_SIZE) {
                const firstKey = navigationCache.keys().next().value;
                navigationCache.delete(firstKey);
            }
            navigationCache.set(url, { html, title });
            
            // عرض الصفحة
            renderPage(html, title, url);
            updateHistory(url);
        })
        .catch(error => {
            console.error('Navigation error:', error);
            hideLoadingIndicator();
            // في حالة الخطأ، استخدم التنقل العادي
            window.location.href = url;
        })
        .finally(() => {
            isNavigating = false;
        });
    }
    
    // عرض الصفحة الجديدة
    function renderPage(html, title, url) {
        try {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            
            // تحديث العنوان
            document.title = title;
            
            // تحديث المحتوى الرئيسي
            const newMain = doc.querySelector('main');
            const currentMain = document.querySelector('main');
            if (newMain && currentMain) {
                // حفظ الموضع الحالي للتمرير
                const scrollPosition = window.scrollY;
                
                // تحديث المحتوى
                currentMain.innerHTML = newMain.innerHTML;
                
                // Scroll to top بعد التحديث
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
            
            // تحديث الـ header إذا كان موجوداً
            const newHeader = doc.querySelector('header');
            const currentHeader = document.querySelector('header');
            if (newHeader && currentHeader) {
                currentHeader.innerHTML = newHeader.innerHTML;
            }
            
            // إعادة تهيئة السكريبتات
            reinitializeScripts(doc);
            
            // إعادة تهيئة الأحداث
            reinitializeEvents();
            
            // إعادة تهيئة AJAX Navigation للروابط الجديدة
            setTimeout(() => {
                // إعادة ربط الأحداث للروابط الجديدة
                document.querySelectorAll('a[href]').forEach(link => {
                    if (!link.hasAttribute('data-ajax-bound')) {
                        link.setAttribute('data-ajax-bound', 'true');
                    }
                });
            }, 100);
            
        } catch (error) {
            console.error('Error rendering page:', error);
            // في حالة الخطأ، استخدم التنقل العادي
            window.location.href = url;
        }
    }
    
    // تحديث التاريخ
    function updateHistory(url) {
        window.history.pushState({ url }, '', url);
    }
    
    // معالجة زر الرجوع
    function handlePopState(e) {
        if (e.state && e.state.url) {
            navigateTo(e.state.url);
        } else {
            window.location.reload();
        }
    }
    
    // Prefetch عند hover
    function handleLinkHover(e) {
        // التحقق من أن e.target موجود وله closest method
        if (!e.target || typeof e.target.closest !== 'function') {
            return;
        }
        
        const link = e.target.closest('a[href]');
        if (!link) return;
        
        const href = link.getAttribute('href');
        if (!href || 
            href.startsWith('http') || 
            href.startsWith('//') || 
            href.startsWith('#') ||
            href.includes('player.php') ||
            href.includes('stream.php') ||
            href.includes('download.php') ||
            href.includes('message.php') ||
            href.includes('favorites.php')) {
            return;
        }
        
        // Prefetch الصفحة - فقط إذا لم تكن في الكاش
        if (!navigationCache.has(href) && !document.querySelector(`link[rel="prefetch"][href="${href}"]`)) {
            const prefetchLink = document.createElement('link');
            prefetchLink.rel = 'prefetch';
            prefetchLink.href = href;
            prefetchLink.as = 'document';
            document.head.appendChild(prefetchLink);
        }
    }
    
    // إعادة تهيئة السكريبتات
    function reinitializeScripts(doc) {
        // إعادة تحميل السكريبتات المطلوبة
        const scripts = doc.querySelectorAll('script[data-reload]');
        scripts.forEach(script => {
            const newScript = document.createElement('script');
            if (script.src) {
                newScript.src = script.src;
            } else {
                newScript.textContent = script.textContent;
            }
            document.head.appendChild(newScript);
        });
    }
    
    // إعادة تهيئة الأحداث
    function reinitializeEvents() {
        // إعادة ربط الأحداث للعناصر الجديدة
        if (typeof initCarousel === 'function') {
            try {
                initCarousel();
            } catch (e) {
                console.warn('Error initializing carousel:', e);
            }
        }
        if (typeof initMediaStorage === 'function') {
            try {
                initMediaStorage();
            } catch (e) {
                console.warn('Error initializing media storage:', e);
            }
        }
        
        // إعادة تهيئة jQuery events إذا كان موجوداً
        if (typeof $ !== 'undefined') {
            try {
                $(document).trigger('ajaxNavigationComplete');
            } catch (e) {
                console.warn('Error triggering jQuery event:', e);
            }
        }
        
        // إعادة تهيئة lazy loading للصور
        if ('IntersectionObserver' in window) {
            const imageObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const img = entry.target;
                        if (img.dataset.src) {
                            img.src = img.dataset.src;
                            img.removeAttribute('data-src');
                            observer.unobserve(img);
                        }
                    }
                });
            }, { rootMargin: '100px' });
            
            document.querySelectorAll('img[loading="lazy"], img[data-src]').forEach(img => {
                imageObserver.observe(img);
            });
        }
    }
    
    // مؤشر التحميل - شريط رفيع في الأعلى مع نص "يتم التحميل"
    function showLoadingIndicator() {
        let loader = document.getElementById('ajax-loader');
        if (!loader) {
            loader = document.createElement('div');
            loader.id = 'ajax-loader';
            loader.innerHTML = `
                <div class="ajax-loader-bar"></div>
                <div class="ajax-loader-text">
                    <div class="ajax-loader-spinner"></div>
                    <span>يتم التحميل...</span>
                </div>
            `;
            loader.style.cssText = 'position: fixed; top: 0; left: 0; width: 100%; z-index: 99999; pointer-events: none;';
            document.body.appendChild(loader);
        }
        
        const bar = loader.querySelector('.ajax-loader-bar');
        const textContainer = loader.querySelector('.ajax-loader-text');
        
        if (bar) {
            bar.style.cssText = 'height: 3px; background: linear-gradient(90deg, #5D5CDE, #818cf8); width: 0%; transition: width 0.3s ease;';
        }
        
        if (textContainer) {
            textContainer.style.cssText = 'position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: rgba(0,0,0,0.85); backdrop-filter: blur(10px); padding: 20px 30px; border-radius: 12px; display: flex; align-items: center; gap: 12px; color: white; font-size: 16px; font-weight: 500; z-index: 100000; box-shadow: 0 4px 20px rgba(0,0,0,0.3);';
        }
        
        loader.style.display = 'block';
        
        // محاكاة التقدم
        let width = 0;
        const progressInterval = setInterval(() => {
            width += Math.random() * 15;
            if (width > 90) {
                clearInterval(progressInterval);
                width = 90;
            }
            if (bar) {
                bar.style.width = width + '%';
            }
        }, 100);
        
        // حفظ الـ interval للتنظيف لاحقاً
        loader._progressInterval = progressInterval;
    }
    
    function hideLoadingIndicator() {
        const loader = document.getElementById('ajax-loader');
        if (loader) {
            // إيقاف محاكاة التقدم
            if (loader._progressInterval) {
                clearInterval(loader._progressInterval);
            }
            
            const bar = loader.querySelector('.ajax-loader-bar');
            const textContainer = loader.querySelector('.ajax-loader-text');
            
            if (bar) {
                bar.style.width = '100%';
            }
            
            // إخفاء النص أولاً
            if (textContainer) {
                textContainer.style.opacity = '0';
                textContainer.style.transition = 'opacity 0.3s ease';
            }
            
            setTimeout(() => {
                loader.style.display = 'none';
                if (bar) {
                    bar.style.width = '0%';
                }
                if (textContainer) {
                    textContainer.style.opacity = '1';
                }
            }, 300);
        }
    }
    
    // تم تعطيل AJAX Navigation - جميع الروابط تعمل بشكل عادي
    // تهيئة عند تحميل الصفحة
    // if (document.readyState === 'loading') {
    //     document.addEventListener('DOMContentLoaded', function() {
    //         setTimeout(initAjaxNavigation, 100); // تأخير بسيط لضمان تحميل جميع السكريبتات
    //     });
    // } else {
    //     setTimeout(initAjaxNavigation, 100);
    // }
    
    // تصدير للاستخدام الخارجي
    window.ajaxNavigation = {
        navigate: navigateTo,
        clearCache: () => navigationCache.clear()
    };
})();

document.addEventListener('DOMContentLoaded', () => {
    // Navbar scroll effect
    const navbar = document.querySelector('.navbar-cinematic');
    if (navbar) {
        window.addEventListener('scroll', () => {
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });
    }

    // Initialize Hero Section with random content if available
    initHero();

    // Initialize Recent Items Swiper (Bottom Carousel)
    const recentSwiperEl = document.querySelector('.mySwiper');
    if (recentSwiperEl) {
        const slideCount = recentSwiperEl.querySelectorAll('.swiper-slide').length;
        // Swiper loop mode needs at least 2x the slides per view to function correctly
        // SlidesPerView is "auto", so we check if count is sufficient (typically > 6 for desktop auto width)
        const shouldLoop = slideCount > 6; 

        new Swiper(".mySwiper", {
            slidesPerView: "auto",
            spaceBetween: 16,
            centeredSlides: false,
            loop: shouldLoop,
            lazy: true,
            navigation: {
                nextEl: ".swiper-button-next",
                prevEl: ".swiper-button-prev",
            },
            pagination: {
                el: ".swiper-pagination",
                clickable: true,
                dynamicBullets: true,
            },
            speed: 3000,
            autoplay: shouldLoop ? {
                delay: 0,
                disableOnInteraction: false,
                pauseOnMouseEnter: true,
            } : false,
            breakpoints: {
                320: { spaceBetween: 10 },
                640: { spaceBetween: 16 }
            }
        });
    }
});

function initHero() {
    // 1. Double-check we are on home page (no path parameter)
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('path') && urlParams.get('path').length > 0) {
        const heroSection = document.getElementById('hero-section');
        if (heroSection) heroSection.style.display = 'none';
        return;
    }

    const heroSection = document.getElementById('hero-section');
    if (!heroSection) return;

    // Ensure container is relative for absolute children
    heroSection.style.position = 'relative';

    fetch('api/hero.php')
        .then(response => response.json())
        .then(data => {
            // Normalize data to array
            let items = [];
            if (data.items && Array.isArray(data.items)) {
                items = data.items;
            } else if (data && !data.error && data.title) {
                // Fallback for previous structure
                items = [data];
            }

            if (items.length > 0) {
                const showBg = heroSection.getAttribute('data-show-bg') !== '0';

                // Clear and Setup for Swiper
                heroSection.innerHTML = '';
                heroSection.classList.add('swiper', 'hero-swiper');

                // Swiper Wrapper
                const swiperWrapper = document.createElement('div');
                swiperWrapper.className = 'swiper-wrapper';

                items.forEach(item => {
                    const slide = document.createElement('div');
                    slide.className = 'swiper-slide hero-slide';

                    let bgStyle = '';
                    if (showBg) {
                        const bgUrl = item.backdrop || '';
                        // Gradient + Image Cover
                        bgStyle = `background: linear-gradient(to top, #141414 10%, rgba(20,20,20,0.6) 50%, rgba(20,20,20,0.4) 100%), url('${bgUrl}');`;
                    } else {
                        bgStyle = 'background: transparent;';
                    }

                    // Apply styles directly or via class
                    slide.setAttribute('style', `
                        width: 100%; 
                        height: 100%; 
                        background-size: cover !important; 
                        background-position: center top !important; 
                        background-repeat: no-repeat !important;
                        ${bgStyle}
                    `);

                    // Content - RTL specific styling
                    const contentHtml = `
                        <div class="hero-content fade-in-up" 
                             style="position: absolute; bottom: 0; right: 0; left: 0; width: 100%; padding: 4rem 5%; z-index: 20;
                                    display: flex; flex-direction: column; align-items: flex-start; text-align: right; direction: rtl;">
                            <h1 class="hero-title" style="font-size: clamp(2rem, 5vw, 4rem); font-weight: 800; margin-bottom: 1rem; text-shadow: 2px 2px 4px rgba(0,0,0,0.8); line-height: 1.2;">${item.title}</h1>
                            ${item.desc ? `<p class="hero-desc" style="font-size: 1.2rem; max-width: 600px; margin-bottom: 2rem; color: #ddd; text-shadow: 1px 1px 2px rgba(0,0,0,0.8); line-height: 1.5;">${item.desc}</p>` : ''}
                            
                            <div class="flex gap-4 fade-in-up" style="animation-delay: 0.2s; display: flex; gap: 1rem;">
                                <a href="${item.watch_link}" class="btn-hero btn-play" style="
                                    background: #e50914; color: white; padding: 0.8rem 2.5rem; font-size: 1.1rem; font-weight: bold; border-radius: 4px; display: inline-flex; align-items: center; gap: 0.5rem; transition: transform 0.2s; box-shadow: 0 4px 10px rgba(0,0,0,0.3);">
                                    <i class="fas fa-play" style="margin-left:8px;"></i> ${item.btn_text || 'شاهد الآن'}
                                </a>
                                ${item.folder_link ? `
                                <a href="${item.folder_link}" class="btn-hero btn-more" style="
                                    background: rgba(109, 109, 110, 0.7); color: white; padding: 0.8rem 2.5rem; font-size: 1.1rem; font-weight: bold; border-radius: 4px; display: inline-flex; align-items: center; gap: 0.5rem; backdrop-filter: blur(5px); transition: background 0.2s;">
                                    <i class="fas fa-info-circle" style="margin-left:8px;"></i> المزيد
                                </a>` : ''}
                            </div>
                        </div>
                    `;
                    slide.innerHTML = contentHtml;
                    swiperWrapper.appendChild(slide);
                });

                heroSection.appendChild(swiperWrapper);

                // Arrows & Pagination (only if meaningful)
                if (items.length > 1) {
                    const nextBtn = document.createElement('div');
                    nextBtn.className = 'swiper-button-next hero-arrow-next';
                    // Force absolute positioning and specific left value
                    nextBtn.style.cssText = 'color: white; left: 50px !important; right: auto !important; position: absolute; top: 50%; transform: translateY(-50%); z-index: 50; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center;';

                    const prevBtn = document.createElement('div');
                    prevBtn.className = 'swiper-button-prev hero-arrow-prev';
                    // Force absolute positioning and specific right value
                    prevBtn.style.cssText = 'color: white; right: 50px !important; left: auto !important; position: absolute; top: 50%; transform: translateY(-50%); z-index: 50; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center;';

                    heroSection.appendChild(nextBtn);
                    heroSection.appendChild(prevBtn);

                    const pagination = document.createElement('div');
                    pagination.className = 'swiper-pagination hero-pagination';
                    pagination.style.bottom = '20px';
                    pagination.style.zIndex = '50';
                    heroSection.appendChild(pagination);

                    // Initialize Hero Swiper
                    new Swiper(heroSection, {
                        // Modules are included in the bundle, no need to specify them explicitly
                        effect: 'fade',
                        fadeEffect: { crossFade: true },
                        loop: true,
                        speed: 1000,
                        autoplay: {
                            delay: 5000,
                            disableOnInteraction: false,
                            pauseOnMouseEnter: true
                        },
                        navigation: {
                            nextEl: '.hero-arrow-next',
                            prevEl: '.hero-arrow-prev',
                        },
                        pagination: {
                            el: '.hero-pagination',
                            clickable: true,
                            dynamicBullets: true
                        },
                        allowTouchMove: true
                    });
                } else {
                    // Single item logic - just show it, no slider overhead needed, but structure is fine.
                    heroSection.style.display = 'block';
                }
                heroSection.style.display = 'block';

            } else {
                heroSection.style.display = 'none';
            }
        })
        .catch(err => {
            console.error("Hero Error:", err);
            heroSection.style.display = 'none';
        });
}

// Hover effects helpers
document.querySelectorAll('.media-card').forEach(card => {
    card.addEventListener('mouseenter', () => {
        // Optional logic
    });
});

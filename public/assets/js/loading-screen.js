(function () {
    'use strict';

    const loader = document.getElementById('page-loader');
    let loaderShown = false;

    // منع الظهور عند الرجوع من BFCache
    window.addEventListener("pageshow", function (e) {
        if (e.persisted) hideLoader(true);
    });

    function showLoader() {
        if (loaderShown) return;       // منع الظهور مرتين
        loaderShown = true;

        loader.classList.add("loader-visible");
    }

    function hideLoader(force = false) {
        if (!loaderShown && !force) return;

        loader.classList.remove("loader-visible");
        setTimeout(() => {
            loader.style.display = "none";
        }, 250);

        loaderShown = true;
    }

    // إظهار عند فتح الصفحة فقط (وليس الرجوع)
    if (performance.getEntriesByType) {
        try {
            const nav = performance.getEntriesByType("navigation")[0];
            if (nav && nav.type === "back_forward") {
                hideLoader(true);
                return;
            }
        } catch (_) {}
    }

    // ظهور فوري
    showLoader();

    // إخفاء عند التحميل الكامل
    window.addEventListener("load", () => {
        hideLoader();
    }, { once: true });

})();

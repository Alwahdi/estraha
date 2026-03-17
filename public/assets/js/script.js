$(document).ready(function() {
    console.log("Document ready - jQuery is working"); // للتأكد من تحميل jQuery
    
    // Mobile Menu Toggle
    $(document).on('click', '#mobileMenuButton', function(e) {
        e.preventDefault();
        e.stopPropagation();
        console.log("Menu button clicked"); // للتأكد من أن الحدث يتم تشغيله
        
        const $menu = $('#mobileMenu');
        const $this = $(this);
        
        $menu.toggleClass('hidden');
        $this.html(
            $menu.hasClass('hidden') ? 
            '<i class="fas fa-bars text-xl"></i>' : 
            '<i class="fas fa-times text-xl"></i>'
        );
        
        // إغلاق القوائم المنسدلة الفرعية عند فتح/إغلاق القائمة الرئيسية
        $('.dropdown-menuCat-mobile').addClass('hidden');
    });

    // Mobile Dropdown Toggle - للأقسام الفرعية
    $(document).on('click', '#mobileMenu .dropdown-mobile button', function(e) {
        e.preventDefault();
        e.stopPropagation();
        console.log("Dropdown button clicked"); // للتأكد من أن الحدث يتم تشغيله
        
        const $menu = $(this).next('.dropdown-menuCat-mobile');
        if ($menu.length) {
            $menu.toggleClass('hidden');
            
            // تحديث أيقونة السهم
            const $icon = $(this).find('.fa-chevron-down, .fa-chevron-up');
            if ($menu.hasClass('hidden')) {
                $icon.removeClass('fa-chevron-up rotate-180').addClass('fa-chevron-down');
            } else {
                $icon.removeClass('fa-chevron-down').addClass('fa-chevron-up rotate-180');
            }
            
            // إغلاق باقي القوائم المنسدلة
            $('.dropdown-menuCat-mobile').not($menu).addClass('hidden');
        }
    });

    // إغلاق القوائم عند النقر خارجها
    $(document).on('click', function(e) {
        if (!$(e.target).closest('#mobileMenu, #mobileMenuButton').length) {
            $('#mobileMenu').addClass('hidden');
            $('#mobileMenuButton').html('<i class="fas fa-bars text-xl"></i>');
            $('.dropdown-menuCat-mobile').addClass('hidden');
        }
    });

    // إغلاق قائمة الجوال عند تغيير حجم الشاشة
    $(window).on('resize', function() {
        if ($(window).width() > 640) {
            $('#mobileMenu').addClass('hidden');
            $('#mobileMenuButton').html('<i class="fas fa-bars text-xl"></i>');
        }
    });
});
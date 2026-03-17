$(document).ready(function() {
    const searchInput = $('#searchInput');
    const searchResults = $('#searchResults');
    let currentSelection = -1;
    let suggestions = [];
    let searchTimeout = null;

    // تم تعطيل الاقتراحات - البحث يعمل بدون اقتراحات
    searchInput.on('input', function(e) {
        // إخفاء أي اقتراحات قد تكون ظاهرة
        hideSuggestions();
    });

    // عرض الاقتراحات كقائمة للاختيار
    function displaySuggestions(items) {
        searchResults.empty().removeClass('hidden');
        
        if (items.length === 0) {
            searchResults.append('<div class="p-3 text-gray-400 text-center">لا توجد نتائج</div>');
            return;
        }
        
        // تحديد الحد الأقصى للاقتراحات المعروضة (15 اقتراح)
        const maxItems = Math.min(items.length, 15);
        
        items.slice(0, maxItems).forEach((item, index) => {
            const suggestionItem = $(`
                <div class="suggestion-item p-3 text-sm sm:text-[14px] hover:bg-gray-800 cursor-pointer border-b border-gray-800 last:border-b-0 flex items-center transition-colors duration-150" 
                     data-index="${index}">
                    <i class="fas fa-search text-gray-500 ml-2 text-xs"></i>
                    <span class="flex-1 truncate">${$('<div>').text(item).html()}</span>
                </div>
            `);
            
            suggestionItem.on('click', function() {
                selectSuggestion(index);
            });
            
            // تأثير hover
            suggestionItem.on('mouseenter', function() {
                $(this).addClass('bg-gray-800');
                currentSelection = index;
            });
            
            suggestionItem.on('mouseleave', function() {
                if (currentSelection !== index) {
                    $(this).removeClass('bg-gray-800');
                }
            });
            
            searchResults.append(suggestionItem);
        });
        
        // إعادة تعيين التحديد الحالي
        currentSelection = -1;
    }

    // إخفاء الاقتراحات
    function hideSuggestions() {
        searchResults.addClass('hidden').empty();
        currentSelection = -1;
    }

    // اختيار اقتراح
    function selectSuggestion(index) {
        searchInput.val(suggestions[index]);
        hideSuggestions();
        performSearch();
    }

    // تنفيذ البحث - استخدام التنقل العادي (AJAX معطل)
    function performSearch() {
        const query = searchInput.val().trim();
        if (query.length > 0) {
            // التنقل العادي
            window.location.href = `index.php?search=${encodeURIComponent(query)}`;
        }
    }

    // أحداث لوحة المفاتيح
    searchInput.on('keydown', function(e) {
        // زر Enter
        if (e.key === 'Enter') {
            if (currentSelection >= 0 && currentSelection < suggestions.length) {
                selectSuggestion(currentSelection);
            } else {
                performSearch();
            }
            e.preventDefault();
        }
        // سهم لأعلى
        else if (e.key === 'ArrowUp') {
            if (currentSelection > 0) {
                currentSelection--;
                updateSelection();
            }
            e.preventDefault();
        }
        // سهم لأسفل
        else if (e.key === 'ArrowDown') {
            if (currentSelection < suggestions.length - 1) {
                currentSelection++;
                updateSelection();
            }
            e.preventDefault();
        }
    });

    // تحديث العنصر المحدد في القائمة
    function updateSelection() {
        $('.suggestion-item').removeClass('bg-gray-800');
        if (currentSelection >= 0 && currentSelection < suggestions.length) {
            const selectedItem = $(`.suggestion-item[data-index="${currentSelection}"]`);
            selectedItem.addClass('bg-gray-800');
            // تمرير تلقائي إلى العنصر المحدد في القائمة
            const container = searchResults[0];
            const item = selectedItem[0];
            if (container && item) {
                const itemTop = item.offsetTop;
                const itemBottom = itemTop + item.offsetHeight;
                const containerTop = container.scrollTop;
                const containerBottom = containerTop + container.offsetHeight;
                
                if (itemTop < containerTop) {
                    container.scrollTop = itemTop;
                } else if (itemBottom > containerBottom) {
                    container.scrollTop = itemBottom - container.offsetHeight;
                }
            }
        }
    }

    // إخفاء الاقتراحات عند النقر خارجها
    $(document).on('click', function(e) {
        if (!$(e.target).closest('#searchInput, #searchResults').length) {
            hideSuggestions();
        }
    });

    // زر البحث
    $('#searchButton').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        performSearch();
    });
    
    // البحث عند الضغط على Enter في حقل البحث
    searchInput.on('keypress', function(e) {
        if (e.which === 13 || e.keyCode === 13) {
            e.preventDefault();
            e.stopPropagation();
            performSearch();
        }
    });
});
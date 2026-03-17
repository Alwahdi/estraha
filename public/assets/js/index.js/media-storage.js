// media-storage.js - jQuery implementation for media favorites system

$(document).ready(function() {
    // Initialize storage structure
    const storageStructure = {
        favorites: {
            files: [],
            folders: []
        },
        watchLater: {
            files: [],
            folders: []
        }
    };

    // Initialize storage if not exists
    if (!localStorage.getItem('mediaStorage')) {
        localStorage.setItem('mediaStorage', JSON.stringify(storageStructure));
    }

    // Core Functions ==============================================
    function getStorage() {
        return JSON.parse(localStorage.getItem('mediaStorage')) || storageStructure;
    }

    function saveStorage(data) {
        try {
            localStorage.setItem('mediaStorage', JSON.stringify(data));
            $(window).trigger('storageUpdated');
        } catch (e) {
            console.error('Storage error:', e);
        }
    }

    // Public API ==================================================
    window.mediaStorage = {
        toggleFavorite: function(path, isFolder = false) {
            const storage = getStorage();
            const key = isFolder ? 'folders' : 'files';
            const index = storage.favorites[key].indexOf(path);
            
            if (index === -1) {
                storage.favorites[key].push(path);
            } else {
                storage.favorites[key].splice(index, 1);
            }
            
            saveStorage(storage);
            return index === -1;
        },

        toggleWatchLater: function(path, isFolder = false) {
            const storage = getStorage();
            const key = isFolder ? 'folders' : 'files';
            const index = storage.watchLater[key].indexOf(path);
            
            if (index === -1) {
                storage.watchLater[key].push(path);
            } else {
                storage.watchLater[key].splice(index, 1);
            }
            
            saveStorage(storage);
            return index === -1;
        },

        isFavorite: function(path, isFolder = false) {
            const storage = getStorage();
            const key = isFolder ? 'folders' : 'files';
            return storage.favorites[key].includes(path);
        },

        isWatchLater: function(path, isFolder = false) {
            const storage = getStorage();
            const key = isFolder ? 'folders' : 'files';
            return storage.watchLater[key].includes(path);
        }
    };

    // Three Dot Menu Functionality ================================
    $(document).on('click', '.menu-toggle', function(e) {
       
        e.preventDefault();
        e.stopPropagation();
        
        const $menu = $(this).next('.dropdown-menu');
        $('.dropdown-menu').not($menu).removeClass('show');
        // $menu.toggleClass('show');
    });

    $(document).on('click', function() {
        // $('.dropdown-menu').removeClass('show');
    });

    $(document).on('click', '.menu-item', function(e) {
        e.stopPropagation();
        
        const $item = $(this);
        const path = $item.data('path');
        const isFolder = $item.data('is-folder') === true;
        const type = $item.data('type');
        
        if (type === 'favorite') {
            const isNowFavorite = mediaStorage.toggleFavorite(path, isFolder);
            updateMenuItem($item, isNowFavorite, 'favorite');
            $('.dropdown-menu').addClass('hidden');
        } else {
            const isNowWatchLater = mediaStorage.toggleWatchLater(path, isFolder);
            updateMenuItem($item, isNowWatchLater, 'watch-later');
             $('.dropdown-menu').addClass('hidden');
            


        }
        
        // $item.closest('.dropdown-menu').removeClass('show');
    });

    function updateMenuItem($item, isActive, type) {
        if (type === 'favorite') {
            $item.find('.favorite-text').text(isActive ? 'إزالة من المفضلة' : 'إضافة إلى المفضلة');
            $item.find('i').toggleClass('far fas text-red-500', isActive);
        } else {
            $item.find('.watch-later-text').text(isActive ? 'إزالة من المشاهدة لاحقاً' : 'مشاهدة لاحقاً');
            $item.find('i').toggleClass('far fas text-yellow-500', isActive);
        }
    }

    function updateAllMenuItems() {
        $('.menu-item').each(function() {
            const $item = $(this);
            const path = $item.data('path');
            const isFolder = $item.data('is-folder');
            const type = $item.data('type');
            
            if (type === 'favorite') {
                const isFavorite = mediaStorage.isFavorite(path, isFolder);
                updateMenuItem($item, isFavorite, 'favorite');
            } else {
                const isWatchLater = mediaStorage.isWatchLater(path, isFolder);
                updateMenuItem($item, isWatchLater, 'watch-later');
            }
        });
    }

    // Initialize on page load
    updateAllMenuItems();
    loadMediaItems();
    $(window).on('storageUpdated',doall);



    function doall (){
        updateAllMenuItems();
        loadMediaItems();
    }



      // Tab Switching
      $('.tab-button').on('click', function() {
        $('.tab-button').removeClass('active text-primary border-primary').addClass('text-gray-400');
        $(this).addClass('active text-primary border-primary').removeClass('text-gray-400');
        
        if ($(this).attr('id') === 'favorites-tab') {
            $('#favorites-section').removeClass('hidden');
            $('#watchlater-section').addClass('hidden');
        } else {
            $('#favorites-section').addClass('hidden');
            $('#watchlater-section').removeClass('hidden');
        }
    });

    // Load Favorites and Watch Later
    function loadMediaItems() {
        const storage = JSON.parse(localStorage.getItem('mediaStorage')) || {
            favorites: { files: [], folders: [] },
            watchLater: { files: [], folders: [] }
        };

        // Load Favorite Folders
        loadItems(storage.favorites.folders, '#favorite-folders-container', true);
        
        // Load Favorite Files
        loadItems(storage.favorites.files, '#favorite-files-container', false);
        
        // Load Watch Later Folders
        loadItems(storage.watchLater.folders, '#watchlater-folders-container', true);
        
        // Load Watch Later Files
        loadItems(storage.watchLater.files, '#watchlater-files-container', false);
    }

    // Load items into container
    function loadItems(items, containerSelector, isFolder) {
        // التحقق من وجود العناصر
        if (!items || items.length === 0) {
            $(containerSelector).html(`
                <div class="col-span-full text-center py-8 text-gray-500">
                    <i class="fas fa-inbox text-4xl mb-2"></i>
                    <p>لا توجد عناصر هنا</p>
                </div>
            `);
            return;
        }
        
        $(containerSelector).html(`
            <div class="col-span-full flex justify-center py-8">
                <div class="animate-spin rounded-full h-12 w-12 border-t-2 border-b-2 border-primary"></div>
            </div>
        `);
    
        $.ajax({
            url: 'proccesFav.php',
            method: 'POST',
            data: { 
                items: JSON.stringify(items),
                isFolder: isFolder 
            },
            dataType: 'json',
            success: function(response) {
                $(containerSelector).empty();
                
                if (!response || (response.folders && response.folders.length === 0 && response.files && response.files.length === 0)) {
                    $(containerSelector).html(`
                        <div class="col-span-full text-center py-8 text-gray-500">
                            <i class="fas fa-inbox text-4xl mb-2"></i>
                            <p>لا توجد عناصر هنا</p>
                        </div>
                    `);
                    return;
                }
    
                // عرض المجلدات
                if (response.folders && response.folders.length > 0) {
                    response.folders.forEach(folder => {
                        $(containerSelector).append(createFolderCard(folder));
                    });
                }
    
                // عرض الملفات
                if (response.files && response.files.length > 0) {
                    response.files.forEach(file => {
                        $(containerSelector).append(createFileCard(file));
                    });
                }
            },
            error: function(xhr, status, error) {
                console.error("Error loading items:", error, xhr);
                console.error("Response text:", xhr.responseText);
                $(containerSelector).html(`
                    <div class="col-span-full text-center py-8 text-red-500">
                        <i class="fas fa-exclamation-circle text-4xl mb-2"></i>
                        <p>حدث خطأ في تحميل البيانات</p>
                        <p class="text-xs mt-2">${error || 'خطأ غير معروف'}</p>
                    </div>
                `);
            }
        });
    }


    // دالة إنشاء بطاقة المجلد
function createFolderCard(folder) {
    return `
        <div class="folder-card card h-[300px] bg-gray-900 rounded-lg overflow-hidden shadow-lg border border-gray-800 transition-transform duration-300">
            <div class="card-menu">
                <button class="menu-toggle">
                    <i class="fas fa-ellipsis-v"></i>
                </button>
                <div class="dropdown-menu">
                    <div class="menu-item" data-path="${folder.path}" data-type="favorite" data-is-folder="true">
                        <i class="fas fa-heart"></i>
                        <span class="favorite-text">إزالة من المفضلة</span>
                    </div>
                    <div class="menu-item" data-path="${folder.path}" data-type="watch-later" data-is-folder="true">
                        <i class="far fa-clock"></i>
                        <span class="watch-later-text">إضافة للمشاهدة لاحقاً</span>
                    </div>
                </div>
            </div>
            <a href="index.php?path=${folder.path || ''}" class="block h-full" data-no-ajax>
                <div class="media-thumbnail h-[220px] bg-gray-800 rounded-lg flex items-center justify-center mb-4 overflow-hidden">
                    ${folder.thumbnail ? 
                        `<img class="h-full w-full object-cover object-center transition duration-300 transform hover:scale-105" style="width: 100% !important; height: 100% !important; object-fit: cover !important; object-position: center !important; min-width: 100% !important; min-height: 100% !important;" src="${folder.thumbnail}" alt="">` : 
                        `<div class="text-center p-4">
                            <i class="fas fa-folder text-4xl text-gray-600 mb-2"></i>
                        </div>`
                    }
                </div>
                <div class="p-3 pt-0">
                    <h3 class="font-medium text-[12px] lg:text-lg md:text-lg truncate">${folder.name || 'مجلد'}</h3>
                    <p class="text-xs text-gray-500 mt-1">${folder.items_count || 0} عنصر</p>
                </div>
            </a>
        </div>
    `;
}

// دالة إنشاء بطاقة الملف
function createFileCard(file) {
    return `
        <div class="group block h-[300px] card bg-gray-900 rounded-lg overflow-hidden shadow-lg border relative border-gray-800 hover:border-primary transition">
            <div class="card-menu">
                <button class="menu-toggle">
                    <i class="fas fa-ellipsis-v"></i>
                </button>
                <div class="dropdown-menu">
                    <div class="menu-item" data-path="${file.full_path}" data-type="favorite" data-is-folder="false">
                        <i class="fas fa-heart"></i>
                        <span class="favorite-text">إزالة من المفضلة</span>
                    </div>
                    <div class="menu-item" data-path="${file.full_path}" data-type="watch-later" data-is-folder="false">
                        <i class="far fa-clock"></i>
                        <span class="watch-later-text">إضافة للمشاهدة لاحقاً</span>
                    </div>
                </div>
            </div>
            <a href="player.php?file=${file.full_path || ''}" class="block h-full" data-no-ajax>
                <div class="absolute z-30 bg-primary/50 p-2 flex justify-center items-center rounded-full top-2 right-2">
                    <i class="fas fa-${file.type || 'file'} text-white"></i>
                </div>
                <div class="media-thumbnail h-[220px] bg-gray-800 rounded-lg flex items-center justify-center mb-4 overflow-hidden">
                    ${file.thumbnail ? 
                        `<img class="h-full w-full object-cover object-center transition duration-300 transform hover:scale-105" style="width: 100% !important; height: 100% !important; object-fit: cover !important; object-position: center !important; min-width: 100% !important; min-height: 100% !important;" src="${file.thumbnail}" alt="">` : 
                        `<div class="text-center p-4">
                            <i class="fas ${file.type === 'film' ? 'fa-film' : 'fa-music'} text-4xl text-gray-600 mb-2"></i>
                            <p class="text-xs text-gray-500">${(file.ext || '').toUpperCase()}</p>
                        </div>`
                    }
                </div>
                <div class="p-3 pt-0">
                    <h3 class="font-medium text-[12px] lg:text-lg md:text-lg break-words line-clamp-2">${file.name || 'ملف'}</h3>
                    <div class="flex justify-between items-center mt-2 text-xs text-gray-500">
                        <span>${file.size || ''}</span>
                        <span>${file.date || ''}</span>
                    </div>
                </div>
            </a>
        </div>
    `;
}
 


});
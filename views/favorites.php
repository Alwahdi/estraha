<div class="space-y-8">
    <div class="flex items-center mb-8">
        <div class="flex items-center space-x-4 space-x-reverse">
            <div class="p-2 bg-red-500/20 rounded-2xl border border-red-500/30">
                <i class="fas fa-heart text-red-500 text-sm"></i>
            </div>
            <h1 class="text-2xl font-bold section-title">المفضلة</h1>
        </div>
        <div class="flex-1 mx-6 h-px bg-gradient-to-r from-gray-800 to-transparent"></div>
    </div>

    <!-- Favorites Grid -->
    <div id="favorites-section" class="mb-12">
        <div id="favorites-grid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4 md:gap-6">
            <!-- Skeleton Loaders -->
            <?php for($i=0; $i<6; $i++): ?>
                <div class="skeleton-card h-[280px] md:h-[320px] bg-gray-900/50 rounded-2xl animate-pulse"></div>
            <?php endfor; ?>
        </div>
        <div id="no-favorites" class="hidden text-center py-20 opacity-40">
            <i class="fas fa-heart-broken text-5xl mb-4"></i>
            <p>لم تقم بإضافة أي عناصر للمفضلة بعد</p>
        </div>
    </div>

    <!-- Watch Later Grid -->
    <div class="flex items-center mb-8">
        <div class="flex items-center space-x-4 space-x-reverse">
            <div class="p-2 bg-blue-500/20 rounded-2xl border border-blue-500/30">
                <i class="fas fa-clock text-blue-500 text-sm"></i>
            </div>
            <h1 class="text-2xl font-bold section-title">التشغيل لاحقاً</h1>
        </div>
        <div class="flex-1 mx-6 h-px bg-gradient-to-r from-gray-800 to-transparent"></div>
    </div>

    <div id="watch-later-section" class="mb-12">
        <div id="watch-later-grid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4 md:gap-6">
            <!-- Skeleton Loaders -->
            <?php for($i=0; $i<6; $i++): ?>
                <div class="skeleton-card h-[280px] md:h-[320px] bg-gray-900/50 rounded-2xl animate-pulse"></div>
            <?php endfor; ?>
        </div>
        <div id="no-watch-later" class="hidden text-center py-20 opacity-40">
            <i class="fas fa-history text-5xl mb-4"></i>
            <p>قائمة التشغيل لاحقاً فارغة</p>
        </div>
    </div>

    <!-- Templates (same as home.php for consistency) -->
    <template id="folder-card-template">
        <div class="folder-card card h-[280px] md:h-[320px] dark-card overflow-hidden transition-all duration-500 hover-lift group relative rounded-2xl">
            <div class="absolute z-30 top-3 right-3 flex flex-col gap-2 items-end">
                <div class="js-folder-badge p-2 bg-yellow-500/80 backdrop-blur-sm rounded-full shadow-lg border border-white/10">
                    <i class="js-folder-icon fas fa-folder text-white text-sm"></i>
                </div>
                <button class="js-folder-watch-later p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-blue-500 transition-colors" title="تشغيل لاحقاً">
                    <i class="fas fa-clock text-sm"></i>
                </button>
            </div>
            <div class="absolute z-30 top-3 left-3">
                <button class="js-folder-favorite p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-red-500 transition-colors" title="إضافة للمفضلة">
                    <i class="fas fa-heart text-sm"></i>
                </button>
            </div>
            <a href="#" class="js-folder-link block h-full relative z-0">
                <div class="media-thumbnail h-[70%] bg-black/40 flex items-center justify-center overflow-hidden relative group/thumb">
                    <img loading="lazy" class="js-folder-thumb h-full w-full object-cover transition-transform duration-500 group-hover:scale-110 group-hover:brightness-110" style="display:none;">
                    <div class="js-folder-thumb-fallback text-center p-6 w-full h-full flex flex-col items-center justify-center">
                        <i class="fas fa-folder text-7xl text-yellow-500 drop-shadow-2xl group-hover:scale-110 transition-transform"></i>
                    </div>
                </div>
                <div class="h-[30%] p-4 pt-3 relative bg-black/40 backdrop-blur-sm">
                    <h3 class="js-folder-name font-semibold text-sm sm:text-base truncate group-hover:text-primary transition-colors"></h3>
                </div>
            </a>
        </div>
    </template>

    <template id="file-card-template">
        <div class="group block h-[280px] md:h-[320px] card dark-card overflow-hidden relative transition-all duration-500 hover-lift rounded-2xl">
            <div class="absolute z-30 top-3 right-3 flex flex-col gap-2 items-end">
                <div class="js-file-badge p-2 bg-gray-600/80 backdrop-blur-sm rounded-full shadow-lg border border-white/10">
                    <i class="js-file-badge-icon fas fa-file text-sm"></i>
                </div>
                <button class="js-file-watch-later p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-blue-500 transition-colors" title="تشغيل لاحقاً">
                    <i class="fas fa-clock text-sm"></i>
                </button>
            </div>
            <div class="absolute z-30 top-3 left-3">
                <button class="js-file-favorite p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-red-500 transition-colors" title="إضافة للمفضلة">
                    <i class="fas fa-heart text-sm"></i>
                </button>
            </div>
            <a href="#" class="js-file-link block h-full">
                <div class="media-thumbnail h-[70%] bg-black/40 flex items-center justify-center overflow-hidden relative group/thumb">
                    <img loading="lazy" class="js-file-thumb h-full w-full object-cover transition-transform duration-500 group-hover:scale-110 group-hover:brightness-110" style="display:none;">
                    <div class="js-file-thumb-fallback text-center p-6 w-full h-full flex flex-col items-center justify-center">
                        <i class="js-fallback-icon fas fa-file text-6xl text-gray-500 drop-shadow-2xl group-hover:scale-110 transition-transform"></i>
                    </div>
                </div>
                <div class="h-[30%] p-4 pt-3 relative bg-black/40 backdrop-blur-sm">
                    <h3 class="js-file-name font-semibold text-sm sm:text-base truncate group-hover:text-primary transition-colors mb-1"></h3>
                    <div class="js-file-meta text-[10px] text-gray-500"></div>
                </div>
            </a>
        </div>
    </template>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // We need to load favorites from localStorage and render them
    if (window.mediaStorage) {
        const favorites = window.mediaStorage.getFavorites();
        const watchLater = window.mediaStorage.getWatchLater();
        
        const favGrid = document.getElementById('favorites-grid');
        const favEmpty = document.getElementById('no-favorites');
        const watchGrid = document.getElementById('watch-later-grid');
        const watchEmpty = document.getElementById('no-watch-later');
        
        // Render Lists
        renderList(favorites, favGrid, favEmpty);
        renderList(watchLater, watchGrid, watchEmpty);

        function renderList(list, grid, emptyState) {
            grid.innerHTML = '';
            
            const items = [];
            // Merge files and folders into a single list
            if (list.files) items.push(...list.files);
            if (list.folders) items.push(...list.folders);

            if (items.length === 0) {
                grid.classList.add('hidden');
                emptyState.classList.remove('hidden');
                return;
            }
            
            // Show grid, hide empty state
            grid.classList.remove('hidden');
            emptyState.classList.add('hidden');

            items.forEach(item => {
                // Normalize item data
                const normalizedItem = {
                    filename: item.filename || item.name || 'عنصر',
                    encrypted_path: item.encrypted_path || item.path || '',
                    thumbnail: item.thumbnail || item.thumb || '',
                    file_ext: item.file_ext || 'file',
                    type: item.type || (item.file_ext === 'folder' ? 'folder' : 'file'),
                    info: item.info || null
                };

                // Explicitly check boolean or string 'folder'
                const isFolder = normalizedItem.type === 'folder' || normalizedItem.file_ext === 'folder';

                let card;
                if (isFolder) {
                    card = createFolderCard(normalizedItem);
                } else {
                    card = createFileCard(normalizedItem);
                }
                grid.appendChild(card);
            });
        }
    }

    // Refresh if favorites changed while on this page
    window.addEventListener('storageUpdated', () => {
        if (window.location.pathname.includes('/favorites')) {
            location.reload(); // Simple solution for favorites page
        }
    });
});
</script>

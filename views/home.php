<!-- Home View Content -->
<?php
use App\Helpers\PathHelper;
// ... (rest of logic remains)
?>
<div class="space-y-8">
    <?php if ($isRoot): ?>
        <!-- Root Dashboard (SPA) -->
        <div id="app-container">
            <div class="text-center py-20">
                <i class="fas fa-spinner fa-spin text-4xl text-primary mb-4"></i>
                <p>جاري تحميل المحتوى...</p>
            </div>
        </div>
        
        <!-- Templates for JS -->
        <template id="folder-card-template">
            <div class="card h-[280px] md:h-[320px] bg-gray-900/50 border border-gray-800 rounded-2xl overflow-hidden hover:border-primary transition-all">
                <a href="#" class="js-folder-link block h-full">
                    <div class="h-[70%] flex items-center justify-center bg-black/40 relative">
                         <img src="" class="js-folder-thumb w-full h-full object-cover" style="display:none">
                         <!-- Badges on Right -->
                         <div class="absolute top-2 right-2 flex flex-col gap-1 items-end z-30">
                            <span class="js-new-badge px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1" style="display:none">
                                <i class="fas fa-sparkles text-[8px]"></i> جديد
                            </span>
                            <span class="js-updated-badge px-2 py-1 bg-gradient-to-r from-blue-500 to-cyan-600 text-white text-[10px] font-bold rounded-full shadow-lg flex items-center gap-1" style="display:none">
                                <i class="fas fa-sync-alt text-[8px]"></i> محدث
                            </span>
                         </div>
                         <!-- Actions on Left -->
                         <div class="absolute top-2 left-2 flex flex-col gap-1 z-30">
                             <button class="js-folder-favorite p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-red-500 transition-colors" title="إضافة للمفضلة">
                                 <i class="fas fa-heart text-sm"></i>
                             </button>
                             <button class="js-folder-watch-later p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-blue-500 transition-colors" title="تشغيل لاحقاً">
                                 <i class="fas fa-clock text-sm"></i>
                             </button>
                         </div>
                    </div>



                    <div class="p-4">
                        <h3 class="js-folder-name text-sm font-bold truncate"></h3>
                    </div>
                </a>
            </div>
        </template>
        <template id="file-card-template">
             <div class="card h-[280px] md:h-[320px] bg-gray-900/50 border border-gray-800 rounded-2xl overflow-hidden hover:border-primary transition-all">
                <a href="#" class="js-file-link block h-full">
                    <div class="h-[70%] flex items-center justify-center bg-black/40 relative">
                         <i class="fas fa-file text-5xl text-gray-500 js-file-icon"></i>
                         <!-- Badges on Right -->
                         <div class="absolute top-2 right-2 flex flex-col gap-1 items-end z-30">
                            <span class="js-new-badge px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1" style="display:none">
                                <i class="fas fa-sparkles text-[8px]"></i> جديد
                            </span>
                            <span class="js-updated-badge px-2 py-1 bg-gradient-to-r from-blue-500 to-cyan-600 text-white text-[10px] font-bold rounded-full shadow-lg flex items-center gap-1" style="display:none">
                                <i class="fas fa-sync-alt text-[8px]"></i> محدث
                            </span>
                            <!-- Type Badge below status -->
                            <div class="js-file-badge p-2 bg-gray-600/80 backdrop-blur-sm rounded-full shadow-lg border border-white/10" title="ملف">
                                <i class="js-file-badge-icon fas fa-file text-sm"></i>
                            </div>
                         </div>
                         <!-- Actions on Left -->
                         <div class="absolute top-2 left-2 flex flex-col gap-1 z-30">
                             <button class="js-file-favorite p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-red-500 transition-colors" title="إضافة للمفضلة">
                                 <i class="fas fa-heart text-sm"></i>
                             </button>
                             <button class="js-file-watch-later p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-blue-500 transition-colors" title="تشغيل لاحقاً">
                                 <i class="fas fa-clock text-sm"></i>
                             </button>
                         </div>
                    </div>
                    <div class="p-4 text-center">
                        <h3 class="js-file-name text-sm font-bold truncate"></h3>
                        <div class="js-file-meta text-[10px] text-gray-500 mt-2"></div>
                    </div>
                </a>
            </div>
        </template>

    <?php else: ?>
        <!-- Subfolder Browser (SSR) -->
        <div class="mb-6 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <a href="/estraha/public/" class="p-2 bg-gray-800 rounded-lg hover:bg-primary transition-colors">
                    <i class="fas fa-arrow-right"></i>
                </a>
                <h2 class="text-xl font-bold"><?= htmlspecialchars(basename($currentPath)) ?></h2>
            </div>
        </div>

        <!-- TMDB Section (Legacy Style) -->
    <?php if (\App\Helpers\SettingsHelper::get('enable_tmdb', '1') === '1'): ?>
    <div id="tmdb-section">
        <?php if (!empty($currentPath)): ?>
        <?php if (isset($showMediaInfo) && $showMediaInfo && isset($mediaInfo) && $mediaInfo && isset($mediaInfo['found']) && $mediaInfo['found'] === true): ?>
            <!-- Movie/Series Info Section -->
            <div class="mb-12">
                <div class="relative rounded-2xl overflow-hidden shadow-2xl" style="background: linear-gradient(135deg, rgba(93,92,222,0.3) 0%, rgba(26,26,26,0.9) 50%, rgba(15,15,15,0.95) 100%);">
                    <?php if (!empty($mediaInfo['backdrop'])): ?>
                        <div class="absolute inset-0 opacity-20">
                            <img src="<?= htmlspecialchars($mediaInfo['backdrop'], ENT_QUOTES, 'UTF-8') ?>" 
                                 alt="Background" class="w-full h-full object-cover">
                        </div>
                    <?php endif; ?>
                    
                    <div class="relative p-6 md:p-8">
                        <div class="flex flex-col md:flex-row gap-6">
                            <?php if (!empty($mediaInfo['poster'])): ?>
                                <div class="flex-shrink-0">
                                    <img src="<?= htmlspecialchars($mediaInfo['poster'], ENT_QUOTES, 'UTF-8') ?>" 
                                         alt="<?= htmlspecialchars($mediaInfo['title'], ENT_QUOTES, 'UTF-8') ?>"
                                         class="w-48 md:w-64 rounded-xl shadow-2xl">
                                </div>
                            <?php endif; ?>
                            
                            <div class="flex-1">
                                <h1 class="text-2xl md:text-3xl lg:text-4xl font-bold mb-3 text-white">
                                    <?= htmlspecialchars($mediaInfo['title'], ENT_QUOTES, 'UTF-8') ?>
                                </h1>
                                
                                <?php if (!empty($mediaInfo['original_title']) && $mediaInfo['original_title'] !== $mediaInfo['title']): ?>
                                    <p class="text-gray-400 text-sm mb-4"><?= htmlspecialchars($mediaInfo['original_title'], ENT_QUOTES, 'UTF-8') ?></p>
                                <?php endif; ?>
                                
                                <div class="flex flex-wrap items-center gap-4 mb-4">
                                    <?php if (!empty($mediaInfo['rating'])): ?>
                                        <div class="flex items-center gap-2 bg-yellow-500/20 border border-yellow-500/50 rounded-lg px-3 py-1.5">
                                            <i class="fas fa-star text-yellow-400"></i>
                                            <span class="text-yellow-300 font-semibold"><?= number_format($mediaInfo['rating'], 1) ?></span>
                                            <?php if (!empty($mediaInfo['vote_count'])): ?>
                                                <span class="text-yellow-400/70 text-xs">(<?= number_format($mediaInfo['vote_count']) ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($mediaInfo['release_date'])): ?>
                                        <div class="flex items-center gap-2 text-gray-300">
                                            <i class="fas fa-calendar text-gray-400"></i>
                                            <span><?= date('Y', strtotime($mediaInfo['release_date'])) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($mediaInfo['genres'])): ?>
                                        <div class="flex flex-wrap gap-2">
                                            <?php foreach (array_slice($mediaInfo['genres'], 0, 3) as $genre): ?>
                                                <span class="px-2 py-1 bg-primary/20 border border-primary/50 rounded text-xs text-primary"><?= htmlspecialchars($genre, ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (!empty($mediaInfo['overview'])): ?>
                                    <p class="text-gray-300 mb-6 leading-relaxed"><?= htmlspecialchars($mediaInfo['overview'], ENT_QUOTES, 'UTF-8') ?></p>
                                <?php endif; ?>

                                <?php if (!empty($mediaInfo['cast'])): ?>
                                    <div class="mt-4">
                                        <h4 class="text-gray-400 text-sm mb-2">الممثلين:</h4>
                                        <div class="flex flex-wrap gap-2">
                                            <?php foreach (array_slice($mediaInfo['cast'], 0, 5) as $actor): ?>
                                                <div class="flex items-center gap-2 bg-black/30 rounded-full pr-1 pl-3 py-1 border border-gray-700/50">
                                                    <?php if($actor['profile']): ?>
                                                    <img src="<?= $actor['profile'] ?>" class="w-6 h-6 rounded-full object-cover">
                                                    <?php else: ?>
                                                    <div class="w-6 h-6 rounded-full bg-gray-700 flex items-center justify-center"><i class="fas fa-user text-xs"></i></div>
                                                    <?php endif; ?>
                                                    <span class="text-xs text-gray-300"><?= $actor['name'] ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <?php endif; ?>
    <?php endif; // End enable_tmdb check ?>
    </div>

        <!-- Folders Grid -->
        <section id="folders-section" class="<?= empty($folders) && empty($dir) ? 'hidden' : '' ?> mb-12">
            <div class="flex items-center mb-8">
                <div class="flex items-center space-x-4 space-x-reverse">
                    <h2 class="text-2xl font-bold section-title">المجلدات</h2>
                </div>

                <div class="flex-1 mx-6 h-px bg-gradient-to-r from-gray-800 to-transparent"></div>
            </div>
            
            <div id="folder-grid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4 md:gap-6">
                <?php foreach ($folders as $folder): 
                    $info = $folder['info'] ?? \App\Helpers\MediaHelper::getInfo('folder');
                    $link = "/estraha/public/?dir=" . \App\Helpers\PathHelper::encrypt($folder['path']);
                    $thumbSrc = $folder['thumb'] ?? null;
                ?>
                    <div class="folder-card card h-[280px] md:h-[320px] dark-card overflow-hidden transition-all duration-500 hover-lift group relative rounded-2xl">
                        <!-- Badges on Right -->
                        <div class="absolute top-3 right-3 z-30 flex flex-col gap-2 items-end">
                            <?php if (\App\Helpers\MediaHelper::isNew($folder)): ?>
                                <span class="px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1">
                                    <i class="fas fa-sparkles text-[8px]"></i> جديد
                                </span>
                            <?php elseif (\App\Helpers\MediaHelper::isUpdated($folder)): ?>
                                <span class="px-2 py-1 bg-gradient-to-r from-blue-500 to-cyan-600 text-white text-[10px] font-bold rounded-full shadow-lg flex items-center gap-1">
                                    <i class="fas fa-sync-alt text-[8px]"></i> محدث
                                </span>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Actions on Left -->
                        <div class="absolute z-30 top-3 left-3 flex flex-col gap-2">
                             <button class="js-folder-favorite p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-red-500 transition-colors" title="إضافة للمفضلة">
                                 <i class="fas fa-heart text-sm"></i>
                             </button>
                             <button class="js-folder-watch-later p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-blue-500 transition-colors" title="تشغيل لاحقاً">
                                 <i class="fas fa-clock text-sm"></i>
                             </button>
                        </div>

                        <a href="<?= $link ?>" <?= ($folder['type'] === 'url' ? 'target="' . \App\Helpers\SettingsHelper::get('url_txt_target', '_blank') . '"' : '') ?> class="block h-full relative z-0">
                            <div class="media-thumbnail h-[70%] bg-black/40 flex items-center justify-center overflow-hidden relative group/thumb">
                                <img src="<?= $thumbSrc ?: DEFAULT_THUMB['folder'] ?>" class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-110 group-hover:brightness-110">
                                <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/10 to-transparent opacity-0 group-hover/thumb:opacity-100 transition-opacity duration-300"></div>

                            </div>



                            <div class="h-[30%] p-4 pt-3 relative bg-black/40 backdrop-blur-sm">
                                <h3 class="font-semibold text-sm sm:text-base truncate group-hover:text-primary transition-colors" title="<?= htmlspecialchars($folder['name']) ?>">
                                    <?= htmlspecialchars($folder['name']) ?>
                                </h3>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <?php if (empty($folders)): ?>
                <div class="text-center py-12 bg-black/20 rounded-2xl border border-dashed border-gray-800">
                    <p class="text-gray-500">لا توجد مجلدات في هذا المسار</p>
                </div>
            <?php endif; ?>

        </section>

        <!-- Files Grid -->
        <section id="files-section" class="<?= empty($files) && empty($dir) ? 'hidden' : '' ?>">
            <div class="flex items-center mb-8">
                <div class="flex items-center space-x-4 space-x-reverse">
                    <div class="p-2 bg-blue-500/20 rounded-2xl border border-blue-500/30">
                        <i class="fas fa-file-alt text-blue-500 text-sm"></i>
                    </div>
                    <h2 class="text-2xl font-bold section-title">الملفات</h2>
                </div>
                <div class="flex-1 mx-6 h-px bg-gradient-to-r from-gray-800 to-transparent"></div>
            </div>

            <div id="ebsection" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4 md:gap-6">
                <?php foreach ($files as $file): 
                    $info = $file['info'] ?? \App\Helpers\MediaHelper::getInfo($file['name'] ?? $file['path']);
                    $link = !empty($file['url']) ? $file['url'] : "/estraha/public/player?file=" . \App\Helpers\PathHelper::encrypt($file['path']);
                    $thumbSrc = $file['thumb'] ?? null;
                ?>
                    <div class="group block h-[280px] md:h-[320px] card dark-card overflow-hidden relative transition-all duration-500 hover-lift rounded-2xl">
                        <!-- Badges on Right -->
                        <div class="absolute top-3 right-3 z-30 flex flex-col gap-2 items-end">
                            <?php if (\App\Helpers\MediaHelper::isNew($file)): ?>
                                <span class="px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1">
                                    <i class="fas fa-sparkles text-[8px]"></i> جديد
                                </span>
                            <?php elseif (\App\Helpers\MediaHelper::isUpdated($file)): ?>
                                <span class="px-2 py-1 bg-gradient-to-r from-blue-500 to-cyan-600 text-white text-[10px] font-bold rounded-full shadow-lg flex items-center gap-1">
                                    <i class="fas fa-sync-alt text-[8px]"></i> محدث
                                </span>
                            <?php endif; ?>
                            
                            <!-- Type Badge -->
                            <div class="p-2 <?= $info['bg'] ?> backdrop-blur-sm rounded-full shadow-lg border border-white/10" title="<?= $info['label'] ?>">
                                <i class="fas <?= $info['icon'] ?> text-white text-sm"></i>
                            </div>
                        </div>

                        <!-- Actions on Left -->
                        <div class="absolute z-30 top-3 left-3 flex flex-col gap-2">
                             <button class="js-file-favorite p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-red-500 transition-colors" title="إضافة للمفضلة">
                                 <i class="fas fa-heart text-sm"></i>
                             </button>
                             <button class="js-file-watch-later p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-blue-500 transition-colors" title="تشغيل لاحقاً">
                                 <i class="fas fa-clock text-sm"></i>
                             </button>
                        </div>

                        <a href="<?= $link ?>" <?= (!empty($file['url']) ? 'target="' . \App\Helpers\SettingsHelper::get('url_txt_target', '_blank') . '"' : '') ?> class="block h-full">
                            <div class="media-thumbnail h-[70%] bg-black/40 flex items-center justify-center overflow-hidden relative group/thumb">
                                <?php if ($thumbSrc): ?>
                                    <img src="<?= $thumbSrc ?>" class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-110 group-hover:brightness-110">
                                <?php else: ?>
                                    <div class="text-center p-6 w-full h-full flex flex-col items-center justify-center">
                                        <i class="fas <?= $info['icon'] ?> text-6xl <?= $info['color'] ?> opacity-60 group-hover:opacity-100 transition-all duration-300 group-hover:scale-110"></i>
                                    </div>
                                <?php endif; ?>
                                <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/10 to-transparent opacity-0 group-hover/thumb:opacity-100 transition-opacity duration-300"></div>
                            </div>
                            <div class="h-[30%] p-4 pt-3 relative bg-black/40 backdrop-blur-sm">
                                <h3 class="font-semibold text-sm sm:text-base truncate group-hover:text-primary transition-colors mb-1" title="<?= htmlspecialchars($file['name'] ?? $file['path']) ?>">
                                    <?= htmlspecialchars($file['name'] ?? basename($file['path'])) ?>
                                </h3>
                                <span class="text-[10px] text-gray-500"><?= !empty($file['size']) ? round($file['size']/1024/1024, 2) . ' MB' : '' ?></span>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (empty($files) && !empty($dir)): ?>
                <div class="text-center py-12 bg-black/20 rounded-2xl border border-dashed border-gray-800">
                    <i class="fas fa-file-video text-5xl text-gray-700 mb-4"></i>
                    <p class="text-gray-500">لا توجد ملفات في هذا المسار</p>
                </div>
            <?php endif; ?>
        </section>

        <!-- Templates for SPA -->
        <template id="folder-card-template">
            <div class="folder-card card h-[280px] md:h-[320px] dark-card overflow-hidden transition-all duration-500 hover-lift group relative rounded-2xl">
                <!-- Badges on Right -->
                <div class="absolute z-30 top-3 right-3 flex flex-col gap-2 items-end">
                    <span class="js-new-badge px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1" style="display:none;">
                        <i class="fas fa-sparkles text-[8px]"></i> جديد
                    </span>
                    <span class="js-updated-badge px-2 py-1 bg-gradient-to-r from-blue-500 to-cyan-600 text-white text-[10px] font-bold rounded-full shadow-lg flex items-center gap-1" style="display:none;">
                        <i class="fas fa-sync-alt text-[8px]"></i> محدث
                    </span>
                </div>

                <!-- Actions on Left -->
                <div class="absolute z-30 top-3 left-3 flex flex-col gap-2">
                    <button class="js-folder-favorite p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-red-500 transition-colors" title="إضافة للمفضلة">
                        <i class="fas fa-heart text-sm"></i>
                    </button>
                    <button class="js-folder-watch-later p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-blue-500 transition-colors" title="تشغيل لاحقاً">
                        <i class="fas fa-clock text-sm"></i>
                    </button>
                </div>
                <a href="#" class="js-folder-link block h-full relative z-0">
                    <div class="media-thumbnail h-[70%] bg-black/40 flex items-center justify-center overflow-hidden relative group/thumb">
                        <img loading="lazy" class="js-folder-thumb h-full w-full object-cover transition-transform duration-500 group-hover:scale-110 group-hover:brightness-110" src="">
                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/10 to-transparent opacity-0 group-hover/thumb:opacity-100 transition-opacity duration-300"></div>
                    </div>





                    <div class="h-[30%] p-4 pt-3 relative bg-black/40 backdrop-blur-sm">
                        <h3 class="js-folder-name font-semibold text-sm sm:text-base truncate group-hover:text-primary transition-colors"></h3>
                    </div>
                </a>
            </div>
        </template>

        <template id="file-card-template">
            <div class="group block h-[280px] md:h-[320px] card dark-card overflow-hidden relative transition-all duration-500 hover-lift rounded-2xl">
                <!-- Badges on Right -->
                <div class="absolute z-30 top-3 right-3 flex flex-col gap-2 items-end">
                    <span class="js-new-badge px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1" style="display:none;">
                        <i class="fas fa-sparkles text-[8px]"></i> جديد
                    </span>
                    <span class="js-updated-badge px-2 py-1 bg-gradient-to-r from-blue-500 to-cyan-600 text-white text-[10px] font-bold rounded-full shadow-lg flex items-center gap-1" style="display:none;">
                        <i class="fas fa-sync-alt text-[8px]"></i> محدث
                    </span>
                    <div class="js-file-badge p-2 bg-gray-600/80 backdrop-blur-sm rounded-full shadow-lg border border-white/10" title="ملف">
                        <i class="js-file-badge-icon fas fa-file text-sm"></i>
                    </div>
                </div>
                <!-- Actions on Left -->
                <div class="absolute z-30 top-3 left-3 flex flex-col gap-2">
                    <button class="js-file-favorite p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-red-500 transition-colors" title="إضافة للمفضلة">
                        <i class="fas fa-heart text-sm"></i>
                    </button>
                    <button class="js-file-watch-later p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-blue-500 transition-colors" title="تشغيل لاحقاً">
                        <i class="fas fa-clock text-sm"></i>
                    </button>
                </div>
                <a href="#" class="js-file-link block h-full">
                    <div class="media-thumbnail h-[70%] bg-black/40 flex items-center justify-center overflow-hidden relative group/thumb">
                        <img loading="lazy" class="js-file-thumb h-full w-full object-cover transition-transform duration-500 group-hover:scale-110 group-hover:brightness-110" src="" style="display:none;">
                        <div class="js-file-thumb-fallback text-center p-6 w-full h-full flex flex-col items-center justify-center">
                            <i class="js-fallback-icon fas fa-file text-6xl text-gray-500 drop-shadow-2xl group-hover:scale-110 transition-transform"></i>
                        </div>
                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/10 to-transparent opacity-0 group-hover/thumb:opacity-100 transition-opacity duration-300"></div>
                    </div>
                    <div class="h-[30%] p-4 pt-3 relative bg-black/40 backdrop-blur-sm">
                        <h3 class="js-file-name font-semibold text-sm sm:text-base truncate group-hover:text-primary transition-colors mb-1"></h3>
                        <div class="js-file-meta text-[10px] text-gray-500"></div>
                    </div>
                </a>
            </div>
        </template>

    <?php endif; ?>

    <!-- TMDB Lazy Loading Script -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Defines selectors for both folders and files
        const items = [
            { selector: '.folder-card', type: 'folder' },
            { selector: '#files-section .card', type: 'file' }
        ];

        const itemMap = new Map();
        const namesToFetch = new Set();
        const videoExtensions = ['mp4','mkv','avi','mov','wmv','flv','webm','m4v','mpg','mpeg','ts', 'iso'];
        
        // Get Current Folder Name (from PHP) to use as context for files
        // We only use this if we are in a subdirectory (SSR)
        const currentFolderNameRaw = "<?= $isRoot ? '' : htmlspecialchars(basename($currentPath ?? '')) ?>";
        let currentFolderClean = '';
        
        // Blocklist for generic folder names that shouldn't override file Lookups
        const genericNames = ['movies', 'series', 'downloads', 'action', 'drama', 'comedy', 'new', 'folder', 'season', 'episodes', 'upload'];

        if (currentFolderNameRaw && currentFolderNameRaw !== '.') {
            // Clean it just like other names
            let name = currentFolderNameRaw.trim();
             // Simple clean: replace dots/underscores
            name = name.replace(/[._]/g, ' ').replace(/\s+/g, ' ').trim();
            
            // Remove Year (e.g. Snow White (2024) -> Snow White) to ensure broader match? 
            // Actually TmdbService handles brackets.
            
            const lowerName = name.toLowerCase();
            let isGeneric = false;
            // Check full match or starts with generic name
            for (const g of genericNames) {
                if (lowerName === g || lowerName.startsWith(g + ' ')) {
                    isGeneric = true;
                    break;
                }
            }
            
            if (!isGeneric && name.length > 2) {
                currentFolderClean = name;
                namesToFetch.add(name);
            }
        }

        items.forEach(category => {
            const elements = document.querySelectorAll(category.selector);
            elements.forEach(card => {
                // Get name from link title or text content
                const nameEl = card.querySelector('h3');
                if (nameEl) {
                    let name = nameEl.innerText.trim();
                    
                    // For files, clean the extension
                    if (category.type === 'file') {
                        const lastDot = name.lastIndexOf('.');
                        if (lastDot > 0) {
                            const ext = name.substring(lastDot + 1).toLowerCase();
                            // If extension is known video/iso, strip it
                            if (videoExtensions.includes(ext)) {
                                name = name.substring(0, lastDot);
                            }
                        }
                    }

                    if (name.length > 2) { 
                        if (!itemMap.has(name)) {
                            itemMap.set(name, []);
                        }
                        itemMap.get(name).push({ card: card, type: category.type });
                        namesToFetch.add(name);
                    }
                }
            });
        });

        if (namesToFetch.size === 0) return;

        // Batch fetch
        fetch('/estraha/public/api.php?action=tmdb_batch', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ folders: [...namesToFetch] }) 
        })
        .then(response => response.json())
        .then(data => {
            const results = data.results || {};
            
            // Check if we have a valid result for the Current Folder
            let parentFolderInfo = null;
            if (currentFolderClean && results[currentFolderClean] && results[currentFolderClean].found) {
                parentFolderInfo = results[currentFolderClean];
            }

            // Helper to apply info to a card
            const applyInfo = (card, info, type) => {
                 // 1. Update Thumbnail/Icon
                if (info.poster) {
                    let img = card.querySelector('img');
                    if (type === 'file') {
                        const thumbContainer = card.querySelector('.media-thumbnail');
                        if (thumbContainer) {
                            const fallback = card.querySelector('.js-file-thumb-fallback');
                            if (fallback) fallback.style.display = 'none';
                            
                            if (!img) {
                                img = document.createElement('img');
                                img.className = 'h-full w-full object-cover transition-transform duration-500 group-hover:scale-110 group-hover:brightness-110';
                                thumbContainer.prepend(img);
                            } else {
                                img.style.display = 'block';
                            }
                        }
                    }
                    if (img) {
                        img.src = info.poster;
                        img.dataset.remote = "true";
                    }
                }

                // 2. Add Info Badge/Tooltip (Hidden data)
                card.dataset.tmdbTitle = info.title;
                card.dataset.tmdbRating = info.rating;
                card.dataset.tmdbYear = info.release_date ? info.release_date.substring(0, 4) : '';
                card.dataset.tmdbOverview = info.overview;

                // 2.1 Update Visible Title to Arabic (if available)
                if (info.title) {
                    const titleEl = card.querySelector('h3');
                    if (titleEl) {
                        if (!titleEl.title) titleEl.title = titleEl.innerText;
                        titleEl.innerText = info.title;
                    }
                }

                // 3. Rating Badge
                if (info.rating > 0) {
                   if (!card.querySelector('.tmdb-rating')) {
                       const ratingBadge = document.createElement('div');
                       ratingBadge.className = 'tmdb-rating absolute top-3 left-12 z-20 px-2 py-1 bg-yellow-500/80 backdrop-blur-sm text-black text-[10px] font-bold rounded-full shadow-lg flex items-center gap-1';
                       ratingBadge.innerHTML = `<i class="fas fa-star text-[8px]"></i> ${Number(info.rating).toFixed(1)}`;
                       card.appendChild(ratingBadge);
                   }
                }
            };

            // Process Items
            // If we have parentFolderInfo, we might want to use it for files that didn't get a good match?
            // User requested explicit preference for Folder Name.
            // So for FILES, if ParentFolderInfo exists, use it.
            
            // First iterate over keys found in results
            const processedFileCards = new Set();
            
            Object.keys(results).forEach(name => {
                const info = results[name];
                if (!info || !info.found) return;

                const items = itemMap.get(name);
                if (items) {
                    items.forEach(item => {
                        // If it's a file, and we have parent info... 
                        // But wait, the loop here is for specific names.
                        // If file name == parent name, this runs naturally.
                        // If file name != parent name, we are here because file matched something.
                        
                        // Decision: If Parent Folder MATCHES, we prefer it over the File match?
                        // User said: "It didn't take folder name NOT file name".
                        // This implies he prefers Folder Name.
                        
                        if (item.type === 'file' && parentFolderInfo) {
                            // If we enforce parent folder, we skip applying this specific match
                            // UNLESS the specific match is identical to parent match?
                            // Let's just apply Parent Info later in a separate pass? 
                            // Or apply Parent Info info immediately if valid?
                             return; // Skip specific match, wait for parent override below?
                        }

                        applyInfo(item.card, info, item.type);
                        if (item.type === 'file') processedFileCards.add(item.card);
                    });
                }
            });
            
            // Now apply Parent Info to ALL files (if valid)
            // USER REQUEST: "Above the file alone and not inside the file"
            // This means we should NOT apply the folder's metadata to the file cards.
            // valid Parent Info is already shown in the Hero Section.
            
            /* 
            if (parentFolderInfo) {
                 const fileItems = document.querySelectorAll('#files-section .card');
                 fileItems.forEach(card => {
                     applyInfo(card, parentFolderInfo, 'file');
                 });
            }
            */
            // Logic removed to satisfy user request.
        })
        .catch(err => console.log('TMDB Fetch Error:', err));
    });
    </script>
</main>

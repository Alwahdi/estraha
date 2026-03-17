<div class="space-y-8">
    <div class="flex items-center mb-8">
        <div class="flex items-center space-x-4 space-x-reverse">
            <div class="p-2 bg-blue-500/20 rounded-2xl border border-blue-500/30">
                <i class="fas fa-clock text-blue-500 text-sm"></i>
            </div>
            <h1 class="text-2xl font-bold section-title">المضاف حديثاً</h1>
        </div>
        <div class="flex-1 mx-6 h-px bg-gradient-to-r from-gray-800 to-transparent"></div>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4 md:gap-6">
        <?php foreach ($items as $item): 
            $info = $item['info'] ?? \App\Helpers\MediaHelper::getInfo($item['filename']);
            $link = $item['file_ext'] === 'folder' 
                ? "/estraha/public/?dir=" . $item['encrypted_path']
                : "/estraha/public/player?file=" . $item['encrypted_path'];
            $thumbSrc = !empty($item['thumb']) ? $item['thumb'] : null;
        ?>
            <div class="group block h-[280px] md:h-[320px] card dark-card overflow-hidden relative transition-all duration-500 hover-lift rounded-2xl">
                <?php if (\App\Helpers\MediaHelper::isNew($item)): ?>
                    <span class="absolute top-3 left-3 z-20 px-2 py-1 bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold rounded-full shadow-lg animate-pulse flex items-center gap-1">
                        <i class="fas fa-sparkles text-[8px]"></i> جديد
                    </span>
                <?php elseif (\App\Helpers\MediaHelper::isUpdated($item)): ?>
                    <span class="absolute top-3 left-3 z-20 px-2 py-1 bg-gradient-to-r from-blue-500 to-cyan-600 text-white text-[10px] font-bold rounded-full shadow-lg flex items-center gap-1">
                        <i class="fas fa-sync-alt text-[8px]"></i> محدث
                    </span>
                <?php endif; ?>

                <div class="absolute z-30 top-3 right-3 flex flex-col gap-2 items-end">
                    <div class="p-2 <?= $info['bg'] ?> backdrop-blur-sm rounded-full shadow-lg border border-white/10" title="<?= $info['label'] ?>">
                        <i class="fas <?= $info['icon'] ?> text-white text-sm"></i>
                    </div>
                    <button class="<?= $item['file_ext'] === 'folder' ? 'js-folder-watch-later' : 'js-file-watch-later' ?> p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-blue-500 transition-colors" title="تشغيل لاحقاً">
                        <i class="fas fa-clock text-sm"></i>
                    </button>
                    <button class="<?= $item['file_ext'] === 'folder' ? 'js-folder-favorite' : 'js-file-favorite' ?> p-2 bg-black/40 backdrop-blur-sm rounded-full shadow-lg border border-white/10 text-white/70 hover:text-red-500 transition-colors" title="إضافة للمفضلة">
                        <i class="fas fa-heart text-sm"></i>
                    </button>
                </div>

                <a href="<?= $link ?>" class="block h-full">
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
                        <h3 class="font-semibold text-sm sm:text-base truncate group-hover:text-primary transition-colors mb-1" title="<?= htmlspecialchars($item['filename']) ?>">
                            <?= htmlspecialchars($item['filename']) ?>
                        </h3>
                        <?php if ($item['file_ext'] !== 'folder'): ?>
                            <span class="text-[10px] text-gray-500"><?= round($item['file_size']/1024/1024, 2) . ' MB' ?></span>
                        <?php else: ?>
                            <span class="text-[10px] text-gray-500">مجلد</span>
                        <?php endif; ?>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (empty($items)): ?>
        <div class="text-center py-20 opacity-40">
            <i class="fas fa-ghost text-5xl mb-4"></i>
            <p>لا توجد ملفات حديثة حالياً</p>
        </div>
    <?php endif; ?>
</div>

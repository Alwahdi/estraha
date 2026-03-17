<?php
/**
 * Player View content - partial
 * Injected into main layout
 */
$activePlayer = $settings['default_player'] ?? 'plyr';
if ($mediaType !== 'video') $activePlayer = 'plyr';
?>

<style>
    .playlist-collapsed { 
        transform: translateX(<?= ($dir['site'] ?? 'rtl') === 'rtl' ? '-100%' : '100%' ?>); 
        height: 100vh; 
        top: 0; 
        right: 0; 
        position: fixed; 
        z-index: 2005; 
        width: 85% !important;
        max-width: 320px;
        background: var(--bg-surface);
        box-shadow: 0 0 50px rgba(0,0,0,0.5);
    }
    .playlist-active {
        transform: translateX(0) !important;
    }
    @media (min-width: 1024px) { 
        .playlist-collapsed { transform: none; position: relative; height: auto; width: 24rem !important; max-width: none; background: transparent; box-shadow: none; z-index: 1; }
        .lg\:playlist-hidden { display: none; } 
    }
    .glass-effect { background: var(--bg-surface); backdrop-filter: blur(12px); border: 1px solid var(--border); }
    .player-wrapper { 
        position: relative; 
        width: 100%; 
        border-radius: var(--radius-base); 
        overflow: hidden; 
        background: #000; 
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5); 
    }
    .video-js { width: 100%; height: auto; aspect-ratio: 16/9; }
    .player-logo-overlay {
        position: absolute;
        top: 24px;
        right: 24px;
        z-index: 100;
        pointer-events: none;
        opacity: 0.7;
        transition: opacity 0.3s;
    }
    .player-logo-overlay img {
        height: 48px;
        width: auto;
        object-fit: contain;
        filter: drop-shadow(0 2px 8px rgba(0,0,0,0.5));
    }
    .player-wrapper:hover .player-logo-overlay { opacity: 0.4; }
</style>

<!-- Player Specific Assets -->
<?php switch ($activePlayer): 
    case 'plyr': ?>
        <link rel="stylesheet" href="https://cdn.plyr.io/3.7.8/plyr.css" />
        <script src="https://cdn.plyr.io/3.7.8/plyr.polyfilled.js"></script>
        <?php break; ?>
    <?php case 'videojs': ?>
        <link href="https://vjs.zencdn.net/8.10.0/video-js.css" rel="stylesheet" />
        <script src="https://vjs.zencdn.net/8.10.0/video.min.js"></script>
        <?php break; ?>
    <?php case 'hlsjs': ?>
        <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
        <?php break; ?>
<?php endswitch; ?>

<div class="space-y-6">
    <!-- Sub-header for player actions -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <button onclick="window.history.back()" class="action-btn"><i class="fas fa-arrow-right"></i></button>
            <div>
                <?php 
                    $displayName = $fileName;
                    if (mb_strlen($fileName) > 25 && !empty($folderName)) {
                        $displayName = $folderName;
                    }
                ?>
                <h1 class="text-xl font-bold truncate max-w-md" title="<?= htmlspecialchars($fileName) ?>"><?= htmlspecialchars($displayName) ?></h1>
                <?php if (isset($views)): ?>
                    <span class="text-sm text-muted"><i class="fas fa-eye ml-1"></i> <?= number_format($views) ?> مشاهدة</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="space-y-8">
        <!-- PLAYER CONTAINER -->
        <div class="player-wrapper group relative">
            <?php 
                $pLogo = $settings['player_logo'] ?? '';
                $pLogoUrl = \App\Helpers\MediaHelper::resolveUrl($pLogo);
            ?>
            <?php if (!empty($pLogoUrl) && $pLogoUrl !== \App\Helpers\MediaHelper::resolveUrl('')): ?>
                 <div class="player-logo-overlay">
                    <img src="<?= htmlspecialchars($pLogoUrl) ?>" alt="Logo">
                 </div>
            <?php endif; ?>

            <?php if ($mediaType === 'audio'): ?>
                <div class="p-12 flex flex-col items-center bg-gray-900">
                    <div class="w-32 h-32 bg-primary/20 rounded-full flex items-center justify-center mb-6 border border-primary/30">
                        <i class="fas fa-music text-4xl text-primary"></i>
                    </div>
                    <audio id="mainPlayer" class="w-full max-w-md" controls autoplay>
                        <source src="<?= htmlspecialchars($streamUrl) ?>" type="<?= htmlspecialchars($mimeType) ?>">
                    </audio>
                </div>
            <?php elseif ($mediaType === 'other' || !empty($isUnsupportedFormat)): ?>
                <!-- Unsupported Format Modal (Replicated from Legacy) -->
                <div id="unsupportedFormatModal" class="relative z-10 flex items-center justify-center p-4 bg-gray-900 aspect-video">
                    <div class="bg-gradient-to-br from-gray-900 via-gray-800 to-gray-900 rounded-2xl shadow-2xl border border-gray-700 p-8 max-w-md w-full mx-4 transform transition-all">
                        <div class="text-center mb-6">
                            <div class="inline-flex items-center justify-center w-20 h-20 bg-yellow-500/20 rounded-full mb-4">
                                <i class="fas fa-exclamation-triangle text-4xl text-yellow-400"></i>
                            </div>
                            <h2 class="text-2xl font-bold text-white mb-2">صيغة غير مدعومة</h2>
                            <p class="text-gray-300 mb-1">الصيغة <strong class="text-yellow-400"><?= strtoupper($ext) ?></strong> غير مدعومة من المتصفح</p>
                            <p class="text-sm text-gray-400">يرجى استخدام مشغل خارجي أو تحميل الملف</p>
                        </div>
                        
                        <div class="space-y-3 mb-6">
                            <button onclick="openWithMXPlayer()" type="button" class="w-full bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white font-semibold py-3 px-6 rounded-lg transition-all duration-200 flex items-center justify-center gap-3 shadow-lg hover:shadow-xl transform hover:scale-105">
                                <i class="fas fa-play-circle text-xl"></i>
                                <span>تشغيل بـ MX Player</span>
                            </button>
                            
                            <button onclick="openWithVLC()" type="button" class="w-full bg-gradient-to-r from-orange-600 to-orange-700 hover:from-orange-700 hover:to-orange-800 text-white font-semibold py-3 px-6 rounded-lg transition-all duration-200 flex items-center justify-center gap-3 shadow-lg hover:shadow-xl transform hover:scale-105">
                                <i class="fas fa-play-circle text-xl"></i>
                                <span>تشغيل بـ VLC Player</span>
                            </button>
                            
                            <?php if (!empty($settings['enable_download'])): ?>
                            <a href="<?= htmlspecialchars($downloadUrl) ?>" download class="block w-full bg-gradient-to-r from-green-600 to-green-700 hover:from-green-700 hover:to-green-800 text-white font-semibold py-3 px-6 rounded-lg transition-all duration-200 flex items-center justify-center gap-3 shadow-lg hover:shadow-xl transform hover:scale-105 text-center">
                                <i class="fas fa-download text-xl"></i>
                                <span>تحميل الملف</span>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php switch ($activePlayer): 
                    case 'videojs': ?>
                        <video id="mainPlayer" class="video-js vjs-default-skin vjs-big-play-centered" controls preload="auto" width="100%" height="100%">
                            <source src="<?= htmlspecialchars($streamUrl) ?>" type="<?= htmlspecialchars($mimeType) ?>">
                        </video>
                        <?php break; ?>
                    <?php case 'hlsjs': ?>
                        <video id="hls-video" controls class="w-full aspect-video"></video>
                        <?php break; ?>
                    <?php default: ?>
                        <video id="mainPlayer" class="plyr-player w-full" controls autoplay crossorigin="anonymous">
                            <source src="<?= htmlspecialchars($streamUrl) ?>" type="<?= htmlspecialchars($mimeType) ?>">
                        </video>
                        <?php break; ?>
                <?php endswitch; ?>
            <?php endif; ?>
        </div>

        <!-- ACTION BUTTONS -->
        <div class="glass-effect rounded-2xl p-4 flex flex-wrap gap-3 items-center justify-between">
            <div class="flex gap-3">
                <?php if (!empty($settings['enable_download'])): ?>
                    <a href="<?= htmlspecialchars($downloadUrl) ?>" class="btn-theme btn-theme-primary">
                        <i class="fas fa-download"></i> <span class="hidden sm:inline">تحميل</span>
                    </a>
                <?php endif; ?>
                <button class="js-file-favorite action-btn w-auto px-4"><i id="fav-icon" class="fas fa-heart ml-2"></i> <span class="hidden sm:inline">المفضلة</span></button>
                <button class="js-file-watch-later action-btn w-auto px-4"><i id="wl-icon" class="fas fa-clock ml-2"></i> <span class="hidden sm:inline">لاحقاً</span></button>
            </div>
            
            <!-- PREV/NEXT inline -->
            <div class="flex items-center gap-3">
                <button onclick="playPrevious()" class="btn-theme btn-theme-secondary py-2 px-4 <?= empty($previous) ? 'opacity-30 pointer-events-none' : '' ?>">
                    <i class="fas fa-step-backward ml-2"></i>
                </button>
                <span class="text-sm font-bold opacity-60 min-w-[3rem] text-center" dir="ltr"><?= $currentIndex + 1 ?> / <?= $totalTracks ?></span>
                <button onclick="playNext()" class="btn-theme btn-theme-secondary py-2 px-4 <?= empty($next) ? 'opacity-30 pointer-events-none' : '' ?>">
                    <i class="fas fa-step-forward mr-2"></i>
                </button>
            </div>
        </div>

        <!-- HORIZONTAL PLAYLIST -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold flex items-center gap-2">
                <i class="fas fa-list-ul text-primary"></i> قائمة التشغيل
            </h3>
            
            <div class="relative w-full">
                <!-- Wrapper for scroll snapping -->
                <div class="flex overflow-x-auto pb-4 gap-4 snap-x snap-mandatory scrollbar-hide" style="-webkit-overflow-scrolling: touch;">
                    <?php if (!empty($playlist)): foreach ($playlist as $index => $item): ?>
                        <div onclick="window.location.href='/estraha/public/player?file=<?= urlencode($item['path']) ?>'" 
                             class="flex-shrink-0 w-48 bg-surface border border-border rounded-xl overflow-hidden cursor-pointer relative group snap-start transition-all duration-300 hover:scale-[1.02] hover:shadow-xl <?= $item['current'] ? 'ring-2 ring-primary bg-primary/5' : '' ?>">
                            
                            <!-- Start Badge -->
                            <div class="absolute top-2 right-2 z-10 w-6 h-6 rounded-full bg-black/60 backdrop-blur-sm text-white text-xs font-bold flex items-center justify-center border border-white/10 shadow-sm">
                                <?= $index + 1 ?>
                            </div>
                            
                            <!-- Icon/Thumb Placeholder -->
                            <div class="h-24 bg-gradient-to-br from-gray-800 to-gray-900 flex items-center justify-center relative overflow-hidden">
                                <?php if(!empty($item['thumb'])): ?>
                                    <img src="<?= htmlspecialchars($item['thumb']) ?>" alt="Thumb" class="w-full h-full object-cover opacity-80 group-hover:opacity-100 transition-opacity">
                                <?php else: ?>
                                    <i class="fas <?= $mediaType === 'audio' ? 'fa-music' : 'fa-film' ?> text-3xl text-gray-600 group-hover:text-gray-400 transition-colors"></i>
                                <?php endif; ?>
                                
                                <?php if($item['current']): ?>
                                    <div class="absolute inset-0 bg-primary/40 backdrop-blur-[2px] flex items-center justify-center">
                                        <i class="fas fa-play text-2xl text-white animate-pulse drop-shadow-md"></i>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="p-3">
                                <h4 class="text-sm font-semibold truncate mb-1" title="<?= htmlspecialchars($item['name']) ?>" dir="auto">
                                    <?= htmlspecialchars($item['name']) ?>
                                </h4>
                                <div class="flex justify-between items-center text-[10px] text-gray-500">
                                    <span><?= htmlspecialchars($item['size']) ?></span>
                                    <span class="<?= $item['current'] ? 'text-primary font-bold' : '' ?>">
                                        <?= strtoupper($item['ext']) ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>



<script>
    document.addEventListener('DOMContentLoaded', function() {
        const streamUrl = '<?= $streamUrl ?>';
        const fileId = '<?= $encryptedPath ?>';
        
        <?php if($activePlayer === 'plyr'): ?>
            new Plyr('#mainPlayer', { controls: ['play-large', 'play', 'progress', 'current-time', 'mute', 'volume', 'fullscreen', 'settings'] });
        <?php elseif($activePlayer === 'videojs'): ?>
            videojs('mainPlayer');
        <?php elseif($activePlayer === 'hlsjs'): ?>
            var video = document.getElementById('hls-video');
            if (Hls.isSupported()) {
                var hls = new Hls();
                hls.loadSource(streamUrl);
                hls.attachMedia(video);
                hls.on(Hls.Events.MANIFEST_PARSED, () => video.play());
            }
        <?php endif; ?>

        // Playlist auto-scroll to current item
        const currentItem = document.querySelector('.snap-start.ring-2');
        if (currentItem) {
            currentItem.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }

        // Sync button states on load and update
        function updateStates() {
            if (window.mediaStorage) {
                const isFav = window.mediaStorage.isFavorite(fileId, 'file');
                const isWatch = window.mediaStorage.isWatchLater(fileId, 'file');
                
                const favBtn = document.querySelector('.js-file-favorite');
                const watchBtn = document.querySelector('.js-file-watch-later');
                
                if (favBtn) favBtn.classList.toggle('text-red-500', isFav);
                if (watchBtn) watchBtn.classList.toggle('text-blue-500', isWatch);
            }
        }

        updateStates();
        window.addEventListener('storageUpdated', updateStates);

        window.playNext = () => { <?php if(!empty($next)): ?> window.location.href = `/estraha/public/player?file=<?= urlencode($next) ?>`; <?php endif; ?> };
        window.playPrevious = () => { <?php if(!empty($previous)): ?> window.location.href = `/estraha/public/player?file=<?= urlencode($previous) ?>`; <?php endif; ?> };

        // Increment views
        fetch('api/views/increment', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ path: fileId, action: 'view' })
        }).catch(err => console.error('Failed to increment views:', err));
        // External Player Logic
        const streamUrlFull = window.location.origin + '<?= $streamUrl ?>';
        const fileName = '<?= htmlspecialchars($fileName, ENT_QUOTES) ?>';
        
        window.openWithMXPlayer = function() {
            // Android Intent for MX Player
            // intent:[url]#Intent;package=com.mxtech.videoplayer.ad;S.title=[title];end
            const intent = `intent:${streamUrlFull}#Intent;package=com.mxtech.videoplayer.ad;S.title=${encodeURIComponent(fileName)};end`;
            window.location.href = intent;
        };

        window.openWithVLC = function() {
            // VLC URL Scheme: vlc://[url]
            const vlcUrl = 'vlc://' + encodeURIComponent(streamUrlFull);
            window.location.href = vlcUrl;
            
            // Fallback
            setTimeout(() => {
                window.open(streamUrlFull, '_blank');
            }, 1000);
        };
    });
</script>

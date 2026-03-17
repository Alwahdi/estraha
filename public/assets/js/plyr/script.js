const player = new Plyr('#player', {
    controls: ['play-large', 'play', 'progress', 'current-time', 'mute', 'volume', 'captions', 'settings', 'fullscreen'],
    settings: ['quality', 'speed', 'loop','autoplay'],
    tooltips: { controls: true, seek: true },
    keyboard: { focused: true, global: true },
    ratio: '16:9'
});


  // حفظ التقدم في التشغيل
  player.on('timeupdate', () => {
    localStorage.setItem('videoProgress_<?= md5($filePath) ?>', player.currentTime);
});

// استعادة التقدم
document.addEventListener('DOMContentLoaded', () => {
    const savedTime = localStorage.getItem('videoProgress_<?= md5($filePath) ?>');
    if (savedTime) player.currentTime = parseFloat(savedTime);
});

// الانتقال التلقائي للفيديو التالي

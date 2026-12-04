// Site ve uygulama aynı sunucuda; giriş dosyası web kökündeki login.html'dir.
window.ARTIUS_APP_URL = window.ARTIUS_APP_URL || new URL('/login.html', window.location.origin).href;

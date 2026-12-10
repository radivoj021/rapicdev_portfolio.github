// Service worker: radi offline i omogućava instalaciju.
const CACHE = 'radivoj-apic-v5';
const FILES = [
  './', './index.html', './manifest.webmanifest',
  './projekti.html',
  './css/site.css', './js/site.js',
  './img/hero.jpg', './img/dzinic.jpg', './img/volan.jpg', './img/motorhead.jpg',
  './icons/icon-192.png', './icons/icon-512.png', './icons/apple-touch-icon.png'
];

self.addEventListener('install', e => {
  // Svaki fajl posebno: ako neki fali (404), ostali se ipak keširaju i instalacija ne pada
  e.waitUntil(caches.open(CACHE)
    .then(c => Promise.allSettled(FILES.map(f => c.add(f).catch(err => console.warn('SW: nije keširano', f)))))
    .then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
  e.waitUntil(
    caches.keys().then(keys => Promise.all(keys.filter(k => k.startsWith('radivoj-apic-') && k !== CACHE).map(k => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', e => {
  const req = e.request;
  const url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin) return;
  // Admin panel i PHP skripte ne diramo (admin ima svoj service worker, poruke se ne keširaju)
  if (url.pathname.startsWith('/admin/') || url.pathname.endsWith('.php')) return;

  // Stranice: prvo mreža (najnovija verzija), offline iz keša
  if (req.mode === 'navigate') {
    e.respondWith(
      fetch(req).then(r => { const copy = r.clone(); caches.open(CACHE).then(c => c.put(req, copy)); return r; })
        .catch(() => caches.match(req).then(hit => hit || caches.match('./index.html')))
    );
    return;
  }
  // Slike, ikone i ostalo: prvo keš, pa mreža
  e.respondWith(
    caches.match(req).then(hit => hit || fetch(req).then(r => {
      if (r.ok) { const copy = r.clone(); caches.open(CACHE).then(c => c.put(req, copy)); }
      return r;
    }))
  );
});

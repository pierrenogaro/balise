/* Service worker minimal de Balise.
 * Il rend l'app installable sur l'écran d'accueil. Il ne met JAMAIS en cache les pages HTML
 * ni les réponses d'API : elles contiennent des données de santé personnelles.
 * Seuls les fichiers statiques (CSS, JS, polices, icônes) sont mis en cache. */
const CACHE = 'balise-static-v1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);
    const isStatic = req.method === 'GET' && url.origin === location.origin && /^\/(assets|icons|images)\//.test(url.pathname);
    if (!isStatic) return; // tout le reste : réseau direct, rien en cache

    event.respondWith(
        caches.open(CACHE).then(async (cache) => {
            const hit = await cache.match(req);
            if (hit) return hit;
            const res = await fetch(req);
            if (res.ok) cache.put(req, res.clone());
            return res;
        })
    );
});

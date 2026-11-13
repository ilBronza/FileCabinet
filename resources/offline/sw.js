/* Only cache the public shell and the configured compiled assets, never API responses. */
const settings = self.FILECABINET_OFFLINE;
const BASE = new URL('./', self.location.href);
const CACHE = 'filecabinet-shell-' + settings.version + ':' + BASE.pathname;
const SHELL = new URL(settings.shell, BASE).href;
const ASSETS = [SHELL, ...settings.assets.map(path => new URL(path, BASE).href)];
self.addEventListener('install', event => {
    event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(ASSETS)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        for (const key of await caches.keys()) {
            if (key.startsWith('filecabinet-shell-') && key.endsWith(':' + BASE.pathname) && key !== CACHE)
                await caches.delete(key);
        }
        await self.clients.claim();
    })());
});
self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== BASE.origin) return;
    // Ignore only the questionnaire's query (owner/id); bundle version queries are significant.
    const key = event.request.mode === 'navigate' && url.origin + url.pathname === SHELL ? SHELL : url.href;
    if (!ASSETS.includes(key)) return;
    event.respondWith((async () => {
        const cache = await caches.open(CACHE);
        return (await cache.match(key)) || fetch(event.request);
    })());
});

// Native online styles and their public font/image dependencies are cached separately.
// User HTML and answers remain scoped by owner in IndexedDB, never in Cache Storage.
const NATIVE_CACHE = 'filecabinet-native-assets-v1';
const staticAsset = url => (url.origin === BASE.origin || url.protocol === 'https:') &&
    (/\.(css|woff2?|ttf|eot|svg|png|jpe?g|gif|webp)$/i.test(url.pathname) || (url.origin !== BASE.origin && /\/css2?$/.test(url.pathname)));
const assetKey = url => new URL(decodeURI(url.href)).href;
self.addEventListener('message', event => {
    if (event.data?.type !== 'FILECABINET_CACHE_NATIVE') return;
    event.waitUntil((async () => {
        try {
            const cache = await caches.open(NATIVE_CACHE), seen = new Set();
            const visit = async (address, parent = BASE.href) => {
                const url = new URL(address, parent);
                const key = assetKey(url);
                if (!staticAsset(url) || seen.has(key)) return;
                seen.add(key);
                let response = await cache.match(key);
                if (!response) {
                    response = await fetch(key, { credentials: 'omit', mode: 'cors' });
                    if (!response.ok) throw new Error('Risorsa del tema non disponibile: ' + url.pathname);
                    const type = response.headers.get('Content-Type') || '';
                    if (!/text\/css|font\/|image\/|application\/(font|x-font|vnd.ms-fontobject)/i.test(type))
                        throw new Error('Tipo di risorsa del tema non valido: ' + url.pathname);
                    await cache.put(key, response.clone());
                }
                // Local dependencies were checked by the server. Remote font CSS
                // is read with CORS and no credentials; cache its public font files.
                if (url.origin !== BASE.origin && (response.headers.get('Content-Type') || '').includes('text/css')) {
                    const css = await response.text();
                    const paths = [...css.matchAll(/url\(\s*["']?([^"'\)]+)["']?\s*\)|@import\s+["']([^"']+)["']/g)];
                    await Promise.all(paths.map(match => visit((match[1] || match[2]).trim(), url.href)));
                }
            };
            await Promise.all((event.data.urls || []).map(url => visit(url)));
            event.ports[0]?.postMessage({ ok: true });
        } catch (error) { event.ports[0]?.postMessage({ ok: false, message: error.message }); }
    })());
});
self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || !staticAsset(url) || ASSETS.includes(url.href)) return;
    event.respondWith(caches.open(NATIVE_CACHE).then(async cache => (await cache.match(assetKey(url))) || fetch(event.request)));
});

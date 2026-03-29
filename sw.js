/**
 * QuickPOS Service Worker (sw.js)
 * - Caches static assets for offline use
 * - Queues failed sale/order POSTs and replays when online
 * - Syncs IndexedDB offline queue to server on reconnect
 */

const CACHE_NAME  = 'qpos-v2';
const SYNC_TAG    = 'qpos-sync-sales';

// Assets to cache for offline shell
const SHELL_ASSETS = [
    '/quickpos/',
    '/quickpos/pos.php',
    '/quickpos/assets/css/themes.css',
    '/quickpos/assets/js/theme.js',
    '/quickpos/login.php',
];

// ── Install ──────────────────────────────────────────────────────────────────
self.addEventListener('install', e => {
    e.waitUntil(
        caches.open(CACHE_NAME)
            .then(c => c.addAll(SHELL_ASSETS).catch(() => {}))
            .then(() => self.skipWaiting())
    );
});

// ── Activate ─────────────────────────────────────────────────────────────────
self.addEventListener('activate', e => {
    e.waitUntil(
        caches.keys().then(keys =>
            Promise.all(keys.filter(k => k !== CACHE_NAME).map(k => caches.delete(k)))
        ).then(() => self.clients.claim())
    );
});

// ── Fetch strategy: Network-first with cache fallback ────────────────────────
self.addEventListener('fetch', e => {
    const url = new URL(e.request.url);

    // Only handle same-origin GETs for shell caching
    if (e.request.method !== 'GET') return;
    if (!url.pathname.startsWith('/quickpos')) return;

    // Skip admin/accounting pages from cache (always need fresh data)
    const noCachePaths = ['/admin/', '/cashier/ajax/', '/store/submit_order'];
    if (noCachePaths.some(p => url.pathname.includes(p))) return;

    e.respondWith(
        fetch(e.request)
            .then(resp => {
                if (resp.ok) {
                    const clone = resp.clone();
                    caches.open(CACHE_NAME).then(c => c.put(e.request, clone));
                }
                return resp;
            })
            .catch(() => caches.match(e.request).then(cached => cached || fetch(e.request)))
    );
});

// ── Background Sync ──────────────────────────────────────────────────────────
self.addEventListener('sync', e => {
    if (e.tag === SYNC_TAG) {
        e.waitUntil(replayOfflineSales());
    }
});

// ── Message handler (manual sync trigger from page) ──────────────────────────
self.addEventListener('message', e => {
    if (e.data?.type === 'SYNC_NOW') {
        replayOfflineSales().then(() => {
            e.source?.postMessage({ type: 'SYNC_DONE' });
        });
    }
    if (e.data?.type === 'QUEUE_SALE') {
        queueSale(e.data.payload).then(() => {
            // Register background sync if supported
            if (self.registration.sync) {
                self.registration.sync.register(SYNC_TAG).catch(() => {});
            }
        });
    }
});

// ── IndexedDB helpers ─────────────────────────────────────────────────────────
function openDB() {
    return new Promise((res, rej) => {
        const req = indexedDB.open('qpos_offline', 2);
        req.onupgradeneeded = e => {
            const db = e.target.result;
            if (!db.objectStoreNames.contains('sales_queue')) {
                db.createObjectStore('sales_queue', { keyPath: 'local_id', autoIncrement: true });
            }
        };
        req.onsuccess = e => res(e.target.result);
        req.onerror   = e => rej(e.target.error);
    });
}

async function queueSale(payload) {
    const db    = await openDB();
    const tx    = db.transaction('sales_queue', 'readwrite');
    const store = tx.objectStore('sales_queue');
    store.add({ payload, queued_at: new Date().toISOString(), status: 'pending' });
    return new Promise((res,rej) => { tx.oncomplete=res; tx.onerror=rej; });
}

async function replayOfflineSales() {
    const db     = await openDB();
    const tx     = db.transaction('sales_queue', 'readwrite');
    const store  = tx.objectStore('sales_queue');
    const allReq = store.getAll();

    return new Promise((res, rej) => {
        allReq.onsuccess = async () => {
            const items = allReq.result || [];
            for (const item of items) {
                if (item.status !== 'pending') continue;
                try {
                    const r = await fetch('/quickpos/process_sale.php', {
                        method:  'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body:    JSON.stringify(item.payload),
                    });
                    const d = await r.json();
                    if (d.success) {
                        // Mark as synced, then delete
                        const delTx = db.transaction('sales_queue', 'readwrite');
                        delTx.objectStore('sales_queue').delete(item.local_id);
                    }
                } catch (_) {
                    // Still offline — leave in queue
                }
            }
            res();
        };
        allReq.onerror = rej;
    });
}

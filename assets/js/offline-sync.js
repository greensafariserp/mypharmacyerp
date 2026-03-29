/**
 * QuickPOS Offline Sync (offline-sync.js)
 * Registers service worker, manages IndexedDB queue,
 * syncs localhost data to online server and vice-versa.
 */
(function () {
    'use strict';

    const SW_PATH  = '/quickpos/sw.js';
    const DB_NAME  = 'qpos_offline';
    const DB_VER   = 2;
    let   db       = null;
    let   swReg    = null;

    // ── Register Service Worker ──────────────────────────────────────────────
    async function registerSW() {
        if (!('serviceWorker' in navigator)) return;
        try {
            swReg = await navigator.serviceWorker.register(SW_PATH, { scope: '/quickpos/' });
            console.log('[QPos SW] registered');
        } catch (e) {
            console.warn('[QPos SW] registration failed:', e);
        }
    }

    // ── Open IndexedDB ───────────────────────────────────────────────────────
    function openDB() {
        if (db) return Promise.resolve(db);
        return new Promise((res, rej) => {
            const req = indexedDB.open(DB_NAME, DB_VER);
            req.onupgradeneeded = e => {
                const d = e.target.result;
                if (!d.objectStoreNames.contains('sales_queue')) {
                    d.createObjectStore('sales_queue', { keyPath: 'local_id', autoIncrement: true });
                }
            };
            req.onsuccess = e => { db = e.target.result; res(db); };
            req.onerror   = e => rej(e.target.error);
        });
    }

    // ── Queue a sale for offline storage ─────────────────────────────────────
    async function queueSale(payload) {
        const d     = await openDB();
        const tx    = d.transaction('sales_queue', 'readwrite');
        const store = tx.objectStore('sales_queue');
        const entry = { payload, queued_at: new Date().toISOString(), status: 'pending' };
        store.add(entry);
        return new Promise((res, rej) => { tx.oncomplete = res; tx.onerror = rej; });
    }

    // ── Get all pending items ─────────────────────────────────────────────────
    async function getPendingCount() {
        const d     = await openDB();
        const tx    = d.transaction('sales_queue', 'readonly');
        const store = tx.objectStore('sales_queue');
        const req   = store.count();
        return new Promise(res => { req.onsuccess = () => res(req.result); });
    }

    // ── Sync pending sales to server ──────────────────────────────────────────
    async function syncNow() {
        if (!navigator.onLine) return { synced: 0, failed: 0 };

        const d     = await openDB();
        const tx    = d.transaction('sales_queue', 'readwrite');
        const store = tx.objectStore('sales_queue');
        const allReq = store.getAll();

        return new Promise(resolve => {
            allReq.onsuccess = async () => {
                const items  = allReq.result || [];
                let synced   = 0, failed = 0;

                for (const item of items) {
                    if (item.status !== 'pending') continue;
                    try {
                        const r = await fetch('/quickpos/process_sale.php', {
                            method:  'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body:    JSON.stringify(item.payload),
                        });
                        const data = await r.json();
                        if (data.success) {
                            const delTx = d.transaction('sales_queue', 'readwrite');
                            delTx.objectStore('sales_queue').delete(item.local_id);
                            synced++;
                        } else {
                            failed++;
                        }
                    } catch (_) {
                        failed++;
                    }
                }

                updateBadge();
                if (synced > 0 && window.showToast) {
                    window.showToast(`✓ ${synced} offline sale${synced > 1 ? 's' : ''} synced`, 'success');
                }
                resolve({ synced, failed });
            };
        });
    }

    // ── Update sync badge in UI ───────────────────────────────────────────────
    async function updateBadge() {
        const count = await getPendingCount();
        const badge = document.getElementById('syncBadge');
        if (badge) {
            if (count > 0) {
                badge.textContent = `🔄 ${count} offline sale${count > 1 ? 's' : ''} pending sync`;
                badge.style.display = 'block';
            } else {
                badge.style.display = 'none';
            }
        }
    }

    // ── Online/Offline event listeners ────────────────────────────────────────
    window.addEventListener('online',  () => { updateBadge(); syncNow(); });
    window.addEventListener('offline', () => updateBadge());

    // ── Auto-sync every 30s when online ──────────────────────────────────────
    setInterval(() => { if (navigator.onLine) syncNow(); }, 30000);

    // ── Public API ────────────────────────────────────────────────────────────
    window.QPosSyncOffline = { queue: queueSale, sync: syncNow, count: getPendingCount, badge: updateBadge };

    // ── Init ──────────────────────────────────────────────────────────────────
    document.addEventListener('DOMContentLoaded', () => {
        registerSW();
        updateBadge();
        if (navigator.onLine) syncNow();
    });

})();

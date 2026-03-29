/**
 * QuickPOS Theme Engine (theme.js)
 * Manages 3 themes: dark | light | glass
 * - Syncs with admin DB setting via API
 * - Persists in localStorage for offline
 * - Glass theme: liquid ripple + hover glow
 */

(function () {
    'use strict';

    const THEMES = ['dark', 'light', 'glass'];
    const STORE_KEY = 'qpos_theme';
    const SYNC_URL  = '../admin/ajax/get_theme.php'; // relative — works from any subdirectory

    /* ── Apply theme to DOM immediately (before paint) ── */
    function applyTheme(theme) {
        if (!THEMES.includes(theme)) theme = 'dark';
        document.documentElement.setAttribute('data-theme', theme);
        localStorage.setItem(STORE_KEY, theme);

        // Update all theme toggle UIs
        document.querySelectorAll('[data-theme-btn]').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.themeBtn === theme);
        });

        // Update legacy themeIcon / themeLabel elements (POS page)
        const icon  = document.getElementById('themeIcon');
        const label = document.getElementById('themeLabel');
        if (icon && label) {
            const map = { dark: ['☀️','Light'], light: ['🌙','Dark'], glass: ['✨','Glass'] };
            const next = theme === 'dark' ? 'light' : (theme === 'light' ? 'glass' : 'dark');
            icon.textContent  = map[next]?.[0] ?? '☀️';
            label.textContent = map[next]?.[1] ?? 'Dark';
        }

        // Attach glass ripple listeners if glass theme
        if (theme === 'glass') attachGlassRipples();
    }

    /* ── Cycle through themes ── */
    function cycleTheme() {
        const current = document.documentElement.getAttribute('data-theme') || 'dark';
        const next = THEMES[(THEMES.indexOf(current) + 1) % THEMES.length];
        applyTheme(next);
        // Persist to server if admin
        syncToServer(next);
    }

    /* ── Set specific theme ── */
    function setTheme(theme) {
        applyTheme(theme);
        syncToServer(theme);
    }

    /* ── Sync chosen theme to server DB ── */
    function syncToServer(theme) {
        const fd = new FormData();
        fd.append('action', 'set_theme');
        fd.append('theme',  theme);
        fetch('../admin/ajax/get_theme.php', { method: 'POST', body: fd })
            .catch(() => {}); // silent fail — localStorage is source of truth
    }

    /* ── Fetch theme from server on load ── */
    async function fetchServerTheme() {
        try {
            const r = await fetch(SYNC_URL + '?action=get_theme', { cache: 'no-store' });
            const d = await r.json();
            if (d.theme && THEMES.includes(d.theme)) {
                applyTheme(d.theme);
            }
        } catch (_) {
            // Use localStorage fallback
        }
    }

    /* ── Glass liquid ripple effect ── */
    function attachGlassRipples() {
        const selectors = '.btn, .npb, .pc, .pmb, .qab, .group-card';
        document.querySelectorAll(selectors).forEach(el => {
            if (el.dataset.rippleReady) return;
            el.dataset.rippleReady = '1';
            el.addEventListener('pointerdown', function (e) {
                if (document.documentElement.getAttribute('data-theme') !== 'glass') return;
                const rect = this.getBoundingClientRect();
                const x = e.clientX - rect.left;
                const y = e.clientY - rect.top;
                const span = document.createElement('span');
                span.className = 'ripple';
                const size = Math.max(rect.width, rect.height);
                span.style.cssText = `
                    width:${size}px; height:${size}px;
                    left:${x - size/2}px; top:${y - size/2}px;
                `;
                // Ensure relative positioning
                const pos = getComputedStyle(this).position;
                if (pos === 'static') this.style.position = 'relative';
                this.appendChild(span);
                setTimeout(() => span.remove(), 600);

                // Track mouse position for glow effect
                this.style.setProperty('--x', x + 'px');
                this.style.setProperty('--y', y + 'px');
            });
        });
    }

    /* ── Toast notification system ── */
    window.showToast = function (msg, type = 'info', duration = 3000) {
        let container = document.getElementById('qpos-toasts');
        if (!container) {
            container = document.createElement('div');
            container.id = 'qpos-toasts';
            container.className = 'toast-container';
            document.body.appendChild(container);
        }
        const icons = { success: '✓', error: '✕', warning: '⚠', info: 'ℹ' };
        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.innerHTML = `<span style="font-size:16px">${icons[type]??'ℹ'}</span><span>${msg}</span>`;
        container.appendChild(toast);
        setTimeout(() => {
            toast.style.animation = 'toastOut 0.3s ease forwards';
            setTimeout(() => toast.remove(), 320);
        }, duration);
    };

    /* ── Public API ── */
    window.ThemeEngine = { apply: applyTheme, set: setTheme, cycle: cycleTheme };

    /* ── Initialise ── */
    const saved = localStorage.getItem(STORE_KEY) || 'dark';
    applyTheme(saved); // Apply immediately to avoid flash

    // Fetch server theme after DOM is ready
    document.addEventListener('DOMContentLoaded', () => {
        fetchServerTheme();

        // Wire up all theme toggles
        document.addEventListener('click', e => {
            const btn = e.target.closest('[data-theme-btn]');
            if (btn) { setTheme(btn.dataset.themeBtn); return; }
            const toggle = e.target.closest('#themeToggle, [id="themeToggle"]');
            if (toggle) cycleTheme();
        });

        // Observe new elements added to DOM for glass ripples
        if (window.MutationObserver) {
            new MutationObserver(() => {
                if (document.documentElement.getAttribute('data-theme') === 'glass') {
                    attachGlassRipples();
                }
            }).observe(document.body, { childList: true, subtree: true });
        }
    });

})();

(() => {
    'use strict';
    const menu = document.querySelector('[data-sidebar-scroll]');
    const key = menu?.dataset.sidebarScrollKey;
    if (!menu || !key) return;

    const visible = () => menu.clientHeight > 0 && getComputedStyle(menu).visibility !== 'hidden';
    const savedPosition = () => {
        try {
            const raw = sessionStorage.getItem(key);
            const value = raw === null || raw.trim() === '' ? NaN : Number(raw);
            return Number.isFinite(value) && value >= 0 ? value : null;
        } catch {
            return null;
        }
    };
    const save = () => {
        if (!visible()) return;
        try { sessionStorage.setItem(key, String(menu.scrollTop)); } catch { /* Storage may be disabled. */ }
    };
    const restore = () => {
        if (!visible()) return;
        const saved = savedPosition();
        if (saved !== null) {
            menu.scrollTop = saved;
            return;
        }
        const active = menu.querySelector('[aria-current="page"]');
        if (!active) return;
        const view = menu.getBoundingClientRect();
        const item = active.getBoundingClientRect();
        // Never scroll the document: move only as far as the selected item needs.
        if (item.top < view.top) menu.scrollTop -= view.top - item.top;
        else if (item.bottom > view.bottom) menu.scrollTop += item.bottom - view.bottom;
    };

    // Synchronous restoration prevents the menu painting at the top first.
    restore();
    let scheduled = false;
    menu.addEventListener('scroll', () => {
        if (scheduled) return;
        scheduled = true;
        requestAnimationFrame(() => { scheduled = false; save(); });
    }, {passive: true});
    menu.addEventListener('click', save, true);
    window.addEventListener('pagehide', save);
    window.addEventListener('pageshow', restore); // Includes Back/Forward cache restoration.
    document.addEventListener('DOMContentLoaded', restore, {once: true});
    document.addEventListener('shown.bs.collapse', restore);
    document.addEventListener('shown.bs.offcanvas', restore);
})();

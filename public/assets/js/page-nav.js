/*
 * Điều hướng giữ vị trí trong cùng một trang (tab, bộ lọc, phân trang).
 * - Vùng có [data-nav-region]: liên kết/biểu mẫu GET cùng đường dẫn được tải lại tại chỗ, URL ghi vào lịch sử.
 * - Trang khác: liên kết/biểu mẫu GET cùng đường dẫn tải lại trang nhưng giữ vị trí cuộn.
 * - F5 và Back/Forward khôi phục vị trí cuộn; tab Bootstrap có [data-url-tab] được ghi vào URL.
 * Liên kết sang trang chức năng khác và biểu mẫu POST vẫn điều hướng bình thường.
 */
(() => {
    'use strict';
    const main = document.querySelector('main.page-body');
    if (!main || !window.history?.replaceState) return;

    const KEEP_KEY = 'pageNav.keep.v1';
    history.scrollRestoration = 'manual';

    // ---------- Trạng thái của mục lịch sử hiện tại ----------
    const state = () => (history.state && typeof history.state === 'object' ? history.state : {});
    const patchState = (patch) => {
        try { history.replaceState({...state(), ...patch}, ''); } catch { /* Trình duyệt giới hạn số lần ghi. */ }
    };
    let saveTimer = 0;
    const saveScroll = () => patchState({y: Math.round(window.scrollY)});
    window.addEventListener('scroll', () => {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(saveScroll, 160);
    }, {passive: true});

    // html có scroll-behavior: smooth; khôi phục vị trí phải tức thì để không trượt/giật.
    const jump = (y) => window.scrollTo({top: Math.max(0, y), left: 0, behavior: 'instant'});

    // Khoảng bị thanh trên cùng (dính/cố định) che khuất.
    const topOffset = () => {
        let bottom = 0;
        document.querySelectorAll('.app-topbar, .ui-topbar, .app-sidebar').forEach((bar) => {
            const style = getComputedStyle(bar);
            const rect = bar.getBoundingClientRect();
            if ((style.position === 'sticky' || style.position === 'fixed') && rect.top <= 1
                && rect.width > window.innerWidth * 0.6) bottom = Math.max(bottom, rect.bottom);
        });
        return bottom + 8;
    };

    // Chỉ cuộn vừa đủ: hàng tab (anchor) và phần đầu nội dung phải nhìn thấy được.
    const fitInView = (anchor, content = anchor) => {
        if (!anchor) return;
        const top = topOffset();
        const a = anchor.getBoundingClientRect();
        const c = content.getBoundingClientRect();
        if (a.top >= top && a.top < window.innerHeight - 48) return;
        if (a.top > window.innerHeight - 48) {
            jump(window.scrollY + (a.top - top));
            return;
        }
        const blank = window.innerHeight - 16 - c.bottom;
        if (c.bottom - a.top <= window.innerHeight - top) jump(window.scrollY + (a.top - top));
        else if (blank > 0) jump(window.scrollY + (-blank));
    };

    // Giữ phần tử đang thao tác đứng yên trên màn hình khi nội dung quanh nó thay đổi.
    const keepAnchor = (element, change) => {
        const before = element?.isConnected ? element.getBoundingClientRect().top : null;
        change();
        if (before === null || !element.isConnected) return;
        const delta = element.getBoundingClientRect().top - before;
        if (Math.abs(delta) > 1) jump(window.scrollY + (delta));
    };

    window.PageNav = {state, patchState, fitInView, keepAnchor, jump};

    // ---------- Khôi phục vị trí khi tải trang ----------
    let userMoved = false;
    ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach((type) =>
        window.addEventListener(type, () => { userMoved = true; }, {passive: true, once: true}));
    const restoreTo = (y) => {
        if (!Number.isFinite(y) || location.hash) return;
        const apply = () => { if (!userMoved && Math.abs(window.scrollY - y) > 1) jump(y); };
        apply();
        document.addEventListener('DOMContentLoaded', apply, {once: true});
        window.addEventListener('load', apply, {once: true});
    };
    let kept = null;
    try {
        kept = JSON.parse(sessionStorage.getItem(KEEP_KEY) || 'null');
        sessionStorage.removeItem(KEEP_KEY);
    } catch { kept = null; }
    // Sau khi gửi biểu mẫu POST và được chuyển về chính trang này: đưa thông báo về sát biểu mẫu,
    // giữ biểu mẫu ở đúng vị trí trên màn hình; nếu có lỗi thì điền lại dữ liệu đã nhập.
    const returnToForm = (entry) => {
        const anchor = entry.anchor ? document.getElementById(entry.anchor) : null;
        if (!anchor || !main.contains(anchor)) return false;
        const flashes = [...main.querySelectorAll('.alert-success, .alert-danger')].filter((alert) =>
            !anchor.contains(alert) && !alert.closest('.modal, [data-nav-region] .ah-panel')
            && (alert.compareDocumentPosition(anchor) & Node.DOCUMENT_POSITION_FOLLOWING));
        const failed = flashes.some((alert) => alert.classList.contains('alert-danger'));
        // Biểu mẫu có thể đã biến mất sau khi xử lý (ví dụ dòng đã được duyệt): quay về biểu mẫu trong vùng neo hoặc chính vùng neo.
        const form = (entry.form ? document.getElementById(entry.form) : null) || anchor.querySelector('form') || anchor;
        if (failed && form instanceof HTMLFormElement && entry.values) {
            Object.entries(entry.values).forEach(([name, value]) => {
                const fields = [...form.elements].filter((field) => field.name === name);
                fields.forEach((field) => {
                    if (field.type === 'checkbox' || field.type === 'radio') field.checked = [].concat(value).includes(field.value);
                    else if (field.multiple) [...field.options].forEach((o) => { o.selected = [].concat(value).includes(o.value); });
                    else field.value = [].concat(value)[0] ?? '';
                });
            });
        }
        if (anchor.tagName === 'DETAILS') anchor.open = true;
        // Biểu mẫu trong bảng: thông báo đặt ngay trên bảng; biểu mẫu thường: đặt ở đầu biểu mẫu.
        const inModal = Boolean(form.closest?.('.modal'));
        const table = (!inModal && form.closest?.('.table-responsive, table'))
            || anchor.closest?.('.ah-table-wrap, .table-responsive, table');
        flashes.forEach((alert) => {
            alert.classList.add('ui-flash-near');
            if (table) table.before(alert);
            else if (form instanceof HTMLFormElement && !inModal) form.prepend(alert);
            else anchor.before(alert);
        });
        const first = flashes[0];
        const place = () => {
            if (userMoved) return;
            jump(window.scrollY + anchor.getBoundingClientRect().top - Math.max(topOffset(), entry.top));
            // Thông báo phải nhìn thấy được; nếu nằm khuất phía trên thì cuộn lên vừa đủ (vẫn giữ biểu mẫu trong khung nhìn nếu được).
            const hidden = first ? topOffset() - first.getBoundingClientRect().top : 0;
            if (hidden > 0) jump(window.scrollY - hidden);
        };
        place();
        window.addEventListener('load', place, {once: true});
        if (first) { first.setAttribute('tabindex', '-1'); first.focus({preventScroll: true}); }
        return true;
    };
    // Mục lịch sử mới luôn có state rỗng: có y nghĩa là F5 hoặc Back/Forward quay lại mục này.
    if (Number.isFinite(state().y)) {
        restoreTo(state().y);
    } else if (kept && kept.path === location.pathname && Date.now() - kept.time < 20000) {
        if (!(kept.post && returnToForm(kept))) restoreTo(kept.y);
    }

    // Vị trí chỉ được ghi khi trang thật sự rời đi (tải tệp xuất không tính).
    let pending = null;
    const remember = () => { pending = {path: location.pathname, y: Math.round(window.scrollY), time: Date.now()}; };
    window.addEventListener('pagehide', () => {
        saveScroll();
        if (!pending) return;
        try { sessionStorage.setItem(KEEP_KEY, JSON.stringify({...pending, time: Date.now()})); } catch { /* bỏ qua */ }
    });

    const samePath = (url) => url.origin === location.origin && url.pathname === location.pathname;

    // Biểu mẫu POST (lưu, duyệt...): nhớ biểu mẫu và vị trí của nó để quay lại sau khi máy chủ chuyển hướng.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !main.contains(form) || form.hasAttribute('data-nav-reset')
            || (form.getAttribute('method') || 'get').toLowerCase() !== 'post' || (form.target && form.target !== '_self')) return;
        // Ghi ngay (đồng bộ): trình duyệt có thể rời trang trước khi một tác vụ hoãn kịp chạy.
        // Trình nghe ở document chạy sau trình nghe của chính biểu mẫu nên defaultPrevented đã chính xác.
        {
            if (event.defaultPrevented) return;
            // Biểu mẫu trong hộp thoại có thể chỉ định phần tử neo (ví dụ dòng của bảng) qua data-nav-anchor-id.
            const anchor = (form.dataset.navAnchorId && document.getElementById(form.dataset.navAnchorId))
                || form.parentElement?.closest('[id]:not(main)') || (form.id ? form : null);
            if (!anchor || !main.contains(anchor)) { remember(); return; }
            const values = {};
            [...form.elements].forEach((field) => {
                if (!field.name || field.disabled || field.name === '_csrf' || ['password', 'file', 'submit', 'button'].includes(field.type)) return;
                if (field.type === 'hidden' && !field.hasAttribute('data-tag-input')) return;
                if ((field.type === 'checkbox' || field.type === 'radio') && !field.checked) return;
                const value = field.multiple ? [...field.selectedOptions].map((o) => o.value) : field.value;
                values[field.name] = field.name in values ? [].concat(values[field.name], value) : value;
            });
            pending = {path: location.pathname, y: Math.round(window.scrollY), time: Date.now(), post: true,
                anchor: anchor.id, form: form.id || '', top: Math.round(anchor.getBoundingClientRect().top), values};
        }
    });

    // ---------- Tải tại chỗ cho vùng [data-nav-region] ----------
    let controller = null;
    const focusKey = (element, region) => {
        if (!element || !region.contains(element)) return null;
        if (element.id) return `#${CSS.escape(element.id)}`;
        const href = element.getAttribute?.('href');
        return href ? `a[href="${CSS.escape(href)}"]` : null;
    };

    const swap = async (region, url, {push = true, y = null, focus = null} = {}) => {
        controller?.abort();
        controller = new AbortController();
        const current = controller;
        region.setAttribute('aria-busy', 'true');
        let response;
        let html;
        try {
            response = await fetch(url.href, {
                signal: current.signal,
                credentials: 'same-origin',
                headers: {Accept: 'text/html'},
            });
            html = await response.text();
        } catch (error) {
            if (error.name !== 'AbortError') location.assign(url.href);
            return;
        }
        if (current !== controller) return;
        const finalUrl = new URL(response.url || url.href);
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const fresh = region.id ? doc.getElementById(region.id) : null;
        if (!response.ok || !samePath(finalUrl) || !fresh) {
            location.assign(finalUrl.href);
            return;
        }
        const keepY = Number.isFinite(y) ? y : window.scrollY;
        if (push) {
            saveScroll();
            history.pushState({y: Math.round(keepY)}, '', finalUrl.href);
        } else if (finalUrl.href !== location.href) {
            history.replaceState({...state(), y: Math.round(keepY)}, '', finalUrl.href);
        }
        const adopted = document.importNode(fresh, true);
        region.replaceWith(adopted);
        if (doc.title) document.title = doc.title;
        jump(keepY);
        adopted.dispatchEvent(new CustomEvent('page-nav:swap', {bubbles: true}));
        fitInView(adopted.querySelector('[data-nav-anchor]'), adopted.querySelector('[data-nav-content]') || adopted);
        const target = (focus && adopted.querySelector(focus)) || null;
        target?.focus({preventScroll: true});
        patchState({y: Math.round(window.scrollY)});
    };

    const regionFor = (element) => element.closest('[data-nav-region][id]');

    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        pending = null;
        if (!main.contains(link) || link.hasAttribute('download') || link.dataset.bsToggle
            || (link.target && link.target !== '_self') || link.hasAttribute('data-nav-reset')) return;
        const url = new URL(link.href, location.href);
        if (!samePath(url) || (url.hash && url.search === location.search)) return;
        const region = regionFor(link);
        if (region) {
            event.preventDefault();
            swap(region, url, {focus: focusKey(link, region)});
            return;
        }
        remember();
    });

    const sameGetForm = (form) => form instanceof HTMLFormElement && main.contains(form)
        && (form.getAttribute('method') || 'get').toLowerCase() === 'get'
        && (!form.target || form.target === '_self')
        && samePath(new URL(form.action || location.href, location.href));

    // Các ô chọn dùng onchange="this.form.submit()" không phát sự kiện submit.
    document.addEventListener('change', (event) => {
        if (sameGetForm(event.target.form) && !regionFor(event.target.form)) remember();
    }, true);

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !sameGetForm(form)) return;
        const region = regionFor(form);
        if (!region) {
            remember();
            return;
        }
        event.preventDefault();
        let data;
        try { data = new FormData(form, event.submitter); } catch { data = new FormData(form); }
        const url = new URL(form.action || location.href, location.href);
        url.search = new URLSearchParams(data).toString();
        swap(region, url, {focus: focusKey(document.activeElement, region)});
    });

    // ---------- Tab Bootstrap ghi vào URL (?tab=...) ----------
    const urlTabs = () => document.querySelectorAll('[data-url-tab]');
    const tabKey = (trigger) => (trigger.dataset.urlTabKey
        || (trigger.dataset.bsTarget || trigger.getAttribute('href') || '').replace(/^#(tab-)?/, ''));
    urlTabs().forEach((list) => {
        list.addEventListener('shown.bs.tab', (event) => {
            const param = list.dataset.urlTab;
            const key = tabKey(event.target);
            const url = new URL(location.href);
            if (!key || (url.searchParams.get(param) || list.dataset.urlTabDefault) === key) return;
            url.searchParams.set(param, key);
            saveScroll();
            history.pushState({y: Math.round(window.scrollY)}, '', url.href);
        });
    });
    const showUrlTabs = () => {
        urlTabs().forEach((list) => {
            const key = new URL(location.href).searchParams.get(list.dataset.urlTab) || list.dataset.urlTabDefault;
            const trigger = [...list.querySelectorAll('[data-bs-toggle="tab"], [data-bs-toggle="pill"]')]
                .find((item) => tabKey(item) === key);
            if (!trigger || trigger.classList.contains('active')) return;
            if (window.bootstrap?.Tab) window.bootstrap.Tab.getOrCreateInstance(trigger).show();
            else trigger.click();
        });
    };

    window.addEventListener('popstate', (event) => {
        const y = Number.isFinite(event.state?.y) ? event.state.y : window.scrollY;
        const region = document.querySelector('[data-nav-region][id]');
        if (region) {
            swap(region, new URL(location.href), {push: false, y});
            return;
        }
        showUrlTabs();
        jump(y);
    });

    // ---------- Hộp thoại: đóng không làm trang/sidebar nhảy ----------
    let saved = null;
    document.addEventListener('hide.bs.modal', () => {
        const menu = document.querySelector('[data-sidebar-scroll]');
        saved = {y: window.scrollY, menu, menuTop: menu?.scrollTop};
    });
    document.addEventListener('hidden.bs.modal', () => {
        if (!saved) return;
        const {y, menu, menuTop} = saved;
        saved = null;
        requestAnimationFrame(() => {
            if (Math.abs(window.scrollY - y) > 1) jump(y);
            if (menu && Number.isFinite(menuTop) && menu.scrollTop !== menuTop) menu.scrollTop = menuTop;
        });
    });
})();

// "Danh sách báo cáo" và các nút quay lại tương tự: nếu vừa đi từ danh sách thì quay lại lịch sử để giữ tab, bộ lọc, vị trí.
document.addEventListener('click', (event) => {
    const link = event.target.closest?.('a[data-back-to-list]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey) return;
    try {
        const from = new URL(document.referrer);
        const list = new URL(link.href, location.href);
        if (from.origin === location.origin && from.pathname === list.pathname && history.length > 1) {
            event.preventDefault();
            history.back();
        }
    } catch { /* Không có trang trước hợp lệ: đi theo liên kết. */ }
});

/* Trang gộp "Phân công đề tài": chọn đợt, lọc/tìm kiếm bảng, phân trang và hộp chi tiết. Không gửi dữ liệu. */
(() => {
    'use strict';
    const pageSize = 10;
    const nav = () => window.PageNav;

    // Bộ lọc của từng bảng được lưu trong mục lịch sử hiện tại để F5, Back/Forward khôi phục đúng.
    const readFilters = () => (nav()?.state().filters) || {};
    const writeFilters = (key, value) => {
        const all = {...readFilters(), [key]: value};
        nav()?.patchState({filters: all});
    };

    const initScope = (scope, key) => {
        const table = scope.querySelector('[data-ah-table]');
        if (!table) return;
        const rows = [...table.querySelectorAll('[data-ah-row]')];
        const empty = table.querySelector('[data-ah-empty]');
        const search = scope.querySelector('[data-ah-search]');
        const status = scope.querySelector('[data-ah-status]');
        const count = scope.querySelector('[data-ah-count]');
        const pager = scope.querySelector('[data-ah-pagination]');
        const summary = pager?.querySelector('[data-ah-page-summary]');
        const prev = pager?.querySelector('[data-ah-prev]');
        const next = pager?.querySelector('[data-ah-next]');
        let filtered = rows;
        let page = 1;

        const render = () => {
            const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
            page = Math.min(Math.max(page, 1), pages);
            const start = (page - 1) * pageSize;
            const visible = new Set(filtered.slice(start, start + pageSize));
            rows.forEach((row) => { row.hidden = !visible.has(row); });
            if (empty && rows.length) empty.hidden = filtered.length > 0;
            if (count) count.textContent = `${filtered.length} / ${rows.length} dòng`;
            if (!pager) return;
            pager.hidden = filtered.length <= pageSize;
            if (summary) {
                const last = Math.min(start + pageSize, filtered.length);
                summary.textContent = `${filtered.length ? start + 1 : 0}–${last} / ${filtered.length} kết quả`;
            }
            if (prev) prev.disabled = page <= 1;
            if (next) next.disabled = page >= pages;
        };
        const save = () => writeFilters(key, {q: search?.value || '', status: status?.value || '', page});
        const filter = () => {
            const keyword = (search?.value || '').trim().toLocaleLowerCase('vi');
            const wanted = status?.value || '';
            filtered = rows.filter((row) => (row.dataset.search || '').includes(keyword)
                && (!wanted || (row.dataset.status || '').split(' ').includes(wanted)));
        };
        // Giữ ô đang thao tác đứng yên; nếu bảng ngắn lại thì chỉ cuộn vừa đủ để thấy thanh công cụ và bảng.
        const update = (anchor, change) => {
            const run = () => { change(); render(); };
            if (nav()) {
                nav().keepAnchor(anchor, run);
                nav().fitInView(scope.querySelector('.ah-toolbar') || scope, scope);
            } else run();
            save();
        };
        search?.addEventListener('input', () => update(search, () => { filter(); page = 1; }));
        status?.addEventListener('change', () => update(status, () => { filter(); page = 1; }));
        prev?.addEventListener('click', () => update(pager, () => { page -= 1; }));
        next?.addEventListener('click', () => update(pager, () => { page += 1; }));

        const restored = readFilters()[key];
        if (restored) {
            if (search && typeof restored.q === 'string') search.value = restored.q;
            if (status && typeof restored.status === 'string'
                && [...status.options].some((option) => option.value === restored.status)) status.value = restored.status;
        }
        filter();
        page = Number(restored?.page) || 1;
        render();
    };

    const init = (root) => {
        // Chọn đợt: gửi biểu mẫu qua requestSubmit để trang tải tại chỗ. Nút "Xem" vẫn dùng được khi tắt JavaScript.
        root.querySelectorAll('[data-ah-autosubmit]').forEach((select) => {
            select.form?.querySelector('.ah-filter-submit')?.classList.add('visually-hidden');
            select.addEventListener('change', () => {
                if (select.form.requestSubmit) select.form.requestSubmit();
                else select.form.submit();
            });
        });
        const tab = new URL(location.href).searchParams.get('tab') || '';
        root.querySelectorAll('[data-ah-filter-scope]').forEach((scope, index) => initScope(scope, `${tab}:${index}`));
    };

    const region = document.getElementById('ah-region');
    if (region) init(region);
    document.addEventListener('page-nav:swap', (event) => {
        if (event.target.id === 'ah-region') init(event.target);
    });

    // Hộp chi tiết: nội dung lấy từ data-ah-detail (JSON đã thoát ký tự), hiển thị bằng textContent.
    const modal = document.getElementById('ah-detail');
    modal?.addEventListener('show.bs.modal', (event) => {
        const trigger = event.relatedTarget;
        const body = modal.querySelector('[data-ah-detail-body]');
        const title = modal.querySelector('#ah-detail-title');
        let data = {title: 'Chi tiết', rows: []};
        try { data = JSON.parse(trigger?.dataset.ahDetail || '{}'); } catch { /* giữ mặc định */ }
        title.textContent = data.title || 'Chi tiết';
        body.replaceChildren();
        for (const [label, value] of data.rows || []) {
            const wrap = document.createElement('div');
            const dt = document.createElement('dt');
            const dd = document.createElement('dd');
            dt.textContent = label;
            dd.textContent = value === '' || value === null ? '—' : String(value);
            wrap.append(dt, dd);
            body.append(wrap);
        }
    });
})();

// Hộp "Phân công phản biện": điền thông tin phân công từ nút đã bấm. Ủy quyền ở document vì vùng trang được tải lại tại chỗ.
document.addEventListener('show.bs.modal', (event) => {
    const modal = event.target;
    const trigger = event.relatedTarget;
    if (!modal || modal.id !== 'ah-reviewer' || !trigger) return;
    const form = modal.querySelector('form');
    const data = trigger.dataset;
    form.elements.assignment_id.value = data.rvAssignment || '';
    form.elements.period_id.value = data.rvPeriod || '';
    // Sau khi lưu, page-nav đưa trang về đúng dòng phân công và hiện thông báo ngay trên bảng.
    form.dataset.navAnchorId = data.rvRow || '';
    ['student', 'topic', 'supervisor', 'current'].forEach((key) => {
        const cell = modal.querySelector(`[data-rv="${key}"]`);
        if (cell) cell.textContent = data['rv' + key[0].toUpperCase() + key.slice(1)] || '';
    });
    const select = form.elements.reviewer_id;
    [...select.options].forEach((option) => {
        // GVHD không được làm phản biện (máy chủ cũng chặn); người đang phản biện không cần chọn lại.
        const blocked = option.value !== '' && (option.value === data.rvSupervisorId || option.value === data.rvCurrentId);
        option.disabled = blocked;
        option.hidden = blocked;
    });
    select.value = '';
    const search = modal.querySelector('.ui-select-search');
    if (search) { search.value = ''; search.dispatchEvent(new Event('input')); }
});
document.addEventListener('shown.bs.modal', (event) => {
    if (event.target.id === 'ah-reviewer') event.target.querySelector('.ui-select-search, select[name="reviewer_id"]')?.focus();
});

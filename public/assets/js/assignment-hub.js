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
    loadReviewerSuggestions(modal, form, data.rvAssignment);
});
document.addEventListener('shown.bs.modal', (event) => {
    if (event.target.id === 'ah-reviewer') event.target.querySelector('#ah-reviewer-filter')?.focus();
});

// Danh sách giảng viên phản biện xếp theo điểm phù hợp; giảng viên không đủ điều kiện hiển thị cuối kèm lý do.
function loadReviewerSuggestions(modal, form, assignmentId) {
    const list = modal.querySelector('#ah-reviewer-list');
    const filter = modal.querySelector('#ah-reviewer-filter');
    filter.value = '';
    list.replaceChildren(textRow('Đang tải gợi ý…'));
    fetch(`${form.dataset.suggestUrl}?assignment_id=${encodeURIComponent(assignmentId)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then((response) => response.json())
        .then((payload) => {
            if (!payload.ok) throw new Error(payload.error || 'Không tải được gợi ý.');
            renderReviewerList(list, form, payload.candidates, assignmentId);
            const def = form.querySelector('#ah-reviewer-default-quota');
            const defSave = form.querySelector('[data-rv="default-quota-save"]');
            if (def && defSave) {
                def.value = payload.default_quota;
                defSave.onclick = () => {
                    const body = new URLSearchParams({ _csrf: form.dataset.csrf, period_id: form.elements.period_id.value, scope: 'period', slots: def.value });
                    fetch(form.dataset.quotaUrl, { method: 'POST', body, credentials: 'same-origin', redirect: 'manual' })
                        .then(() => loadReviewerSuggestions(form.closest('.modal'), form, assignmentId));
                };
            }
        })
        .catch((error) => list.replaceChildren(textRow(error.message)));
    filter.oninput = () => {
        const needle = filter.value.trim().toLowerCase();
        list.querySelectorAll('[data-search]').forEach((row) => { row.hidden = needle !== '' && !row.dataset.search.includes(needle); });
    };
}
function textRow(text) {
    const row = document.createElement('div');
    row.className = 'list-group-item text-secondary';
    row.textContent = text;
    return row;
}
function renderReviewerList(list, form, candidates, assignmentId) {
    const rows = [];
    const heading = (text) => { const h = document.createElement('div'); h.className = 'list-group-item bg-light fw-semibold small'; h.textContent = text; return h; };
    const best = candidates.filter((c) => c.selectable);
    const blocked = candidates.filter((c) => !c.selectable);
    if (best.length) rows.push(heading('Gợi ý theo mức phù hợp (cao → thấp)'));
    best.forEach((c) => rows.push(reviewerRow(c, form, assignmentId)));
    if (blocked.length) rows.push(heading('Không thể chọn'));
    blocked.forEach((c) => rows.push(reviewerRow(c, form, assignmentId)));
    list.replaceChildren(...(rows.length ? rows : [textRow('Chưa có giảng viên nào.')]));
}
function reviewerRow(c, form, assignmentId) {
    const row = document.createElement('label');
    row.className = 'list-group-item d-flex gap-2 align-items-start' + (c.selectable ? '' : ' text-secondary');
    row.dataset.search = (c.full_name + ' ' + c.expertise.join(' ')).toLowerCase();
    const radio = document.createElement('input');
    radio.type = 'radio'; radio.name = 'reviewer_id'; radio.value = c.id; radio.required = true;
    radio.className = 'form-check-input mt-1'; radio.disabled = !c.selectable;
    const body = document.createElement('div');
    body.className = 'flex-grow-1';
    const title = document.createElement('div');
    title.className = 'fw-semibold';
    title.textContent = (c.rank ? '#' + c.rank + ' ' : '') + c.full_name;
    const badge = document.createElement('span');
    badge.className = 'badge ms-2 ' + (c.selectable ? (c.score >= 40 ? 'bg-green-lt' : 'bg-azure-lt') : 'bg-secondary-lt');
    badge.textContent = c.selectable ? 'Phù hợp ' + c.score + '/100' : 'Không chọn được';
    title.append(badge);
    const meta = document.createElement('div');
    meta.className = 'small text-secondary';
    meta.textContent = 'Chuyên môn: ' + (c.expertise.length ? c.expertise.join(', ') : 'chưa khai báo') + ' · Đang phản biện: ' + c.load + ' hồ sơ · Còn ' + c.remaining + '/' + c.quota + ' chỉ tiêu' + (c.custom_quota ? ' (riêng)' : ' (mặc định của đợt)');
    const why = document.createElement('div');
    why.className = 'small';
    why.textContent = c.selectable ? 'Lý do: ' + c.reasons.join('; ') : c.blocked_reason;
    body.append(title, meta, why);
    row.append(radio, body);
    const quota = document.createElement('span');
    quota.className = 'ms-auto small text-nowrap';
    const input = document.createElement('input');
    input.type = 'number'; input.min = '0'; input.max = '50'; input.value = c.quota;
    input.className = 'form-control form-control-sm d-inline-block'; input.style.width = '4.5rem';
    input.setAttribute('aria-label', 'Chỉ tiêu phản biện của ' + c.full_name);
    const save = document.createElement('button');
    save.type = 'button'; save.className = 'btn btn-sm btn-outline-secondary ms-1'; save.textContent = 'Lưu';
    save.title = 'Lưu chỉ tiêu phản biện của giảng viên trong đợt';
    save.addEventListener('click', (event) => {
        event.preventDefault(); event.stopPropagation();
        const body = new URLSearchParams({ _csrf: form.dataset.csrf, period_id: form.elements.period_id.value, lecturer_id: c.id, slots: input.value });
        fetch(form.dataset.quotaUrl, { method: 'POST', body, credentials: 'same-origin', redirect: 'manual' })
            .then(() => loadReviewerSuggestions(form.closest('.modal'), form, assignmentId));
    });
    input.addEventListener('click', (event) => event.stopPropagation());
    quota.append(input, save);
    row.append(quota);
    return row;
}

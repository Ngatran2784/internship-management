/**
 * Ô chọn nhiều có gợi ý + cho phép tự nhập. Tăng cường dần: không có JS vẫn là ô văn bản phân tách bằng dấu phẩy.
 * <input name="fields" value="A, B" data-tag-input data-suggest-list="id-datalist" aria-label="...">
 */
(function () {
    'use strict';
    const norm = (s) => s.normalize('NFC').replace(/\s+/g, ' ').trim();
    const key = (s) => norm(s).toLocaleLowerCase('vi');

    function enhance(field) {
        if (field.dataset.tagReady) return;
        field.dataset.tagReady = '1';
        const max = Number(field.getAttribute('maxlength')) || 1000;
        const list = field.dataset.suggestList ? document.getElementById(field.dataset.suggestList) : null;
        const options = list ? [...list.options].map((o) => o.value) : [];
        let tags = field.value.split(/[,;\n]+/).map(norm).filter(Boolean);

        const box = document.createElement('div');
        box.className = 'tag-input form-control';
        const chips = document.createElement('div');
        chips.className = 'tag-input-chips';
        const entry = document.createElement('input');
        entry.type = 'text';
        entry.className = 'tag-input-entry';
        entry.setAttribute('autocomplete', 'off');
        if (list) entry.setAttribute('list', list.id);
        entry.placeholder = field.getAttribute('placeholder') || 'Gõ để tìm hoặc thêm mới, nhấn Enter';
        const label = field.getAttribute('aria-label') || (field.labels && field.labels[0] ? field.labels[0].textContent.trim() : '');
        entry.setAttribute('aria-label', label ? label + ': thêm mục' : 'Thêm mục');
        if (field.id) { entry.id = field.id; field.removeAttribute('id'); }
        const live = document.createElement('span');
        live.className = 'visually-hidden';
        live.setAttribute('aria-live', 'polite');
        box.append(chips, entry, live);
        field.type = 'hidden';
        field.after(box);
        box.addEventListener('click', (e) => { if (e.target === box || e.target === chips) entry.focus(); });

        function sync() {
            field.value = tags.join(', ');
            chips.replaceChildren(...tags.map((t, i) => {
                const chip = document.createElement('span');
                chip.className = 'tag-input-chip';
                chip.textContent = t;
                const x = document.createElement('button');
                x.type = 'button';
                x.className = 'tag-input-remove';
                x.setAttribute('aria-label', 'Bỏ ' + t);
                x.innerHTML = '<i class="ti ti-x" aria-hidden="true"></i>';
                x.addEventListener('click', () => { tags.splice(i, 1); sync(); live.textContent = 'Đã bỏ ' + t; entry.focus(); });
                chip.append(x);
                return chip;
            }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
        }
        function add(raw) {
            let added = false;
            raw.split(/[,;\n]+/).map(norm).filter(Boolean).forEach((v) => {
                const known = options.find((o) => key(o) === key(v));
                const value = known || v;
                if (!tags.some((t) => key(t) === key(value)) && (tags.join(', ') + ', ' + value).length <= max) {
                    tags.push(value); added = true; live.textContent = 'Đã thêm ' + value;
                }
            });
            entry.value = '';
            if (added) sync();
        }
        entry.addEventListener('keydown', (e) => {
            if ((e.key === 'Enter' || e.key === ',') && entry.value.trim()) { e.preventDefault(); add(entry.value); }
            else if (e.key === 'Enter') { e.preventDefault(); }
            else if (e.key === 'Backspace' && !entry.value && tags.length) { const t = tags.pop(); sync(); live.textContent = 'Đã bỏ ' + t; }
        });
        // Chọn từ danh sách gợi ý (datalist) thì thêm ngay.
        entry.addEventListener('input', () => { if (options.some((o) => o === entry.value)) add(entry.value); });
        entry.addEventListener('blur', () => { if (entry.value.trim()) add(entry.value); });
        field.form && field.form.addEventListener('submit', () => { if (entry.value.trim()) add(entry.value); });
        sync();
    }

    function init(root) { (root || document).querySelectorAll('input[data-tag-input]').forEach(enhance); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => init()); else init();
    document.addEventListener('page-nav:swap', (e) => init(e.target instanceof Element ? e.target : document));
    window.TagInput = { init };
})();

/**
 * Danh sách chọn có ô tìm kiếm: <select data-searchable-select>. Ô tìm lọc các lựa chọn theo tên (không dấu),
 * giá trị gửi lên vẫn là mã số của lựa chọn; máy chủ tự kiểm tra hợp lệ.
 */
(function () {
    'use strict';
    const fold = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase();
    function enhance(select) {
        if (select.dataset.searchReady || select.options.length < 8) return;
        select.dataset.searchReady = '1';
        const search = document.createElement('input');
        search.type = 'search';
        search.className = 'form-control ui-select-search';
        search.placeholder = 'Tìm theo tên…';
        const label = select.labels && select.labels[0] ? select.labels[0].textContent.trim() : 'danh sách';
        search.setAttribute('aria-label', 'Tìm trong ' + label);
        select.before(search);
        search.addEventListener('input', () => {
            const q = fold(search.value.trim());
            let first = null;
            [...select.options].forEach((o) => {
                const show = !o.disabled && (!o.value || o.value === '0' || !q || fold(o.text).includes(q));
                o.hidden = !show;
                if (show && o.value && o.value !== '0' && !first) first = o;
            });
            select.querySelectorAll('optgroup').forEach((g) => { g.hidden = ![...g.children].some((o) => !o.hidden); });
            if (q && first && select.selectedOptions[0]?.hidden) select.value = first.value;
        });
        search.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    }
    function init(root) { (root || document).querySelectorAll('select[data-searchable-select]').forEach(enhance); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => init()); else init();
    document.addEventListener('page-nav:swap', (e) => init(e.target instanceof Element ? e.target : document));
})();

/* Changing the form never writes data; the server validates again on Save. */
document.addEventListener('DOMContentLoaded', () => {
    for (const form of document.querySelectorAll('form[data-wish-order]')) {
        const selects = [...form.querySelectorAll('[data-wish-slot]')];
        const notes = selects.map((_, index) => form.querySelector(`[data-wish-note="${index + 1}"]`));
        const empty = select => select.querySelector('option').value;
        const filled = select => select.value !== '' && select.value !== '0';
        let previous = selects.map(select => select.value);
        const dialog = document.createElement('dialog');
        dialog.className = 'wish-order-confirm border-0 rounded p-4 shadow';
        dialog.innerHTML = '<form method="dialog"><h3>Xác nhận bỏ nguyện vọng</h3><p></p>'
            + '<div class="d-flex justify-content-end gap-2"><button class="btn btn-outline-secondary" value="cancel" autofocus>Giữ nguyên</button>'
            + '<button class="btn btn-danger" value="confirm">Bỏ và dồn thứ tự</button></div></form>';
        dialog.setAttribute('aria-label', 'Xác nhận bỏ nguyện vọng');
        document.body.append(dialog);
        const confirmRemoval = index => new Promise(resolve => {
            dialog.querySelector('p').textContent = `Bỏ Nguyện vọng ${index + 1}? Các nguyện vọng còn lại sẽ được dồn về NV1 → NV2 → NV3. Bấm Lưu để ghi thay đổi.`;
            dialog.returnValue = 'cancel';
            dialog.addEventListener('close', () => resolve(dialog.returnValue === 'confirm'), {once: true});
            dialog.showModal();
        });

        selects.forEach((select, index) => select.addEventListener('change', async () => {
            const removed = previous[index] !== '' && previous[index] !== '0' && !filled(select);
            if (removed) {
                if (!await confirmRemoval(index)) {
                    select.value = previous[index];
                    form.dispatchEvent(new Event('wish-order:changed'));
                    return;
                }
                const remaining = selects.flatMap((item, i) => filled(item)
                    ? [{value: item.value, note: notes[i]?.value ?? ''}] : []);
                selects.forEach((item, i) => {
                    item.value = remaining[i]?.value ?? empty(item);
                    if (notes[i]) notes[i].value = remaining[i]?.note ?? '';
                });
            }
            previous = selects.map(item => item.value);
            form.dispatchEvent(new Event('wish-order:changed'));
        }));

        form.addEventListener('submit', event => {
            let gap = false;
            for (const select of selects) {
                if (!filled(select)) gap = true;
                else if (gap) {
                    event.preventDefault();
                    window.alert('Nguyện vọng phải liên tiếp từ NV1 đến NV2, NV3. Vui lòng điền nguyện vọng còn thiếu.');
                    return;
                }
            }
        });
    }
});

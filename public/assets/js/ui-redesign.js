document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.querySelector('[data-ui-sidebar-toggle]');
    toggle?.addEventListener('click', () => {
        const collapsed = document.body.classList.toggle('ui-sidebar-collapsed');
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.setAttribute('aria-label', collapsed ? 'Mở rộng menu' : 'Thu gọn menu');
        toggle.querySelector('i').className = collapsed ? 'ti ti-layout-sidebar-left-expand' : 'ti ti-layout-sidebar-left-collapse';
    });
});

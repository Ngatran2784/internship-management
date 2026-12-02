/**
 * Chức năng Ẩn/Hiện mật khẩu (Show/Hide Password)
 * Tương thích Tabler UI & Tabler Icons (ti-eye / ti-eye-off)
 * Áp dụng đồng bộ cho toàn bộ hệ thống quản lý thực tập & đồ án
 */
(function () {
    'use strict';

    function initPasswordToggles() {
        var buttons = document.querySelectorAll('[data-toggle-password], [data-toggle-target], .toggle-pw, .toggle-password-btn');
        buttons.forEach(function (btn) {
            var targetId = btn.getAttribute('data-toggle-password')
                        || btn.getAttribute('data-toggle-target')
                        || btn.getAttribute('data-target');

            var parent = btn.closest('.input-group, .input-icon, .mb-3');
            if (parent) {
                parent.classList.add('has-password-toggle');
                if (!targetId) {
                    var siblingInput = parent.querySelector('input[type="password"], input[type="text"]');
                    if (siblingInput) {
                        targetId = siblingInput.id;
                    }
                }
            }

            if (targetId) {
                var associatedInput = document.getElementById(targetId);
                if (associatedInput) {
                    associatedInput.classList.add('has-password-toggle-input');
                }
            }

            if (btn.dataset.pwToggleBound === 'true') {
                return;
            }
            btn.dataset.pwToggleBound = 'true';

            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();

                var currentTargetId = this.getAttribute('data-toggle-password')
                                   || this.getAttribute('data-toggle-target')
                                   || this.getAttribute('data-target');

                if (!currentTargetId) {
                    var p = this.closest('.input-group, .input-icon, .mb-3');
                    if (p) {
                        var inp = p.querySelector('input[type="password"], input[type="text"]');
                        if (inp) currentTargetId = inp.id;
                    }
                }

                if (!currentTargetId) return;

                var input = document.getElementById(currentTargetId);
                if (!input) return;

                var icon = this.querySelector('.ti') || this.querySelector('i');
                var isPassword = input.type === 'password';

                // Chuyển đổi trạng thái hiển thị
                input.type = isPassword ? 'text' : 'password';

                // Cập nhật icon Tabler
                if (icon) {
                    if (isPassword) {
                        icon.classList.remove('ti-eye');
                        icon.classList.add('ti-eye-off');
                    } else {
                        icon.classList.remove('ti-eye-off');
                        icon.classList.add('ti-eye');
                    }
                }

                // Cập nhật thuộc tính trợ năng và gợi ý
                var newAction = isPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu';
                this.setAttribute('title', newAction);
                this.setAttribute('aria-label', newAction);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPasswordToggles);
    } else {
        initPasswordToggles();
    }

    window.initPasswordToggles = initPasswordToggles;
})();

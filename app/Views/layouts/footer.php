        </main>
        <footer class="footer d-print-none py-3 mt-auto">
            <div class="container-xl text-center text-secondary small">
                Bản quyền &copy; <?= date('Y') ?> &bull; Hệ thống Quản lý Thực tập &amp; Đồ án
            </div>
        </footer>
    </div>
</div>
<script src="<?= $escape($baseUrl) ?>/assets/tabler/js/tabler.min.js"></script>
<script src="<?= $escape($baseUrl) ?>/assets/js/password-toggle.js"></script>
<script src="<?= $escape($baseUrl) ?>/assets/js/page-nav.js?v=20261213_1"></script>
<script src="<?= $escape($baseUrl) ?>/assets/js/tag-input.js?v=20261213_1"></script>
<?php foreach (($extraScripts ?? []) as $extraScript): ?>
<script src="<?= $escape($baseUrl . $extraScript) ?>"></script>
<?php endforeach; ?>
<?php if (!empty($useAppShell)): ?>
<script src="<?= $escape($baseUrl) ?>/assets/js/ui-redesign.js"></script>
<?php endif; ?>
</body>
</html>

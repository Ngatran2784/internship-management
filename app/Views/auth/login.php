<?php
/**
 * GIAO DIỆN ĐĂNG NHẬP (AUTH LOGIN)
 * Dự án: Hệ thống quản lý thực tập và đồ án sinh viên
 * Giao diện: Tabler Bootstrap 5 (Single Page Center)
 */

$baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
try {
    $systemName = \App\Models\SystemSetting::all()['system_name'];
} catch (\Throwable) {
    $systemName = \App\Models\SystemSetting::DEFAULTS['system_name'];
}
$pageTitle = 'Đăng nhập | ' . $systemName;
?>
<!doctype html>
<html lang="vi">
  <head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta http-equiv="X-UA-Compatible" content="ie=edge"/>
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    
    <link rel="icon" type="image/x-icon" href="<?= $baseUrl ?>/favicon.ico">
    <link rel="shortcut icon" type="image/png" href="<?= $baseUrl ?>/assets/images/vinhuni-logo.png">
    <!-- Tabler Core CSS & Icons -->
    <link href="<?= $baseUrl ?>/assets/tabler/css/tabler.min.css" rel="stylesheet"/>
    <link href="<?= $baseUrl ?>/assets/tabler/css/tabler-icons.min.css" rel="stylesheet"/>
    
    <style>
      @import url('https://rsms.me/inter/inter.css');
      :root {
      	--tblr-font-sans-serif: 'Inter Var', -apple-system, BlinkMacSystemFont, San Francisco, Segoe UI, Roboto, Helvetica Neue, sans-serif;
      }
      body {
      	font-feature-settings: "cv03", "cv04", "cv11";
      }

    </style>
    <link href="<?= $baseUrl ?>/assets/css/vinhuni-theme.css?v=20261130_v4" rel="stylesheet"/>
    <style>
      /* Đảm bảo nút ẩn/hiện mật khẩu luôn phẳng, không viền, không nền riêng */
      .toggle-password-btn,
      button.toggle-password-btn {
        background: transparent !important;
        background-color: transparent !important;
        border: 0 !important;
        outline: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        margin: 0 !important;
        color: #6c7a91 !important;
        cursor: pointer !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        transition: color 0.15s ease-in-out !important;
        -webkit-appearance: none !important;
        appearance: none !important;
      }
      .toggle-password-btn:hover,
      button.toggle-password-btn:hover {
        color: #002b66 !important;
        background: transparent !important;
      }
      .toggle-password-btn:hover i,
      button.toggle-password-btn:hover i {
        color: #002b66 !important;
      }
      .toggle-password-btn:focus-visible,
      button.toggle-password-btn:focus-visible {
        outline: none !important;
        box-shadow: 0 0 0 2px rgba(0, 43, 102, 0.25) !important;
        border-radius: 4px !important;
        color: #002b66 !important;
      }
      .toggle-password-btn i,
      button.toggle-password-btn i {
        font-size: 19px !important;
        width: 19px !important;
        height: 19px !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        stroke-width: 1.5 !important;
        color: inherit !important;
        transition: color 0.15s ease-in-out !important;
      }
    </style>
  </head>
  <body class="d-flex flex-column bg-light auth-page">
    <div class="page page-center py-2 py-sm-3">
      <div class="container container-tight">
        <!-- Logo & Nhận diện thương hiệu Trường Đại học Vinh -->
        <div class="auth-brand text-center mb-3">
          <a href="<?= $baseUrl ?>/" class="d-inline-flex flex-column align-items-center text-decoration-none text-reset">
            <img src="<?= $baseUrl ?>/assets/images/vinhuni-logo.png"
                 alt="Logo Trường Đại học Vinh"
                 class="vinhuni-logo-auth mb-2"
                 width="96" height="96">
            <span class="d-block text-uppercase fw-bold auth-school-name mb-1">
              TRƯỜNG ĐẠI HỌC VINH
            </span>
            <h1 class="auth-system-name fw-bold mb-1"><?= htmlspecialchars($systemName, ENT_QUOTES, 'UTF-8') ?></h1>
            <span class="auth-sub-title text-secondary small d-block">Cổng thông tin quản lý &amp; theo dõi tiến độ sinh viên</span>
          </a>
        </div>

        <!-- Khung Card Đăng nhập Tabler -->
        <div class="card card-md shadow-sm border-0 auth-card">
          <div class="card-body p-3 p-sm-4">
            <h2 class="h3 text-center mb-3 text-dark fw-bold">Đăng nhập tài khoản</h2>

            <!-- Khu vực thông báo lỗi (được escape an toàn chống XSS) -->
            <?php if (!empty($error)): ?>
              <div class="alert alert-danger alert-dismissible" role="alert">
                <div class="d-flex">
                  <div>
                    <i class="ti ti-alert-circle fs-2 me-2"></i>
                  </div>
                  <div>
                    <div class="text-danger fw-medium"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
                  </div>
                </div>
                <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
              </div>
            <?php endif; ?>

            <!-- Form Đăng nhập -->
            <form action="<?= $baseUrl ?>/login" method="POST" autocomplete="off" novalidate>
              <input type="hidden" name="_csrf" value="<?= htmlspecialchars((string)($csrfToken ?? (\App\Controllers\AuthController::csrfToken() ?? '')), ENT_QUOTES, 'UTF-8') ?>">
              <!-- Ô Tên đăng nhập / Mã định danh -->
              <div class="mb-3">
                <label class="form-label required" for="username">Tên đăng nhập hoặc Email</label>
                <div class="input-icon">
                  <span class="input-icon-addon">
                    <i class="ti ti-user text-secondary" style="font-size: 19px;"></i>
                  </span>
                  <input type="text" 
                         id="username" 
                         name="username" 
                         class="form-control" 
                         placeholder="Mã sinh viên / Mã giảng viên / Email" 
                         value="<?= isset($oldUsername) ? htmlspecialchars((string)$oldUsername, ENT_QUOTES, 'UTF-8') : '' ?>" 
                         required 
                         autofocus>
                </div>
              </div>

              <!-- Ô Mật khẩu -->
              <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center">
                  <label class="form-label required mb-0" for="password">Mật khẩu</label>
                  <a href="<?= $baseUrl ?>/forgot-password" class="small text-secondary" title="Liên hệ Quản trị viên hoặc đặt lại mật khẩu">Quên mật khẩu?</a>
                </div>
                <div class="input-icon mt-2">
                  <span class="input-icon-addon">
                    <i class="ti ti-lock text-secondary" style="font-size: 19px;"></i>
                  </span>
                  <input type="password" 
                         id="password" 
                         name="password" 
                         class="form-control" 
                         placeholder="Nhập mật khẩu truy cập" 
                         autocomplete="current-password"
                         required>
                  <span class="input-icon-addon cursor-pointer" style="pointer-events: auto;">
                    <button type="button" 
                            class="toggle-password-btn border-0 bg-transparent p-0 shadow-none" 
                            data-toggle-password="password" 
                            title="Hiện mật khẩu" 
                            aria-label="Hiện mật khẩu">
                      <i class="ti ti-eye"></i>
                    </button>
                  </span>
                </div>
              </div>

              <!-- Ghi nhớ đăng nhập -->
              <div class="mb-3">
                <label class="form-check">
                  <input type="checkbox" name="remember" class="form-check-input"/>
                  <span class="form-check-label text-secondary small">Ghi nhớ đăng nhập trên thiết bị này</span>
                </label>
              </div>

              <!-- Nút Đăng nhập -->
              <div class="form-footer mt-3">
                <button type="submit" class="btn btn-primary w-100 py-2 fs-4 fw-medium">
                  <i class="ti ti-login me-2"></i> Đăng nhập
                </button>
              </div>
            </form>
          </div>
        </div>

        <!-- Chân trang đăng nhập -->
        <div class="text-center text-secondary mt-3">
          <a href="<?= $baseUrl ?>/" class="text-secondary text-decoration-none small">
            <i class="ti ti-arrow-left me-1"></i> Quay về Bảng điều khiển tổng quan
          </a>
        </div>
      </div>
    </div>

    <!-- Tabler Bundle JavaScript -->
    <script src="<?= $baseUrl ?>/assets/tabler/js/tabler.min.js"></script>
    <script src="<?= $baseUrl ?>/assets/js/password-toggle.js"></script>
  </body>
</html>

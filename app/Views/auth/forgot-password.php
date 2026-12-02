<?php
/**
 * GIAO DIỆN QUÊN MẬT KHẨU (AUTH FORGOT PASSWORD)
 * Dự án: Hệ thống quản lý thực tập và đồ án sinh viên
 * Giao diện: Tabler Bootstrap 5 (Single Page Center)
 */

$baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$pageTitle = "Quên mật khẩu - Hệ thống quản lý thực tập và đồ án sinh viên";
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
            <h1 class="auth-system-name fw-bold mb-1">HỆ THỐNG QUẢN LÝ THỰC TẬP VÀ ĐỒ ÁN</h1>
            <span class="auth-sub-title text-secondary small d-block">Cổng thông tin quản lý &amp; theo dõi tiến độ sinh viên</span>
          </a>
        </div>

        <!-- Khung Card Quên mật khẩu Tabler -->
        <div class="card card-md shadow-sm border-0 auth-card">
          <div class="card-body p-3 p-sm-4">
            <h2 class="h3 text-center mb-2 text-dark fw-bold">Khôi phục mật khẩu</h2>
            <p class="text-secondary small text-center mb-3">
              Nhập địa chỉ email hoặc tên tài khoản của bạn để nhận hướng dẫn đặt lại mật khẩu truy cập.
            </p>

            <!-- Khu vực thông báo lỗi -->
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

            <!-- Khu vực thông báo thành công -->
            <?php if (!empty($success)): ?>
              <div class="alert alert-success alert-dismissible" role="alert">
                <div class="d-flex">
                  <div>
                    <i class="ti ti-check fs-2 me-2"></i>
                  </div>
                  <div>
                    <div class="text-success fw-medium"><?= htmlspecialchars((string)$success, ENT_QUOTES, 'UTF-8') ?></div>
                  </div>
                </div>
                <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
              </div>
            <?php endif; ?>

            <form action="<?= $baseUrl ?>/forgot-password" method="POST" autocomplete="off" novalidate>
              <input type="hidden" name="_csrf" value="<?= htmlspecialchars((string)($csrfToken ?? (\App\Controllers\AuthController::csrfToken() ?? '')), ENT_QUOTES, 'UTF-8') ?>">
              
              <div class="mb-3">
                <label class="form-label required" for="email">Tên đăng nhập hoặc Email</label>
                <div class="input-icon">
                  <span class="input-icon-addon">
                    <i class="ti ti-mail text-secondary" style="font-size: 19px;"></i>
                  </span>
                  <input type="text" 
                         id="email" 
                         name="email" 
                         class="form-control" 
                         placeholder="Mã sinh viên / Giảng viên / Email" 
                         required 
                         autofocus>
                </div>
              </div>

              <div class="form-footer mt-3">
                <button type="submit" class="btn btn-primary w-100 py-2 fs-4 fw-medium">
                  <i class="ti ti-send me-2"></i> Gửi yêu cầu đặt lại mật khẩu
                </button>
              </div>
            </form>
          </div>
        </div>

        <!-- Chân trang -->
        <div class="text-center text-secondary mt-3">
          <a href="<?= $baseUrl ?>/login" class="text-secondary text-decoration-none small">
            <i class="ti ti-arrow-left me-1"></i> Quay lại trang Đăng nhập
          </a>
        </div>
      </div>
    </div>

    <!-- Tabler Bundle JavaScript -->
    <script src="<?= $baseUrl ?>/assets/tabler/js/tabler.min.js"></script>
  </body>
</html>

<?php
/**
 * Phiếu đánh giá thực tập của doanh nghiệp tiếp nhận (form_type = 'enterprise').
 * Bộ tiêu chí riêng của đợt; không dùng chung với phiếu GVHD/GVPB.
 */
$formType = 'enterprise';
$formTitle = 'Phiếu đánh giá thực tập tại doanh nghiệp';
$actionPath = isset($actionPath) && is_string($actionPath) && $actionPath !== '' ? $actionPath : '/rubrics/enterprise';
$backPath = $backPath ?? '/assignments/enterprise-students';
$backLabel = 'Quay lại danh sách sinh viên tại doanh nghiệp';
$evaluatorLabel = 'Đại diện doanh nghiệp';
$activePage = 'enterprise-students';

require __DIR__ . '/_evaluation_form.php';

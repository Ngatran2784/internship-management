<?php
/**
 * Phiếu chấm điểm của Giảng viên phản biện (GVPB).
 * Dùng chung bố cục chuẩn với phiếu GVHD, tách biệt hoàn toàn form_type = 'reviewer'
 * và không tự ý fallback sang bộ tiêu chí GVHD hay hardcode tiêu chí.
 */
$formType = 'reviewer';
$formTitle = 'Phiếu chấm giảng viên phản biện';
$actionPath = isset($actionPath) && is_string($actionPath) && $actionPath !== '' ? $actionPath : null;
$editable = !empty($editable) && $actionPath !== null;
$backPath = $backPath ?? '/assignments/my-students';
$backLabel = $backLabel ?? 'Quay lại danh sách phản biện';
$evaluatorLabel = 'Giảng viên phản biện';
$activePage = 'reviewer-dossiers';

require __DIR__ . '/_evaluation_form.php';

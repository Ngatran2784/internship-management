<?php

namespace App\Core;

/**
 * Phân trang phía máy chủ cho các danh sách dựng từ mảng: cắt đúng một trang và vẽ thanh điều hướng Tabler.
 * Chuỗi truy vấn hiện có (bộ lọc, từ khóa) được giữ nguyên khi chuyển trang.
 */
final class Pager
{
    public const SIZES = [20, 50, 100];

    /**
     * @param array<int,mixed> $rows
     * @return array{rows:array<int,mixed>, total:int, page:int, pages:int, per_page:int, from:int, to:int}
     */
    public static function slice(array $rows, ?array $query = null): array
    {
        $query   ??= $_GET;
        $perPage = (int)($query['per_page'] ?? 20);
        $perPage = in_array($perPage, self::SIZES, true) ? $perPage : 20;
        $total   = count($rows);
        $pages   = max(1, (int)ceil($total / $perPage));
        $page    = min(max(1, (int)($query['page'] ?? 1)), $pages);
        $offset  = ($page - 1) * $perPage;
        $part    = array_slice($rows, $offset, $perPage);

        return [
            'rows' => array_values($part), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage,
            'from' => $total === 0 ? 0 : $offset + 1, 'to' => $offset + count($part),
        ];
    }

    /** Thanh phân trang kèm chọn số dòng; trả về chuỗi rỗng khi không có dữ liệu. */
    public static function footer(array $pager, string $path, ?array $query = null): string
    {
        if (($pager['total'] ?? 0) < 1) {
            return '';
        }
        $query ??= $_GET;
        unset($query['page']);
        $e   = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $url = static function (int $p, ?int $size = null) use ($path, $query, $pager): string {
            $q = $query;
            $size ??= (int)$pager['per_page'];
            if ($size !== 20) { $q['per_page'] = $size; } else { unset($q['per_page']); }
            if ($p > 1) { $q['page'] = $p; }
            return $path . ($q ? '?' . http_build_query($q) : '');
        };
        $page  = (int)$pager['page'];
        $pages = (int)$pager['pages'];

        $html = '<div class="card-footer d-flex flex-wrap align-items-center gap-2 py-2">'
              . '<p class="m-0 text-secondary small">Hiển thị <strong>' . (int)$pager['from'] . '</strong>–<strong>' . (int)$pager['to']
              . '</strong> trong <strong>' . number_format((int)$pager['total'], 0, ',', '.') . '</strong> bản ghi</p>'
              . '<span class="small text-secondary ms-2">Mỗi trang:';
        foreach (self::SIZES as $size) {
            $html .= ' <a class="' . ($size === (int)$pager['per_page'] ? 'fw-bold' : '') . '" href="' . $e($url(1, $size)) . '">' . $size . '</a>';
        }
        $html .= '</span>';
        if ($pages > 1) {
            $html .= '<ul class="pagination pagination-sm m-0 ms-auto" aria-label="Phân trang">'
                  . '<li class="page-item' . ($page <= 1 ? ' disabled' : '') . '"><a class="page-link" href="' . $e($url(max(1, $page - 1))) . '" aria-label="Trang trước"><i class="ti ti-chevron-left"></i></a></li>';
            $window = array_unique(array_filter([1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages],
                static fn(int $p): bool => $p >= 1 && $p <= $pages));
            sort($window);
            $prev = 0;
            foreach ($window as $p) {
                if ($p - $prev > 1) { $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>'; }
                $html .= '<li class="page-item' . ($p === $page ? ' active' : '') . '"><a class="page-link" href="' . $e($url($p)) . '">' . $p . '</a></li>';
                $prev = $p;
            }
            $html .= '<li class="page-item' . ($page >= $pages ? ' disabled' : '') . '"><a class="page-link" href="' . $e($url(min($pages, $page + 1))) . '" aria-label="Trang sau"><i class="ti ti-chevron-right"></i></a></li></ul>';
        }
        return $html . '</div>';
    }
}

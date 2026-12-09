<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Bộ lọc thống kê sai định dạng hoặc không tồn tại (HTTP 422). */
final class StatisticsFilterException extends DomainException
{
}

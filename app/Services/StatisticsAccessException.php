<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Người dùng yêu cầu dữ liệu ngoài phạm vi được xem (HTTP 403). */
final class StatisticsAccessException extends DomainException
{
}

<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use DateTimeImmutable;
use DateTimeZone;

/** Dates in the API are ISO-8601 in UTC (ADR-0002 §2). */
final class Iso8601
{
    public static function utc(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Instants as PostgreSQL reads them into timestamptz: UTC with offset and
 * microseconds, so no session time zone can shift them.
 */
final class Timestamp
{
    public static function of(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.uP');
    }

    public static function parse(string $stored): DateTimeImmutable
    {
        return (new DateTimeImmutable($stored))->setTimezone(new DateTimeZone('UTC'));
    }

    public static function ofNullable(?DateTimeImmutable $instant): ?string
    {
        return $instant === null ? null : self::of($instant);
    }

    public static function parseNullable(?string $stored): ?DateTimeImmutable
    {
        return $stored === null ? null : self::parse($stored);
    }
}

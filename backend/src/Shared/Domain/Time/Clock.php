<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Time;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The only source of "now" for Domain and Application (rule 5, ADR-0001 §7).
 *
 * A clock reads time in the clinic's time zone (RN-GER-003): "today", deadlines
 * and delays depend on it. The instant is the same in every zone; storage keeps
 * it in UTC (timestamptz).
 */
interface Clock
{
    /** Time zone used when a clinic has not chosen one (RN-GER-003). */
    public const string DEFAULT_TIME_ZONE = 'America/Sao_Paulo';

    /** Current instant, expressed in the clinic's time zone. */
    public function now(): DateTimeImmutable;

    /** Midnight that started the current day in the clinic's time zone. */
    public function today(): DateTimeImmutable;

    public function timeZone(): DateTimeZone;

    /** The same clock read in another time zone (e.g. a job that serves several clinics). */
    public function inTimeZone(DateTimeZone $timeZone): self;
}

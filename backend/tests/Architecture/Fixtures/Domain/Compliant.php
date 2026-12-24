<?php

/*
 * Fixture: a domain class that receives the Clock and keeps money as integer
 * cents. The self-test expects no violation here.
 */

final class Appointment
{
    public function __construct(
        private readonly Clock $clock,
        private readonly int $priceInCents,
    ) {}

    public function schedule(DateTimeZone $zone): DateTimeImmutable
    {
        $today = $this->clock->today();
        $now = $this->clock->now();
        $fixed = new DateTimeImmutable('2026-01-05 09:00', $zone);

        return $now > $fixed ? $now : $today;
    }
}

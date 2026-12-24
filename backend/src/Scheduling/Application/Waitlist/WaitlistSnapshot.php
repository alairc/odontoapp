<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use OdontoApp\Scheduling\Domain\WaitlistRequest;

/** The requests on the list and the contact of each patient (WaitlistBoard). */
final readonly class WaitlistSnapshot
{
    /**
     * @param  list<WaitlistRequest>  $requests
     * @param  array<string, array{name: string, phone: string|null}>  $contacts
     */
    public function __construct(
        public array $requests,
        public array $contacts,
    ) {}
}

<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Signups;

/** What the operator completes about the titular on the approval: the site asks only name, e-mail and mobile (RN-ASS-020). */
final readonly class TitularProfile
{
    public function __construct(
        public string $kind,
        public ?string $agendaColor = null,
        public ?string $croNumber = null,
        public ?string $croState = null,
    ) {}
}

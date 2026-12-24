<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ListProfessionals;

/** A professional of the clinic, as the pickers of the other screens show it. */
final readonly class ProfessionalView
{
    public function __construct(
        public string $userId,
        public string $name,
        public ?string $agendaColor,
    ) {}
}

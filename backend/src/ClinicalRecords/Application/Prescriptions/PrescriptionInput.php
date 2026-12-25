<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

/** What the user typed for a prescription draft (RN-PRO-042), as it came. */
final readonly class PrescriptionInput
{
    /**
     * @param  list<PrescriptionItemInput>  $items
     */
    public function __construct(
        public ?string $professionalId,
        public array $items,
        public ?string $guidance,
    ) {}
}

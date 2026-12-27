<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Prescriptions;

use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;

/**
 * A line of a prescription (RN-PRO-042): the medicine, its concentration,
 * presentation and posology, and the use, which decides the section it
 * prints in. It is a copy: changing or deleting the template later does not
 * touch it (RN-PRO-040).
 */
final readonly class PrescriptionItem
{
    public function __construct(
        public PrescriptionText $medication,
        public ?PrescriptionText $concentration,
        public ?PrescriptionText $presentation,
        public ?PrescriptionText $posology,
        public PrescriptionUse $use,
    ) {}

    /**
     * The item a template gives (D-085): the medicine is the template's name
     * and the description goes into the posology, on a line below.
     */
    public static function fromTemplate(PrescriptionTemplate $template): self
    {
        return new self(
            $template->name(),
            $template->concentration(),
            $template->presentation(),
            PrescriptionText::joined($template->posology(), $template->description()),
            $template->use(),
        );
    }

    /**
     * @return array{medication: string, concentration: string|null, presentation: string|null, posology: string|null, use: string}
     */
    public function toArray(): array
    {
        return [
            'medication' => $this->medication->value,
            'concentration' => $this->concentration?->value,
            'presentation' => $this->presentation?->value,
            'posology' => $this->posology?->value,
            'use' => $this->use->value,
        ];
    }
}

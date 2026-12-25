<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionItem;

/**
 * A prescription item as it prints (RN-PRO-042): one line with the medicine,
 * its concentration and presentation ("Dipirona 500 mg, Comprimido"), and the
 * posology below it, with its line breaks.
 */
final readonly class PrintedItem
{
    public function __construct(
        public string $line,
        public ?string $posology,
    ) {}

    public static function of(PrescriptionItem $item): self
    {
        $line = $item->medication->value
            .($item->concentration === null ? '' : ' '.$item->concentration->value)
            .($item->presentation === null ? '' : ', '.$item->presentation->value);

        return new self($line, $item->posology?->value);
    }
}

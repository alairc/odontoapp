<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Documents;

/** An item of the printed plan (RN-PLA-022): values as "R$ 1.234,56". */
final readonly class QuoteLine
{
    /**
     * @param  string  $place  "Dentes 26, 27 · faces O/I, M", "Arcada superior" or "—"
     */
    public function __construct(
        public string $description,
        public string $place,
        public int $quantity,
        public string $unitPrice,
        public string $total,
        public bool $cancelled,
    ) {}
}

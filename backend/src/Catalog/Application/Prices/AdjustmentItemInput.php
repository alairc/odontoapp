<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Prices;

/** A line of the adjustment to confirm, as the preview gave it and the user changed it (RN-CAT-018). */
final readonly class AdjustmentItemInput
{
    public function __construct(
        public ?string $procedureId,
        public ?int $beforeCents,
        public ?int $afterCents,
    ) {}
}

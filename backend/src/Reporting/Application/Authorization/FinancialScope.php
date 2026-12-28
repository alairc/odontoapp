<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Authorization;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Whose financial numbers are asked for (RN-REL-003): the plans of one
 * responsible, or of the whole clinic when null.
 */
final readonly class FinancialScope
{
    public function __construct(public ?Uuid $responsibleId) {}
}

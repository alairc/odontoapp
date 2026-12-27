<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\Procedures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the procedure list looks for (RN-CAT-019): a text in the name (accents
 * and case ignored), the code or the TUSS code; a group; and whether the
 * inactive ones come too; and the price table whose prices come along. The
 * removed ones never come (RN-CAT-016).
 */
final readonly class ProcedureFilter
{
    public const int TEXT_MAX_LENGTH = 100;

    public string $text;

    public function __construct(
        ?string $text = null,
        public ?Uuid $groupId = null,
        public bool $withInactive = false,
        public ?Uuid $tableId = null,
    ) {
        $this->text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text ?? '')), 0, self::TEXT_MAX_LENGTH);
    }
}

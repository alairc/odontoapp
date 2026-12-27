<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Key of a stored object: `<clinic_id>/<area>/<uuid>` (ADR-0007 §5). It starts
 * with the clinic and never carries the original file name, which stays in the
 * database. A malformed key is a programming error.
 */
final readonly class StorageKey
{
    public string $value;

    public function __construct(Uuid $clinicId, string $area, Uuid $objectId)
    {
        if (preg_match('/^[a-z][a-z0-9-]*(\/[a-z][a-z0-9-]*)*$/D', $area) !== 1) {
            throw new InvalidArgumentException("Storage area \"{$area}\" must be lowercase words separated by slashes.");
        }

        $this->value = "{$clinicId->value}/{$area}/{$objectId->value}";
    }

    public function __toString(): string
    {
        return $this->value;
    }
}

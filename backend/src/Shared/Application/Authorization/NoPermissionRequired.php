<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Authorization;

use Attribute;
use InvalidArgumentException;

/**
 * The use case asks for no permission of the catalog (ADR-0015, Conformidade),
 * and says why: public by design, the user's own data, a prerogative checked
 * inside the use case, or an operator action of the backoffice.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class NoPermissionRequired
{
    public function __construct(public string $reason)
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Say why the use case needs no permission.');
        }
    }
}

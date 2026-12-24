<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Error;

/**
 * One broken rule, as it goes to violations[] in problem+json (ADR-0002 §3).
 * The field is a dotted path in the input ("cpf", "items.0.tooth"), or null
 * when the rule is not about one field.
 */
final readonly class Violation
{
    public function __construct(
        public string $code,
        public string $message,
        public ?string $field = null,
    ) {
        ErrorCode::assertValid($code, $message);
    }

    /**
     * The same violation, placed under a parent field: "street" under "address" is "address.street".
     */
    public function under(string $parent): self
    {
        return new self($this->code, $this->message, $this->field === null ? $parent : "{$parent}.{$this->field}");
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Error;

use InvalidArgumentException;

/**
 * Why an operation was refused, as it goes to reasons[] in problem+json
 * (ADR-0002 §3): a stable code, a message in pt-BR and machine-readable
 * details, such as the permission that is missing (RN-IAM-020).
 *
 *     { "code": "MISSING_PERMISSION", "message": "…", "missing_permission": "plans.delete_any" }
 */
final readonly class Reason
{
    /** Detail keys may not hide the code or the message. */
    private const array RESERVED = ['code', 'message'];

    /**
     * @param  array<string, string>  $details  snake_case key => value
     */
    public function __construct(
        public string $code,
        public string $message,
        public array $details = [],
    ) {
        ErrorCode::assertValid($code, $message);

        foreach (array_keys($details) as $key) {
            if (in_array($key, self::RESERVED, true) || preg_match('/^[a-z][a-z0-9_]*$/D', $key) !== 1) {
                throw new InvalidArgumentException("Invalid reason detail key: {$key}");
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return ['code' => $this->code, 'message' => $this->message, ...$this->details];
    }
}

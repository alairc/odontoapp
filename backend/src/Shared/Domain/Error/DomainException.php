<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Error;

use DomainException as PhpDomainException;
use Throwable;

/**
 * The only exception the domain throws for a refused operation (ADR-0002 §3):
 * a stable code, a message in pt-BR for the user, the kind (which the edge maps
 * to HTTP), every violation at once and the reasons of a refusal.
 *
 * Modules may extend it to name a recurring error, keeping the same fields.
 */
class DomainException extends PhpDomainException
{
    /**
     * @param  list<Violation>  $violations
     * @param  list<Reason>  $reasons
     */
    public function __construct(
        public readonly ErrorKind $kind,
        public readonly string $errorCode,
        string $message,
        public readonly array $violations = [],
        ?Throwable $previous = null,
        public readonly array $reasons = [],
    ) {
        ErrorCode::assertValid($errorCode, $message);

        parent::__construct($message, 0, $previous);
    }

    public static function businessRule(string $code, string $message, Violation ...$violations): self
    {
        return new self(ErrorKind::BusinessRule, $code, $message, array_values($violations));
    }

    public static function notAllowed(string $code, string $message, Reason ...$reasons): self
    {
        return new self(ErrorKind::NotAllowed, $code, $message, [], null, array_values($reasons));
    }

    public static function notFound(string $code, string $message): self
    {
        return new self(ErrorKind::NotFound, $code, $message);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self(ErrorKind::Conflict, $code, $message);
    }

    public static function paymentRequired(string $code, string $message): self
    {
        return new self(ErrorKind::PaymentRequired, $code, $message);
    }

    public static function unavailable(string $code, string $message, ?Throwable $previous = null): self
    {
        return new self(ErrorKind::Unavailable, $code, $message, [], $previous);
    }
}

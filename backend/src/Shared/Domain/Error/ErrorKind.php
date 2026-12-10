<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Error;

/**
 * Kind of a domain error (ADR-0002 §3). The edge (problem+json, phase 1 step 6)
 * turns it into the HTTP status; the domain never deals with HTTP otherwise.
 */
enum ErrorKind
{
    /** A business rule refused the operation (APPOINTMENT_CONFLICT, CPF_INVALID). */
    case BusinessRule;

    /** The user lacks a permission (RN-IAM-020). */
    case NotAllowed;

    /** The resource does not exist, or belongs to another account (RN-IAM-001). */
    case NotFound;

    /** Stale version, duplicate or repeated idempotency key. */
    case Conflict;

    /** The account is delinquent (RN-ASS-062). */
    case PaymentRequired;

    /** An external dependency is down. */
    case Unavailable;

    /** HTTP status of ADR-0002 §3. */
    public function httpStatus(): int
    {
        return match ($this) {
            self::BusinessRule => 422,
            self::NotAllowed => 403,
            self::NotFound => 404,
            self::Conflict => 409,
            self::PaymentRequired => 402,
            self::Unavailable => 503,
        };
    }
}

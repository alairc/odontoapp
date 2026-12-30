<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Limits;

/**
 * The limits of the current clinic, for the modules that apply them: each one
 * asks here and counts its own use (ADR-0013 §4, RN-ASS-007 to RN-ASS-009).
 */
interface ClinicLimits
{
    /** Null when the account has no plan yet: each module keeps what it had before (D-094). */
    public function current(): ?AccountLimits;
}

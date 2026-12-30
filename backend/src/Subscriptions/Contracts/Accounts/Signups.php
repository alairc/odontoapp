<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The sign-ups of the site as the backoffice analyses them (RN-BKO-019, RN-ASS-030 to RN-ASS-032). */
interface Signups
{
    /** @return list<SignupRecord> the ones in analysis, the oldest first */
    public function pending(): array;

    /** The size of the queue, without reading the requests. */
    public function queue(): SignupQueue;

    /** One in analysis; null when unknown or already decided. */
    public function findPending(Uuid $signupId): ?SignupRecord;

    /**
     * Marks the request as the origin of an account just registered. Called in
     * the transaction that registers it, so there is never one without the other.
     *
     * @throws DomainException OPERATOR_REQUIRED, SIGNUP_NOT_FOUND or SIGNUP_EXPIRED
     */
    public function approve(Uuid $signupId, Uuid $accountId): void;

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, SIGNUP_NOT_FOUND or SIGNUP_EXPIRED
     */
    public function reject(Uuid $signupId, string $reason): void;
}

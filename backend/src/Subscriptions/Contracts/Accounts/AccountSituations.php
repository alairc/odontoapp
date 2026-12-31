<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The situation of the accounts as the backoffice manages it (RN-BKO-023,
 * RN-ASS-066). Writes are use cases that ask for the operator; reads cross
 * accounts through views that only the backoffice role may read (T-100).
 */
interface AccountSituations
{
    /**
     * For a list: the days follow the calendar of Brasília (T-368).
     *
     * @param  list<Uuid>  $clinicIds
     * @return array<string, AccountSituationRecord> one for each clinic_id asked, with or without plan
     */
    public function of(array $clinicIds): array;

    /** One account, in its own calendar. */
    public function find(Uuid $clinicId): AccountSituationRecord;

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND or ACCOUNT_ALREADY_SUSPENDED
     */
    public function suspend(Uuid $clinicId, string $reason): void;

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND or ACCOUNT_NOT_SUSPENDED
     */
    public function reactivate(Uuid $clinicId, string $reason): void;
}

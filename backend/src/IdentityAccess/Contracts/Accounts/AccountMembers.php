<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The people of the accounts as the backoffice manages them (ADR-0016 §6,
 * RN-BKO-020, RN-BKO-021, RN-BKO-025). Writes are use cases of IdentityAccess
 * that ask for the operator; the reads across accounts use a view only the
 * backoffice role may read (T-100).
 */
interface AccountMembers
{
    /**
     * Checks the titular before the account is created: every broken field, and
     * the e-mail free on the whole platform (RN-IAM-011).
     *
     * @throws DomainException VALIDATION_FAILED or EMAIL_IN_USE
     */
    public function checkTitular(TitularData $titular): void;

    /**
     * Invites the titular; a pending invitation of the titular stops working.
     *
     * @param  TitularWelcome|null  $welcome  an approved sign-up: the e-mail is the welcome of RN-ASS-031, with the same link
     * @return bool false when the e-mail did not go out: the invitation is valid, and inviting again sends another (RN-NOT-006)
     *
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, CLINIC_NOT_FOUND, TITULAR_ALREADY_EXISTS or EMAIL_IN_USE
     */
    public function inviteTitular(Uuid $clinicId, TitularData $titular, ?TitularWelcome $welcome = null): bool;

    /**
     * Makes another user of the account its titular (RN-BKO-025, RN-IAM-014).
     *
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, REASON_REQUIRED, CLINIC_NOT_FOUND,
     *                         USER_NOT_FOUND, TITULAR_NOT_FOUND or TITULAR_UNCHANGED
     */
    public function changeTitular(Uuid $clinicId, Uuid $newTitular, string $reason): void;

    /**
     * The titular of each account; an account without users nor invitations is NONE with 0 users.
     *
     * @param  list<Uuid>  $clinicIds
     * @return array<string, AccountTitular> by clinic_id
     */
    public function titulars(array $clinicIds): array;

    /**
     * The accounts whose titular, or pending invitation of the titular, has an
     * e-mail containing the term (case ignored).
     *
     * @return list<Uuid>
     */
    public function clinicsByTitularEmail(string $term): array;

    /**
     * The users of an account, the titular first, then by name.
     *
     * @return list<AccountMember>
     *
     * @throws DomainException OPERATOR_REQUIRED or CLINIC_NOT_FOUND
     */
    public function members(Uuid $clinicId): array;
}

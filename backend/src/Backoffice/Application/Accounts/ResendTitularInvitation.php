<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularData;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Invites the titular again, with the name and e-mail corrected if needed
 * (RN-BKO-021, Q6): the earlier invitation stops working (INVITATION_REVOKED).
 * After the titular accepted, there is nothing to resend.
 */
#[RequiresOperator]
final readonly class ResendTitularInvitation
{
    public function __construct(
        private AccountMembers $members,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @return bool false when the e-mail did not go out (RN-NOT-006)
     *
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, CLINIC_NOT_FOUND, TITULAR_ALREADY_EXISTS or EMAIL_IN_USE
     */
    public function handle(Uuid $clinicId, TitularData $titular, string $ip): bool
    {
        $operator = $this->operators->operatorId();

        $emailed = $this->members->inviteTitular($clinicId, $titular);
        $this->audit->record('backoffice.titular_invited', $operator, $ip, $clinicId, metadata: ['resent' => true]);

        return $emailed;
    }
}

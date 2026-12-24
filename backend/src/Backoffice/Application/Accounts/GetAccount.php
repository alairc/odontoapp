<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** One account, with its titular and users (RN-BKO-021, RN-BKO-022). */
#[RequiresOperator]
final readonly class GetAccount
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountMembers $members,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED or CLINIC_NOT_FOUND
     */
    public function handle(Uuid $clinicId): AccountDetails
    {
        $this->operators->operatorId();

        $account = $this->accounts->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $titular = $this->members->titulars([$clinicId])[$clinicId->value]
            ?? new AccountTitular($clinicId, 0, AccountTitular::NONE);

        return new AccountDetails($account, $titular, $this->members->members($clinicId));
    }
}

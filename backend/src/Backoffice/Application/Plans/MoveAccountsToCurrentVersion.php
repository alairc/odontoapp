<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;

/**
 * Moves the accounts chosen to the current version of a plan (RN-ASS-005). Each
 * titular receives an e-mail. An account that already left the older versions,
 * moved by another operator, is passed over.
 */
#[RequiresOperator]
final readonly class MoveAccountsToCurrentVersion
{
    public function __construct(
        private AccountSubscriptions $subscriptions,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @param  list<string>  $clinicIds
     * @return int how many accounts moved
     *
     * @throws DomainException OPERATOR_REQUIRED or ACCOUNTS_REQUIRED
     */
    public function handle(Uuid $planId, array $clinicIds, string $ip): int
    {
        $operator = $this->operators->operatorId();

        if ($clinicIds === []) {
            throw DomainException::businessRule('ACCOUNTS_REQUIRED', 'Escolha ao menos uma conta.', new Violation('ACCOUNTS_REQUIRED', 'Escolha ao menos uma conta.', 'accounts'));
        }

        $moved = array_values(array_filter(
            $this->subscriptions->outdated($planId),
            static fn (Uuid $clinicId): bool => in_array($clinicId->value, $clinicIds, true),
        ));

        foreach ($moved as $clinicId) {
            $this->subscriptions->moveToCurrentVersion($clinicId);
            $this->audit->record('backoffice.account_version_changed', $operator, $ip, $clinicId, metadata: ['plan_id' => $planId->value]);
        }

        return count($moved);
    }
}

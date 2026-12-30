<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;

/** Extends the trial of an account, with a reason (RN-ASS-043, RN-BKO-029). */
#[RequiresOperator]
final readonly class ExtendAccountTrial
{
    public function __construct(
        private AccountSubscriptions $subscriptions,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @param  string  $endsOn  the new last day, Y-m-d
     *
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, TRIAL_END_INVALID, TRIAL_END_NOT_LATER,
     *                         TRIAL_ENDED, CLINIC_NOT_FOUND, SUBSCRIPTION_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Uuid $clinicId, string $endsOn, string $reason, string $ip): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);

        $this->subscriptions->extendTrial($clinicId, $endsOn, $reason);
        $this->audit->record('backoffice.account_trial_extended', $operator, $ip, $clinicId, $reason, ['trial_ends_on' => $endsOn]);
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Receivables\Domain\ValueObject\AccountCancellation;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Messaging\IntegrationEventConsumer;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use UnexpectedValueException;

/**
 * On treatment_plans.plan_cancelled.v1, cancels the installments not settled
 * and keeps the paid ones (RN-PLA-040), with the refund and the retention
 * (RN-PLA-041). The InboxGuard runs it once per event; an account already
 * cancelled is left as it is (rule 6). The account is opened by the approval,
 * published before: without it, the message fails and is tried again.
 */
#[NoPermissionRequired(reason: 'Runs for the system on a cancellation already authorized by TreatmentPlans (RN-PLA-040).')]
final readonly class CancelPlanAccount implements IntegrationEventConsumer
{
    private const string EVENT = 'treatment_plans.plan_cancelled.v1';

    public function __construct(
        private PlanAccountRepository $accounts,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    public function handle(IntegrationMessage $message): void
    {
        $payload = $message->payload;
        $planId = new Uuid(self::text($payload, 'plan_id'));
        $account = $this->accounts->find($planId) ?? throw new UnexpectedValueException("No account yet for the plan {$planId->value} in ".self::EVENT.'.');
        if ($account->cancellation() !== null) {
            return;
        }

        $by = new Uuid(self::text($payload, 'cancelled_by'));
        $cancelled = $account->cancel(new AccountCancellation(
            $this->date(self::text($payload, 'cancelled_on')),
            $by,
            new Money(self::number($payload, 'refund_cents')),
            new Money(self::number($payload, 'retained_cents')),
        ));

        $this->accounts->save($account);
        $this->audit->record(new AuditEntry('receivables.account_cancelled', 'receivables.plan_account', $planId, $by, [
            'patient_id' => $account->patientId()->value,
            'cancelled_installments' => implode(',', array_map(static fn (Installment $installment): int => $installment->number, $cancelled)),
            'paid_cents' => $account->paid()->cents,
            'refund_cents' => self::number($payload, 'refund_cents'),
            'retained_cents' => self::number($payload, 'retained_cents'),
        ]));
    }

    private function date(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->clock->timeZone());

        if ($parsed === false) {
            throw new UnexpectedValueException("Invalid date {$date} in ".self::EVENT.'.');
        }

        return $parsed;
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function text(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : throw new UnexpectedValueException("Missing {$key} in ".self::EVENT.'.');
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function number(array $data, string $key): int
    {
        return is_int($data[$key] ?? null) ? $data[$key] : throw new UnexpectedValueException("Missing {$key} in ".self::EVENT.'.');
    }
}

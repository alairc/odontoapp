<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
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
 * On treatment_plans.plan_amended.v1, takes the plan's new value into the
 * installments not paid, or into a new one (RN-PLA-030, RN-PLA-033); paid
 * installments never change (CA-PLA-002). The amendment was checked against
 * the account when made; a payment that came in since never makes it fail
 * (T-292), and a new installment then falls due on the amendment day unless
 * another was given. The InboxGuard runs it once per event; the value already
 * taken changes nothing (rule 6). A cancelled account is left as it is.
 */
#[NoPermissionRequired(reason: 'Runs for the system on an amendment already authorized by TreatmentPlans (RN-PLA-031).')]
final readonly class AmendPlanAccount implements IntegrationEventConsumer
{
    private const string EVENT = 'treatment_plans.plan_amended.v1';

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
        $total = self::number($payload, 'total_cents');

        if ($account->cancellation() !== null || $account->total()->cents === $total) {
            return;
        }

        $previous = $account->total()->cents;
        $method = $payload['new_installment_payment_method'] ?? null;
        $account->amend(
            new Money($total),
            $this->date(is_string($payload['new_installment_due_date'] ?? null) ? $payload['new_installment_due_date'] : self::text($payload, 'amended_on')),
            is_string($method) ? PaymentMethod::from($method) : null,
            fn (): Uuid => Uuid::generate($this->clock),
            strict: false,
        );
        $this->accounts->save($account);

        $this->audit->record(new AuditEntry('receivables.account_amended', 'receivables.plan_account', $planId, new Uuid(self::text($payload, 'amended_by')), [
            'patient_id' => $account->patientId()->value,
            'previous_total_cents' => $previous,
            'total_cents' => $total,
            'paid_cents' => $account->paid()->cents,
            'installments_count' => count($account->installments()),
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

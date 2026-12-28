<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Application\Payments\PaymentEvents;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Messaging\IntegrationEventConsumer;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use UnexpectedValueException;

/**
 * On treatment_plans.plan_approved.v1, opens the plan's account with the
 * installments confirmed on approval (RN-PLA-021, RN-FIN-001 to RN-FIN-006),
 * the first one paid when there was a down payment (RN-FIN-004), which also
 * goes out as receivables.installment_paid.v1 (RN-FIN-015). The
 * InboxGuard runs it once per event (CA-FIN-004); a plan that already has its
 * account is left as it is.
 */
#[NoPermissionRequired(reason: 'Runs for the system on a plan approval already authorized by TreatmentPlans (RN-PLA-021).')]
final readonly class OpenPlanAccount implements IntegrationEventConsumer
{
    public function __construct(
        private PlanAccountRepository $accounts,
        private AuditTrail $audit,
        private EventPublisher $events,
        private PaymentEvents $paymentEvents,
        private Clock $clock,
    ) {}

    public function handle(IntegrationMessage $message): void
    {
        $payload = $message->payload;
        $planId = new Uuid(self::text($payload, 'plan_id'));

        if ($this->accounts->find($planId) !== null) {
            return;
        }

        $lines = [];

        foreach (self::list($payload, 'installments') as $installment) {
            if (! is_array($installment)) {
                throw new UnexpectedValueException('Invalid installment in treatment_plans.plan_approved.v1.');
            }

            $lines[] = new InstallmentLine(
                new Money(self::number($installment, 'amount_cents')),
                $this->date(self::text($installment, 'due_date')),
                PaymentMethod::from(self::text($installment, 'payment_method')),
            );
        }

        $approvedBy = new Uuid(self::text($payload, 'approved_by'));
        $downPayment = self::flag($payload, 'down_payment');
        $account = PlanAccount::open(
            $planId,
            $message->clinicId,
            new Uuid(self::text($payload, 'patient_id')),
            self::text($payload, 'number'),
            new Uuid(self::text($payload, 'responsible_id')),
            new Uuid(self::text($payload, 'price_table_id')),
            new Money(self::number($payload, 'total_cents')),
            $this->date(self::text($payload, 'approved_on')),
            $approvedBy,
            $lines,
            $downPayment,
            fn (): Uuid => Uuid::generate($this->clock),
            $this->clock->now(),
        );
        $this->accounts->save($account);

        if ($downPayment) {
            $first = $account->installments()[0];
            $this->audit->record(new AuditEntry('receivables.down_payment_recorded', 'receivables.installment', $first->id, $approvedBy, [
                'plan_id' => $planId->value,
                'amount_cents' => $first->line->amount->cents,
                'payment_method' => $first->line->method->value,
            ]));
            $this->events->publish($this->paymentEvents->paid($account, $first, $first->payments[0]));
        }
    }

    private function date(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->clock->timeZone());

        if ($parsed === false) {
            throw new UnexpectedValueException("Invalid date {$date} in treatment_plans.plan_approved.v1.");
        }

        return $parsed;
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function text(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : throw new UnexpectedValueException("Missing {$key} in treatment_plans.plan_approved.v1.");
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function flag(array $data, string $key): bool
    {
        return is_bool($data[$key] ?? null) ? $data[$key] : throw new UnexpectedValueException("Missing {$key} in treatment_plans.plan_approved.v1.");
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function list(array $data, string $key): array
    {
        return is_array($data[$key] ?? null) ? $data[$key] : throw new UnexpectedValueException("Missing {$key} in treatment_plans.plan_approved.v1.");
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function number(array $data, string $key): int
    {
        return is_int($data[$key] ?? null) ? $data[$key] : throw new UnexpectedValueException("Missing {$key} in treatment_plans.plan_approved.v1.");
    }
}

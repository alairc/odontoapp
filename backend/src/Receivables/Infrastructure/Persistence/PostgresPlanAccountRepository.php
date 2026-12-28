<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Receivables\Domain\ValueObject\AccountCancellation;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Receivables\Domain\ValueObject\PaymentReversal;
use OdontoApp\Receivables\Domain\ValueObject\ReversalReason;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;
use UnexpectedValueException;

/**
 * receivables.plan_accounts, installments and payments under RLS: another
 * clinic's account is never found (ADR-0004).
 */
final readonly class PostgresPlanAccountRepository implements PlanAccountRepository
{
    public const string ACCOUNTS = 'receivables.plan_accounts';

    public const string INSTALLMENTS = 'receivables.installments';

    public const string PAYMENTS = 'receivables.payments';

    public function __construct(private DatabaseManager $db, private Clock $clock) {}

    public function find(Uuid $planId): ?PlanAccount
    {
        $row = $this->db->connection()->table(self::ACCOUNTS)->where('plan_id', $planId->value)->first();

        return $row instanceof stdClass ? ($this->restoreAll([$row])[0] ?? null) : null;
    }

    public function ofPatient(Uuid $patientId): array
    {
        $rows = $this->db->connection()->table(self::ACCOUNTS)
            ->where('patient_id', $patientId->value)
            ->orderBy('approved_on')
            ->orderBy('plan_number')
            ->get()
            ->all();

        /** @var list<stdClass> $rows */
        return $this->restoreAll($rows);
    }

    /**
     * @param  list<stdClass>  $rows
     * @return list<PlanAccount>
     */
    private function restoreAll(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $connection = $this->db->connection();
        $planIds = array_map(static fn (stdClass $row): string => (string) $row->plan_id, $rows);
        $installmentRows = $connection->table(self::INSTALLMENTS)->whereIn('plan_id', $planIds)->orderBy('number')->get();
        $ids = [];

        foreach ($installmentRows as $installment) {
            /** @var stdClass $installment */
            $ids[] = (string) $installment->installment_id;
        }

        $payments = [];

        foreach ($connection->table(self::PAYMENTS)->whereIn('installment_id', $ids)->orderBy('recorded_at')->orderBy('payment_id')->get() as $payment) {
            /** @var stdClass $payment */
            $payments[(string) $payment->installment_id][] = new Payment(
                new Uuid((string) $payment->payment_id),
                new Money((int) $payment->amount_cents),
                $this->date((string) $payment->paid_on),
                PaymentMethod::from((string) $payment->payment_method),
                new Uuid((string) $payment->recorded_by),
                Timestamp::parse((string) $payment->recorded_at),
                $payment->reversed_by === null ? null : new PaymentReversal(
                    new Uuid((string) $payment->reversed_by),
                    Timestamp::parse((string) $payment->reversed_at),
                    new ReversalReason((string) $payment->reversal_reason),
                ),
            );
        }

        $installments = [];

        foreach ($installmentRows as $installment) {
            /** @var stdClass $installment */
            $installments[(string) $installment->plan_id][] = new Installment(
                new Uuid((string) $installment->installment_id),
                (int) $installment->number,
                new InstallmentLine(new Money((int) $installment->amount_cents), $this->date((string) $installment->due_date), PaymentMethod::from((string) $installment->payment_method)),
                (bool) $installment->invoice_issued,
                $payments[(string) $installment->installment_id] ?? [],
                (bool) $installment->cancelled,
            );
        }

        return array_map(fn (stdClass $row): PlanAccount => PlanAccount::restore(
            new Uuid((string) $row->plan_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            (string) $row->plan_number,
            new Uuid((string) $row->responsible_id),
            new Uuid((string) $row->price_table_id),
            new Money((int) $row->total_cents),
            $this->date((string) $row->approved_on),
            new Uuid((string) $row->approved_by),
            $installments[(string) $row->plan_id] ?? [],
            Timestamp::parse((string) $row->opened_at),
            $row->cancelled_on === null ? null : new AccountCancellation(
                $this->date((string) $row->cancelled_on),
                new Uuid((string) $row->cancelled_by),
                new Money((int) $row->refund_cents),
                new Money((int) $row->retained_cents),
            ),
            (int) $row->version,
        ), $rows);
    }

    public function save(PlanAccount $account): void
    {
        $connection = $this->db->connection();
        $clinic = $account->clinicId()->value;
        $cancellation = $account->cancellation();
        $changing = [
            'total_cents' => $account->total()->cents,
            'cancelled_on' => $cancellation?->cancelledOn->format('Y-m-d'),
            'cancelled_by' => $cancellation?->by->value,
            'refund_cents' => $cancellation?->refund->cents,
            'retained_cents' => $cancellation?->retained->cents,
        ];

        if ($account->version() === 0) {
            $connection->table(self::ACCOUNTS)->insert([
                'plan_id' => $account->id()->value,
                'clinic_id' => $clinic,
                'patient_id' => $account->patientId()->value,
                'plan_number' => $account->planNumber(),
                'responsible_id' => $account->responsibleId()->value,
                'price_table_id' => $account->priceTableId()->value,
                ...$changing,
                'approved_on' => $account->approvedOn()->format('Y-m-d'),
                'approved_by' => $account->approvedBy()->value,
                'opened_at' => Timestamp::of($account->openedAt()),
                'version' => 1,
            ]);
        } else {
            $updated = $connection->table(self::ACCOUNTS)
                ->where('plan_id', $account->id()->value)
                ->where('version', $account->version())
                ->update([...$changing, 'version' => $account->version() + 1]);

            if ($updated !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
            }
        }

        $installments = [];
        $payments = [];

        foreach ($account->installments() as $installment) {
            $installments[] = [
                'installment_id' => $installment->id->value,
                'clinic_id' => $clinic,
                'plan_id' => $account->id()->value,
                'number' => $installment->number,
                'amount_cents' => $installment->line->amount->cents,
                'due_date' => $installment->line->dueDate->format('Y-m-d'),
                'payment_method' => $installment->line->method->value,
                'invoice_issued' => $installment->invoiceIssued,
                'cancelled' => $installment->cancelled,
            ];

            foreach ($installment->payments as $payment) {
                $payments[] = [
                    'payment_id' => $payment->id->value,
                    'clinic_id' => $clinic,
                    'installment_id' => $installment->id->value,
                    'amount_cents' => $payment->amount->cents,
                    'paid_on' => $payment->paidOn->format('Y-m-d'),
                    'payment_method' => $payment->method->value,
                    'recorded_by' => $payment->recordedBy->value,
                    'recorded_at' => Timestamp::of($payment->recordedAt),
                    'reversed_by' => $payment->reversal?->by->value,
                    'reversed_at' => Timestamp::ofNullable($payment->reversal?->at),
                    'reversal_reason' => $payment->reversal?->reason->value,
                ];
            }
        }

        /* What a payment was is never rewritten: only its reversal (RN-FIN-014). */
        $connection->table(self::INSTALLMENTS)->upsert($installments, ['installment_id'], ['amount_cents', 'due_date', 'payment_method', 'invoice_issued', 'cancelled']);

        if ($payments !== []) {
            $connection->table(self::PAYMENTS)->upsert($payments, ['payment_id'], ['reversed_by', 'reversed_at', 'reversal_reason']);
        }

        $account->markPersisted();
    }

    public function markPatientRemoved(Uuid $patientId): void
    {
        $this->db->connection()->table(self::ACCOUNTS)->where('patient_id', $patientId->value)->update(['patient_removed' => true]);
    }

    private function date(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->clock->timeZone());

        if ($parsed === false) {
            throw new UnexpectedValueException("Invalid date {$date}.");
        }

        return $parsed;
    }
}

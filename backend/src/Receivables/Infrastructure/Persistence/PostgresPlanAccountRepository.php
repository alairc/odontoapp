<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use LogicException;
use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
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
        $connection = $this->db->connection();
        $row = $connection->table(self::ACCOUNTS)->where('plan_id', $planId->value)->first();

        if (! $row instanceof stdClass) {
            return null;
        }

        $rows = $connection->table(self::INSTALLMENTS)->where('plan_id', $planId->value)->orderBy('number')->get();
        $ids = [];

        foreach ($rows as $installment) {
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
            );
        }

        $installments = [];

        foreach ($rows as $installment) {
            /** @var stdClass $installment */
            $installments[] = new Installment(
                new Uuid((string) $installment->installment_id),
                (int) $installment->number,
                new InstallmentLine(new Money((int) $installment->amount_cents), $this->date((string) $installment->due_date), PaymentMethod::from((string) $installment->payment_method)),
                (bool) $installment->invoice_issued,
                $payments[(string) $installment->installment_id] ?? [],
            );
        }

        return PlanAccount::restore(
            new Uuid((string) $row->plan_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            (string) $row->plan_number,
            new Uuid((string) $row->responsible_id),
            new Money((int) $row->total_cents),
            $this->date((string) $row->approved_on),
            new Uuid((string) $row->approved_by),
            $installments,
            Timestamp::parse((string) $row->opened_at),
            (int) $row->version,
        );
    }

    public function add(PlanAccount $account): void
    {
        if ($account->version() !== 0) {
            throw new LogicException('Only a new account is added; changes to an account come with TP-3.');
        }

        $connection = $this->db->connection();
        $clinic = $account->clinicId()->value;
        $connection->table(self::ACCOUNTS)->insert([
            'plan_id' => $account->id()->value,
            'clinic_id' => $clinic,
            'patient_id' => $account->patientId()->value,
            'plan_number' => $account->planNumber(),
            'responsible_id' => $account->responsibleId()->value,
            'total_cents' => $account->total()->cents,
            'approved_on' => $account->approvedOn()->format('Y-m-d'),
            'approved_by' => $account->approvedBy()->value,
            'opened_at' => Timestamp::of($account->openedAt()),
            'version' => 1,
        ]);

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
                ];
            }
        }

        $connection->table(self::INSTALLMENTS)->insert($installments);

        if ($payments !== []) {
            $connection->table(self::PAYMENTS)->insert($payments);
        }

        $account->markPersisted();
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

<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Contracts\PlanAccounts;
use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The PlanAccounts contract, over the accounts of the current clinic
 * (ADR-0004). The amendment runs the account's own rule on a copy read for
 * it, which is never saved.
 *
 * @phpstan-import-type AmendedInstallmentData from PlanAccounts
 */
final readonly class PlanAccountsReader implements PlanAccounts
{
    public function __construct(private PlanAccountRepository $accounts, private Clock $clock) {}

    public function withOpenInstallments(Uuid $patientId): array
    {
        $plans = [];

        foreach ($this->accounts->ofPatient($patientId) as $account) {
            $open = array_filter($account->installments(), static fn (Installment $installment): bool => $installment->balance()->isPositive());

            if ($open !== []) {
                $plans[] = ['plan_id' => $account->id()->value, 'number' => $account->planNumber(), 'open_installments' => count($open)];
            }
        }

        return $plans;
    }

    public function installments(Uuid $planId): ?array
    {
        $account = $this->accounts->find($planId);

        return $account === null ? null : array_map(self::line(...), $account->installments());
    }

    public function paidCents(Uuid $planId): ?int
    {
        return $this->accounts->find($planId)?->paid()->cents;
    }

    public function amendment(Uuid $planId, int $totalCents, ?string $newDueDate, ?string $newMethod): ?array
    {
        $account = $this->accounts->find($planId);

        if ($account === null) {
            return null;
        }

        $account->assertNotCancelled();
        $before = array_map(self::line(...), $account->installments());
        $violations = new Violations;
        $dueDate = $this->date($newDueDate, $violations);
        $method = $newMethod === null ? null : PaymentMethod::tryFrom($newMethod);

        if ($newMethod !== null && $method === null) {
            $violations->add(new Violation('PAYMENT_METHOD_INVALID', 'Escolha uma forma de pagamento da lista.', 'new_installment.payment_method'));
        }

        if ($violations->isEmpty()) {
            $violations->collectAll(fn () => $account->amend(new Money($totalCents), $dueDate, $method, fn (): Uuid => Uuid::generate($this->clock)));
        }

        $violations->throwIfAny();

        return [
            'paid_cents' => $account->paid()->cents,
            'before' => $before,
            'after' => array_map(self::line(...), $account->installments()),
        ];
    }

    private function date(?string $date, Violations $violations): ?DateTimeImmutable
    {
        if ($date === null) {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->clock->timeZone());

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $violations->add(new Violation('DATE_INVALID', 'Data inválida.', 'new_installment.due_date'));

            return null;
        }

        return $parsed;
    }

    /**
     * @return AmendedInstallmentData
     */
    private static function line(Installment $installment): array
    {
        return [
            'number' => $installment->number,
            'amount_cents' => $installment->line->amount->cents,
            'due_date' => $installment->line->dueDate->format('Y-m-d'),
            'payment_method' => $installment->line->method->value,
            'paid_cents' => $installment->paid()->cents,
            'status' => $installment->status()->value,
        ];
    }
}

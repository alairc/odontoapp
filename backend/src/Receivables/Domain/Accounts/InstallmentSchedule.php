<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Money;

/**
 * The installments of an approved plan (PRD-006 §3.1): 1 to 24 (RN-FIN-006),
 * summing exactly the plan's value (RN-FIN-003). The proposal splits the value
 * evenly with the leftover cents on the first one (RN-FIN-001) and falls due
 * monthly on the day of the first, or on the last day of a shorter month
 * (RN-FIN-002).
 */
final class InstallmentSchedule
{
    public const int MIN = 1;

    public const int MAX = 24;

    /**
     * @return list<InstallmentLine>
     *
     * @throws DomainException INSTALLMENTS_COUNT_INVALID
     */
    public static function propose(Money $total, int $count, DateTimeImmutable $firstDue, PaymentMethod $method): array
    {
        self::assertCount($count, 'installments_count');

        $share = intdiv($total->cents, $count);
        $lines = [];

        foreach (self::dueDates($firstDue, $count) as $n => $due) {
            $amount = $n === 0 ? $total->cents - $share * ($count - 1) : $share;
            $lines[] = new InstallmentLine(new Money($amount), $due, $method);
        }

        return $lines;
    }

    /**
     * The installments the user confirmed, checked against the plan's value. A
     * down payment (RN-FIN-004) is the first installment, paid on approval, so
     * it must have a value.
     *
     * @param  list<InstallmentLine>  $lines
     *
     * @throws DomainException VALIDATION_FAILED with INSTALLMENTS_COUNT_INVALID, INSTALLMENTS_TOTAL_MISMATCH or DOWN_PAYMENT_INVALID
     */
    public static function check(Money $total, array $lines, bool $downPayment): void
    {
        $violations = new Violations;
        $violations->collectAll(static fn () => self::assertCount(count($lines), 'installments'));

        $sum = Money::sum(...array_map(static fn (InstallmentLine $line): Money => $line->amount, $lines));

        if (! $sum->equals($total)) {
            $violations->add(new Violation('INSTALLMENTS_TOTAL_MISMATCH', 'A soma das parcelas precisa ser igual ao valor do plano.', 'installments'));
        }

        if ($downPayment && ($lines[0] ?? null)?->amount->isPositive() !== true) {
            $violations->add(new Violation('DOWN_PAYMENT_INVALID', 'A entrada é a primeira parcela e precisa ter valor.', 'down_payment'));
        }

        $violations->throwIfAny();
    }

    /**
     * Monthly from the first due date, on its day, or on the last day of a
     * month that does not have it (RN-FIN-002, CA-FIN-003).
     *
     * @return list<DateTimeImmutable>
     */
    public static function dueDates(DateTimeImmutable $first, int $count): array
    {
        $day = (int) $first->format('j');
        $start = $first->modify('first day of this month');
        $dates = [];

        for ($n = 0; $n < $count; $n++) {
            $month = $start->modify("+{$n} months");
            $dates[] = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min($day, (int) $month->format('t')));
        }

        return $dates;
    }

    /**
     * @throws DomainException INSTALLMENTS_COUNT_INVALID
     */
    private static function assertCount(int $count, string $field): void
    {
        if ($count < self::MIN || $count > self::MAX) {
            $message = 'O plano é aprovado com 1 a 24 parcelas.';

            throw DomainException::businessRule('INSTALLMENTS_COUNT_INVALID', $message, new Violation('INSTALLMENTS_COUNT_INVALID', $message, $field));
        }
    }
}

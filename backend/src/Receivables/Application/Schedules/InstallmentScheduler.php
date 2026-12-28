<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Schedules;

use DateTimeImmutable;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Receivables\Domain\Accounts\InstallmentSchedule;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;

/**
 * The installment rules for the plan approval, read from the input with
 * every broken field at once (RN-GER-008).
 *
 * @phpstan-import-type InstallmentData from InstallmentSchedules
 */
final readonly class InstallmentScheduler implements InstallmentSchedules
{
    public function __construct(private Clock $clock) {}

    public function propose(int $totalCents, ?int $count, ?string $firstDueDate, ?string $paymentMethod, bool $downPayment): array
    {
        $violations = new Violations;
        $method = $violations->collect('payment_method', static fn (): PaymentMethod => PaymentMethod::fromInput($paymentMethod));
        $first = $firstDueDate === null ? $this->clock->today() : $this->date('first_due_date', $firstDueDate, $violations);

        if ($count === null) {
            $violations->add(new Violation('INSTALLMENTS_COUNT_REQUIRED', 'Informe o número de parcelas.', 'installments_count'));
        }

        $violations->throwIfAny();

        /** @var PaymentMethod $method */
        /** @var DateTimeImmutable $first */
        /** @var int $count */
        $total = new Money($totalCents);
        $lines = $violations->collectAll(static fn (): array => InstallmentSchedule::propose($total, $count, $first, $method));
        $violations->throwIfAny();

        /** @var list<InstallmentLine> $lines */
        $violations->collectAll(static fn () => InstallmentSchedule::check($total, $lines, $downPayment));
        $violations->throwIfAny();

        return self::data($lines);
    }

    public function check(int $totalCents, array $installments, ?string $paymentMethod, bool $downPayment): array
    {
        $violations = new Violations;
        $method = $violations->collect('payment_method', static fn (): PaymentMethod => PaymentMethod::fromInput($paymentMethod));
        $lines = [];

        foreach ($installments as $n => $input) {
            $at = "installments.{$n}";
            $amount = $input['amount_cents'];
            $due = $input['due_date'] === null ? null : $this->date("{$at}.due_date", $input['due_date'], $violations);
            $own = $input['payment_method'] === null ? $method : $violations->collect("{$at}.payment_method", static fn (): PaymentMethod => PaymentMethod::fromInput($input['payment_method']));

            if ($amount === null) {
                $violations->add(new Violation('INSTALLMENT_AMOUNT_REQUIRED', 'Informe o valor da parcela.', "{$at}.amount_cents"));
            }

            if ($input['due_date'] === null) {
                $violations->add(new Violation('INSTALLMENT_DUE_DATE_REQUIRED', 'Informe o vencimento da parcela.', "{$at}.due_date"));
            }

            if ($amount !== null && $due instanceof DateTimeImmutable && $own instanceof PaymentMethod) {
                $line = $violations->collect("{$at}.amount_cents", static fn (): InstallmentLine => new InstallmentLine(new Money($amount), $due, $own));

                if ($line instanceof InstallmentLine) {
                    $lines[] = $line;
                }
            }
        }

        $violations->throwIfAny();
        $violations->collectAll(static fn () => InstallmentSchedule::check(new Money($totalCents), $lines, $downPayment));
        $violations->throwIfAny();

        return self::data($lines);
    }

    private function date(string $field, string $date, Violations $violations): ?DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->clock->timeZone());

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $violations->add(new Violation('INSTALLMENT_DUE_DATE_INVALID', 'Data inválida.', $field));

            return null;
        }

        return $parsed;
    }

    /**
     * @param  list<InstallmentLine>  $lines
     * @return list<InstallmentData>
     */
    private static function data(array $lines): array
    {
        $data = [];

        foreach ($lines as $n => $line) {
            $data[] = [
                'number' => $n + 1,
                'amount_cents' => $line->amount->cents,
                'due_date' => $line->dueDate->format('Y-m-d'),
                'payment_method' => $line->method->value,
            ];
        }

        return $data;
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Reports;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Reporting\Domain\CalendarMonths;
use OdontoApp\Reporting\Domain\DashboardDates;
use OdontoApp\Reporting\Domain\ReportFormat;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Reads the filters of a report as typed, gathering every broken one, so that
 * the answer brings them all at once (ADR-0002).
 */
final class ReportInput
{
    /** The filter that asks for the whole clinic. */
    public const string WHOLE_CLINIC = 'all';

    public const int MAX_MONTHS = 12;

    public const int MAX_RETURN_MONTHS = 24;

    private Violations $violations;

    public function __construct()
    {
        $this->violations = new Violations;
    }

    public function id(?string $typed, string $field): ?Uuid
    {
        return $typed === null ? null : $this->violations->collect($field, static fn (): Uuid => new Uuid($typed));
    }

    /** An id, "all" or, when not given, the start of who asks: a Professional on their own (RN-REL-003). */
    public function professional(Actor $actor, ?string $typed, string $field): ?Uuid
    {
        if ($typed === null) {
            return $actor->professional ? $actor->userId : null;
        }

        return $typed === self::WHOLE_CLINIC ? null : $this->id($typed, $field);
    }

    /**
     * A period of days, "Y-m-d", both ends included; either end may be open
     * unless the report requires them.
     *
     * @return array{from: string|null, to: string|null}
     */
    public function period(?string $from, ?string $to, bool $required): array
    {
        $first = $this->date($from, 'from', $required);
        $last = $this->date($to, 'to', $required);

        if ($first !== null && $last !== null && $first > $last) {
            $this->add('PERIOD_INVALID', 'O início do período vem antes do fim.', 'to');
        }

        return ['from' => $first, 'to' => $last];
    }

    /**
     * A required period of up to 12 calendar months (RN-REL-021, RN-REL-023).
     *
     * @return array{from: string|null, to: string|null}
     */
    public function yearPeriod(?string $from, ?string $to): array
    {
        $period = $this->period($from, $to, true);

        if ($period['from'] !== null && $period['to'] !== null && ! CalendarMonths::hold($period['from'], $period['to'], self::MAX_MONTHS)) {
            $this->add('PERIOD_TOO_LONG', 'O período pode ter no máximo 12 meses.', 'to');
        }

        return $period;
    }

    /** How long ago the last visit was (RN-REL-022). */
    public function returnMonths(?int $typed): int
    {
        $months = $typed ?? DashboardDates::RETURN_MONTHS;

        if ($months < 1 || $months > self::MAX_RETURN_MONTHS) {
            $this->add('RETURN_MONTHS_INVALID', 'Escolha de 1 a 24 meses.', 'months');
        }

        return $months;
    }

    public function paymentMethod(?string $typed): ?string
    {
        if ($typed !== null && ! array_key_exists($typed, InstallmentSchedules::PAYMENT_METHOD_LABELS)) {
            $this->add('PAYMENT_METHOD_INVALID', 'Escolha uma forma de pagamento da lista.', 'payment_method');
        }

        return $typed;
    }

    public function page(int $page, ?string $generation, ReportFormat $format = ReportFormat::Screen): ReportPage
    {
        if ($page < 1) {
            $this->add('PAGE_INVALID', 'Página inválida.', 'page');
        }

        return new ReportPage($page, $this->id($generation, 'generation'), $format);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $make
     * @return T|null
     */
    public function collect(string $field, callable $make): mixed
    {
        return $this->violations->collect($field, $make);
    }

    public function add(string $code, string $message, string $field): void
    {
        $this->violations->add(new Violation($code, $message, $field));
    }

    /**
     * @throws DomainException VALIDATION_FAILED with every broken filter
     */
    public function throwIfAny(): void
    {
        $this->violations->throwIfAny();
    }

    private function date(?string $date, string $field, bool $required): ?string
    {
        if ($date === null) {
            if ($required) {
                $this->add('DATE_REQUIRED', 'Informe o período do relatório.', $field);
            }

            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $this->add('DATE_INVALID', 'Data inválida.', $field);

            return null;
        }

        return $date;
    }
}

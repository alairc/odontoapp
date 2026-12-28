<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Reports;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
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

    public function page(int $page, ?string $generation): ReportPage
    {
        if ($page < 1) {
            $this->add('PAGE_INVALID', 'Página inválida.', 'page');
        }

        return new ReportPage($page, $this->id($generation, 'generation'));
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

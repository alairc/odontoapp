<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Certificates;

use DateTimeImmutable;
use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;

/**
 * What a certificate states (RN-PRO-043, D-085): the day of the attendance
 * (not in the future), an optional period (start and end together), the days
 * off (0 to 90; 0 = only that day), the purpose (another one with up to 100
 * characters) and an optional ICD code, checked only in its form (K08, K08.1).
 */
final readonly class CertificateTerms
{
    public const int MAX_LEAVE_DAYS = 90;

    public const int MAX_OTHER_PURPOSE = 100;

    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

    private const string CID = '/^[A-Z]\d{2}(\.\d)?$/';

    private function __construct(
        public string $attendedOn,
        public ?string $startTime,
        public ?string $endTime,
        public int $leaveDays,
        public CertificatePurpose $purpose,
        public ?string $otherPurpose,
        public ?string $cid,
    ) {}

    /**
     * The terms typed by the user; every broken field is reported at once.
     * The purpose defaults to labour and the days off to 0.
     *
     * @param  string  $today  today in the clinic's time zone, "YYYY-MM-DD"
     *
     * @throws DomainException VALIDATION_FAILED with a violation for each broken field
     */
    public static function fromInput(
        ?string $date,
        ?string $startTime,
        ?string $endTime,
        ?int $leaveDays,
        ?string $purpose,
        ?string $otherPurpose,
        ?string $cid,
        string $today,
    ): self {
        $violations = new Violations;

        $attendedOn = self::date($date ?? '', $today, $violations);
        [$start, $end] = self::period(self::blankToNull($startTime), self::blankToNull($endTime), $violations);

        $days = $leaveDays ?? 0;

        if ($days < 0 || $days > self::MAX_LEAVE_DAYS) {
            $violations->add(new Violation('CERTIFICATE_LEAVE_DAYS_INVALID', 'Os dias de afastamento vão de 0 a 90.', 'leave_days'));
        }

        $kind = $purpose === null || $purpose === '' ? CertificatePurpose::Work : CertificatePurpose::tryFrom($purpose);
        $other = null;

        if ($kind === null) {
            $violations->add(new Violation('CERTIFICATE_PURPOSE_INVALID', 'Escolha a finalidade do atestado.', 'purpose'));
        } elseif ($kind === CertificatePurpose::Other) {
            $other = self::otherPurpose($otherPurpose, $violations);
        }

        $code = self::blankToNull($cid === null ? null : mb_strtoupper(trim($cid)));

        if ($code !== null && preg_match(self::CID, $code) !== 1) {
            $violations->add(new Violation('CERTIFICATE_CID_INVALID', 'Informe o CID com uma letra e dois números, como K08 ou K08.1.', 'cid'));
        }

        $violations->throwIfAny();

        /** @var string $attendedOn */
        /** @var CertificatePurpose $kind */
        return new self($attendedOn, $start, $end, $days, $kind, $other, $code);
    }

    /** Terms read back from storage, already checked when they were written. */
    public static function stored(string $attendedOn, ?string $startTime, ?string $endTime, int $leaveDays, CertificatePurpose $purpose, ?string $otherPurpose, ?string $cid): self
    {
        return new self($attendedOn, $startTime, $endTime, $leaveDays, $purpose, $otherPurpose, $cid);
    }

    /** "trabalhistas", "escolares" or the purpose written by the user. */
    public function purposePhrase(): string
    {
        return $this->purpose->phrase() ?? (string) $this->otherPurpose;
    }

    private static function date(string $value, string $today, Violations $violations): ?string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            $violations->add(new Violation('DATE_INVALID', 'Informe uma data válida.', 'date'));

            return null;
        }

        if ($value > $today) {
            $violations->add(new Violation('CERTIFICATE_DATE_IN_FUTURE', 'A data do atendimento não pode ser futura.', 'date'));

            return null;
        }

        return $value;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private static function period(?string $start, ?string $end, Violations $violations): array
    {
        $valid = true;

        foreach (['start_time' => $start, 'end_time' => $end] as $field => $time) {
            if ($time !== null && preg_match(self::TIME, $time) !== 1) {
                $violations->add(new Violation('TIME_INVALID', 'Informe um horário no formato HH:MM.', $field));
                $valid = false;
            }
        }

        if (! $valid) {
            return [null, null];
        }

        if (($start === null) !== ($end === null)) {
            $violations->add(new Violation('CERTIFICATE_PERIOD_INCOMPLETE', 'Informe o início e o fim do horário, ou deixe os dois em branco.', $start === null ? 'start_time' : 'end_time'));

            return [null, null];
        }

        if ($start !== null && $end !== null && $end <= $start) {
            $violations->add(new Violation('CERTIFICATE_PERIOD_INVALID', 'O fim do horário precisa ser depois do início.', 'end_time'));

            return [null, null];
        }

        return [$start, $end];
    }

    private static function otherPurpose(?string $value, Violations $violations): ?string
    {
        $normalized = Normalizer::normalize($value ?? '', Normalizer::FORM_C);
        $text = trim((string) preg_replace('/\s+/u', ' ', $normalized === false ? '' : $normalized));

        if ($text === '') {
            $violations->add(new Violation('CERTIFICATE_OTHER_PURPOSE_REQUIRED', 'Escreva a finalidade do atestado.', 'other_purpose'));

            return null;
        }

        if (mb_strlen($text) > self::MAX_OTHER_PURPOSE) {
            $violations->add(new Violation('CERTIFICATE_OTHER_PURPOSE_TOO_LONG', 'A finalidade pode ter no máximo 100 caracteres.', 'other_purpose'));

            return null;
        }

        return $text;
    }

    private static function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}

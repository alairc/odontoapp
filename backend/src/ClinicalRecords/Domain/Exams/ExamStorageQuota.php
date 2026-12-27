<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use InvalidArgumentException;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Reason;

/**
 * How many bytes of exam files a clinic may keep (RN-PRO-034): by the plan
 * later (RN-ASS-009), 5 GB by system setting until then (D-072). The use
 * counts the removed files too, kept for the legal period.
 */
final readonly class ExamStorageQuota
{
    private const int GIGABYTE = 1_073_741_824;

    public function __construct(public int $limitBytes)
    {
        if ($limitBytes < 1) {
            throw new InvalidArgumentException('The exam storage quota must be positive.');
        }
    }

    /**
     * @throws DomainException PLAN_LIMIT_REACHED (limit = exam_storage) when the file would pass the limit
     */
    public function assertFits(int $usedBytes, int $addingBytes): void
    {
        if ($usedBytes + $addingBytes <= $this->limitBytes) {
            return;
        }

        $message = "O armazenamento de exames da clínica chegou ao limite de {$this->describe()}. Fale com o titular da conta.";

        throw new DomainException(ErrorKind::BusinessRule, 'PLAN_LIMIT_REACHED', $message, reasons: [
            new Reason('PLAN_LIMIT_REACHED', $message, ['limit' => 'exam_storage', 'limit_bytes' => (string) $this->limitBytes]),
        ]);
    }

    /** The limit in GB, as people read it: "5 GB", "2,5 GB" (D-082). */
    public function describe(): string
    {
        $text = $this->limitBytes % self::GIGABYTE === 0
            ? (string) intdiv($this->limitBytes, self::GIGABYTE)
            : number_format($this->limitBytes / self::GIGABYTE, 1, ',', '.');

        return "{$text} GB";
    }
}

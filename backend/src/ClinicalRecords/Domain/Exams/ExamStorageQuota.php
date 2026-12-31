<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use InvalidArgumentException;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Reason;

/**
 * How many bytes of exam files a clinic may keep (RN-PRO-034), by the plan
 * (RN-ASS-009). Null is unlimited. The use counts the removed files too, kept
 * for the legal period.
 */
final readonly class ExamStorageQuota
{
    private const int GIGABYTE = 1_073_741_824;

    public function __construct(public ?int $limitBytes)
    {
        if ($limitBytes !== null && $limitBytes < 1) {
            throw new InvalidArgumentException('The exam storage quota must be positive.');
        }
    }

    public static function ofGigabytes(?int $gigabytes): self
    {
        return new self($gigabytes === null ? null : $gigabytes * self::GIGABYTE);
    }

    /**
     * @throws DomainException PLAN_LIMIT_REACHED (limit = exam_storage) when the file would pass the limit
     */
    public function assertFits(int $usedBytes, int $addingBytes): void
    {
        if ($this->limitBytes === null || $usedBytes + $addingBytes <= $this->limitBytes) {
            return;
        }

        $message = "O armazenamento de exames da clínica chegou ao limite de {$this->describe()}. Para enviar mais arquivos, o titular da conta pode pedir a troca de plano.";

        throw new DomainException(ErrorKind::BusinessRule, 'PLAN_LIMIT_REACHED', $message, reasons: [
            new Reason('PLAN_LIMIT_REACHED', $message, ['limit' => 'exam_storage', 'limit_bytes' => (string) $this->limitBytes]),
        ]);
    }

    /** The limit in GB, as people read it: "5 GB", "2,5 GB" (D-082); null when unlimited. */
    public function describe(): ?string
    {
        if ($this->limitBytes === null) {
            return null;
        }

        $text = $this->limitBytes % self::GIGABYTE === 0
            ? (string) intdiv($this->limitBytes, self::GIGABYTE)
            : number_format($this->limitBytes / self::GIGABYTE, 1, ',', '.');

        return "{$text} GB";
    }
}

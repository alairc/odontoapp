<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Shared\Domain\Document\DocumentText;
use OdontoApp\Shared\Domain\ValueObject\Phone;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The texts the exported reports share: what each filter asked, and names that are gone. */
final readonly class ReportTexts
{
    public const string NO_PROFESSIONAL = 'Profissional não encontrado';

    public function __construct(
        private ClinicProfessionals $professionals,
        private PriceTables $tables,
    ) {}

    public function professional(?string $id, string $all): string
    {
        return $id === null ? $all : $this->professionals->names([new Uuid($id)])[$id] ?? self::NO_PROFESSIONAL;
    }

    public function priceTable(?string $id, string $all): string
    {
        return $id === null ? $all : $this->tables->names([new Uuid($id)])[$id] ?? 'Tabela não encontrada';
    }

    /** "01/12/2026 a 31/12/2026", or with one end open; null when there is no period. */
    public static function period(?string $from, ?string $to): ?string
    {
        return match (true) {
            $from !== null && $to !== null => DocumentText::date($from).' a '.DocumentText::date($to),
            $from !== null => 'desde '.DocumentText::date($from),
            $to !== null => 'até '.DocumentText::date($to),
            default => null,
        };
    }

    public static function paymentMethod(string $method): string
    {
        return InstallmentSchedules::PAYMENT_METHOD_LABELS[$method] ?? $method;
    }

    public static function mobile(?string $digits): ?string
    {
        return $digits === null ? null : (new Phone($digits))->formatted();
    }

    /** "1 parcela", "2 parcelas" */
    public static function count(int $count, string $one, string $many): string
    {
        return number_format($count, 0, ',', '.').' '.($count === 1 ? $one : $many);
    }
}

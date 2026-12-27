<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplate;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplateRepository;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/** clinical.prescription_templates under RLS: a template of another clinic is never found (ADR-0004). */
final readonly class PostgresPrescriptionTemplateRepository implements PrescriptionTemplateRepository
{
    public const string TABLE = 'clinical.prescription_templates';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): PrescriptionTemplate
    {
        $row = $this->db->connection()->table(self::TABLE)->where('template_id', $id->value)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('PRESCRIPTION_TEMPLATE_NOT_FOUND', 'Modelo de receita não encontrado.');
        }

        return self::restore($row);
    }

    public function save(PrescriptionTemplate $template): void
    {
        $row = [
            'name' => $template->name()->value,
            'name_key' => $template->name()->key(),
            'usage' => $template->use()->value,
            'concentration' => $template->concentration()?->value,
            'presentation' => $template->presentation()?->value,
            'posology' => $template->posology()?->value,
            'description' => $template->description()?->value,
        ];

        try {
            if ($template->version() === 0) {
                $this->db->connection()->table(self::TABLE)->insert([
                    ...$row,
                    'template_id' => $template->id()->value,
                    'clinic_id' => $template->clinicId()->value,
                    'version' => 1,
                ]);
            } else {
                self::assertOne($this->db->connection()->table(self::TABLE)
                    ->where('template_id', $template->id()->value)
                    ->where('version', $template->version())
                    ->update([...$row, 'version' => $template->version() + 1]));
            }
        } catch (UniqueConstraintViolationException) {
            // Another write took the name after the use case checked it (RN-PRO-040).
            throw DomainException::businessRule(
                'VALIDATION_FAILED',
                'Há dados inválidos. Corrija os campos indicados.',
                new Violation('PRESCRIPTION_TEMPLATE_DUPLICATED', 'Já existe um modelo de receita com este nome.', 'name'),
            );
        }

        $template->markPersisted();
    }

    public function remove(PrescriptionTemplate $template): void
    {
        self::assertOne($this->db->connection()->table(self::TABLE)
            ->where('template_id', $template->id()->value)
            ->where('version', $template->version())
            ->delete());
    }

    public function all(): array
    {
        $templates = [];

        foreach ($this->db->connection()->table(self::TABLE)->orderBy('name_key')->orderBy('template_id')->get() as $row) {
            /** @var stdClass $row */
            $templates[] = self::restore($row);
        }

        return $templates;
    }

    public function nameTaken(string $key, Uuid $except): bool
    {
        return $this->db->connection()->table(self::TABLE)
            ->where('name_key', $key)
            ->where('template_id', '<>', $except->value)
            ->exists();
    }

    private static function restore(stdClass $row): PrescriptionTemplate
    {
        return PrescriptionTemplate::restore(
            new Uuid((string) $row->template_id),
            new Uuid((string) $row->clinic_id),
            PrescriptionText::name((string) $row->name),
            PrescriptionUse::from((string) $row->usage),
            PrescriptionText::optionalLine(self::text($row->concentration)),
            PrescriptionText::optionalLine(self::text($row->presentation)),
            PrescriptionText::optionalText(self::text($row->posology)),
            PrescriptionText::optionalText(self::text($row->description)),
            (int) $row->version,
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * @throws DomainException VERSION_CONFLICT
     */
    private static function assertOne(int $rows): void
    {
        if ($rows !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }
    }
}

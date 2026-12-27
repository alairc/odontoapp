<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateCategory;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\TemplateText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/**
 * clinical.note_template_categories and their phrases under RLS: a category of
 * another clinic is never found (ADR-0004). Saving rewrites the phrases.
 */
final readonly class PostgresNoteTemplateRepository implements NoteTemplateRepository
{
    public const string TABLE = 'clinical.note_template_categories';

    public const string PHRASES = 'clinical.note_template_phrases';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): NoteTemplateCategory
    {
        $row = $this->db->connection()->table(self::TABLE)->where('category_id', $id->value)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('TEMPLATE_CATEGORY_NOT_FOUND', 'Categoria de modelos não encontrada.');
        }

        return self::restore($row, $this->phrasesOf([$id->value])[$id->value] ?? []);
    }

    public function save(NoteTemplateCategory $category): void
    {
        try {
            $this->saveCategoryRow($category);
        } catch (UniqueConstraintViolationException) {
            throw self::nameInUse();
        }

        $phrases = [];

        foreach ($category->phrases() as $index => $phrase) {
            $phrases[] = [
                'category_id' => $category->id()->value,
                'position' => $index + 1,
                'clinic_id' => $category->clinicId()->value,
                'text' => $phrase->value,
            ];
        }

        if ($phrases !== []) {
            $this->db->connection()->table(self::PHRASES)->insert($phrases);
        }

        $category->markPersisted();
    }

    public function remove(NoteTemplateCategory $category): void
    {
        $deleted = $this->db->connection()->table(self::TABLE)
            ->where('category_id', $category->id()->value)
            ->where('version', $category->version())
            ->delete();

        self::assertOne($deleted);
    }

    public function all(): array
    {
        $rows = $this->db->connection()->table(self::TABLE)->orderBy('name_key')->orderBy('category_id')->get();
        $ids = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $ids[] = (string) $row->category_id;
        }

        $phrases = $this->phrasesOf($ids);
        $categories = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $categories[] = self::restore($row, $phrases[(string) $row->category_id] ?? []);
        }

        return $categories;
    }

    public function nameTaken(string $key, Uuid $except): bool
    {
        return $this->db->connection()->table(self::TABLE)
            ->where('name_key', $key)
            ->where('category_id', '<>', $except->value)
            ->exists();
    }

    /**
     * @throws UniqueConstraintViolationException when another category of the clinic took the name
     * @throws DomainException VERSION_CONFLICT
     */
    private function saveCategoryRow(NoteTemplateCategory $category): void
    {
        $row = ['name' => $category->name()->value, 'name_key' => $category->name()->key()];

        if ($category->version() === 0) {
            $this->db->connection()->table(self::TABLE)->insert([
                ...$row,
                'category_id' => $category->id()->value,
                'clinic_id' => $category->clinicId()->value,
                'version' => 1,
            ]);
        } else {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('category_id', $category->id()->value)
                ->where('version', $category->version())
                ->update([...$row, 'version' => $category->version() + 1]);

            self::assertOne($updated);
            $this->db->connection()->table(self::PHRASES)->where('category_id', $category->id()->value)->delete();
        }
    }

    /** Another write took the name after the use case checked it (RN-PRO-003). */
    private static function nameInUse(): DomainException
    {
        return DomainException::businessRule(
            'VALIDATION_FAILED',
            'Há dados inválidos. Corrija os campos indicados.',
            new Violation('TEMPLATE_CATEGORY_DUPLICATED', 'Já existe uma categoria com este nome.', 'name'),
        );
    }

    /**
     * @param  list<string>  $categoryIds
     * @return array<string, list<TemplateText>> category id => phrases, in order
     */
    private function phrasesOf(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        $phrases = [];
        $rows = $this->db->connection()->table(self::PHRASES)
            ->whereIn('category_id', $categoryIds)
            ->orderBy('category_id')
            ->orderBy('position')
            ->get(['category_id', 'text']);

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $phrases[(string) $row->category_id][] = TemplateText::phrase((string) $row->text);
        }

        return $phrases;
    }

    /**
     * @param  list<TemplateText>  $phrases
     */
    private static function restore(stdClass $row, array $phrases): NoteTemplateCategory
    {
        return NoteTemplateCategory::restore(
            new Uuid((string) $row->category_id),
            new Uuid((string) $row->clinic_id),
            TemplateText::categoryName((string) $row->name),
            $phrases,
            (int) $row->version,
        );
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

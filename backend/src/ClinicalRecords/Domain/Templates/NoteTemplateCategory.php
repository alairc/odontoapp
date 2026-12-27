<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Templates;

use OdontoApp\ClinicalRecords\Domain\ValueObject\TemplateText;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A category of evolution templates of the clinic, with its phrases in the
 * order they were written (RN-PRO-003). A phrase chosen in the form is copied
 * into the evolution's text: changing or removing a template never changes a
 * recorded evolution.
 */
final class NoteTemplateCategory extends AggregateRoot
{
    public const int MAX_PHRASES = 200;

    /**
     * @param  list<TemplateText>  $phrases
     */
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private TemplateText $name,
        private array $phrases,
    ) {}

    /**
     * @param  list<TemplateText>  $phrases
     *
     * @throws DomainException TEMPLATE_PHRASES_LIMIT
     */
    public static function create(Uuid $id, Uuid $clinicId, TemplateText $name, array $phrases): self
    {
        self::assertPhraseLimit($phrases);

        return new self($id, $clinicId, $name, $phrases);
    }

    /**
     * @param  list<TemplateText>  $phrases
     */
    public static function restore(Uuid $id, Uuid $clinicId, TemplateText $name, array $phrases, int $version): self
    {
        $category = new self($id, $clinicId, $name, $phrases);
        $category->restoreVersion($version);

        return $category;
    }

    /**
     * Replaces the name and the phrases, as the user left them on screen.
     *
     * @param  list<TemplateText>  $phrases
     *
     * @throws DomainException VERSION_CONFLICT or TEMPLATE_PHRASES_LIMIT
     */
    public function change(int $seenVersion, TemplateText $name, array $phrases): void
    {
        $this->assertVersion($seenVersion);
        self::assertPhraseLimit($phrases);
        $this->name = $name;
        $this->phrases = $phrases;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function name(): TemplateText
    {
        return $this->name;
    }

    /**
     * @return list<TemplateText>
     */
    public function phrases(): array
    {
        return $this->phrases;
    }

    /**
     * @param  list<TemplateText>  $phrases
     *
     * @throws DomainException TEMPLATE_PHRASES_LIMIT
     */
    private static function assertPhraseLimit(array $phrases): void
    {
        if (count($phrases) > self::MAX_PHRASES) {
            throw DomainException::businessRule('TEMPLATE_PHRASES_LIMIT', 'Uma categoria pode ter no máximo 200 frases.');
        }
    }
}

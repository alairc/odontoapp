<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What a user last chose on the agenda, kept on the server (RN-AGE-042,
 * RN-AGE-046, T-154): the view, the day seen (the week is the one of that
 * day), the professional of the week and day views, and the professionals
 * side by side, in order, at most 10.
 */
final readonly class AgendaPreferences
{
    public const int MAX_SIDE_BY_SIDE = 10;

    /**
     * @param  list<Uuid>  $sideBySide
     */
    public function __construct(
        public AgendaView $view,
        public ?CalendarDate $date,
        public ?Uuid $professionalId,
        public array $sideBySide,
    ) {}

    /** Nothing chosen yet: the week, today, the screen picks the professional. */
    public static function defaults(): self
    {
        return new self(AgendaView::Week, null, null, []);
    }

    /**
     * @param  array{view?: mixed, date?: mixed, professional_id?: mixed, side_by_side?: mixed}  $input
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public static function fromInput(array $input): self
    {
        $violations = new Violations;
        $view = AgendaView::tryFrom(is_string($input['view'] ?? null) ? $input['view'] : '');

        if ($view === null) {
            $violations->add(new Violation('AGENDA_VIEW_INVALID', 'Escolha semana, dia ou lado a lado.', 'view'));
        }

        $date = self::optional($input['date'] ?? null, 'date', $violations, static fn (string $value): CalendarDate => new CalendarDate($value));
        $professional = self::optional($input['professional_id'] ?? null, 'professional_id', $violations, static fn (string $value): Uuid => new Uuid($value));
        $sideBySide = [];
        $given = is_array($input['side_by_side'] ?? null) ? array_values($input['side_by_side']) : [];

        foreach ($given as $index => $value) {
            $id = $violations->collect("side_by_side.{$index}", static fn (): Uuid => new Uuid(is_string($value) ? $value : ''));

            if ($id !== null && ! in_array($id->value, array_map(static fn (Uuid $kept): string => $kept->value, $sideBySide), true)) {
                $sideBySide[] = $id;
            }
        }

        if (count($sideBySide) > self::MAX_SIDE_BY_SIDE) {
            $violations->add(new Violation('PROFESSIONALS_TOO_MANY', 'Escolha no máximo '.self::MAX_SIDE_BY_SIDE.' profissionais.', 'side_by_side'));
        }

        $violations->throwIfAny();

        /** @var AgendaView $view */
        return new self($view, $date, $professional, $sideBySide);
    }

    /**
     * The same choice without the professionals that have no agenda any more
     * (RN-AGE-047): the screen falls back as if none had been chosen.
     *
     * @param  callable(Uuid): bool  $hasAgenda
     */
    public function keeping(callable $hasAgenda): self
    {
        return new self(
            $this->view,
            $this->date,
            $this->professionalId !== null && $hasAgenda($this->professionalId) ? $this->professionalId : null,
            array_values(array_filter($this->sideBySide, $hasAgenda)),
        );
    }

    /**
     * @template T
     *
     * @param  callable(string): T  $make
     * @return T|null
     */
    private static function optional(mixed $value, string $field, Violations $violations, callable $make): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $violations->collect($field, static fn (): mixed => $make(is_string($value) ? $value : ''));
    }
}

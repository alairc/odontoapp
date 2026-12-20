<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;

/**
 * Shape only: the rules of the grid (RN-AGE-002, 006, 021) are checked by the
 * domain, all at once.
 *
 * @phpstan-import-type WorkingHoursInput from WorkingHours
 */
final class WorkingHoursRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'effective_from' => ['nullable', 'string', 'max:30'],
            'slot_minutes' => ['required', 'integer'],
            'days' => ['present', 'array', 'max:7'],
            'days.*' => ['array:weekday,start,end'],
            'days.*.weekday' => ['nullable', 'integer'],
            'days.*.start' => ['nullable', 'string', 'max:10'],
            'days.*.end' => ['nullable', 'string', 'max:10'],
            'weekly_blocks' => ['present', 'array', 'max:700'],
            'weekly_blocks.*' => ['array:weekday,start'],
            'weekly_blocks.*.weekday' => ['nullable', 'integer'],
            'weekly_blocks.*.start' => ['nullable', 'string', 'max:10'],
        ];
    }

    public function effectiveFrom(): ?string
    {
        return $this->filled('effective_from') ? $this->string('effective_from')->toString() : null;
    }

    /**
     * @return WorkingHoursInput
     */
    public function workingHours(): array
    {
        /** @var list<array<string, mixed>> $days */
        $days = array_values((array) $this->input('days', []));
        /** @var list<array<string, mixed>> $blocks */
        $blocks = array_values((array) $this->input('weekly_blocks', []));

        return [
            'slot_minutes' => $this->integer('slot_minutes'),
            'days' => array_map(static fn (array $day): array => [
                'weekday' => self::int($day['weekday'] ?? null),
                'start' => self::text($day['start'] ?? null),
                'end' => self::text($day['end'] ?? null),
            ], $days),
            'weekly_blocks' => array_map(static fn (array $block): array => [
                'weekday' => self::int($block['weekday'] ?? null),
                'start' => self::text($block['start'] ?? null),
            ], $blocks),
        ];
    }

    private static function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}

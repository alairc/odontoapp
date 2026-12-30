<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Plans;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanData;

/**
 * The fields of a plan on the backoffice screens (RN-ASS-002, RN-ASS-004) and
 * their translation to the data of the Contracts. The validation is the
 * module's own: a number that cannot be read goes as -1, which it refuses
 * under the field.
 */
final class PlanForm
{
    public const array PERIODS = ['monthly' => 'Mensal', 'yearly' => 'Anual'];

    private const array FIELDS = ['name', 'description', 'price', 'billing_period', 'max_professionals', 'max_users', 'max_exam_storage_gb'];

    private const int UNREADABLE = -1;

    /** @return list<Section> */
    public static function sections(): array
    {
        return [
            Section::make('Plano')->columns(2)->schema([
                TextInput::make('name')->label('Nome')->markAsRequired(),
                Toggle::make('visible_on_site')->label('Aparece no site')->inline(false),
                Textarea::make('description')->label('Descrição')->rows(2)->markAsRequired()->columnSpanFull(),
            ]),
            Section::make('Preço e limites')
                ->description('Mudar preço, periodicidade ou limites cria uma nova versão. Quem já assina continua na versão contratada.')
                ->columns(2)
                ->schema([
                    TextInput::make('price')->label('Preço (R$)')->markAsRequired()
                        ->helperText('Por exemplo 199,90. Zero só em plano fora do site: não gera fatura.'),
                    Select::make('billing_period')->label('Periodicidade')->options(self::PERIODS)->markAsRequired(),
                    TextInput::make('max_professionals')->label('Dentistas')->helperText('Em branco: ilimitado.'),
                    TextInput::make('max_users')->label('Usuários')->helperText('Todos, com o titular e os dentistas. Em branco: ilimitado.'),
                    TextInput::make('max_exam_storage_gb')->label('Armazenamento de exames (GB)')->helperText('Em branco: ilimitado.'),
                ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function data(array $data): PlanData
    {
        return new PlanData(
            self::text($data, 'name'),
            self::text($data, 'description'),
            self::cents(self::text($data, 'price')),
            self::text($data, 'billing_period'),
            self::limit(self::text($data, 'max_professionals')),
            self::limit(self::text($data, 'max_users')),
            self::limit(self::text($data, 'max_exam_storage_gb')),
            (bool) ($data['visible_on_site'] ?? false),
        );
    }

    /**
     * The state of the form for a plan that exists.
     *
     * @return array<string, mixed>
     */
    public static function fill(PlanData $plan): array
    {
        return [
            'name' => $plan->name,
            'description' => $plan->description,
            'price' => PlanView::amount((int) $plan->priceCents),
            'billing_period' => $plan->billingPeriod,
            'max_professionals' => (string) $plan->maxProfessionals,
            'max_users' => (string) $plan->maxUsers,
            'max_exam_storage_gb' => (string) $plan->maxExamStorageGb,
            'visible_on_site' => $plan->visibleOnSite,
        ];
    }

    /** @return array<string, string> field of the violation => field of the form */
    public static function errorFields(string $statePath): array
    {
        $fields = [];

        foreach (self::FIELDS as $field) {
            $fields[$field] = "{$statePath}.{$field}";
        }

        return $fields;
    }

    /** "1.234,56", "1234,5" or "1234" in cents, without going through a fractional number (D-04). */
    private static function cents(string $value): ?int
    {
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{1,9}|\d{1,3}(?:\.\d{3}){1,2})(?:,(\d{1,2}))?$/D', $value, $parts) !== 1) {
            return self::UNREADABLE;
        }

        return (int) str_replace('.', '', $parts[1]) * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    private static function limit(string $value): ?int
    {
        if ($value === '') {
            return null;
        }

        return preg_match('/^\d{1,9}$/D', $value) === 1 ? (int) $value : self::UNREADABLE;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function text(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }
}

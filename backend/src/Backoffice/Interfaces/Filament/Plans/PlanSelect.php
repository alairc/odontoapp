<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Plans;

use Filament\Forms\Components\Select;
use OdontoApp\Backoffice\Application\Plans\ListPlans;

/** The choice of a plan for an account: only the active ones (RN-ASS-006). */
final class PlanSelect
{
    public static function make(string $name): Select
    {
        return Select::make($name)->label('Plano')->markAsRequired()
            ->options(static fn (): array => self::options())
            ->helperText('Só os planos ativos. O preço e os limites ficam os da versão atual do plano.');
    }

    /** @return array<string, string> */
    private static function options(): array
    {
        $options = [];

        foreach (app(ListPlans::class)->handle() as $record) {
            if ($record->active) {
                $options[$record->planId->value] = PlanView::option($record);
            }
        }

        return $options;
    }
}

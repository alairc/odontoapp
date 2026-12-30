<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use OdontoApp\Backoffice\Application\Plans\ListPlans;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanView;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanRecord;

/** The plans of the platform (RN-BKO-019, RN-ASS-001), over the use case. */
final class PlansPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'planos';

    protected static ?string $navigationLabel = 'Planos';

    protected static ?int $navigationSort = 2;

    public function getTitle(): string
    {
        return 'Planos';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label('Novo plano')->url(CreatePlanPage::getUrl()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(static fn (): array => array_map(self::row(...), app(ListPlans::class)->handle()))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Plano')->description(static fn (array $record): string => $record['limits']),
                TextColumn::make('price')->label('Preço'),
                TextColumn::make('site')->label('Site'),
                TextColumn::make('status')->label('Situação')->badge()
                    ->color(static fn (string $state): string => $state === 'Ativo' ? 'success' : 'gray'),
                TextColumn::make('accounts')->label('Contas')->numeric(),
            ])
            ->recordUrl(static fn (array $record): string => PlanPage::getUrl(['planId' => $record['plan_id']]))
            ->emptyStateHeading('Nenhum plano ainda')
            ->emptyStateDescription('Crie o primeiro plano para poder criar contas.');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /** @return array<string, mixed> */
    private static function row(PlanRecord $record): array
    {
        $plan = $record->plan;

        return [
            '__key' => $record->planId->value,
            'plan_id' => $record->planId->value,
            'name' => $plan->name,
            'limits' => PlanView::limits($plan->maxProfessionals, $plan->maxUsers, $plan->maxExamStorageGb),
            'price' => PlanView::price((int) $plan->priceCents, $plan->billingPeriod),
            'site' => $plan->visibleOnSite ? 'Aparece' : 'Não aparece',
            'status' => $record->active ? 'Ativo' : 'Desativado',
            'accounts' => $record->accounts,
        ];
    }
}

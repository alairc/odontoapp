<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use OdontoApp\Backoffice\Application\Accounts\AccountListItem;
use OdontoApp\Backoffice\Application\Accounts\ListAccounts;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;

/**
 * The accounts (RN-BKO-021): search by name, document or e-mail of the
 * titular, 25 a page. A table over the use case, no Resource nor Eloquent
 * (ADR-0016 §6).
 */
final class AccountsPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'contas';

    protected static ?string $navigationLabel = 'Contas';

    protected static ?int $navigationSort = 1;

    public function getTitle(): string
    {
        return 'Contas';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label('Nova conta')->url(CreateAccountPage::getUrl()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(static function (?string $search, int|string $page) {
                $list = app(ListAccounts::class)->handle((string) $search, (int) $page);
                $rows = array_map(self::row(...), $list->items);

                return new LengthAwarePaginator($rows, $list->total, $list->perPage, $list->page);
            })
            ->searchable()
            ->searchPlaceholder('Nome, CPF/CNPJ ou e-mail do titular')
            ->paginated([ListAccounts::PER_PAGE])
            ->defaultPaginationPageOption(ListAccounts::PER_PAGE)
            ->columns([
                TextColumn::make('trade_name')->label('Nome fantasia')->description(static fn (array $record): string => $record['legal_name']),
                TextColumn::make('document')->label('CPF/CNPJ'),
                TextColumn::make('titular')->label('Titular')->description(static fn (array $record): ?string => $record['titular_email']),
                TextColumn::make('titular_state')->label('Situação do titular')->badge()
                    ->formatStateUsing(static fn (string $state): string => AccountView::titularState($state))
                    ->color(static fn (string $state): string => AccountView::titularColor($state)),
                TextColumn::make('plan')->label('Plano'),
                TextColumn::make('situation')->label('Situação')->badge()
                    ->color(static fn (array $record): string => $record['situation_color'])
                    ->description(static fn (array $record): ?string => $record['overdue']),
                TextColumn::make('users_count')->label('Usuários')->numeric(),
                TextColumn::make('registered_at')->label('Cadastro'),
            ])
            ->recordUrl(static fn (array $record): string => AccountPage::getUrl(['clinicId' => $record['clinic_id']]))
            ->emptyStateHeading('Nenhuma conta encontrada');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /** @return array<string, mixed> */
    private static function row(AccountListItem $item): array
    {
        return [
            '__key' => $item->clinicId,
            'clinic_id' => $item->clinicId,
            'trade_name' => $item->tradeName,
            'legal_name' => $item->legalName,
            'document' => AccountView::document($item->contractorType, $item->document),
            'titular' => $item->titularName ?? '—',
            'titular_email' => $item->titularEmail,
            'titular_state' => $item->titularState,
            'plan' => $item->planName ?? 'Sem plano',
            'situation' => AccountView::situation($item->situation),
            'situation_color' => AccountView::situationColor($item->situation),
            'overdue' => AccountView::overdue($item->situation),
            'users_count' => $item->usersCount,
            'registered_at' => AccountView::date($item->registeredAt),
        ];
    }
}

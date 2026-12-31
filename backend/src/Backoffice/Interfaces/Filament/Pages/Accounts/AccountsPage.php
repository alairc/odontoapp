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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use OdontoApp\Backoffice\Application\Accounts\AccountListItem;
use OdontoApp\Backoffice\Application\Accounts\ListAccounts;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;

/**
 * The accounts (RN-BKO-021): search by name, document or e-mail of the
 * titular, 25 a page, and a filter by situation, which the panel opens chosen
 * (?situacao=). A table over the use case, no Resource nor Eloquent
 * (ADR-0016 §6).
 */
final class AccountsPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'contas';

    protected static ?string $navigationLabel = 'Contas';

    protected static ?int $navigationSort = 1;

    /** The situation the list opens with. */
    #[Url(as: 'situacao')]
    public string $situation = '';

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
            ->records(static function (?string $search, array $filters, int|string $page) {
                $situation = $filters['situation']['value'] ?? null;
                $list = app(ListAccounts::class)->handle((string) $search, (int) $page, is_string($situation) && isset(AccountView::SITUATIONS[$situation]) ? $situation : null);
                $rows = array_map(self::row(...), $list->items);

                return new LengthAwarePaginator($rows, $list->total, $list->perPage, $list->page);
            })
            ->filters([
                SelectFilter::make('situation')->label('Situação')->options(AccountView::SITUATIONS)
                    ->default(isset(AccountView::SITUATIONS[$this->situation]) ? $this->situation : null),
            ])
            ->searchable()
            ->searchPlaceholder('Nome, CPF/CNPJ ou e-mail do titular')
            ->paginated([ListAccounts::PER_PAGE])
            ->defaultPaginationPageOption(ListAccounts::PER_PAGE)
            ->columns([
                TextColumn::make('trade_name')->label('Nome fantasia')->description(static fn (array $record): string => $record['legal_name']),
                TextColumn::make('situation')->label('Situação')->badge()
                    ->color(static fn (array $record): string => $record['situation_color'])
                    ->description(static fn (array $record): ?string => $record['overdue']),
                TextColumn::make('document')->label('CPF/CNPJ'),
                TextColumn::make('titular')->label('Titular')->description(static fn (array $record): ?string => $record['titular_email']),
                TextColumn::make('titular_state')->label('Situação do titular')->badge()
                    ->formatStateUsing(static fn (string $state): string => AccountView::titularState($state))
                    ->color(static fn (string $state): string => AccountView::titularColor($state)),
                TextColumn::make('plan')->label('Plano'),
                TextColumn::make('users_count')->label('Usuários')->numeric(),
                TextColumn::make('patients')->label('Pacientes'),
                TextColumn::make('appointments')->label('Agendamentos no mês'),
                TextColumn::make('storage')->label('Armazenamento')->description(static fn (array $record): ?string => $record['counted_at']),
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
            'patients' => $item->usage === null ? '—' : AccountView::count($item->usage->patients),
            'appointments' => $item->usage === null ? '—' : AccountView::count($item->usage->appointmentsInMonth),
            'storage' => $item->usage === null ? '—' : AccountView::storage($item->usage->examStorageBytes),
            'counted_at' => $item->usage === null ? null : 'Contado em '.AccountView::date($item->usage->countedAt),
            'registered_at' => AccountView::date($item->registeredAt),
        ];
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Signups;

use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use OdontoApp\Backoffice\Application\Signups\ListSignups;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Signups\SignupView;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupRecord;

/** The sign-ups of the site in analysis, the oldest first (RN-ASS-030); more than 20 days waiting stands out (RN-ASS-033). */
final class SignupsPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'cadastros';

    protected static ?string $navigationLabel = 'Cadastros';

    protected static ?int $navigationSort = 2;

    public function getTitle(): string
    {
        return 'Cadastros do site';
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(static fn (): array => array_map(self::row(...), app(ListSignups::class)->handle()))
            ->paginated(false)
            ->columns([
                TextColumn::make('trade_name')->label('Nome fantasia')->description(static fn (array $record): string => $record['legal_name']),
                TextColumn::make('document')->label('CPF/CNPJ'),
                TextColumn::make('titular')->label('Titular')->description(static fn (array $record): string => $record['titular_email']),
                TextColumn::make('plan')->label('Plano pedido'),
                TextColumn::make('waiting')->label('Esperando há')->badge()
                    ->color(static fn (array $record): string => $record['late'] ? 'danger' : 'gray')
                    ->description(static fn (array $record): string => "Expira em {$record['expires_at']}"),
                TextColumn::make('alerts')->label('Alertas')->badge()->color('warning')->placeholder('Nenhum'),
            ])
            ->recordUrl(static fn (array $record): string => SignupPage::getUrl(['signupId' => $record['signup_id']]))
            ->emptyStateHeading('Nenhum cadastro em análise');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /** @return array<string, mixed> */
    private static function row(SignupRecord $signup): array
    {
        return [
            '__key' => $signup->signupId->value,
            'signup_id' => $signup->signupId->value,
            'trade_name' => $signup->tradeName,
            'legal_name' => $signup->legalName,
            'document' => AccountView::document($signup->contractorType, $signup->document),
            'titular' => $signup->titularName,
            'titular_email' => $signup->titularEmail,
            'plan' => $signup->planName,
            'waiting' => SignupView::waiting($signup->daysPending),
            'late' => $signup->isLate(),
            'expires_at' => AccountView::date($signup->expiresAt),
            'alerts' => SignupView::alerts($signup),
        ];
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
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
use OdontoApp\Backoffice\Application\Invoices\ChangePaymentInstructions;
use OdontoApp\Backoffice\Application\Invoices\GetPaymentInstructions;
use OdontoApp\Backoffice\Application\Invoices\InvoiceList;
use OdontoApp\Backoffice\Application\Invoices\ListInvoices;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ShowsDomainErrors;
use OdontoApp\Backoffice\Interfaces\Filament\Invoices\InvoiceView;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanView;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The invoices of the platform, or of one account (?conta=), by state, and the instructions of payment (RN-BKO-029). */
final class InvoicesPage extends Page implements HasTable
{
    use InteractsWithTable;
    use ShowsDomainErrors;

    /** The state of the form of the open modal (Filament). */
    private const string MODAL = 'mountedActions.0.data';

    protected static ?string $slug = 'faturas';

    protected static ?string $navigationLabel = 'Faturas';

    protected static ?int $navigationSort = 4;

    #[Url(as: 'conta')]
    public string $clinicId = '';

    /** The state the list opens with. */
    #[Url(as: 'situacao')]
    public string $state = '';

    public function mount(): void
    {
        $this->clinic();
    }

    public function getTitle(): string
    {
        return $this->clinicId === '' ? 'Faturas' : 'Faturas da conta';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('all')->label('Ver todas as contas')->color('gray')->url(self::getUrl())->visible(fn (): bool => $this->clinicId !== ''),
            $this->instructionsAction(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (array $filters, int|string $page): LengthAwarePaginator {
                $state = $filters['state']['value'] ?? null;
                $list = app(ListInvoices::class)->handle($this->clinic(), is_string($state) && isset(InvoiceView::STATES[$state]) ? $state : null, (int) $page);

                return new LengthAwarePaginator(array_map(static fn (InvoiceRecord $invoice): array => self::row($invoice, $list), $list->invoices), $list->total, $list->perPage, $list->page);
            })
            ->filters([SelectFilter::make('state')->label('Situação')->options(InvoiceView::STATES)
                ->default(isset(InvoiceView::STATES[$this->state]) ? $this->state : null)])
            ->paginated([ListInvoices::PER_PAGE])
            ->defaultPaginationPageOption(ListInvoices::PER_PAGE)
            ->columns([
                TextColumn::make('number')->label('Nº'),
                TextColumn::make('account')->label('Conta')->description(static fn (array $record): string => $record['plan']),
                TextColumn::make('period')->label('Período'),
                TextColumn::make('amount')->label('Valor'),
                TextColumn::make('due_on')->label('Vencimento'),
                TextColumn::make('state')->label('Situação')->badge()
                    ->formatStateUsing(static fn (string $state): string => InvoiceView::state($state))
                    ->color(static fn (string $state): string => InvoiceView::color($state)),
                TextColumn::make('fiscal_note')->label('Nota fiscal'),
            ])
            ->recordUrl(static fn (array $record): string => InvoicePage::getUrl(['invoiceId' => $record['invoice_id']]))
            ->emptyStateHeading('Nenhuma fatura encontrada')
            ->emptyStateDescription('As faturas saem sozinhas no dia do ciclo de cada conta.');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    private function instructionsAction(): Action
    {
        return Action::make('instructions')
            ->label('Instruções de pagamento')
            ->modalHeading('Instruções de pagamento')
            ->modalDescription('Este texto vai no e-mail de cada fatura nova, para todas as clínicas.')
            ->fillForm(static fn (): array => ['instructions' => app(GetPaymentInstructions::class)->handle()])
            ->schema([
                Textarea::make('instructions')->label('Como pagar')->markAsRequired()->rows(8)
                    ->helperText('Chave PIX, dados bancários ou link. Até 2.000 caracteres.'),
            ])
            ->modalSubmitActionLabel('Salvar')
            ->action(function (array $data, Action $action, ChangePaymentInstructions $change): void {
                $done = $this->runUseCase(static function () use ($change, $data): bool {
                    $change->handle((string) ($data['instructions'] ?? ''), (string) request()->ip());

                    return true;
                }, ['instructions' => self::MODAL.'.instructions']);

                if ($done !== true) {
                    $action->halt();
                }

                Notification::make()->title('Instruções salvas.')->success()->send();
            });
    }

    /** The account of the URL. */
    private function clinic(): ?Uuid
    {
        if ($this->clinicId === '') {
            return null;
        }

        try {
            return new Uuid($this->clinicId);
        } catch (DomainException) {
            // A typed URL with a broken id.
            throw new NotFoundHttpException;
        }
    }

    /** @return array<string, mixed> */
    private static function row(InvoiceRecord $invoice, InvoiceList $list): array
    {
        return [
            '__key' => $invoice->invoiceId->value,
            'invoice_id' => $invoice->invoiceId->value,
            'number' => (string) $invoice->number,
            'account' => $list->accountNames[$invoice->clinicId->value] ?? '—',
            'plan' => $invoice->planName,
            'period' => InvoiceView::period($invoice),
            'amount' => 'R$ '.PlanView::amount($invoice->amountCents()),
            'due_on' => $invoice->dueOn->format('d/m/Y'),
            'state' => $invoice->state,
            'fiscal_note' => $invoice->fiscalNoteNumber ?? '—',
        ];
    }
}

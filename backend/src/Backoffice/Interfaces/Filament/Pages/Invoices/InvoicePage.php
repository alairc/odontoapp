<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices;

use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use OdontoApp\Backoffice\Application\Invoices\CancelAccountInvoice;
use OdontoApp\Backoffice\Application\Invoices\DiscountInvoice;
use OdontoApp\Backoffice\Application\Invoices\GetInvoice;
use OdontoApp\Backoffice\Application\Invoices\InvoiceDetails;
use OdontoApp\Backoffice\Application\Invoices\RecordInvoicePayment;
use OdontoApp\Backoffice\Application\Invoices\RegisterInvoiceFiscalNote;
use OdontoApp\Backoffice\Application\Invoices\ReverseInvoicePayment;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ConfirmsStepUp;
use OdontoApp\Backoffice\Interfaces\Filament\Invoices\InvoiceView;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanForm;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanView;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalFileData;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalNoteData;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoicePaymentData;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\ReversedPaymentRecord;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One invoice and what an operator does with it (RN-ASS-053, RN-ASS-054,
 * RN-ASS-057). Cancelling it and taking back a payment ask for a new code of
 * the authenticator (RN-BKO-016).
 */
final class InvoicePage extends Page
{
    use ConfirmsStepUp;

    /** The state of the form of the open modal (Filament). */
    private const string MODAL = 'mountedActions.0.data';

    protected static ?string $slug = 'faturas/{invoiceId}';

    protected static bool $shouldRegisterNavigation = false;

    public string $invoiceId = '';

    private ?InvoiceDetails $details = null;

    public function mount(string $invoiceId): void
    {
        $this->invoiceId = $invoiceId;
        $this->details();
    }

    public function getTitle(): string
    {
        return "Fatura nº {$this->invoice()->number}";
    }

    public function getBreadcrumbs(): array
    {
        return [InvoicesPage::getUrl() => 'Faturas', $this->getTitle()];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->payAction(),
            $this->discountAction(),
            $this->fiscalNoteAction(),
            $this->reverseAction(),
            $this->cancelAction(),
            Action::make('account')->label('Ver conta')->color('gray')->url(fn (): string => AccountPage::getUrl(['clinicId' => $this->invoice()->clinicId->value])),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $invoice = $this->invoice();
        $billedTo = $invoice->billedTo;

        return $schema->components([
            Section::make('Fatura')->columns(2)->schema([
                Text::make(InvoiceView::state($invoice->state))->badge()->color(InvoiceView::color($invoice->state)),
                Text::make('Conta: '.$this->details()->accountName),
                Text::make("Plano: {$invoice->planName}, versão {$invoice->planVersion}"),
                Text::make('Período: '.InvoiceView::period($invoice)),
                Text::make('Emissão: '.$invoice->issuedOn->format('d/m/Y')),
                Text::make('Vencimento: '.$invoice->dueOn->format('d/m/Y').' · carência até '.$invoice->graceEndsOn->format('d/m/Y')),
                Text::make('Valor: R$ '.PlanView::amount($invoice->amountCents())),
                ...($invoice->discountCents === 0 ? [] : [
                    Text::make('Preço R$ '.PlanView::amount($invoice->priceCents).' com desconto de R$ '.PlanView::amount($invoice->discountCents).". Motivo: {$invoice->discountReason}"),
                ]),
                ...($invoice->cancelledOn === null ? [] : [
                    Text::make('Cancelada em '.$invoice->cancelledOn->format('d/m/Y').". Motivo: {$invoice->cancellationReason}")->columnSpanFull(),
                ]),
            ]),
            Section::make('Pagamento')->schema([
                Text::make($invoice->paidOn === null ? 'Nenhum pagamento registrado.' : 'Pago em '.$invoice->paidOn->format('d/m/Y').' · '.InvoiceView::method($invoice->paymentMethod).($invoice->paymentNote === null ? '' : " · {$invoice->paymentNote}")),
                ...array_map(static fn (ReversedPaymentRecord $reversal): Text => Text::make(
                    'Estornado em '.AccountView::dateTime($reversal->reversedAt).': R$ '.PlanView::amount($reversal->amountCents).' pagos em '.$reversal->paidOn->format('d/m/Y').". Motivo: {$reversal->reason}",
                ), $this->details()->reversals),
            ]),
            Section::make('Dados fiscais')->description('Como estavam no dia da emissão.')->columns(2)->schema([
                Text::make(($billedTo['type'] === 'individual' ? 'Nome completo: ' : 'Razão social: ').$billedTo['legalName']),
                Text::make('CPF/CNPJ: '.AccountView::document($billedTo['type'], $billedTo['document'])),
                Text::make('Inscrição municipal: '.($billedTo['municipalRegistration'] ?? '—')),
                Text::make('E-mail para nota fiscal: '.$billedTo['email']),
                Text::make('Endereço fiscal: '.AccountView::address($billedTo['address']))->columnSpanFull(),
            ]),
            Section::make('Nota fiscal')->schema([
                Text::make($invoice->fiscalNoteNumber === null || $invoice->fiscalNoteIssuedOn === null
                    ? 'Ainda não registrada.'
                    : "Nº {$invoice->fiscalNoteNumber}, de ".$invoice->fiscalNoteIssuedOn->format('d/m/Y').' · PDF: '.($invoice->hasFiscalPdf ? 'anexado' : 'falta').' · XML: '.($invoice->hasFiscalXml ? 'anexado' : 'falta')),
            ]),
        ]);
    }

    private function payAction(): Action
    {
        return Action::make('pay')
            ->label('Registrar pagamento')
            ->visible(fn (): bool => $this->invoice()->isUnpaid())
            ->modalHeading('Registrar pagamento')
            ->modalDescription(fn (): string => 'O valor recebido precisa ser o da fatura: R$ '.PlanView::amount($this->invoice()->amountCents()).'.')
            ->schema([
                DatePicker::make('paid_on')->label('Data do pagamento')->markAsRequired(),
                Select::make('method')->label('Forma')->options(InvoiceView::METHODS)->markAsRequired(),
                TextInput::make('amount')->label('Valor recebido (R$)')->markAsRequired(),
                Textarea::make('note')->label('Observação')->rows(2)->helperText('Opcional.'),
            ])
            ->modalSubmitActionLabel('Registrar')
            ->action(function (array $data, Action $action, RecordInvoicePayment $recordPayment): void {
                $this->change($action, fn () => $recordPayment->handle($this->invoice()->clinicId, $this->uuid(), new InvoicePaymentData(
                    self::day($data, 'paid_on'),
                    PlanForm::text($data, 'method'),
                    PlanForm::cents(PlanForm::text($data, 'amount')),
                    PlanForm::text($data, 'note'),
                ), (string) request()->ip()), ['paid_on', 'method', 'amount', 'note'], 'Pagamento registrado.');
            });
    }

    private function discountAction(): Action
    {
        return Action::make('discount')
            ->label('Dar desconto')
            ->visible(fn (): bool => $this->invoice()->isUnpaid())
            ->modalHeading('Dar desconto')
            ->modalDescription(fn (): string => 'Sobre o preço de R$ '.PlanView::amount($this->invoice()->priceCents).'. Um desconto novo substitui o anterior. Para isentar, cancele a fatura.')
            ->schema([
                TextInput::make('discount')->label('Desconto (R$)')->markAsRequired(),
                self::reasonField(),
            ])
            ->modalSubmitActionLabel('Dar desconto')
            ->action(function (array $data, Action $action, DiscountInvoice $discount): void {
                $this->change($action, fn () => $discount->handle($this->invoice()->clinicId, $this->uuid(), PlanForm::cents(PlanForm::text($data, 'discount')), PlanForm::text($data, 'reason'), (string) request()->ip()),
                    ['discount', 'reason'], 'Desconto concedido.');
            });
    }

    private function fiscalNoteAction(): Action
    {
        return Action::make('fiscalNote')
            ->label('Registrar nota fiscal')
            ->visible(fn (): bool => $this->invoice()->state !== InvoiceRecord::CANCELLED)
            ->modalHeading('Registrar nota fiscal')
            ->modalDescription('A clínica baixa os arquivos na aplicação. Um arquivo não enviado continua como está.')
            ->fillForm(fn (): array => [
                'number' => $this->invoice()->fiscalNoteNumber,
                'issued_on' => $this->invoice()->fiscalNoteIssuedOn?->format('Y-m-d'),
            ])
            ->schema([
                TextInput::make('number')->label('Número da nota')->markAsRequired(),
                DatePicker::make('issued_on')->label('Data da nota')->markAsRequired(),
                FileUpload::make('pdf')->label('PDF')->storeFiles(false)->helperText('Até 5 MB.'),
                FileUpload::make('xml')->label('XML')->storeFiles(false)->helperText('Até 5 MB.'),
            ])
            ->modalSubmitActionLabel('Registrar')
            ->action(function (array $data, Action $action, RegisterInvoiceFiscalNote $register): void {
                $this->change($action, fn () => $register->handle($this->invoice()->clinicId, $this->uuid(), new FiscalNoteData(
                    PlanForm::text($data, 'number'),
                    self::day($data, 'issued_on'),
                    self::file($data['pdf'] ?? null),
                    self::file($data['xml'] ?? null),
                ), (string) request()->ip()), ['number', 'issued_on', 'pdf', 'xml'], 'Nota fiscal registrada.');
            });
    }

    private function reverseAction(): Action
    {
        return Action::make('reverse')
            ->label('Estornar pagamento')
            ->color('danger')
            ->visible(fn (): bool => $this->invoice()->state === InvoiceRecord::PAID)
            ->modalHeading('Estornar pagamento')
            ->modalDescription(fn (): string => InvoiceView::reversalWarning($this->invoice()))
            ->schema(self::stepUpFields())
            ->modalSubmitActionLabel('Estornar')
            ->action(function (array $data, Action $action, ReverseInvoicePayment $reverse): void {
                $this->confirmed($data, $action);
                $this->change($action, fn () => $reverse->handle($this->invoice()->clinicId, $this->uuid(), PlanForm::text($data, 'reason'), (string) request()->ip()), ['reason'], 'Pagamento estornado.');
            });
    }

    private function cancelAction(): Action
    {
        return Action::make('cancelInvoice')
            ->label('Cancelar fatura')
            ->color('danger')
            ->visible(fn (): bool => $this->invoice()->isUnpaid())
            ->modalHeading('Cancelar fatura')
            ->modalDescription('A clínica deixa de dever esta fatura. Ela continua na lista e não volta a ficar aberta.')
            ->schema(self::stepUpFields())
            ->modalSubmitActionLabel('Cancelar fatura')
            ->modalCancelActionLabel('Voltar')
            ->action(function (array $data, Action $action, CancelAccountInvoice $cancel): void {
                $this->confirmed($data, $action);
                $this->change($action, fn () => $cancel->handle($this->invoice()->clinicId, $this->uuid(), PlanForm::text($data, 'reason'), (string) request()->ip()), ['reason'], 'Fatura cancelada.');
            });
    }

    private static function reasonField(): Textarea
    {
        return Textarea::make('reason')->label('Motivo')->markAsRequired()->rows(2)
            ->helperText('Fica na auditoria. Até '.AuditReason::MAX_LENGTH.' caracteres.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function confirmed(array $data, Action $action): void
    {
        if (! $this->confirmStepUp($data, self::MODAL)) {
            $action->halt();
        }
    }

    /**
     * @param  callable(): void  $work
     * @param  list<string>  $fields  the fields of the modal, named as in the use case
     */
    private function change(Action $action, callable $work, array $fields, string $message): void
    {
        $done = $this->runUseCase(static function () use ($work): bool {
            $work();

            return true;
        }, array_combine($fields, array_map(static fn (string $field): string => self::MODAL.".{$field}", $fields)));

        if ($done !== true) {
            $action->halt();
        }

        Notification::make()->title($message)->success()->send();
        // The data changed: read the invoice again and draw the page anew.
        $this->details = null;
        unset($this->cachedSchemas['content']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function day(array $data, string $key): string
    {
        return substr(PlanForm::text($data, $key), 0, 10);
    }

    private static function file(mixed $upload): ?FiscalFileData
    {
        return $upload instanceof TemporaryUploadedFile
            ? new FiscalFileData($upload->readStream(), (int) $upload->getSize())
            : null;
    }

    private function invoice(): InvoiceRecord
    {
        return $this->details()->invoice;
    }

    private function details(): InvoiceDetails
    {
        if ($this->details !== null) {
            return $this->details;
        }

        try {
            return $this->details = app(GetInvoice::class)->handle($this->uuid());
        } catch (DomainException $error) {
            if ($error->kind === ErrorKind::NotFound) {
                throw new NotFoundHttpException;
            }

            throw $error;
        }
    }

    private function uuid(): Uuid
    {
        try {
            return new Uuid($this->invoiceId);
        } catch (DomainException) {
            // A typed URL with a broken id: as an invoice that does not exist.
            throw new NotFoundHttpException;
        }
    }
}

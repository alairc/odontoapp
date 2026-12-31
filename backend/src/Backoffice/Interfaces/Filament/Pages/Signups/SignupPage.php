<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Signups;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use OdontoApp\Backoffice\Application\Accounts\CreatedAccount;
use OdontoApp\Backoffice\Application\Signups\ApproveSignup;
use OdontoApp\Backoffice\Application\Signups\GetSignup;
use OdontoApp\Backoffice\Application\Signups\RejectSignup;
use OdontoApp\Backoffice\Application\Signups\TitularProfile;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountForm;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ShowsDomainErrors;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\TellsCreatedAccount;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanSelect;
use OdontoApp\Backoffice\Interfaces\Filament\Signups\SignupView;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupRecord;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** One sign-up of the site, to approve with the final plan or refuse with a reason (RN-ASS-030 to RN-ASS-032). */
final class SignupPage extends Page
{
    use ShowsDomainErrors;
    use TellsCreatedAccount;

    /** The state of the form of the open modal (Filament). */
    private const string MODAL = 'mountedActions.0.data';

    protected static ?string $slug = 'cadastros/{signupId}';

    protected static bool $shouldRegisterNavigation = false;

    public string $signupId = '';

    private ?SignupRecord $signup = null;

    public function mount(string $signupId): void
    {
        $this->signupId = $signupId;
        $this->signup();
    }

    public function getTitle(): string
    {
        return $this->signup()->tradeName;
    }

    public function getBreadcrumbs(): array
    {
        return [SignupsPage::getUrl() => 'Cadastros', $this->getTitle()];
    }

    protected function getHeaderActions(): array
    {
        return [$this->approveAction(), $this->rejectAction()];
    }

    public function content(Schema $schema): Schema
    {
        $signup = $this->signup();

        return $schema->components([
            Section::make('Pedido')->columns(2)->schema([
                Text::make("Plano pedido: {$signup->planName}"),
                Text::make('Esperando há: '.SignupView::waiting($signup->daysPending))->badge()->color($signup->isLate() ? 'danger' : 'gray'),
                Text::make('E-mail confirmado em '.AccountView::dateTime($signup->confirmedAt)),
                Text::make('Sem decisão, expira em '.AccountView::date($signup->expiresAt)),
                ...array_map(static fn (string $alert): Text => Text::make($alert)->badge()->color('warning'), SignupView::alerts($signup)),
            ]),
            Section::make('Contratante')->columns(2)->schema([
                Text::make(AccountView::contractorType($signup->contractorType)),
                Text::make(AccountView::document($signup->contractorType, $signup->document)),
                Text::make($signup->legalName),
                Text::make('Inscrição municipal: '.($signup->municipalRegistration ?? '—')),
            ]),
            Section::make('Clínica')->columns(2)->schema([
                Text::make("Telefone comercial: {$signup->commercialPhone}"),
                Text::make("E-mail para nota fiscal: {$signup->invoiceEmail}"),
                Text::make('Endereço fiscal: '.AccountView::address($signup->fiscalAddress))->columnSpanFull(),
                Text::make('Endereço comercial: '.AccountView::address($signup->commercialAddress))->columnSpanFull(),
            ]),
            Section::make('Titular')->columns(2)->schema([
                Text::make($signup->titularName),
                Text::make($signup->titularEmail),
                Text::make("Celular: {$signup->titularMobile}"),
                Text::make('Aceitou os Termos de Uso ('.$signup->termsVersion.') e a Política de Privacidade ('.$signup->privacyVersion.') em '.AccountView::dateTime($signup->termsAcceptedAt)),
            ]),
        ]);
    }

    private function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Aprovar')
            ->modalHeading('Aprovar cadastro')
            ->modalDescription('Cria a conta e envia ao titular o e-mail de boas-vindas, com o link para criar a senha. O link vale 72 horas.')
            ->fillForm(fn (): array => ['plan_id' => $this->signup()->planId->value, 'kind' => 'professional'])
            ->schema(static fn (): array => [PlanSelect::make('plan_id'), ...AccountForm::titularProfileFields()])
            ->modalSubmitActionLabel('Aprovar cadastro')
            ->action(function (array $data, Action $action, ApproveSignup $approve): void {
                $titular = AccountForm::titular($data);
                $created = $this->runUseCase(
                    fn (): CreatedAccount => $approve->handle(
                        $this->uuid(),
                        is_string($data['plan_id'] ?? null) ? $data['plan_id'] : '',
                        new TitularProfile($titular->kind, $titular->agendaColor, $titular->croNumber, $titular->croState),
                        (string) request()->ip(),
                    ),
                    array_map(static fn (string $field): string => self::MODAL.".{$field}", array_combine($fields = ['plan_id', 'kind', 'agenda_color', 'cro_number', 'cro_state'], $fields)),
                );

                if ($created === null) {
                    $action->halt();

                    return;
                }

                self::tellCreated($created, 'Cadastro aprovado.');
                $this->redirect(AccountPage::getUrl(['clinicId' => $created->clinicId->value]));
            });
    }

    private function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Recusar')
            ->color('danger')
            ->modalHeading('Recusar cadastro')
            ->modalDescription('O titular recebe uma mensagem padrão, sem o motivo. Os dados do pedido são apagados em 90 dias.')
            ->schema([
                Textarea::make('reason')->label('Motivo')->markAsRequired()->rows(2)
                    ->helperText('Só a equipe vê. Não escreva nome, documento nem e-mail. Até '.AuditReason::MAX_LENGTH.' caracteres.'),
            ])
            ->modalSubmitActionLabel('Recusar cadastro')
            ->action(function (array $data, Action $action, RejectSignup $reject): void {
                $reason = is_string($data['reason'] ?? null) ? $data['reason'] : '';
                $done = $this->runUseCase(function () use ($reject, $reason): bool {
                    $reject->handle($this->uuid(), $reason, (string) request()->ip());

                    return true;
                }, ['reason' => self::MODAL.'.reason'], self::MODAL.'.reason');

                if ($done === null) {
                    $action->halt();
                }

                Notification::make()->title('Cadastro recusado.')->success()->send();
                $this->redirect(SignupsPage::getUrl());
            });
    }

    private function signup(): SignupRecord
    {
        if ($this->signup !== null) {
            return $this->signup;
        }

        try {
            return $this->signup = app(GetSignup::class)->handle($this->uuid());
        } catch (DomainException $error) {
            throw $error->kind === ErrorKind::NotFound ? new NotFoundHttpException : $error;
        }
    }

    private function uuid(): Uuid
    {
        try {
            return new Uuid($this->signupId);
        } catch (DomainException) {
            // A typed URL with a broken id: as a request that does not exist.
            throw new NotFoundHttpException;
        }
    }
}

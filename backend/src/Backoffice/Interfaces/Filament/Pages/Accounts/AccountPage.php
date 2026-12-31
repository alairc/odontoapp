<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts;

use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use OdontoApp\Backoffice\Application\Accounts\AccountDetails;
use OdontoApp\Backoffice\Application\Accounts\ChangeAccountContractor;
use OdontoApp\Backoffice\Application\Accounts\ChangeAccountTitular;
use OdontoApp\Backoffice\Application\Accounts\DefineAccountPlan;
use OdontoApp\Backoffice\Application\Accounts\ExtendAccountTrial;
use OdontoApp\Backoffice\Application\Accounts\GetAccount;
use OdontoApp\Backoffice\Application\Accounts\ReactivateAccount;
use OdontoApp\Backoffice\Application\Accounts\ResendTitularInvitation;
use OdontoApp\Backoffice\Application\Accounts\SuspendAccount;
use OdontoApp\Backoffice\Application\Accounts\UpdateAccountProfile;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountForm;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ConfirmsStepUp;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicesPage;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanSelect;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanView;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One account (RN-BKO-021, RN-BKO-022, RN-BKO-025): registration data, titular,
 * users, plan (RN-ASS-025) and situation (RN-BKO-023), and the actions on it. The document and the titular change with a
 * reason and a new code of the authenticator (RN-BKO-016).
 */
final class AccountPage extends Page
{
    use ConfirmsStepUp;

    /** The state of the form of the open modal (Filament). */
    private const string MODAL = 'mountedActions.0.data';

    protected static ?string $slug = 'contas/{clinicId}';

    protected static bool $shouldRegisterNavigation = false;

    public string $clinicId = '';

    private ?AccountDetails $details = null;

    public function mount(string $clinicId): void
    {
        $this->clinicId = $clinicId;
        $this->details();
    }

    public function getTitle(): string
    {
        return $this->details()->account->profile->tradeName;
    }

    public function getBreadcrumbs(): array
    {
        return [AccountsPage::getUrl() => 'Contas', $this->getTitle()];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->editProfileAction(),
            $this->changeContractorAction(),
            $this->resendInvitationAction(),
            $this->changeTitularAction(),
            $this->definePlanAction(),
            $this->extendTrialAction(),
            $this->suspendAction(),
            $this->reactivateAction(),
            Action::make('invoices')->label('Ver faturas')->color('gray')->url(fn (): string => InvoicesPage::getUrl(['conta' => $this->clinicId])),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $details = $this->details();
        $account = $details->account;
        $profile = $account->profile;
        $titular = $details->titular;

        return $schema->components([
            Section::make('Contratante')->columns(2)->schema([
                Text::make('Tipo: '.AccountView::contractorType($account->contractor->type)),
                Text::make('CPF/CNPJ: '.AccountView::document($account->contractor->type, $account->contractor->document)),
                Text::make(($account->contractor->type === 'individual' ? 'Nome completo: ' : 'Razão social: ').$account->contractor->legalName),
                Text::make('Inscrição municipal: '.($account->contractor->municipalRegistration ?? '—')),
            ]),
            Section::make('Perfil')->columns(2)->schema([
                Text::make('Telefone comercial: '.$profile->commercialPhone),
                Text::make('E-mail para nota fiscal: '.$profile->invoiceEmail),
                Text::make('Fuso horário: '.(AccountForm::TIME_ZONES[$profile->timeZone ?? ''] ?? (string) $profile->timeZone)),
                Text::make('Cadastro: '.AccountView::dateTime($account->registeredAt)),
                Text::make('Endereço fiscal: '.AccountView::address($profile->fiscalAddress))->columnSpanFull(),
                Text::make('Endereço comercial: '.AccountView::address($profile->commercialAddress))->columnSpanFull(),
            ]),
            Section::make('Situação')->columns(2)->schema($this->situationTexts()),
            Section::make('Assinatura')->columns(2)->schema($this->subscriptionTexts()),
            Section::make('Uso')->columns(2)->schema($this->usageTexts()),
            Section::make('Titular')->columns(2)->schema([
                Text::make('Situação: '.AccountView::titularState($titular->state))->badge()->color(AccountView::titularColor($titular->state)),
                Text::make(($titular->name ?? '—').($titular->email === null ? '' : " · {$titular->email}")),
                ...($titular->invitationExpiresAt === null ? [] : [
                    Text::make('Convite válido até '.AccountView::dateTime($titular->invitationExpiresAt)),
                ]),
            ]),
            Section::make('Usuários ('.count($details->members).')')->schema(
                $details->members === []
                    ? [Text::make('Nenhum usuário ainda.')]
                    : array_map(static fn (AccountMember $member): Text => Text::make(
                        "{$member->name} · {$member->email} · ".AccountView::kind($member->kind).($member->isTitular ? ' · titular' : ''),
                    ), $details->members),
            ),
        ]);
    }

    /** @return list<Text> */
    private function usageTexts(): array
    {
        $usage = $this->details()->usage;

        if ($usage === null) {
            return [Text::make('Ainda não contado. A contagem roda uma vez por dia, de madrugada.')];
        }

        return [
            Text::make('Pacientes: '.AccountView::count($usage->patients)),
            Text::make('Agendamentos no mês: '.AccountView::count($usage->appointmentsInMonth)),
            Text::make('Armazenamento de exames: '.AccountView::storage($usage->examStorageBytes)),
            Text::make('Contado em '.AccountView::dateTime($usage->countedAt)),
        ];
    }

    private function editProfileAction(): Action
    {
        return Action::make('editProfile')
            ->label('Editar dados')
            ->modalHeading('Editar dados da conta')
            ->modalWidth(Width::FourExtraLarge)
            ->fillForm(fn (): array => AccountForm::fill($this->details()->account->contractor, $this->details()->account->profile))
            ->schema(AccountForm::profileSections())
            ->modalSubmitActionLabel('Salvar')
            ->action(function (array $data, Action $action, UpdateAccountProfile $update): void {
                $done = $this->runUseCase(function () use ($update, $data): bool {
                    $update->handle($this->uuid(), AccountForm::profile($data), (string) request()->ip());

                    return true;
                }, AccountForm::errorFields(self::MODAL, (bool) ($data['same_address'] ?? false)));

                $this->finish($action, $done, 'Dados salvos.');
            });
    }

    private function changeContractorAction(): Action
    {
        return Action::make('changeContractor')
            ->label('Alterar documento/tipo')
            ->color('warning')
            ->modalHeading('Alterar contratante')
            ->modalDescription('Muda quem assina a assinatura. Precisa de motivo e do código do autenticador.')
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(fn (): array => AccountForm::fill($this->details()->account->contractor, $this->details()->account->profile))
            ->schema([AccountForm::contractorSection(), ...self::stepUpFields()])
            ->modalSubmitActionLabel('Alterar')
            ->action(function (array $data, Action $action, ChangeAccountContractor $change): void {
                if (! $this->confirmStepUp($data, self::MODAL)) {
                    $action->halt();
                }

                $done = $this->runUseCase(function () use ($change, $data): bool {
                    $change->handle($this->uuid(), AccountForm::contractor($data), (string) ($data['reason'] ?? ''), (string) request()->ip());

                    return true;
                }, [...AccountForm::errorFields(self::MODAL), 'reason' => self::MODAL.'.reason']);

                $this->finish($action, $done, 'Contratante alterado.');
            });
    }

    private function resendInvitationAction(): Action
    {
        return Action::make('resendInvitation')
            ->label('Reenviar convite')
            ->visible(fn (): bool => $this->details()->canInviteTitular())
            ->modalHeading('Reenviar convite do titular')
            ->modalDescription('O convite anterior deixa de valer. O novo link vale 72 horas.')
            ->fillForm(fn (): array => [
                'name' => $this->details()->titular->name,
                'email' => $this->details()->titular->email,
                'kind' => 'professional',
            ])
            ->schema(AccountForm::titularFields())
            ->modalSubmitActionLabel('Enviar convite')
            ->action(function (array $data, Action $action, ResendTitularInvitation $resend): void {
                $emailed = false;
                $done = $this->runUseCase(function () use ($resend, $data, &$emailed): bool {
                    $emailed = $resend->handle($this->uuid(), AccountForm::titular($data), (string) request()->ip());

                    return true;
                }, AccountForm::errorFields(self::MODAL, titularPath: ''));

                $this->finish($action, $done, $emailed ? 'Convite enviado.' : 'Convite criado, mas o e-mail não saiu. Use "Reenviar convite".', $emailed);
            });
    }

    private function changeTitularAction(): Action
    {
        return Action::make('changeTitular')
            ->label('Trocar titular')
            ->color('warning')
            ->visible(fn (): bool => $this->details()->canChangeTitular())
            ->modalHeading('Trocar titular')
            ->modalDescription('O titular atual continua como usuário, com todas as permissões. Os dois recebem um e-mail.')
            ->schema(fn (): array => [
                Select::make('new_titular')->label('Novo titular')->markAsRequired()->options($this->candidates()),
                ...self::stepUpFields(),
            ])
            ->modalSubmitActionLabel('Trocar titular')
            ->action(function (array $data, Action $action, ChangeAccountTitular $change): void {
                $selected = is_string($data['new_titular'] ?? null) ? $data['new_titular'] : '';

                if ($selected === '') {
                    $this->addError(self::MODAL.'.new_titular', 'Escolha o novo titular.');
                    $action->halt();
                }

                if (! $this->confirmStepUp($data, self::MODAL)) {
                    $action->halt();
                }

                $done = $this->runUseCase(function () use ($change, $data, $selected): bool {
                    $change->handle($this->uuid(), new Uuid($selected), (string) ($data['reason'] ?? ''), (string) request()->ip());

                    return true;
                }, ['reason' => self::MODAL.'.reason'], self::MODAL.'.new_titular');

                $this->finish($action, $done, 'Titular trocado.');
            });
    }

    private function definePlanAction(): Action
    {
        return Action::make('definePlan')
            ->label('Definir plano')
            ->visible(fn (): bool => $this->details()->subscription === null)
            ->modalHeading('Definir plano da conta')
            ->modalDescription('Os 60 dias de teste contam do cadastro da conta. Se já passaram, a primeira fatura é de hoje.')
            ->schema([PlanSelect::make('plan_id')])
            ->modalSubmitActionLabel('Definir plano')
            ->action(function (array $data, Action $action, DefineAccountPlan $define): void {
                $done = $this->runUseCase(function () use ($define, $data): bool {
                    $define->handle($this->uuid(), is_string($data['plan_id'] ?? null) ? $data['plan_id'] : '', (string) request()->ip());

                    return true;
                }, ['plan_id' => self::MODAL.'.plan_id'], self::MODAL.'.plan_id');

                $this->finish($action, $done, 'Plano definido.');
            });
    }

    private function extendTrialAction(): Action
    {
        return Action::make('extendTrial')
            ->label('Prorrogar teste')
            ->visible(fn (): bool => $this->details()->inTrial)
            ->modalHeading('Prorrogar o período de teste')
            ->modalDescription('A primeira fatura sai no dia seguinte ao fim do teste.')
            ->schema([
                DatePicker::make('trial_ends_on')->label('Novo fim do teste')->markAsRequired(),
                self::reasonField(),
            ])
            ->modalSubmitActionLabel('Prorrogar')
            ->action(function (array $data, Action $action, ExtendAccountTrial $extend): void {
                $done = $this->runUseCase(function () use ($extend, $data): bool {
                    $extend->handle($this->uuid(), substr((string) ($data['trial_ends_on'] ?? ''), 0, 10), (string) ($data['reason'] ?? ''), (string) request()->ip());

                    return true;
                }, ['trial_ends_on' => self::MODAL.'.trial_ends_on', 'reason' => self::MODAL.'.reason'], self::MODAL.'.trial_ends_on');

                $this->finish($action, $done, 'Teste prorrogado.');
            });
    }

    private function suspendAction(): Action
    {
        return Action::make('suspend')
            ->label('Suspender conta')
            ->color('danger')
            ->visible(fn (): bool => ! $this->details()->isSuspended())
            ->modalHeading('Suspender conta')
            ->modalDescription('Todos os usuários saem do sistema e ninguém entra até a conta ser reativada. Os links de anamnese param de funcionar. Nenhum dado é apagado.')
            ->schema([self::reasonField()])
            ->modalSubmitActionLabel('Suspender')
            ->action(function (array $data, Action $action, SuspendAccount $suspend): void {
                $done = $this->runUseCase(function () use ($suspend, $data): bool {
                    $suspend->handle($this->uuid(), (string) ($data['reason'] ?? ''), (string) request()->ip());

                    return true;
                }, ['reason' => self::MODAL.'.reason'], self::MODAL.'.reason');

                $this->finish($action, $done, 'Conta suspensa.');
            });
    }

    private function reactivateAction(): Action
    {
        return Action::make('reactivate')
            ->label('Reativar conta')
            ->visible(fn (): bool => $this->details()->isSuspended())
            ->modalHeading('Reativar conta')
            ->modalDescription(fn (): string => $this->details()->situation->delinquentSince === null
                ? 'Os usuários voltam a entrar. O período de teste não é esticado pelos dias da suspensão.'
                : 'A conta tem fatura em atraso: volta como inadimplente, com acesso só à tela de pagamento, até o pagamento ser registrado.')
            ->schema([self::reasonField()])
            ->modalSubmitActionLabel('Reativar')
            ->action(function (array $data, Action $action, ReactivateAccount $reactivate): void {
                $done = $this->runUseCase(function () use ($reactivate, $data): bool {
                    $reactivate->handle($this->uuid(), (string) ($data['reason'] ?? ''), (string) request()->ip());

                    return true;
                }, ['reason' => self::MODAL.'.reason'], self::MODAL.'.reason');

                $this->finish($action, $done, 'Conta reativada.');
            });
    }

    private static function reasonField(): Textarea
    {
        return Textarea::make('reason')->label('Motivo')->markAsRequired()->rows(2)
            ->helperText('Fica na auditoria. Até '.AuditReason::MAX_LENGTH.' caracteres.');
    }

    /** @return list<Text> the situation, since when and why (RN-BKO-023, RN-ASS-066) */
    private function situationTexts(): array
    {
        $situation = $this->details()->situation;
        $overdue = AccountView::overdue($situation);

        return [
            Text::make(AccountView::situation($situation))->badge()->color(AccountView::situationColor($situation)),
            ...($overdue === null ? [] : [Text::make($overdue)]),
            ...($situation->suspendedAt === null ? [] : [
                Text::make('Suspensa em '.AccountView::dateTime($situation->suspendedAt)),
                Text::make('Motivo: '.$situation->suspensionReason)->columnSpanFull(),
            ]),
        ];
    }

    /** @return list<Text> the plan hired and the trial (RN-ASS-025, RN-ASS-040) */
    private function subscriptionTexts(): array
    {
        $subscription = $this->details()->subscription;

        if ($subscription === null) {
            return [
                Text::make('Sem plano')->badge()->color('warning'),
                Text::make('Conta anterior aos planos: 5 GB para exames e usuários sem limite, até alguém definir o plano.'),
            ];
        }

        $newer = $subscription->currentVersion > $subscription->planVersion ? " (o plano já está na versão {$subscription->currentVersion})" : '';

        return [
            Text::make("Plano: {$subscription->planName}, versão {$subscription->planVersion}{$newer}"),
            Text::make('Preço: '.PlanView::price($subscription->priceCents, $subscription->billingPeriod)),
            Text::make(PlanView::limits($subscription->maxProfessionals, $subscription->maxUsers, $subscription->maxExamStorageGb))->columnSpanFull(),
            Text::make(($this->details()->inTrial ? 'Em teste até ' : 'Teste encerrado em ').$subscription->trialEndsOn->format('d/m/Y')),
            Text::make('Primeiro ciclo a partir de '.$subscription->firstCycleOn->format('d/m/Y')),
            Text::make('Próxima fatura em '.$subscription->nextCycleOn->format('d/m/Y')),
            ...($subscription->newPriceFrom === null ? [] : [
                Text::make('Até '.$subscription->newPriceFrom->modify('-1 day')->format('d/m/Y').', as faturas saem com o preço anterior: '.PlanView::price($subscription->billedPriceCents, $subscription->billedPeriod)),
            ]),
        ];
    }

    /** @return array<string, string> the users who may become titular */
    private function candidates(): array
    {
        $candidates = [];

        foreach ($this->details()->members as $member) {
            if (! $member->isTitular) {
                $candidates[$member->userId->value] = "{$member->name} ({$member->email})";
            }
        }

        return $candidates;
    }

    private function finish(Action $action, ?bool $done, string $message, bool $success = true): void
    {
        if ($done !== true) {
            $action->halt();
        }

        $notification = Notification::make()->title($message);
        ($success ? $notification->success() : $notification->warning()->persistent())->send();
        // The data changed: read the account again and draw the page anew.
        $this->details = null;
        unset($this->cachedSchemas['content']);
    }

    private function details(): AccountDetails
    {
        if ($this->details !== null) {
            return $this->details;
        }

        try {
            return $this->details = app(GetAccount::class)->handle($this->uuid());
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
            return new Uuid($this->clinicId);
        } catch (DomainException) {
            // A typed URL with a broken id: as an account that does not exist.
            throw new NotFoundHttpException;
        }
    }
}

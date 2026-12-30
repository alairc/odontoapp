<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use OdontoApp\Backoffice\Application\Accounts\CreateAccount;
use OdontoApp\Backoffice\Application\Accounts\CreatedAccount;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountForm;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ShowsDomainErrors;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanSelect;

/**
 * A new account (RN-BKO-020): contractor, profile and addresses, plan, titular. The
 * titular gets the invitation by e-mail; an invoice e-mail left blank is the
 * titular's.
 *
 * @property-read Schema $form
 */
final class CreateAccountPage extends Page
{
    use ShowsDomainErrors;

    protected static ?string $slug = 'contas/nova';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'contractor_type' => 'company',
            'time_zone' => 'America/Sao_Paulo',
            'same_address' => true,
            'titular' => ['kind' => 'professional'],
        ]);
    }

    public function getTitle(): string
    {
        return 'Nova conta';
    }

    public function create(CreateAccount $createAccount): void
    {
        /** @var array<string, mixed> $data */
        $data = $this->form->getState();
        /** @var array<string, mixed> $titular */
        $titular = is_array($data['titular'] ?? null) ? $data['titular'] : [];

        if (trim((string) ($data['invoice_email'] ?? '')) === '') {
            $data['invoice_email'] = $titular['email'] ?? '';
        }

        $created = $this->runUseCase(
            static fn (): CreatedAccount => $createAccount->handle(
                AccountForm::contractor($data),
                AccountForm::profile($data),
                AccountForm::titular($titular),
                is_string($data['plan_id'] ?? null) ? $data['plan_id'] : '',
                (string) request()->ip(),
            ),
            [...AccountForm::errorFields('data', (bool) ($data['same_address'] ?? false)), 'plan_id' => 'data.plan_id'],
        );

        if ($created === null) {
            return;
        }

        if ($created->invitationFailure === null && $created->emailed) {
            Notification::make()->title('Conta criada. O convite foi enviado ao titular.')->success()->send();
        } else {
            Notification::make()
                ->title('Conta criada, mas o convite do titular não foi enviado.')
                ->body(trim("{$created->invitationFailure?->getMessage()} Use \"Reenviar convite\" na conta."))
                ->warning()
                ->persistent()
                ->send();
        }

        if ($created->planFailure !== null) {
            Notification::make()
                ->title('A conta ficou sem plano.')
                ->body("{$created->planFailure->getMessage()} Use \"Definir plano\" na conta.")
                ->warning()
                ->persistent()
                ->send();
        }

        $this->redirect(AccountPage::getUrl(['clinicId' => $created->clinicId->value]));
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            AccountForm::contractorSection(),
            ...AccountForm::profileSections(),
            Section::make('Assinatura')
                ->description('A conta ganha 60 dias de teste a partir de hoje.')
                ->schema([PlanSelect::make('plan_id')]),
            AccountForm::titularSection(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('create')
                ->footer([Actions::make([
                    Action::make('create')->label('Criar conta')->submit('create'),
                    Action::make('cancel')->label('Cancelar')->color('gray')->url(AccountsPage::getUrl()),
                ])]),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use OdontoApp\Backoffice\Application\Login\StartOperatorLogin;
use OdontoApp\Backoffice\Application\Session\GetCurrentOperator;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ShowsDomainErrors;
use OdontoApp\Backoffice\Interfaces\Filament\LoginSteps;

/**
 * E-mail and password of the operator (RN-BKO-005). A right password opens no
 * screen: it leads to the next step of the login (RN-BKO-009, RN-BKO-011).
 *
 * @property-read Schema $form
 */
final class OperatorLogin extends SimplePage
{
    use ShowsDomainErrors;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(GetCurrentOperator $current): void
    {
        if ($current->handle() !== null) {
            $this->redirect(Filament::getUrl() ?? '/');

            return;
        }

        $this->form->fill();
    }

    public function authenticate(StartOperatorLogin $startLogin): void
    {
        /** @var array{email: string, password: string} $data */
        $data = $this->form->getState();

        $step = $this->runUseCase(
            fn () => $startLogin->handle($data['email'], $data['password'], (string) request()->ip()),
            fallbackField: 'data.email',
        );

        if ($step !== null) {
            $this->redirect(LoginSteps::url($step));
        }
    }

    public function getTitle(): string
    {
        return 'Entrar';
    }

    public function getHeading(): string
    {
        return 'Backoffice do OdontoApp';
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('email')->label('E-mail')->email()->required()->autocomplete('username')->autofocus(),
            TextInput::make('password')->label('Senha')->password()->required()->autocomplete('current-password'),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('authenticate')
                ->footer([
                    Actions::make([Action::make('authenticate')->label('Continuar')->submit('authenticate')])->fullWidth(),
                ]),
        ]);
    }
}

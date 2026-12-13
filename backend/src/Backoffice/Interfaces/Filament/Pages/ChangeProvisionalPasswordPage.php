<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use OdontoApp\Backoffice\Application\Login\ChangeProvisionalPassword;
use OdontoApp\Backoffice\Application\Login\GetLoginStep;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Interfaces\Filament\LoginSteps;

/**
 * First access: the provisional password is replaced before anything else
 * (RN-BKO-011), by one of at least 12 characters out of the leaked lists
 * (RN-BKO-005).
 *
 * @property-read Schema $form
 */
final class ChangeProvisionalPasswordPage extends StepPage
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(GetLoginStep $getStep): void
    {
        if ($this->ensureStep($getStep)) {
            $this->form->fill();
        }
    }

    public function save(ChangeProvisionalPassword $change, GetLoginStep $getStep): void
    {
        /** @var array{password: string, password_confirmation: string} $data */
        $data = $this->form->getState();

        $next = $this->runUseCase(
            fn () => $change->handle($data['password'], $data['password_confirmation'], (string) request()->ip()),
            ['password' => 'data.password', 'password_confirmation' => 'data.password_confirmation'],
        );

        if ($next !== null) {
            $this->redirect(LoginSteps::url($next));
        } elseif ($getStep->handle() !== OnboardingStep::ChangePassword) {
            $this->followUp($getStep);
        }
    }

    protected function step(): OnboardingStep
    {
        return OnboardingStep::ChangePassword;
    }

    public function getTitle(): string
    {
        return 'Troque a senha provisória';
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('password')->label('Nova senha')->password()->required()->autocomplete('new-password')
                ->helperText('Pelo menos 12 caracteres. Senhas de listas vazadas são recusadas.'),
            TextInput::make('password_confirmation')->label('Repita a nova senha')->password()->required()->autocomplete('new-password'),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Text::make('Primeiro acesso: antes de qualquer tela, troque a senha provisória e cadastre o autenticador.'),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Salvar e continuar')->submit('save')])->fullWidth()]),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use OdontoApp\Backoffice\Application\Login\CompleteOperatorLogin;
use OdontoApp\Backoffice\Application\Login\GetLoginStep;
use OdontoApp\Backoffice\Domain\OnboardingStep;

/**
 * The code of the authenticator, or a recovery code (RN-BKO-009, RN-BKO-012).
 * Only after it is the operator logged in.
 *
 * @property-read Schema $form
 */
final class SecondFactorChallenge extends StepPage
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(GetLoginStep $getStep): void
    {
        if ($this->ensureStep($getStep)) {
            $this->form->fill();
        }
    }

    public function verify(CompleteOperatorLogin $complete, GetLoginStep $getStep): void
    {
        /** @var array{code: string} $data */
        $data = $this->form->getState();

        $done = $this->runUseCase(static function () use ($complete, $data): bool {
            $complete->handle($data['code'], (string) request()->ip());

            return true;
        }, fallbackField: 'data.code');

        if ($done === true) {
            $this->redirect(Filament::getUrl() ?? '/');
        } elseif ($getStep->handle() !== OnboardingStep::EnterCode) {
            $this->followUp($getStep);
        }
    }

    protected function step(): OnboardingStep
    {
        return OnboardingStep::EnterCode;
    }

    public function getTitle(): string
    {
        return 'Código do autenticador';
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->label('Código')->required()->autocomplete('one-time-code')->autofocus()
                ->helperText('Os 6 dígitos do aplicativo autenticador, ou um código de recuperação.'),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('verify')
                ->footer([Actions::make([Action::make('verify')->label('Entrar')->submit('verify')])->fullWidth()]),
        ]);
    }
}

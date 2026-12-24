<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use OdontoApp\Backoffice\Application\Login\BeginAuthenticatorEnrollment;
use OdontoApp\Backoffice\Application\Login\ConfirmAuthenticatorEnrollment;
use OdontoApp\Backoffice\Application\Login\GetLoginStep;
use OdontoApp\Backoffice\Domain\OnboardingStep;

/**
 * Registers the authenticator (RN-BKO-011): QR code and secret, then a code of
 * the app to confirm. Once confirmed, the 10 recovery codes are shown, only
 * this once (RN-BKO-012).
 *
 * @property-read Schema $form
 */
final class EnrollAuthenticatorPage extends StepPage
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public string $secret = '';

    public string $uri = '';

    /** @var list<string> */
    public array $recoveryCodes = [];

    public function mount(GetLoginStep $getStep, BeginAuthenticatorEnrollment $begin): void
    {
        if (! $this->ensureStep($getStep)) {
            return;
        }

        $enrollment = $this->runUseCase(static fn () => $begin->handle());

        if ($enrollment === null) {
            $this->followUp($getStep);

            return;
        }

        $this->secret = $enrollment->secret;
        $this->uri = $enrollment->uri();
        $this->form->fill();
    }

    public function confirm(ConfirmAuthenticatorEnrollment $confirm, GetLoginStep $getStep): void
    {
        /** @var array{code: string} $data */
        $data = $this->form->getState();

        $codes = $this->runUseCase(static fn () => $confirm->handle($data['code'], (string) request()->ip()), fallbackField: 'data.code');

        if ($codes !== null) {
            $this->recoveryCodes = $codes;
            $this->secret = '';
            $this->uri = '';
            // The content was built for this request before the codes existed.
            unset($this->cachedSchemas['content']);
        } elseif ($getStep->handle() !== OnboardingStep::EnrollAuthenticator) {
            $this->followUp($getStep);
        }
    }

    protected function step(): OnboardingStep
    {
        return OnboardingStep::EnrollAuthenticator;
    }

    public function getTitle(): string
    {
        return $this->recoveryCodes === [] ? 'Cadastre o autenticador' : 'Guarde os códigos de recuperação';
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->label('Código do aplicativo')->required()->autocomplete('one-time-code'),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        if ($this->recoveryCodes !== []) {
            return $schema->components([
                Text::make('Cada código serve uma única vez, se você perder o celular. Eles não serão mostrados de novo: guarde-os num lugar seguro.'),
                Text::make(new HtmlString('<pre>'.e(implode("\n", $this->recoveryCodes)).'</pre>')),
                Actions::make([Action::make('continue')->label('Guardei os códigos, continuar')->url(Filament::getUrl() ?? '/')])->fullWidth(),
            ]);
        }

        return $schema->components([
            Text::make('Leia o QR code com o aplicativo autenticador (Google Authenticator, Microsoft Authenticator, 1Password e outros) e digite o código de 6 dígitos que ele mostrar.'),
            Text::make(new HtmlString($this->qrCode())),
            Text::make("Sem câmera? Digite a chave no aplicativo: {$this->secret}"),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('confirm')
                ->footer([Actions::make([Action::make('confirm')->label('Ativar e entrar')->submit('confirm')])->fullWidth()]),
        ]);
    }

    private function qrCode(): string
    {
        if ($this->uri === '') {
            return '';
        }

        return (new Writer(new ImageRenderer(new RendererStyle(200), new SvgImageBackEnd)))->writeString($this->uri);
    }
}

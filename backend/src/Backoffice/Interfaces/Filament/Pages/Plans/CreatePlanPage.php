<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use OdontoApp\Backoffice\Application\Plans\CreateSubscriptionPlan;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ConfirmsStepUp;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanForm;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A new plan (RN-ASS-002), with the code of the authenticator (RN-BKO-016).
 *
 * @property-read Schema $form
 */
final class CreatePlanPage extends Page
{
    use ConfirmsStepUp;

    protected static ?string $slug = 'planos/novo';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['billing_period' => 'monthly', 'visible_on_site' => false]);
    }

    public function getTitle(): string
    {
        return 'Novo plano';
    }

    public function create(CreateSubscriptionPlan $createPlan): void
    {
        /** @var array<string, mixed> $data */
        $data = $this->form->getState();

        if (! $this->confirmStepUp($data, 'data')) {
            return;
        }

        $planId = $this->runUseCase(
            static fn (): Uuid => $createPlan->handle(PlanForm::data($data), (string) request()->ip()),
            PlanForm::errorFields('data'),
        );

        if ($planId === null) {
            return;
        }

        Notification::make()->title('Plano criado.')->success()->send();
        $this->redirect(PlanPage::getUrl(['planId' => $planId->value]));
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            ...PlanForm::sections(),
            Section::make('Confirmação')->schema([self::codeField()]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('create')
                ->footer([Actions::make([
                    Action::make('create')->label('Criar plano')->submit('create'),
                    Action::make('cancel')->label('Cancelar')->color('gray')->url(PlansPage::getUrl()),
                ])]),
        ]);
    }
}

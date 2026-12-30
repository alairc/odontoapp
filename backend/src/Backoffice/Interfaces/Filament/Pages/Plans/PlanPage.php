<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans;

use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use OdontoApp\Backoffice\Application\Plans\ChangeSubscriptionPlanAvailability;
use OdontoApp\Backoffice\Application\Plans\GetPlan;
use OdontoApp\Backoffice\Application\Plans\ListOutdatedAccounts;
use OdontoApp\Backoffice\Application\Plans\MoveAccountsToCurrentVersion;
use OdontoApp\Backoffice\Application\Plans\PlanDetails;
use OdontoApp\Backoffice\Application\Plans\UpdateSubscriptionPlan;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ConfirmsStepUp;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanForm;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanView;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanVersionRecord;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** One plan with its versions (RN-ASS-005), and the changes, each with a new code of the authenticator (RN-BKO-016). */
final class PlanPage extends Page
{
    use ConfirmsStepUp;

    /** The state of the form of the open modal (Filament). */
    private const string MODAL = 'mountedActions.0.data';

    protected static ?string $slug = 'planos/{planId}';

    protected static bool $shouldRegisterNavigation = false;

    public string $planId = '';

    /** PlanRecord::$version the operator is looking at, for the optimistic lock. */
    public int $seenVersion = 0;

    private ?PlanDetails $details = null;

    /** @var array<string, string>|null */
    private ?array $outdated = null;

    public function mount(string $planId): void
    {
        $this->planId = $planId;
        $this->seenVersion = $this->details()->record->version;
    }

    public function getTitle(): string
    {
        return $this->details()->record->plan->name;
    }

    public function getBreadcrumbs(): array
    {
        return [PlansPage::getUrl() => 'Planos', $this->getTitle()];
    }

    protected function getHeaderActions(): array
    {
        return [$this->editAction(), $this->moveAccountsAction(), $this->deactivateAction(), $this->activateAction()];
    }

    public function content(Schema $schema): Schema
    {
        $record = $this->details()->record;
        $plan = $record->plan;

        return $schema->components([
            Section::make('Plano')->columns(2)->schema([
                Text::make($record->active ? 'Ativo' : 'Desativado')->badge()->color($record->active ? 'success' : 'gray'),
                Text::make('Site: '.($plan->visibleOnSite ? 'aparece' : 'não aparece')),
                Text::make('Preço: '.PlanView::price((int) $plan->priceCents, $plan->billingPeriod)),
                Text::make("Contas neste plano: {$record->accounts}"),
                Text::make(PlanView::limits($plan->maxProfessionals, $plan->maxUsers, $plan->maxExamStorageGb))->columnSpanFull(),
                Text::make($plan->description)->columnSpanFull(),
            ]),
            Section::make('Versões')
                ->description('Cada conta fica na versão que contratou, até alguém passá-la para a atual.')
                ->schema(array_map(static fn (PlanVersionRecord $version): Text => Text::make(
                    "Versão {$version->number} · desde ".AccountView::date($version->createdAt).' · '.PlanView::price($version->priceCents, $version->billingPeriod)
                    .' · '.PlanView::limits($version->maxProfessionals, $version->maxUsers, $version->maxExamStorageGb)." · Contas: {$version->accounts}",
                ), $this->details()->versions)),
        ]);
    }

    private function editAction(): Action
    {
        return Action::make('edit')
            ->label('Editar plano')
            ->modalHeading('Editar plano')
            ->modalWidth(Width::FourExtraLarge)
            ->fillForm(fn (): array => PlanForm::fill($this->details()->record->plan))
            ->schema([...PlanForm::sections(), self::codeField()])
            ->modalSubmitActionLabel('Salvar')
            ->action(function (array $data, Action $action, UpdateSubscriptionPlan $update): void {
                $this->change($action, $data, fn () => $update->handle($this->uuid(), PlanForm::data($data), $this->seenVersion, (string) request()->ip()), 'Plano salvo.');
            });
    }

    /** RN-ASS-005: the operator chooses the accounts. */
    private function moveAccountsAction(): Action
    {
        return Action::make('moveAccounts')
            ->label('Passar contas para a versão atual')
            ->visible(fn (): bool => $this->outdated() !== [])
            ->modalHeading('Passar contas para a versão atual')
            ->modalDescription('Os limites mudam na hora. O preço novo vale nas faturas emitidas daqui a 30 dias ou mais. O titular de cada conta recebe um e-mail.')
            ->schema(fn (): array => [CheckboxList::make('accounts')->label('Contas em versões anteriores')->options($this->outdated())->bulkToggleable()])
            ->modalSubmitActionLabel('Passar contas')
            ->action(function (array $data, Action $action, MoveAccountsToCurrentVersion $move): void {
                $chosen = is_array($data['accounts'] ?? null) ? array_values(array_filter($data['accounts'], is_string(...))) : [];
                $moved = $this->runUseCase(fn (): int => $move->handle($this->uuid(), $chosen, (string) request()->ip()), ['accounts' => self::MODAL.'.accounts']);

                if ($moved === null) {
                    $action->halt();
                }

                $this->finish($moved === 1 ? '1 conta passou para a versão atual.' : "{$moved} contas passaram para a versão atual.");
            });
    }

    /** @return array<string, string> trade name by clinic_id */
    private function outdated(): array
    {
        return $this->outdated ??= app(ListOutdatedAccounts::class)->handle($this->uuid());
    }

    private function deactivateAction(): Action
    {
        return Action::make('deactivate')
            ->label('Desativar')
            ->color('danger')
            ->visible(fn (): bool => $this->details()->record->active)
            ->modalHeading('Desativar plano')
            ->modalDescription('O plano sai do site e não pode mais ser escolhido para contas novas. As contas que já o usam continuam como estão.')
            ->schema([self::codeField()])
            ->modalSubmitActionLabel('Desativar')
            ->action(function (array $data, Action $action, ChangeSubscriptionPlanAvailability $change): void {
                $this->change($action, $data, fn () => $change->handle($this->uuid(), false, (string) request()->ip()), 'Plano desativado.');
            });
    }

    private function activateAction(): Action
    {
        return Action::make('activate')
            ->label('Ativar de novo')
            ->visible(fn (): bool => ! $this->details()->record->active)
            ->modalHeading('Ativar plano')
            ->schema([self::codeField()])
            ->modalSubmitActionLabel('Ativar')
            ->action(function (array $data, Action $action, ChangeSubscriptionPlanAvailability $change): void {
                $this->change($action, $data, fn () => $change->handle($this->uuid(), true, (string) request()->ip()), 'Plano ativado.');
            });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(): void  $work
     */
    private function change(Action $action, array $data, callable $work, string $message): void
    {
        $done = $this->confirmStepUp($data, self::MODAL) && $this->runUseCase(static function () use ($work): bool {
            $work();

            return true;
        }, PlanForm::errorFields(self::MODAL)) === true;

        if (! $done) {
            $action->halt();
        }

        $this->finish($message);
    }

    private function finish(string $message): void
    {
        Notification::make()->title($message)->success()->send();
        // The data changed: read the plan again and draw the page anew.
        $this->details = null;
        $this->outdated = null;
        $this->seenVersion = $this->details()->record->version;
        unset($this->cachedSchemas['content']);
    }

    private function details(): PlanDetails
    {
        if ($this->details !== null) {
            return $this->details;
        }

        try {
            return $this->details = app(GetPlan::class)->handle($this->uuid());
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
            return new Uuid($this->planId);
        } catch (DomainException) {
            // A typed URL with a broken id: as a plan that does not exist.
            throw new NotFoundHttpException;
        }
    }
}

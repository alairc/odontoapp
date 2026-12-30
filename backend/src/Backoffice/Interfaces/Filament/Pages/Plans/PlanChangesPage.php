<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use OdontoApp\Backoffice\Application\Plans\ConfirmAccountPlanChange;
use OdontoApp\Backoffice\Application\Plans\ListPlanChanges;
use OdontoApp\Backoffice\Application\Plans\PlanChangeList;
use OdontoApp\Backoffice\Application\Plans\RejectAccountPlanChange;
use OdontoApp\Backoffice\Application\Plans\ReviewPlanChange;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ShowsDomainErrors;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanChangeView;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanView;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChangeRecord;

/** The requests of the clinics to change plans, to confirm or refuse (RN-ASS-070, RN-ASS-071, RN-BKO-019). */
final class PlanChangesPage extends Page implements HasTable
{
    use InteractsWithTable;
    use ShowsDomainErrors;

    /** The state of the form of the open modal (Filament). */
    private const string MODAL = 'mountedActions.0.data';

    protected static ?string $slug = 'trocas-de-plano';

    protected static ?string $title = 'Trocas de plano';

    protected static ?int $navigationSort = 5;

    public function table(Table $table): Table
    {
        return $table
            ->records(static function (array $filters, int|string $page): LengthAwarePaginator {
                $status = $filters['status']['value'] ?? null;
                $list = app(ListPlanChanges::class)->handle(is_string($status) && isset(PlanChangeView::STATUSES[$status]) ? $status : null, (int) $page);

                return new LengthAwarePaginator(array_map(static fn (PlanChangeRecord $request): array => self::row($request, $list), $list->requests), $list->total, $list->perPage, $list->page);
            })
            ->filters([SelectFilter::make('status')->label('Situação')->options(PlanChangeView::STATUSES)->default(PlanChangeRecord::OPEN)])
            ->paginated([ListPlanChanges::PER_PAGE])
            ->defaultPaginationPageOption(ListPlanChanges::PER_PAGE)
            ->columns([
                TextColumn::make('account')->label('Conta'),
                TextColumn::make('from')->label('De')->description(static fn (array $record): string => $record['from_price']),
                TextColumn::make('to')->label('Para')->description(static fn (array $record): string => $record['to_price']),
                TextColumn::make('requested_at')->label('Pedido em'),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(static fn (string $state): string => PlanChangeView::status($state))
                    ->color(static fn (string $state): string => PlanChangeView::color($state))
                    ->description(static fn (array $record): ?string => $record['reason']),
            ])
            ->recordActions([$this->confirmAction(), $this->rejectAction()])
            ->emptyStateHeading('Nenhum pedido encontrado')
            ->emptyStateDescription('O titular pede a troca pela aplicação da clínica.');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    private function confirmAction(): Action
    {
        return Action::make('confirm')
            ->label('Confirmar')
            ->visible(static fn (array $record): bool => $record['status'] === PlanChangeRecord::OPEN)
            ->modalHeading('Confirmar a troca de plano')
            ->modalDescription('Os limites mudam agora. O preço muda na próxima fatura, sem cobrança proporcional.')
            ->schema(static fn (array $record): array => self::reviewTexts($record))
            ->modalSubmitActionLabel('Confirmar a troca')
            ->action(function (array $record, Action $action, ConfirmAccountPlanChange $confirm): void {
                $done = $this->runUseCase(static function () use ($confirm, $record): bool {
                    $confirm->handle(new Uuid($record['clinic_id']), new Uuid($record['request_id']), (string) request()->ip());

                    return true;
                });

                $this->finish($action, $done, 'Plano trocado.');
            });
    }

    private function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Recusar')
            ->color('danger')
            ->visible(static fn (array $record): bool => $record['status'] === PlanChangeRecord::OPEN)
            ->modalHeading('Recusar a troca de plano')
            ->modalDescription('O plano da conta não muda. O titular vê que o pedido foi recusado, sem o motivo.')
            ->schema([
                Textarea::make('reason')->label('Motivo')->markAsRequired()->rows(2)
                    ->helperText('Fica na auditoria. Até '.AuditReason::MAX_LENGTH.' caracteres.'),
            ])
            ->modalSubmitActionLabel('Recusar')
            ->action(function (array $record, array $data, Action $action, RejectAccountPlanChange $reject): void {
                $done = $this->runUseCase(static function () use ($reject, $record, $data): bool {
                    $reject->handle(new Uuid($record['clinic_id']), new Uuid($record['request_id']), (string) ($data['reason'] ?? ''), (string) request()->ip());

                    return true;
                }, ['reason' => self::MODAL.'.reason']);

                $this->finish($action, $done, 'Pedido recusado.');
            });
    }

    private function finish(Action $action, ?bool $done, string $message): void
    {
        if ($done !== true) {
            $action->halt();
        }

        Notification::make()->title($message)->success()->send();
        $this->flushCachedTableRecords();
    }

    /**
     * Both plans and the limits below the use (RN-ASS-011).
     *
     * @param  array<string, mixed>  $record
     * @return list<Text>
     */
    private static function reviewTexts(array $record): array
    {
        $review = app(ReviewPlanChange::class)->handle(new Uuid($record['request_id']));
        $warnings = PlanChangeView::warnings($review);

        return [
            Text::make('De: '.PlanChangeView::side($review->request->from)),
            Text::make('Para: '.PlanChangeView::side($review->request->to)),
            ...array_map(static fn (string $warning): Text => Text::make($warning)->color('warning'), $warnings),
            ...($warnings === [] ? [] : [Text::make('A clínica não perde nada do que já tem, mas não acrescenta até voltar ao limite.')->color('warning')]),
        ];
    }

    /** @return array<string, mixed> */
    private static function row(PlanChangeRecord $request, PlanChangeList $list): array
    {
        return [
            '__key' => $request->requestId->value,
            'request_id' => $request->requestId->value,
            'clinic_id' => $request->clinicId->value,
            'account' => $list->accountNames[$request->clinicId->value] ?? '—',
            'from' => $request->from->planName,
            'from_price' => PlanView::price($request->from->priceCents, $request->from->billingPeriod),
            'to' => $request->to->planName,
            'to_price' => PlanView::price($request->to->priceCents, $request->to->billingPeriod),
            'requested_at' => AccountView::dateTime($request->requestedAt),
            'status' => $request->status,
            'reason' => $request->rejectionReason,
        ];
    }
}

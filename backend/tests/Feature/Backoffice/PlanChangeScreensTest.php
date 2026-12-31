<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Schemas\Components\Text;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OdontoApp\Backoffice\Application\Plans\ConfirmAccountPlanChange;
use OdontoApp\Backoffice\Application\Plans\ListPlanChanges;
use OdontoApp\Backoffice\Application\Plans\PlanChangeReview;
use OdontoApp\Backoffice\Application\Plans\RejectAccountPlanChange;
use OdontoApp\Backoffice\Application\Plans\ReviewPlanChange;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans\PlanChangesPage;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanChangeView;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ChangePlan\RequestPlanChange;
use OdontoApp\Subscriptions\Contracts\Accounts\ExceededLimit;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\BackofficeHttp;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Tenancy\InTenant;

/* The page "Trocas de plano" of the backoffice (RN-BKO-019, RN-ASS-011, RN-ASS-070, RN-ASS-071). */

mutates(
    PlanChangesPage::class, PlanChangeView::class, ListPlanChanges::class, ReviewPlanChange::class, PlanChangeReview::class,
    ConfirmAccountPlanChange::class, RejectAccountPlanChange::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock(Operators::NOW, 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));
    $invitations = IdentityInput::mailer();
    BackofficeFlow::enrolled();
    $this->clinic = AccountInput::create(plan: PlanInput::create());
    $this->maria = IdentityInput::accept($invitations->last()->token);
    $this->target = PlanInput::create(['name' => 'Clínica', 'priceCents' => 39990, 'maxProfessionals' => 6, 'maxUsers' => null, 'maxExamStorageGb' => 100]);
    $this->ask = fn (Uuid $plan): string => InTenant::run($this->clinic, fn (): string => app(RequestPlanChange::class)->handle(new Actor($this->maria, $this->clinic, true, true), $plan->value)->value);
    $this->modalTexts = static fn (Testable $page): array => array_values(array_map(
        static fn (Text $text): string => (string) $text->getContent(),
        array_filter($page->instance()->getSchema('mountedActionSchema0')->getFlatComponents(), static fn (object $c): bool => $c instanceof Text),
    ));
    $this->audit = static fn (): array => DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'like', 'backoffice.plan_change%')->get()
        ->map(static fn (object $row): array => [$row->action, $row->affected_clinic_id, $row->reason, $row->ip, json_decode($row->metadata, true)])->all();
});

test('RN-BKO-019: the page lists the open requests with both plans', function (): void {
    $request = ($this->ask)($this->target);
    OnBackofficeRole::enter();
    $page = Livewire::test(PlanChangesPage::class);

    foreach (['account' => 'Clínica Sorriso', 'from' => 'Essencial', 'to' => 'Clínica', 'requested_at' => '13/12/2026 07:00', 'status' => 'open'] as $column => $value) {
        $page->assertTableColumnStateSet($column, $value, $request);
    }

    $page->assertSee('R$ 199,90 por mês')->assertSee('R$ 399,90 por mês')->assertSee('Em aberto')
        ->filterTable('status', 'confirmed')->assertSee('Nenhum pedido encontrado');
});

test('RN-ASS-071: the operator reads both plans and confirms', function (): void {
    $request = ($this->ask)($this->target);
    OnBackofficeRole::enter();
    $page = Livewire::test(PlanChangesPage::class)->mountTableAction('confirm', $request);

    expect(($this->modalTexts)($page))->toBe([
        'De: Essencial, versão 1 · R$ 199,90 por mês · Dentistas: 2 · Usuários: 5 · Exames: 20 GB',
        'Para: Clínica, versão 1 · R$ 399,90 por mês · Dentistas: 6 · Usuários: ilimitado · Exames: 100 GB',
    ]);

    $page->callMountedTableAction()->assertHasNoErrors()->assertNotified('Plano trocado.')->assertSee('Nenhum pedido encontrado')
        ->filterTable('status', 'confirmed')->assertSee('Confirmado')
        ->assertTableActionHidden('confirm', $request)->assertTableActionHidden('reject', $request);

    expect(($this->audit)())->toEqual([['backoffice.plan_change_confirmed', $this->clinic->value, null, '127.0.0.1', ['request_id' => $request]]]);
});

test('RN-ASS-011: before confirming, the operator reads each limit below the use', function (): void {
    IdentityInput::professionalOf($this->clinic, $this->maria);
    InTenant::run($this->clinic, fn () => DB::table('clinical.exam_storage_usage')->updateOrInsert(['clinic_id' => $this->clinic->value], ['used_bytes' => 1024 ** 3 * 12 + intdiv(1024 ** 3 * 4, 10)]));
    $request = ($this->ask)(PlanInput::create(['name' => 'Consultório', 'priceCents' => 9990, 'maxProfessionals' => 1, 'maxUsers' => 1, 'maxExamStorageGb' => 10]));
    OnBackofficeRole::enter();
    $page = Livewire::test(PlanChangesPage::class)->mountTableAction('confirm', $request);

    expect(array_slice(($this->modalTexts)($page), 2))->toBe([
        'Dentistas: usa 2 e o plano pedido permite 1.',
        'Usuários: usa 2 e o plano pedido permite 1.',
        'Exames: usa 12,4 GB e o plano pedido permite 10 GB (uso em 13/12/2026, dia do pedido).',
        'A clínica não perde nada do que já tem, mas não acrescenta até voltar ao limite.',
    ]);
    $page->callMountedTableAction()->assertHasNoErrors()->assertNotified('Plano trocado.');
});

test('RN-ASS-011: a use just above the limit never reads as equal to it', function (): void {
    $request = ($this->ask)($this->target);
    OnBackofficeRole::enter();
    $review = app(ReviewPlanChange::class)->handle(new Uuid($request));

    expect(PlanChangeView::warnings(new PlanChangeReview($review->request, [new ExceededLimit(ExceededLimit::EXAM_STORAGE, 1024 ** 3 + 1, 1024 ** 3)])))
        ->toBe(['Exames: usa 1,1 GB e o plano pedido permite 1 GB (uso em 13/12/2026, dia do pedido).']);
});

test('RN-ASS-070: refusing needs a reason, which stays in the backoffice', function (): void {
    $request = ($this->ask)($this->target);
    OnBackofficeRole::enter();

    Livewire::test(PlanChangesPage::class)
        ->callTableAction('reject', $request, data: ['reason' => ' '])
        ->assertHasErrors(['mountedActions.0.data.reason']);
    expect(($this->audit)())->toBe([]);

    Livewire::test(PlanChangesPage::class)
        ->callTableAction('reject', $request, data: ['reason' => 'Preço em revisão'])
        ->assertHasNoErrors()
        ->assertNotified('Pedido recusado.')
        ->filterTable('status', 'rejected')->assertSee('Recusado')->assertSee('Preço em revisão');
    expect(($this->audit)())->toEqual([['backoffice.plan_change_rejected', $this->clinic->value, 'Preço em revisão', '127.0.0.1', ['request_id' => $request]]]);
});

test('RN-ASS-070: a request already replaced is not confirmed, and leaves no trace in the audit', function (): void {
    $request = ($this->ask)($this->target);
    ($this->ask)(PlanInput::create(['name' => 'Rede']));
    OnBackofficeRole::enter();

    expect(Violated::error(fn () => app(ConfirmAccountPlanChange::class)->handle($this->clinic, new Uuid($request), AccountInput::IP))->errorCode)->toBe('PLAN_CHANGE_NOT_OPEN')
        ->and(Violated::error(fn () => app(ReviewPlanChange::class)->handle(new Uuid('01936a00-0000-7000-8000-0000000000ff')))->errorCode)->toBe('PLAN_CHANGE_NOT_FOUND')
        ->and(($this->audit)())->toBe([]);
});

test('RN-BKO-019: the page answers over HTTP behind the login', function (): void {
    ($this->ask)($this->target);
    $session = BackofficeHttp::handOverSession();
    $this->withCookie(BackofficeHttp::COOKIE, $session)->get(BackofficeHttp::URL.'/trocas-de-plano')->assertOk()->assertSee('Trocas de plano');
});

test('RN-ASS-070: each situation has its label and color', function (): void {
    expect(array_map(static fn (string $status): array => [PlanChangeView::status($status), PlanChangeView::color($status)], ['open', 'confirmed', 'rejected', 'replaced']))->toBe([
        ['Em aberto', 'warning'], ['Confirmado', 'success'], ['Recusado', 'danger'], ['Trocado por outro', 'gray'],
    ]);
});

test('RN-BKO-019: the list has 25 requests in each page, and the next page has the rest', function (): void {
    $asked = [];
    for ($i = 0; $i < 26; $i++) {
        $this->clock->advance('PT1M');
        $asked[] = ($this->ask)($this->target);
    }
    OnBackofficeRole::enter();
    $list = static fn (int $page) => app(ListPlanChanges::class)->handle(null, $page);

    expect([count($list(1)->requests), $list(1)->total, $list(1)->requests[0]->requestId->value])->toBe([25, 26, $asked[25]])
        ->and(array_map(static fn ($request): string => $request->requestId->value, $list(2)->requests))->toBe([$asked[0]])
        ->and($list(0)->page)->toBe(1);
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\TreatmentPlans\Application\Plans\CloseTreatment;
use OdontoApp\TreatmentPlans\Application\Plans\PerformUnit;
use OdontoApp\TreatmentPlans\Application\Plans\PlanView;
use OdontoApp\TreatmentPlans\Application\Plans\UndoUnit;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresTreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\ClosureRequest;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\ExecutionRequest;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Execution by unit and conclusion of an approved plan (RN-PLA-014,
 * RN-PLA-027, TP-4). Today is Thursday, 2026-12-24, 09:00 in São Paulo.
 * Maria Teles is the titular and a Professional; Rui Almeida is a
 * Professional; Joana Lima ($this->juliana) is at the reception. Mariana Lopes is the
 * patient. The plan has 3 × resin restoration and 1 × cleaning.
 */

mutates(
    PerformUnit::class,
    UndoUnit::class,
    CloseTreatment::class,
    ExecutionRequest::class,
    ClosureRequest::class,
    TreatmentPlan::class,
    PlanView::class,
    PostgresTreatmentPlanRepository::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);

    $particular = CatalogInput::particular($this->clinic);
    $group = CatalogInput::group($this->clinic, 'Dentística');
    $this->limpeza = CatalogInput::procedure($this->clinic, $group, 'Profilaxia e limpeza');
    $this->resina = CatalogInput::procedure($this->clinic, $group, 'Restauração em resina');
    CatalogInput::price($this->clinic, $particular, $this->limpeza, 10000);
    CatalogInput::price($this->clinic, $particular, $this->resina, 15000);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->draft = fn (): array => $this->postJson("/api/v1/patients/{$this->mariana->value}/treatment-plans", [
        'items' => [['procedure_id' => $this->resina->value, 'quantity' => 3], ['procedure_id' => $this->limpeza->value]],
    ])->assertCreated()->json('data');
    $this->approved = function (): array {
        $plan = ($this->draft)();
        $approved = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'pix', 'installments_count' => 2])->assertOk()->json('data');
        $this->clock->advance('PT1M');
        app(OutboxRelay::class)->relay(100);

        return $approved;
    };
    $this->perform = fn (array $plan, int $item, array $body = []): TestResponse => $this->postJson(
        "/api/v1/treatment-plans/{$plan['id']}/items/{$plan['items'][$item]['id']}/executions",
        ['version' => $plan['version'], ...$body],
    );
    $this->undo = fn (array $plan, string $execution): TestResponse => $this->deleteJson("/api/v1/treatment-plans/{$plan['id']}/executions/{$execution}", ['version' => $plan['version']]);
    $this->close = fn (array $plan, ?string $reason): TestResponse => $this->postJson("/api/v1/treatment-plans/{$plan['id']}/closure", ['version' => $plan['version'], 'reason' => $reason]);
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
    $this->permissions = function (Uuid $user, array $without): void {
        ($this->as)($this->maria);
        $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), $without));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
    };
});

test('RN-PLA-014: each unit is done with date and Professional; 2 of 3 keeps the item pending, the third makes it done, and with every item done the plan concludes by itself (CA-PLA-007, RN-PLA-027)', function (): void {
    $plan = ($this->approved)();
    expect($plan)->toMatchArray(['may_execute' => true, 'may_close' => true, 'conclusion' => null])
        ->and($plan['items'][0])->toMatchArray(['status' => 'pending', 'done_units' => 0, 'executions' => []]);

    $plan = ($this->perform)($plan, 0)->assertCreated()->json('data');
    $this->clock->advance('PT1M');
    $plan = ($this->perform)($plan, 0, ['performed_on' => '2026-12-20', 'professional_id' => $this->rui->value])->assertCreated()->json('data');

    expect($plan['items'][0])->toMatchArray(['status' => 'pending', 'done_units' => 2])
        ->and($plan['status'])->toBe('approved')
        ->and(array_map(static fn (array $e): array => array_diff_key($e, ['id' => true]), $plan['items'][0]['executions']))->toBe([
            ['performed_on' => '2026-12-24', 'professional_id' => $this->maria->value, 'professional_name' => 'Maria Teles', 'recorded_by' => $this->maria->value, 'recorded_by_name' => 'Maria Teles', 'recorded_at' => '2026-12-24T09:01:00-03:00', 'undone' => false, 'undone_by' => null, 'undone_by_name' => null, 'undone_at' => null],
            ['performed_on' => '2026-12-20', 'professional_id' => $this->rui->value, 'professional_name' => 'Rui Almeida', 'recorded_by' => $this->maria->value, 'recorded_by_name' => 'Maria Teles', 'recorded_at' => '2026-12-24T09:02:00-03:00', 'undone' => false, 'undone_by' => null, 'undone_by_name' => null, 'undone_at' => null],
        ]);

    $plan = ($this->perform)($plan, 0)->assertCreated()->json('data');
    expect($plan['items'][0])->toMatchArray(['status' => 'done', 'done_units' => 3])
        ->and($plan['items'][1]['status'])->toBe('pending')
        ->and($plan['status'])->toBe('approved');

    ($this->perform)($plan, 0)->assertConflict()->assertJsonPath('code', 'ITEM_ALREADY_DONE');

    $this->clock->advance('PT1H');
    $plan = ($this->perform)($plan, 1)->assertCreated()->json('data');
    expect($plan)->toMatchArray([
        'status' => 'concluded',
        'conclusion' => ['reason' => null, 'by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-24T10:02:00-03:00'],
        'may_execute' => true,
        'may_close' => false,
        'may_edit' => false,
        'total_cents' => 55000,
        'version' => 6,
    ])->and($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data'))->toEqual($plan);

    $audits = ($this->audits)('treatment.item_unit_done');
    expect($audits)->toHaveCount(4)
        ->and(json_decode((string) $audits[1]->metadata, true))->toMatchArray([
            'item_id' => $plan['items'][0]['id'],
            'performed_on' => '2026-12-20',
            'professional_id' => $this->rui->value,
            'plan_status' => 'approved',
        ])
        ->and(json_decode((string) $audits[3]->metadata, true)['plan_status'])->toBe('concluded');
});

test('RN-PLA-014: the date is not in the future and the Professional is an active one of the clinic, every broken field at once', function (): void {
    $plan = ($this->approved)();

    $response = ($this->perform)($plan, 0, ['performed_on' => '2026-12-25', 'professional_id' => $this->juliana->value])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['EXECUTION_DATE_IN_FUTURE', 'performed_on'], ['EXECUTION_PROFESSIONAL_INVALID', 'professional_id']]);

    $response = ($this->perform)($plan, 0, ['performed_on' => '2026-02-30', 'professional_id' => 'não-é-uuid'])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['DATE_INVALID', 'performed_on'], ['UUID_INVALID', 'professional_id']]);

    ($this->perform)($plan, 0, ['performed_on' => 20261224])->assertUnprocessable()->assertJsonPath('violations.0.code', 'STRING');
    ($this->perform)($plan, 0, ['version' => null])->assertUnprocessable()->assertJsonPath('violations.0.field', 'version');

    ($this->permissions)($this->juliana, []);
    ($this->as)($this->juliana);
    $response = ($this->perform)($plan, 0)->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['EXECUTION_PROFESSIONAL_REQUIRED', 'professional_id']]);

    expect(($this->perform)($plan, 0, ['professional_id' => $this->maria->value])->assertCreated()->json('data.items.0.executions.0'))
        ->toMatchArray(['professional_id' => $this->maria->value, 'recorded_by' => $this->juliana->value, 'recorded_by_name' => 'Joana Lima'])
        ->and(($this->audits)('treatment.item_unit_done'))->toHaveCount(1);
});

test('RN-PLA-014: undoing a unit keeps its record and is audited; a plan concluded by itself opens again (T-290)', function (): void {
    $plan = ($this->approved)();
    $plan = ($this->perform)($plan, 1)->assertCreated()->json('data');
    $plan = ($this->perform)($plan, 0)->assertCreated()->json('data');
    $plan = ($this->perform)($plan, 0)->assertCreated()->json('data');
    $plan = ($this->perform)($plan, 0)->assertCreated()->json('data');
    expect($plan['status'])->toBe('concluded');
    $execution = $plan['items'][0]['executions'][1]['id'];

    $this->clock->advance('PT5M');
    $plan = ($this->undo)($plan, $execution)->assertOk()->json('data');
    expect($plan)->toMatchArray(['status' => 'approved', 'conclusion' => null, 'may_close' => true])
        ->and($plan['items'][0])->toMatchArray(['status' => 'pending', 'done_units' => 2])
        ->and($plan['items'][0]['executions'])->toHaveCount(3)
        ->and($plan['items'][0]['executions'][1])->toMatchArray(['id' => $execution, 'undone' => true, 'undone_by' => $this->maria->value, 'undone_by_name' => 'Maria Teles', 'undone_at' => '2026-12-24T09:06:00-03:00'])
        ->and($plan['items'][0]['executions'][0]['undone'])->toBeFalse();

    ($this->undo)($plan, $execution)->assertConflict()->assertJsonPath('code', 'EXECUTION_ALREADY_UNDONE');
    ($this->undo)($plan, Uuid::generate($this->clock)->value)->assertNotFound()->assertJsonPath('code', 'EXECUTION_NOT_FOUND');

    $audit = ($this->audits)('treatment.item_unit_undone');
    expect($audit)->toHaveCount(1)
        ->and(json_decode((string) $audit[0]->metadata, true))->toMatchArray(['item_id' => $plan['items'][0]['id'], 'execution_id' => $execution, 'plan_status' => 'approved']);

    $plan = ($this->perform)($plan, 0)->assertCreated()->json('data');
    expect($plan['status'])->toBe('concluded')
        ->and($plan['items'][0]['done_units'])->toBe(3);
});

test('RN-PLA-014: only an approved plan has execution; an unknown item answers 404 and a stale version 409', function (): void {
    $draft = ($this->draft)();
    ($this->perform)($draft, 0)->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_APPROVED');
    ($this->close)($draft, 'Paciente desistiu')->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_APPROVED');
    expect($draft)->toMatchArray(['may_execute' => false, 'may_close' => false]);

    $plan = ($this->approved)();
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/items/".Uuid::generate($this->clock)->value.'/executions', ['version' => $plan['version']])
        ->assertNotFound()->assertJsonPath('code', 'PLAN_ITEM_NOT_FOUND');
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/items/{$draft['items'][0]['id']}/executions", ['version' => $plan['version']])
        ->assertNotFound()->assertJsonPath('code', 'PLAN_ITEM_NOT_FOUND');
    ($this->perform)([...$plan, 'version' => 1], 0)->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    ($this->close)([...$plan, 'version' => 1], 'Paciente mudou de cidade')->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');

    $plan = ($this->perform)($plan, 0)->assertCreated()->json('data');
    ($this->undo)([...$plan, 'version' => 1], $plan['items'][0]['executions'][0]['id'])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
});

test('RN-PLA-027: closing the treatment needs a reason, cancels the pending items keeping the value and the installments, and concludes the plan', function (): void {
    $plan = ($this->approved)();
    $plan = ($this->perform)($plan, 0)->assertCreated()->json('data');
    $before = $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installments")->json('data');

    ($this->close)($plan, null)->assertUnprocessable()->assertJsonPath('violations.0.code', 'REASON_REQUIRED')->assertJsonPath('violations.0.field', 'reason');
    ($this->close)($plan, "  \n ")->assertUnprocessable()->assertJsonPath('violations.0.code', 'REASON_REQUIRED');
    ($this->close)($plan, str_repeat('a', 501))->assertUnprocessable()->assertJsonPath('violations.0.code', 'TEXT_TOO_LONG');

    $this->clock->advance('PT10M');
    $plan = ($this->close)($plan, '  Paciente mudou de cidade.  ')->assertOk()->json('data');
    expect($plan)->toMatchArray([
        'status' => 'concluded',
        'conclusion' => ['reason' => 'Paciente mudou de cidade.', 'by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-24T09:11:00-03:00'],
        'total_cents' => 55000,
        'may_close' => false,
    ])
        ->and($plan['items'][0])->toMatchArray(['status' => 'cancelled', 'done_units' => 1, 'cancellation' => ['by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-24T09:11:00-03:00', 'keeps_value' => true]])
        ->and($plan['items'][1])->toMatchArray(['status' => 'cancelled', 'done_units' => 0])
        ->and($this->getJson("/api/v1/treatment-plans/{$plan['id']}/installments")->json('data.installments'))->toEqual($before['installments']);

    ($this->close)($plan, 'De novo')->assertConflict()->assertJsonPath('code', 'PLAN_ALREADY_CONCLUDED');
    ($this->perform)($plan, 1)->assertConflict()->assertJsonPath('code', 'ITEM_CANCELLED');

    $plan = ($this->undo)($plan, $plan['items'][0]['executions'][0]['id'])->assertOk()->json('data');
    expect($plan['status'])->toBe('concluded')
        ->and($plan['conclusion']['reason'])->toBe('Paciente mudou de cidade.');

    $audit = ($this->audits)('treatment.plan_closed');
    expect($audit)->toHaveCount(1)
        ->and(json_decode((string) $audit[0]->metadata, true))->toMatchArray(['number' => '2026-001', 'reason' => 'Paciente mudou de cidade.']);
});

test('RN-PLA-031: execution and closure are of the responsible or of whoever holds plans.edit_any', function (): void {
    $plan = ($this->approved)();
    ($this->permissions)($this->rui, ['plans.edit_any']);
    ($this->as)($this->rui);

    expect($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data'))->toMatchArray(['may_execute' => false, 'may_close' => false]);
    ($this->perform)($plan, 0)->assertForbidden();
    ($this->close)($plan, 'Paciente desistiu')->assertForbidden();

    ($this->as)($this->maria);
    $plan = ($this->perform)($plan, 0)->assertCreated()->json('data');
    ($this->as)($this->rui);
    ($this->undo)($plan, $plan['items'][0]['executions'][0]['id'])->assertForbidden();

    ($this->permissions)($this->rui, []);
    ($this->as)($this->rui);
    ($this->perform)($plan, 0)->assertCreated();
});

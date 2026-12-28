<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresFinancialNumbers;
use OdontoApp\Reporting\Application\Authorization\FinancialAccess;
use OdontoApp\Reporting\Application\Authorization\OwnNumbersRule;
use OdontoApp\Reporting\Application\Dashboard\ViewDashboard;
use OdontoApp\Reporting\Interfaces\Http\Requests\DashboardRequest;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaNumbers;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresPlanRefunds;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Receivables\StoredAccount;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The dashboard (RN-REL-001 to RN-REL-005, R-1) of Clínica Sorriso Vivo on
 * Sunday, 2026-12-27, 10:00 in São Paulo. Maria Teles is the titular and a
 * Professional, Rui Almeida a Professional, Joana Lima a Collaborator.
 */

mutates(
    ViewDashboard::class,
    FinancialAccess::class,
    OwnNumbersRule::class,
    DashboardRequest::class,
    PostgresAgendaNumbers::class,
    PostgresFinancialNumbers::class,
    PostgresPlanRefunds::class,
);

const NO_FINANCIAL_NUMBERS = ['cents' => 0, 'installments' => 0, 'patients' => 0];

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-27 10:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $account = IdentityInput::account();
    $this->clinic = $account['clinic'];
    $this->maria = $account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->juliana = AppointmentInput::patient($this->clinic, 'Juliana Prado');

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->dashboard = fn (?string $professional = null): TestResponse => $this->getJson('/api/v1/dashboard'.($professional === null ? '' : "?professional={$professional}"));
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->without = function (Uuid $user, string $key): void {
        ($this->as)($this->maria);
        $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), [$key]));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
    };

    /* An appointment of half an hour stored in the status given. */
    $this->appointment = function (Uuid $professional, Uuid $patient, string $date, string $start, string $status = 'scheduled'): Uuid {
        $end = (new DateTimeImmutable("{$date} {$start}"))->modify('+30 minutes')->format('H:i');
        $id = AppointmentInput::storedTreatment($this->clinic, $professional, $patient, $this->maria, $date, $start, $end);
        InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->where('appointment_id', $id->value)->update(['status' => $status]));

        return $id;
    };

    /*
     * Five plans approved on 2026-11-25. Maria's: A, Mariana, R$ 300,00 on
     * 11-27, 12-27 and 01-27; C, Mariana, R$ 300,00 on 12-20 and 01-20; E,
     * Juliana, R$ 300,00 on 12-15. Rui's, of Juliana: B, R$ 150,00 as a down
     * payment; D, R$ 150,00 on 01-03 and 02-03.
     */
    $this->finance = function (): void {
        $this->clock->setTo('2026-11-25 09:00:00');
        $group = CatalogInput::group($this->clinic, 'Dentística');
        $particular = CatalogInput::particular($this->clinic);
        $procedures = [];

        foreach (['Clareamento' => 30000, 'Restauração em resina' => 15000] as $name => $cents) {
            $procedures[$cents] = CatalogInput::procedure($this->clinic, $group, $name);
            CatalogInput::price($this->clinic, $particular, $procedures[$cents], $cents);
        }

        $approve = function (Uuid $patient, Uuid $responsible, int $cents, array $approval) use ($procedures): array {
            $plan = $this->postJson("/api/v1/patients/{$patient->value}/treatment-plans", ['items' => [['procedure_id' => $procedures[$cents]->value]], 'responsible_id' => $responsible->value])->assertCreated()->json('data');

            return $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'pix', ...$approval])->assertOk()->json('data');
        };
        $a = $approve($this->mariana, $this->maria, 30000, ['installments_count' => 3, 'first_due_date' => '2026-11-27']);
        $approve($this->juliana, $this->rui, 15000, ['installments_count' => 1, 'down_payment' => true]);
        $c = $approve($this->mariana, $this->maria, 30000, ['installments_count' => 2, 'first_due_date' => '2026-12-20']);
        $d = $approve($this->juliana, $this->rui, 15000, ['installments_count' => 2, 'first_due_date' => '2027-01-03']);
        $e = $approve($this->juliana, $this->maria, 30000, ['installments_count' => 1, 'first_due_date' => '2026-12-15']);
        app(OutboxRelay::class)->relay(100);
        $this->clock->setTo('2026-12-27 10:00:00');

        $installments = fn (array $plan): array => $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installments")->assertOk()->json('data.installments');
        $pay = fn (array $plan, int $number, int $cents, string $on) => $this->postJson(
            "/api/v1/treatment-plans/{$plan['id']}/installments/{$installments($plan)[$number - 1]['id']}/payments",
            ['paid_on' => $on, 'payment_method' => 'pix', 'amount_cents' => $cents],
        )->assertCreated();
        $pay($a, 1, 4000, '2026-11-28');
        $pay($a, 1, 2000, '2026-12-01');
        $pay($c, 1, 5000, '2026-12-21');
        $this->postJson("/api/v1/treatment-plans/{$c['id']}/payments/{$installments($c)[0]['payments'][0]['id']}/reversal", ['reason' => 'Pix devolvido.'])->assertOk();
        $pay($d, 2, 1000, '2026-12-27');
        $pay($e, 1, 30000, '2026-12-15');
        $this->postJson("/api/v1/treatment-plans/{$e['id']}/cancellation", [
            'version' => $e['version'], 'reason' => 'Paciente desistiu.', 'refund_cents' => 10000, 'refunded_on' => '2026-12-26',
            'refund_method' => 'pix', 'retained_cents' => 20000, 'retention_reason' => 'Material já comprado.',
        ])->assertOk();
        app(OutboxRelay::class)->relay(100);
    };
});

test('RN-REL-001: today\'s appointments and missed ones, in the clinic\'s time zone, by professional; cancelled ones and commitments do not count (CA-REL-002)', function (): void {
    ($this->appointment)($this->maria, $this->mariana, '2026-12-27', '00:00');
    ($this->appointment)($this->maria, $this->juliana, '2026-12-27', '09:00', 'cancelled');
    ($this->appointment)($this->maria, $this->juliana, '2026-12-27', '11:00', 'missed');
    AppointmentInput::storedCommitment($this->clinic, $this->maria, $this->maria, '2026-12-27', '14:00', '15:00');
    ($this->appointment)($this->rui, $this->mariana, '2026-12-27', '09:00', 'attended');
    ($this->appointment)($this->rui, $this->mariana, '2026-12-27', '11:00', 'confirmed');
    ($this->appointment)($this->rui, $this->juliana, '2026-12-27', '23:00');
    ($this->appointment)($this->rui, $this->juliana, '2026-12-26', '23:00', 'missed');
    ($this->appointment)($this->rui, $this->juliana, '2026-12-28', '00:00');

    $clinic = ($this->dashboard)('all')->assertOk();
    expect($clinic->json('data.date'))->toBe('2026-12-27')
        ->and($clinic->json('data.generated_at'))->toBe('2026-12-27T10:00:00-03:00')
        ->and($clinic->json('data.professional_id'))->toBeNull()
        ->and($clinic->json('data.agenda'))->toBe([
            'appointments' => 5,
            'missed' => 1,
            'patients_to_return' => 0,
            'return_months' => 6,
            'by_professional' => [
                ['professional' => ['id' => $this->maria->value, 'name' => 'Maria Teles'], 'appointments' => 2, 'missed' => 1],
                ['professional' => ['id' => $this->rui->value, 'name' => 'Rui Almeida'], 'appointments' => 3, 'missed' => 0],
            ],
        ]);

    expect(($this->dashboard)($this->rui->value)->json('data'))->toMatchArray(['professional_id' => $this->rui->value])
        ->and(($this->dashboard)($this->rui->value)->json('data.agenda'))->toMatchArray([
            'appointments' => 3,
            'missed' => 0,
            'by_professional' => [['professional' => ['id' => $this->rui->value, 'name' => 'Rui Almeida'], 'appointments' => 3, 'missed' => 0]],
        ]);
});

test('RN-REL-001: the professionals of the day come by name', function (): void {
    $beatriz = IdentityInput::accept(IdentityInput::inviteCollaborator($this->clinic, $this->maria, [
        'email' => 'beatriz.nunes@sorriso.example', 'name' => 'Beatriz Nunes', 'kind' => 'professional', 'agendaColor' => 'red', 'croNumber' => '777', 'croState' => 'SP',
    ]));

    foreach ([$this->rui, $this->maria, $beatriz] as $professional) {
        ($this->appointment)($professional, $this->mariana, '2026-12-27', '09:00');
    }

    expect(array_column(array_column(($this->dashboard)('all')->json('data.agenda.by_professional'), 'professional'), 'name'))
        ->toBe(['Beatriz Nunes', 'Maria Teles', 'Rui Almeida']);
});

test('RN-REL-001: a removed professional\'s appointments keep counting with their name, and a removed patient\'s leave, as on the agenda (RN-AGE-043, RN-AGE-047)', function (): void {
    ($this->appointment)($this->rui, $this->mariana, '2026-12-27', '09:00', 'attended');
    ($this->appointment)($this->rui, $this->juliana, '2026-12-27', '08:00', 'attended');
    $this->deleteJson("/api/v1/users/{$this->rui->value}")->assertNoContent();
    $this->deleteJson("/api/v1/patients/{$this->juliana->value}")->assertNoContent();

    expect(($this->dashboard)('all')->json('data.agenda.by_professional'))->toBe([
        ['professional' => ['id' => $this->rui->value, 'name' => 'Rui Almeida'], 'appointments' => 1, 'missed' => 0],
    ]);
});

test('RN-REL-001: patients to return were last attended 6 months ago or more and have no active appointment ahead (CA-REL-001, CA-REL-007)', function (): void {
    $patient = fn (string $name): Uuid => AppointmentInput::patient($this->clinic, $name);
    ($this->appointment)($this->rui, $patient('Ana Reis'), '2026-06-27', '23:00', 'attended');
    ($this->appointment)($this->rui, $patient('Bia Reis'), '2026-06-28', '00:00', 'attended');

    $backSince = $patient('Caio Reis');
    ($this->appointment)($this->maria, $backSince, '2026-05-20', '09:00', 'attended');
    ($this->appointment)($this->rui, $backSince, '2026-11-27', '09:00', 'attended');

    $booked = $patient('Davi Reis');
    ($this->appointment)($this->maria, $booked, '2026-05-21', '09:00', 'attended');
    ($this->appointment)($this->maria, $booked, '2026-12-27', '10:00', 'confirmed');

    $cancelled = $patient('Eva Reis');
    ($this->appointment)($this->rui, $cancelled, '2026-04-22', '09:00', 'attended');
    ($this->appointment)($this->maria, $cancelled, '2026-05-22', '09:00', 'attended');
    ($this->appointment)($this->maria, $cancelled, '2026-12-28', '09:00', 'cancelled');
    ($this->appointment)($this->maria, $cancelled, '2026-12-27', '09:30');

    ($this->appointment)($this->maria, $patient('Gil Reis'), '2026-05-23', '09:00', 'missed');
    ($this->appointment)($this->maria, $patient('Hugo Reis'), '2026-05-24', '09:00', 'confirmed');

    $removed = $patient('Iris Reis');
    ($this->appointment)($this->maria, $removed, '2026-05-25', '09:00', 'attended');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    $toReturn = fn (string $professional): int => ($this->dashboard)($professional)->json('data.agenda.patients_to_return');
    expect($toReturn('all'))->toBe(2)
        ->and($toReturn($this->rui->value))->toBe(1)
        ->and($toReturn($this->maria->value))->toBe(1);
});

test('RN-REL-004: received counts the payments of the month not reversed, of a plan cancelled later too, with the refund apart (CA-REL-005)', function (): void {
    ($this->finance)();

    expect(($this->dashboard)('all')->assertOk()->json('data.financial'))->toBe([
        'responsible_id' => null,
        'received' => [
            'from' => '2026-12-01',
            'to' => '2026-12-27',
            'cents' => 33000,
            'refunded_cents' => 10000,
            'previous' => ['from' => '2026-11-01', 'to' => '2026-11-27', 'cents' => 15000],
        ],
        'due_today_cents' => 10000,
        'due_next_days' => ['from' => '2026-12-28', 'to' => '2027-01-03', 'cents' => 7500],
        'overdue' => ['cents' => 19000, 'installments' => 2, 'patients' => 1],
    ]);

    $this->deleteJson("/api/v1/patients/{$this->juliana->value}")->assertNoContent();
    app(OutboxRelay::class)->relay(100);
    $financial = ($this->dashboard)('all')->json('data.financial');
    expect($financial['received'])->toMatchArray(['cents' => 33000, 'refunded_cents' => 10000])
        ->and($financial['due_next_days']['cents'])->toBe(0);

    $this->clock->setTo('2027-01-02 10:00:00');
    expect(($this->dashboard)('all')->json('data.financial.received'))->toMatchArray(['cents' => 0, 'refunded_cents' => 0]);
});

test('RN-REL-005: what falls due in the next 7 days leaves out today and the 8th day', function (): void {
    ($this->finance)();
    $next = fn (): int => ($this->dashboard)('all')->json('data.financial.due_next_days.cents');

    $this->clock->setTo('2026-12-26 10:00:00');
    expect($next())->toBe(10000);

    $this->clock->setTo('2027-01-02 10:00:00');
    expect($next())->toBe(7500);

    $this->clock->setTo('2027-01-03 10:00:00');
    expect($next())->toBe(0);
});

test('CA-REL-003: what is to receive and overdue is the same as in the list of accounts (RN-FIN-023)', function (): void {
    ($this->finance)();
    $financial = ($this->dashboard)('all')->json('data.financial');
    $totals = fn (string $query): array => $this->getJson("/api/v1/plan-accounts?{$query}")->assertOk()->json('totals');

    expect($financial['due_today_cents'])->toBe($totals('period=due&from=2026-12-27&to=2026-12-27')['due_cents'])
        ->and($financial['due_next_days']['cents'])->toBe($totals('period=due&from=2026-12-28&to=2027-01-03')['due_cents'])
        ->and($financial['overdue']['cents'])->toBe($totals('')['overdue_cents'])
        ->and(($this->dashboard)($this->maria->value)->json('data.financial.overdue.cents'))->toBe($totals("responsible_id={$this->maria->value}")['overdue_cents']);
});

test('RN-REL-003: a Professional without reports.financial sees only the numbers of their own plans; a Collaborator without it, none (CA-REL-004)', function (): void {
    ($this->finance)();
    ($this->without)($this->rui, 'reports.financial');
    ($this->without)($this->joana, 'reports.financial');
    $own = [
        'responsible_id' => $this->rui->value,
        'received' => [
            'from' => '2026-12-01',
            'to' => '2026-12-27',
            'cents' => 1000,
            'refunded_cents' => 0,
            'previous' => ['from' => '2026-11-01', 'to' => '2026-11-27', 'cents' => 15000],
        ],
        'due_today_cents' => 0,
        'due_next_days' => ['from' => '2026-12-28', 'to' => '2027-01-03', 'cents' => 7500],
        'overdue' => NO_FINANCIAL_NUMBERS,
    ];

    ($this->as)($this->rui);
    expect(($this->dashboard)()->json('data'))->toMatchArray(['professional_id' => $this->rui->value, 'financial' => $own])
        ->and(($this->dashboard)('all')->json('data'))->toMatchArray(['professional_id' => null, 'financial' => $own])
        ->and(($this->dashboard)($this->maria->value)->assertOk()->json('data'))->toMatchArray(['professional_id' => $this->maria->value, 'financial' => null]);

    ($this->as)($this->joana);
    expect(($this->dashboard)()->assertOk()->json('data'))->toMatchArray(['professional_id' => null, 'financial' => null])
        ->and(($this->dashboard)($this->rui->value)->json('data.financial'))->toBeNull()
        ->and(($this->dashboard)($this->joana->value)->json('data.financial'))->toBeNull();
});

test('RN-REL-002: reports.financial opens the numbers of the clinic and of each professional; without reports.view the dashboard is the same', function (): void {
    ($this->finance)();
    ($this->without)($this->joana, 'reports.view');

    ($this->as)($this->joana);
    expect(($this->dashboard)()->json('data'))->toMatchArray(['professional_id' => null])
        ->and(($this->dashboard)()->json('data.financial.received.cents'))->toBe(33000)
        ->and(($this->dashboard)($this->rui->value)->json('data.financial'))->toMatchArray(['responsible_id' => $this->rui->value, 'due_today_cents' => 0]);

    ($this->as)($this->rui);
    expect(($this->dashboard)()->json('data'))->toMatchArray(['professional_id' => $this->rui->value])
        ->and(($this->dashboard)('all')->json('data.financial'))->toMatchArray(['responsible_id' => null, 'due_today_cents' => 10000])
        ->and(($this->dashboard)($this->maria->value)->json('data.financial.received'))->toMatchArray(['cents' => 32000, 'refunded_cents' => 10000]);

    ($this->as)($this->maria);
    expect(($this->dashboard)()->json('data'))->toMatchArray(['professional_id' => $this->maria->value])
        ->and(($this->dashboard)()->json('data.financial.responsible_id'))->toBe($this->maria->value);
});

test('RN-REL-001: a broken filter is refused, and the dashboard needs a login', function (): void {
    expect(($this->codes)(($this->dashboard)('rui')->assertUnprocessable()))->toBe([['UUID_INVALID', 'professional']])
        ->and(($this->codes)(($this->dashboard)(str_repeat('a', 101))->assertUnprocessable()))->toBe([['MAX', 'professional']])
        ->and(($this->codes)(($this->dashboard)(str_repeat('a', 100))->assertUnprocessable()))->toBe([['UUID_INVALID', 'professional']])
        ->and(($this->codes)($this->getJson('/api/v1/dashboard?professional[]=x')->assertUnprocessable()))->toBe([['STRING', 'professional']]);

    expect(($this->dashboard)('')->assertOk()->json('data.professional_id'))->toBe($this->maria->value);

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/dashboard')->assertUnauthorized();
});

test('RN-IAM-001: another clinic\'s appointments and accounts never enter the numbers (ADR-0004)', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'rafael.couto@outra.example');
    $patient = AppointmentInput::patient($other['clinic']);
    AppointmentInput::storedTreatment($other['clinic'], $other['user'], $patient, $other['user'], '2026-12-27', '09:00', '10:00');
    StoredAccount::open($other['clinic'], $other['user'], $patient, true);

    foreach (['all', $other['user']->value] as $professional) {
        $data = ($this->dashboard)($professional)->assertOk()->json('data');
        expect($data['agenda'])->toMatchArray(['appointments' => 0, 'patients_to_return' => 0, 'by_professional' => []])
            ->and($data['financial']['received']['cents'])->toBe(0)
            ->and($data['financial']['overdue'])->toBe(NO_FINANCIAL_NUMBERS);
    }

    ($this->as)($other['user']);
    expect(($this->dashboard)()->json('data.agenda.appointments'))->toBe(1)
        ->and(($this->dashboard)()->json('data.financial.received.cents'))->toBe(10000);
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresReportPatients;
use OdontoApp\Reporting\Application\Patients\ReportAttendedPatients;
use OdontoApp\Reporting\Application\Patients\ReportBirthdays;
use OdontoApp\Reporting\Application\Patients\ReportPatientsToReturn;
use OdontoApp\Reporting\Interfaces\Http\Requests\PatientReportRequest;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresPatientVisits;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresPerformedItems;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The reports of patients (RN-REL-021 to RN-REL-023, R-2) of Clínica Sorriso
 * Vivo on Sunday, 2026-12-27, 10:00 in São Paulo. Maria Teles is the titular
 * and a Professional, Rui Almeida a Professional, Joana Lima a Collaborator.
 */

mutates(
    ReportBirthdays::class,
    ReportPatientsToReturn::class,
    ReportAttendedPatients::class,
    PatientReportRequest::class,
    PostgresReportPatients::class,
    PostgresPatientVisits::class,
    PostgresPerformedItems::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-27 10:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $account = IdentityInput::account();
    $this->clinic = $account['clinic'];
    $this->maria = $account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->report = fn (string $report, array $query = []): TestResponse => $this->getJson("/api/v1/reports/{$report}?".http_build_query($query));
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->names = static fn (TestResponse $response): array => array_column(array_column($response->assertOk()->json('data'), 'patient'), 'name');
    $this->without = function (Uuid $user, string $key): void {
        ($this->as)($this->maria);
        $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), [$key]));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
    };

    /* A patient with the columns given. */
    $this->patient = function (string $name, array $columns = []): Uuid {
        $id = AppointmentInput::patient($this->clinic, $name);

        if ($columns !== []) {
            InTenant::run($this->clinic, static fn () => DB::table('patients.patients')->where('patient_id', $id->value)->update($columns));
        }

        return $id;
    };

    /* An appointment of half an hour stored in the status given. */
    $this->appointment = function (Uuid $professional, Uuid $patient, string $date, string $start = '09:00', string $status = 'attended'): void {
        $end = (new DateTimeImmutable("{$date} {$start}"))->modify('+30 minutes')->format('H:i');
        $id = AppointmentInput::storedTreatment($this->clinic, $professional, $patient, $this->maria, $date, $start, $end);
        InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->where('appointment_id', $id->value)->update(['status' => $status]));
    };
});

test('RN-REL-021: birthdays of the period, by day and name, of patients without a plan too, with what the clinic needs to call and never the CPF (CA-REL-006, RN-REL-011)', function (): void {
    $table = CatalogInput::insuranceTable($this->clinic, 'Convênio Sorriso');
    $mariana = ($this->patient)('Mariana Lopes', [
        'birth_date' => '1990-12-20', 'cpf' => '52998224725', 'mobile' => '11987654321', 'price_table_id' => $table->value, 'reference_dentist_id' => $this->rui->value,
    ]);
    ($this->patient)('Bento Prado', ['birth_date' => '2010-01-10', 'guardian_name' => 'Juliana Prado', 'phone' => '1133334444']);
    ($this->patient)('Ana Prado', ['birth_date' => '1980-01-10', 'guardian_name' => 'Resto antigo']);
    ($this->patient)('Fora antes', ['birth_date' => '1990-12-19']);
    ($this->patient)('Fora depois', ['birth_date' => '1990-01-11']);
    ($this->patient)('Sem data');
    ($this->patient)('Nascido agora', ['birth_date' => '2026-12-22']);
    $removed = ($this->patient)('Removido', ['birth_date' => '1990-12-25']);
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    $response = ($this->report)('birthdays', ['from' => '2026-12-20', 'to' => '2027-01-10'])->assertOk();

    expect(($this->names)($response))->toBe(['Mariana Lopes', 'Ana Prado', 'Bento Prado'])
        ->and($response->json('data.0'))->toBe([
            'patient' => ['id' => $mariana->value, 'name' => 'Mariana Lopes'],
            'birthday_on' => '2026-12-20',
            'turns' => 36,
            'mobile' => '11987654321',
            'insurance' => ['id' => $table->value, 'name' => 'Convênio Sorriso'],
            'reference_dentist' => ['id' => $this->rui->value, 'name' => 'Rui Almeida'],
            'minor' => false,
            'guardian_name' => null,
        ])
        ->and($response->json('data.1'))->toMatchArray(['turns' => 47, 'minor' => false, 'guardian_name' => null])
        ->and($response->json('data.2'))->toMatchArray([
            'birthday_on' => '2027-01-10', 'turns' => 17, 'mobile' => null, 'insurance' => null, 'reference_dentist' => null, 'minor' => true, 'guardian_name' => 'Juliana Prado',
        ])
        ->and($response->json('totals'))->toBe(['patients' => 3])
        ->and($response->json('meta'))->toMatchArray(['page' => 1, 'per_page' => 50, 'pages' => 1])
        ->and($response->getContent())->not->toContain('52998224725')->not->toContain('529.982');
});

test('RN-REL-021: who was born on 29 February has the birthday on the 28th, but for a leap year', function (): void {
    ($this->patient)('Bia Reis', ['birth_date' => '2000-02-29']);
    $day = fn (string $from, string $to): array => array_column(($this->report)('birthdays', ['from' => $from, 'to' => $to])->assertOk()->json('data'), 'birthday_on');

    expect($day('2027-02-01', '2027-02-28'))->toBe(['2027-02-28'])
        ->and($day('2027-03-01', '2027-03-01'))->toBe([])
        ->and($day('2028-02-01', '2028-02-28'))->toBe([])
        ->and($day('2028-02-29', '2028-02-29'))->toBe(['2028-02-29'])
        ->and($day('2028-02-29', '2029-02-27'))->toBe(['2028-02-29']);
});

test('RN-REL-021: filters by reference dentist and by Particular or an insurance table', function (): void {
    $table = CatalogInput::insuranceTable($this->clinic, 'Convênio Sorriso');
    $other = CatalogInput::insuranceTable($this->clinic, 'Convênio Vida');
    ($this->patient)('Ana Reis', ['birth_date' => '1990-12-01', 'reference_dentist_id' => $this->rui->value]);
    ($this->patient)('Bia Reis', ['birth_date' => '1990-12-02', 'reference_dentist_id' => $this->maria->value, 'price_table_id' => $table->value]);
    ($this->patient)('Caio Reis', ['birth_date' => '1990-12-03', 'reference_dentist_id' => $this->rui->value, 'price_table_id' => $other->value]);
    $with = fn (array $query): array => ($this->names)(($this->report)('birthdays', ['from' => '2026-12-01', 'to' => '2026-12-31', ...$query]));

    expect($with([]))->toBe(['Ana Reis', 'Bia Reis', 'Caio Reis'])
        ->and($with(['professional_id' => $this->rui->value]))->toBe(['Ana Reis', 'Caio Reis'])
        ->and($with(['insurance' => 'particular']))->toBe(['Ana Reis'])
        ->and($with(['insurance' => $table->value]))->toBe(['Bia Reis'])
        ->and($with(['insurance' => $other->value, 'professional_id' => $this->maria->value]))->toBe([]);
});

test('RN-REL-010: birthdays come 50 a page, with the total of the whole report', function (): void {
    foreach (range(0, 50) as $number) {
        ($this->patient)('Paciente '.chr(65 + intdiv($number, 26)).chr(97 + $number % 26), ['birth_date' => '1990-12-05']);
    }

    $page = fn (int $number): TestResponse => ($this->report)('birthdays', ['from' => '2026-12-01', 'to' => '2026-12-31', 'page' => $number])->assertOk();
    expect($page(1)->json('data'))->toHaveCount(50)
        ->and(($this->names)($page(2)))->toBe(['Paciente By'])
        ->and($page(2)->json('totals.patients'))->toBe(51)
        ->and($page(2)->json('meta'))->toMatchArray(['page' => 2, 'per_page' => 50, 'pages' => 2]);
});

test('RN-REL-022: patients last attended N calendar months ago or more, with nothing booked, the most recent first (CA-REL-001, CA-REL-007, B-06)', function (): void {
    $ana = ($this->patient)('Ana Reis', ['mobile' => '11987654321', 'phone' => '1133334444']);
    ($this->appointment)($this->rui, $ana, '2026-06-27', '23:00');
    ($this->appointment)($this->maria, $ana, '2026-02-10');
    ($this->appointment)($this->rui, ($this->patient)('Bia Reis'), '2026-06-28', '00:00');
    ($this->appointment)($this->maria, ($this->patient)('Caio Reis'), '2026-05-20');

    $backSince = ($this->patient)('Davi Reis');
    ($this->appointment)($this->maria, $backSince, '2026-05-20', '11:00');
    ($this->appointment)($this->maria, $backSince, '2026-11-27');

    $booked = ($this->patient)('Eva Reis');
    ($this->appointment)($this->maria, $booked, '2026-05-21');
    ($this->appointment)($this->rui, $booked, '2026-12-27', '10:00', 'confirmed');

    $gaveUp = ($this->patient)('Gil Reis');
    ($this->appointment)($this->maria, $gaveUp, '2026-05-22');
    ($this->appointment)($this->maria, $gaveUp, '2026-12-28', '09:00', 'cancelled');
    ($this->appointment)($this->maria, $gaveUp, '2026-12-27', '09:30', 'scheduled');

    ($this->appointment)($this->maria, ($this->patient)('Nunca atendido'), '2026-05-24', '09:00', 'missed');
    $removed = ($this->patient)('Removido');
    ($this->appointment)($this->maria, $removed, '2026-05-25');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    $response = ($this->report)('patients-to-return')->assertOk();
    expect(($this->names)($response))->toBe(['Ana Reis', 'Gil Reis', 'Caio Reis'])
        ->and($response->json('data.0'))->toBe([
            'patient' => ['id' => $ana->value, 'name' => 'Ana Reis'],
            'mobile' => '11987654321',
            'professional' => ['id' => $this->rui->value, 'name' => 'Rui Almeida'],
            'last_attended_on' => '2026-06-27',
        ])
        ->and($response->json('totals'))->toBe(['patients' => 3])
        ->and($response->json('meta'))->toMatchArray(['page' => 1, 'per_page' => 50, 'pages' => 1])
        ->and($this->getJson('/api/v1/dashboard?professional=all')->json('data.agenda.patients_to_return'))->toBe(3);

    $with = fn (array $query): array => ($this->names)(($this->report)('patients-to-return', $query));
    expect($with(['months' => 5]))->toBe(['Bia Reis', 'Ana Reis', 'Gil Reis', 'Caio Reis'])
        ->and($with(['months' => 7]))->toBe(['Gil Reis', 'Caio Reis'])
        ->and($with(['months' => 1]))->toBe(['Davi Reis', 'Bia Reis', 'Ana Reis', 'Gil Reis', 'Caio Reis'])
        ->and($with(['months' => 24]))->toBe([])
        ->and($with(['professional_id' => $this->rui->value]))->toBe(['Ana Reis'])
        ->and($with(['page' => 2]))->toBe([]);
});

test('RN-REL-023: one line per patient and professional attended in the period, with the items that professional performed in it', function (): void {
    $group = CatalogInput::group($this->clinic, 'Dentística');
    $particular = CatalogInput::particular($this->clinic);
    $procedure = CatalogInput::procedure($this->clinic, $group, 'Clareamento');
    CatalogInput::price($this->clinic, $particular, $procedure, 30000);
    $mariana = ($this->patient)('Mariana Lopes', ['mobile' => '11987654321']);
    $juliana = ($this->patient)('Juliana Prado');

    $this->clock->setTo('2026-11-01 09:00:00');
    $draft = $this->postJson("/api/v1/patients/{$mariana->value}/treatment-plans", ['items' => [['procedure_id' => $procedure->value, 'quantity' => 6]]])->assertCreated()->json('data');
    $plan = $this->postJson("/api/v1/treatment-plans/{$draft['id']}/approval", [
        'version' => $draft['version'], 'payment_method' => 'pix', 'installments_count' => 1, 'first_due_date' => '2026-11-10',
    ])->assertOk()->json('data');
    $this->clock->setTo('2026-12-27 10:00:00');
    $perform = function (Uuid $by, string $on) use (&$plan): void {
        $plan = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/items/{$plan['items'][0]['id']}/executions", [
            'version' => $plan['version'], 'performed_on' => $on, 'professional_id' => $by->value,
        ])->assertCreated()->json('data');
    };
    $perform($this->maria, '2026-11-30');
    $perform($this->maria, '2026-12-01');
    $perform($this->maria, '2026-12-26');
    $perform($this->rui, '2026-12-10');
    $perform($this->maria, '2026-12-05');
    $execution = InTenant::run($this->clinic, static fn () => DB::table('treatment.plan_item_executions')->where('performed_on', '2026-12-05')->value('execution_id'));
    $this->deleteJson("/api/v1/treatment-plans/{$plan['id']}/executions/{$execution}", ['version' => $plan['version']])->assertOk();

    ($this->appointment)($this->maria, $mariana, '2026-12-01', '00:00');
    ($this->appointment)($this->maria, $mariana, '2026-12-26', '23:00');
    ($this->appointment)($this->maria, $mariana, '2026-12-20', '09:00', 'missed');
    ($this->appointment)($this->maria, $mariana, '2026-11-30', '23:00');
    ($this->appointment)($this->maria, $mariana, '2026-12-27', '00:00');
    ($this->appointment)($this->rui, $juliana, '2026-12-15');
    ($this->appointment)($this->rui, $mariana, '2026-12-10');
    $removed = ($this->patient)('Removido');
    ($this->appointment)($this->rui, $removed, '2026-12-16');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    $period = ['from' => '2026-12-01', 'to' => '2026-12-26'];
    $item = fn (int $units): array => ['plan_id' => $plan['id'], 'plan_number' => $plan['number'], 'description' => 'Clareamento', 'units' => $units];
    $line = fn (Uuid $patient, string $name, ?string $mobile, Uuid $by, string $byName, int $count, string $last, ?array $items): array => [
        'patient' => ['id' => $patient->value, 'name' => $name], 'mobile' => $mobile, 'professional' => ['id' => $by->value, 'name' => $byName],
        'appointments' => $count, 'last_attended_on' => $last, 'items' => $items,
    ];
    $response = ($this->report)('attended-patients', $period)->assertOk();
    expect($response->json('data'))->toBe([
        $line($mariana, 'Mariana Lopes', '11987654321', $this->maria, 'Maria Teles', 2, '2026-12-26', [$item(2)]),
        $line($juliana, 'Juliana Prado', null, $this->rui, 'Rui Almeida', 1, '2026-12-15', []),
        $line($mariana, 'Mariana Lopes', '11987654321', $this->rui, 'Rui Almeida', 1, '2026-12-10', [$item(1)]),
    ])
        ->and($response->json('totals'))->toBe(['lines' => 3, 'patients' => 2, 'appointments' => 4])
        ->and($response->json('meta'))->toMatchArray(['page' => 1, 'per_page' => 50, 'pages' => 1]);

    $ruis = ($this->report)('attended-patients', [...$period, 'professional_id' => $this->rui->value]);
    expect(($this->names)($ruis))->toBe(['Juliana Prado', 'Mariana Lopes'])
        ->and($ruis->json('totals'))->toBe(['lines' => 2, 'patients' => 2, 'appointments' => 2])
        ->and(($this->names)(($this->report)('attended-patients', [...$period, 'page' => 2])))->toBe([]);

    ($this->without)($this->joana, 'plans.view');
    ($this->as)($this->joana);
    expect(array_column(($this->report)('attended-patients', $period)->assertOk()->json('data'), 'items'))->toBe([null, null, null]);
});

test('RN-REL-002: the reports of patients need reports.view and nothing of the financial key', function (): void {
    $period = ['from' => '2026-12-01', 'to' => '2026-12-31'];
    ($this->without)($this->joana, 'reports.view');
    ($this->without)($this->rui, 'reports.financial');

    foreach (['birthdays', 'patients-to-return', 'attended-patients'] as $report) {
        ($this->as)($this->joana);
        ($this->report)($report, $period)->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'reports.view');
        ($this->as)($this->rui);
        ($this->report)($report, $period)->assertOk();
    }
});

test('RN-REL-023: every broken filter comes at once', function (): void {
    $bad = ['professional_id' => 'rui', 'insurance' => 'x', 'months' => 25];
    expect(($this->codes)(($this->report)('birthdays', [...$bad, 'from' => '2026-02-30'])->assertUnprocessable()))
        ->toBe([['DATE_INVALID', 'from'], ['DATE_REQUIRED', 'to'], ['UUID_INVALID', 'professional_id'], ['UUID_INVALID', 'insurance']])
        ->and(($this->codes)(($this->report)('attended-patients', $bad)->assertUnprocessable()))
        ->toBe([['DATE_REQUIRED', 'from'], ['DATE_REQUIRED', 'to'], ['UUID_INVALID', 'professional_id']])
        ->and(($this->codes)(($this->report)('attended-patients', ['from' => '2026-01-01', 'to' => '2027-01-01'])->assertUnprocessable()))->toBe([['PERIOD_TOO_LONG', 'to']])
        ->and(($this->codes)(($this->report)('birthdays', ['from' => '2026-01-01', 'to' => '2027-01-01'])->assertUnprocessable()))->toBe([['PERIOD_TOO_LONG', 'to']])
        ->and(($this->codes)(($this->report)('patients-to-return', $bad)->assertUnprocessable()))
        ->toBe([['RETURN_MONTHS_INVALID', 'months'], ['UUID_INVALID', 'professional_id']])
        ->and(($this->codes)(($this->report)('patients-to-return', ['months' => 0])->assertUnprocessable()))->toBe([['RETURN_MONTHS_INVALID', 'months']])
        ->and(($this->codes)(($this->report)('patients-to-return', ['page' => 0])->assertUnprocessable()))->toBe([['MIN', 'page']]);
});

test('RN-REL-023: a filter of the wrong shape is refused, and an empty one is as not given', function (): void {
    $lengths = ['from' => 30, 'to' => 30, 'professional_id' => 100, 'insurance' => 100, 'generation' => 100];

    foreach ($lengths as $field => $max) {
        expect(($this->codes)(($this->report)('attended-patients', [$field => ['x']])->assertUnprocessable()))->toBe([['STRING', $field]])
            ->and(($this->codes)(($this->report)('attended-patients', [$field => str_repeat('a', $max + 1)])->assertUnprocessable()))->toBe([['MAX', $field]])
            ->and(($this->codes)(($this->report)('attended-patients', [$field => str_repeat('a', $max)])->assertUnprocessable()))->not->toContain(['MAX', $field]);
    }

    expect(($this->codes)(($this->report)('patients-to-return', ['months' => 'x', 'page' => 'x'])->assertUnprocessable()))->toBe([['INTEGER', 'months'], ['INTEGER', 'page']])
        ->and(($this->codes)(($this->report)('patients-to-return', ['page' => 100001])->assertUnprocessable()))->toBe([['MAX', 'page']]);

    foreach (['birthdays', 'attended-patients'] as $report) {
        expect(($this->codes)(($this->report)($report, ['from' => '2026-12-01', 'to' => ''])->assertUnprocessable()))->toBe([['DATE_REQUIRED', 'to']])
            ->and(($this->codes)(($this->report)($report, ['from' => '', 'to' => '2026-12-01'])->assertUnprocessable()))->toBe([['DATE_REQUIRED', 'from']]);
    }

    ($this->report)('patients-to-return', ['professional_id' => '', 'insurance' => '', 'months' => '', 'page' => '', 'generation' => ''])
        ->assertOk()->assertJsonPath('meta.page', 1);
});

test('RN-REL-025: each report generated goes to the audit with its filters and lines, never a name, and turning the page records nothing (CA-REL-009)', function (): void {
    $table = CatalogInput::insuranceTable($this->clinic, 'Convênio Sorriso');
    $patient = ($this->patient)('Mariana Lopes', ['birth_date' => '1990-12-20', 'price_table_id' => $table->value]);
    ($this->appointment)($this->rui, $patient, '2026-05-20');
    $period = ['from' => '2026-05-01', 'to' => '2026-12-31'];
    $entries = fn (): array => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'reporting.report_generated')->get()->all());

    $first = ($this->report)('birthdays', [...$period, 'insurance' => $table->value, 'professional_id' => null])->assertOk();
    ($this->report)('birthdays', [...$period, 'insurance' => 'particular', 'professional_id' => $this->rui->value])->assertOk();
    ($this->report)('patients-to-return', ['professional_id' => $this->rui->value])->assertOk();
    $last = ($this->report)('attended-patients', [...$period, 'professional_id' => $this->rui->value])->assertOk();

    $metadata = array_map(static fn (stdClass $entry): array => json_decode((string) $entry->metadata, true), $entries());
    $filters = ['format' => 'screen', 'filter_from' => '2026-05-01', 'filter_to' => '2026-12-31'];
    expect($metadata)->toEqualCanonicalizing([
        ['report' => 'birthdays', ...$filters, 'filter_insurance' => $table->value, 'rows' => 1],
        ['report' => 'birthdays', ...$filters, 'filter_insurance' => 'particular', 'filter_professional_id' => $this->rui->value, 'rows' => 0],
        ['report' => 'patients_to_return', 'format' => 'screen', 'filter_months' => 6, 'filter_professional_id' => $this->rui->value, 'rows' => 1],
        ['report' => 'attended_patients', ...$filters, 'filter_professional_id' => $this->rui->value, 'rows' => 1],
    ])->and(json_encode($entries()))->not->toContain('Mariana');

    foreach ([['birthdays', $first, ['insurance' => $table->value]], ['attended-patients', $last, ['professional_id' => $this->rui->value]]] as [$report, $response, $query]) {
        $next = ($this->report)($report, [...$period, ...$query, 'page' => 2, 'generation' => $response->json('meta.generation_id')])->assertOk();
        expect($next->json('meta.generation_id'))->toBe($response->json('meta.generation_id'));
    }

    $return = ($this->report)('patients-to-return')->json('meta.generation_id');
    expect(($this->report)('patients-to-return', ['page' => 2, 'generation' => $return])->json('meta.generation_id'))->toBe($return)
        ->and($entries())->toHaveCount(5);

    ($this->report)('birthdays', $period)->assertOk();
    ($this->report)('birthdays', ['from' => 'x'])->assertUnprocessable();
    expect($entries())->toHaveCount(6);
});

test('RN-IAM-001: another clinic\'s patients, visits and names enter no report (ADR-0004)', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'rafael.couto@outra.example');
    $patient = AppointmentInput::patient($other['clinic']);

    foreach (['2026-05-20', '2026-12-10'] as $date) {
        $id = AppointmentInput::storedTreatment($other['clinic'], $other['user'], $patient, $other['user'], $date);
        InTenant::run($other['clinic'], static fn () => DB::table('scheduling.appointments')->where('appointment_id', $id->value)->update(['status' => 'attended']));
    }

    InTenant::run($other['clinic'], static fn () => DB::table('patients.patients')->where('patient_id', $patient->value)->update(['birth_date' => '1990-12-20']));
    $reports = ['birthdays' => ['from' => '2026-12-01', 'to' => '2026-12-31'], 'patients-to-return' => ['months' => 1], 'attended-patients' => ['from' => '2026-12-01', 'to' => '2026-12-31']];

    foreach ($reports as $report => $query) {
        expect(($this->report)($report, $query)->assertOk()->json('data'))->toBe([]);
    }

    ($this->as)($other['user']);
    expect(($this->names)(($this->report)('birthdays', $reports['birthdays'])))->toBe(['Mariana Lopes'])
        ->and(($this->names)(($this->report)('attended-patients', $reports['attended-patients'])))->toBe(['Mariana Lopes']);
});

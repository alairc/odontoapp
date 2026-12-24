<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use OdontoApp\Patients\Application\ListPatients\AutocompletePatients;
use OdontoApp\Patients\Application\ListPatients\ListPatients;
use OdontoApp\Patients\Domain\Patient;
use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresPatientDirectory;
use OdontoApp\Patients\Interfaces\Http\Controllers\AutocompletePatientsController;
use OdontoApp\Patients\Interfaces\Http\Controllers\ListPatientsController;
use OdontoApp\Patients\Interfaces\Http\Controllers\PatientSummaryJson;
use OdontoApp\Patients\Interfaces\Http\Requests\PatientSearchRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Listing and searching patients over HTTP (PRD-002 §2.2): the most recent
 * first, 25 a page by cursor, searched by name without accents, CPF with or
 * without the mask, mobile or e-mail, always inside the clinic; and the
 * autocomplete, from 3 characters and at most 10 patients.
 */

mutates(
    ListPatients::class,
    AutocompletePatients::class,
    PostgresPatientDirectory::class,
    ListPatientsController::class,
    AutocompletePatientsController::class,
    PatientSummaryJson::class,
    PatientSearchRequest::class,
);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-18 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->titular = $this->account['user'];
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));

    // A patient registered at a given instant, so the order of the list is known.
    $this->patient = function (array $data, string $at = '2026-12-01 10:00:00', ?Uuid $clinic = null): string {
        $clock = app(Clock::class);
        $clinic ??= $this->clinic;
        $id = Uuid::generate($clock);

        InTenant::run($clinic, static function () use ($clock, $clinic, $data, $at, $id): void {
            $patient = Patient::register($id, $clinic, PatientData::fromInput($data, $clock->today()), Uuid::generate($clock), new DateTimeImmutable($at.'+00:00'));
            app(PatientRepository::class)->add($patient);
        });

        return $id->value;
    };
    // Names have no digits: 1 → "Aa", 2 → "Ab" … keeps the order of the numbers.
    $this->tag = static fn (int $n): string => chr(65 + intdiv($n, 26)).chr(97 + $n % 26);
    $this->list = fn (array $query = []): TestResponse => $this->getJson('/api/v1/patients?'.http_build_query($query));
    $this->names = fn (array $query = []): array => ($this->list)($query)->assertOk()->json('data.*.name');
    $this->autocomplete = fn (string $q): TestResponse => $this->getJson('/api/v1/patients/autocomplete?'.http_build_query(['q' => $q]));
});

test('RN-PAC-022: the list comes from the most recent patient to the oldest', function (): void {
    ($this->patient)(['name' => 'Ana Maria Souza'], '2026-12-01 10:00:00');
    ($this->patient)(['name' => 'Bruno Costa'], '2026-12-03 10:00:00');
    ($this->patient)(['name' => 'Carla Mendes'], '2026-12-02 10:00:00');
    ($this->as)($this->titular);

    expect(($this->names)())->toBe(['Bruno Costa', 'Carla Mendes', 'Ana Maria Souza']);
});

test('RN-GER-007: the list has 25 patients a page; the cursor brings the next one, without repeating or skipping', function (): void {
    for ($day = 1; $day <= 27; $day++) {
        ($this->patient)(['name' => 'Paciente '.($this->tag)($day).' da Silva'], sprintf('2026-11-%02d 10:00:00', $day));
    }
    // Two patients registered at the same instant are ordered by their ids.
    ($this->patient)(['name' => 'Paciente '.($this->tag)(28).' da Silva'], '2026-11-27 10:00:00');
    ($this->as)($this->titular);

    $first = ($this->list)()->assertOk()->assertJsonPath('meta.per_page', 25);
    $cursor = $first->json('meta.next_cursor');
    $second = ($this->list)(['cursor' => $cursor])->assertOk()->assertJsonPath('meta.next_cursor', null);

    $all = [...$first->json('data.*.name'), ...$second->json('data.*.name')];
    expect($first->json('data'))->toHaveCount(25)
        ->and($second->json('data'))->toHaveCount(3)
        ->and($cursor)->toBeString()
        ->and($all)->toHaveCount(28)
        ->and(array_unique($all))->toHaveCount(28)
        ->and(array_slice($all, 0, 2))->toEqualCanonicalizing(['Paciente '.($this->tag)(27).' da Silva', 'Paciente '.($this->tag)(28).' da Silva'])
        ->and(array_slice($all, -1))->toBe(['Paciente '.($this->tag)(1).' da Silva']);
});

test('RN-GER-007: a list that fits in one page has no next cursor', function (): void {
    ($this->patient)(['name' => 'Ana Maria Souza']);
    ($this->as)($this->titular);

    ($this->list)()->assertJsonPath('meta.next_cursor', null)->assertJsonCount(1, 'data');
});

test('RN-GER-007: a cursor the server did not give answers 422 CURSOR_INVALID', function (string $cursor): void {
    ($this->as)($this->titular);

    ($this->list)(['cursor' => $cursor])->assertStatus(422)->assertJsonPath('code', 'CURSOR_INVALID');
})->with([
    'not base64' => '***',
    'no separator' => rtrim(strtr(base64_encode('2026-12-01'), '+/', '-_'), '='),
    'bad instant' => rtrim(strtr(base64_encode('ontem|0193b4c2-0000-7000-8000-00000000dead'), '+/', '-_'), '='),
    'bad id' => rtrim(strtr(base64_encode('2026-12-01T10:00:00.000000+00:00|abc'), '+/', '-_'), '='),
]);

test('RN-PAC-020: the name is searched without accents or case (CA-PAC-003)', function (string $term): void {
    ($this->patient)(['name' => 'João Araújo']);
    ($this->patient)(['name' => 'Maria Teles']);
    ($this->as)($this->titular);

    expect(($this->names)(['q' => $term]))->toBe(['João Araújo']);
})->with(['joao', 'JOÃO', 'araujo', 'ão ara', '  joao  ']);

test('RN-PAC-020: the CPF is found with or without the mask, also by its start (CA-PAC-003)', function (string $term): void {
    ($this->patient)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25']);
    ($this->patient)(['name' => 'Bruno Costa', 'cpf' => '390.533.447-05']);
    ($this->as)($this->titular);

    expect(($this->names)(['q' => $term]))->toBe(['Ana Maria Souza']);
})->with(['529.982.247-25', '52998224725', '529.982', '529982']);

test('RN-PAC-020: the CPF is searched by its start, not in the middle', function (): void {
    ($this->patient)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25']);
    ($this->as)($this->titular);

    expect(($this->names)(['q' => '982247']))->toBe([]);
});

test('RN-PAC-020: the mobile and the phone are found by their digits, with or without the mask', function (string $term, string $name): void {
    ($this->patient)(['name' => 'Ana Maria Souza', 'mobile' => '(11) 98765-4321']);
    ($this->patient)(['name' => 'Bruno Costa', 'phone' => '(13) 3456-7890']);
    ($this->as)($this->titular);

    expect(($this->names)(['q' => $term]))->toBe([$name]);
})->with([
    ['(11) 98765-4321', 'Ana Maria Souza'],
    ['98765-4321', 'Ana Maria Souza'],
    ['987654321', 'Ana Maria Souza'],
    ['3456-7890', 'Bruno Costa'],
]);

test('RN-PAC-020: the e-mail is searched without case', function (): void {
    ($this->patient)(['name' => 'Ana Maria Souza', 'email' => 'ana.souza@exemplo.com']);
    ($this->patient)(['name' => 'Bruno Costa', 'email' => 'bruno@exemplo.com']);
    ($this->as)($this->titular);

    expect(($this->names)(['q' => 'ANA.SOUZA@']))->toBe(['Ana Maria Souza']);
});

test('RN-PAC-020: digits typed among letters do not search the CPF or the phones', function (): void {
    ($this->patient)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25', 'mobile' => '(11) 98765-4321']);
    ($this->as)($this->titular);

    expect(($this->names)(['q' => 'Ana 529']))->toBe([]);
});

test('RN-PAC-020: "%" and "_" typed by the user are searched as themselves', function (string $term): void {
    ($this->patient)(['name' => 'Ana Maria Souza']);
    ($this->as)($this->titular);

    expect(($this->names)(['q' => $term]))->toBe([]);
})->with(['%', '_', 'Ana%Souza', '\\']);

test('RN-PAC-020: the search pages by cursor too, keeping the term', function (): void {
    for ($day = 1; $day <= 26; $day++) {
        ($this->patient)(['name' => 'Joana '.($this->tag)($day).' Prado'], sprintf('2026-11-%02d 10:00:00', $day));
    }
    ($this->patient)(['name' => 'Bruno Costa'], '2026-11-30 10:00:00');
    ($this->as)($this->titular);

    $first = ($this->list)(['q' => 'joana'])->assertJsonCount(25, 'data');
    ($this->list)(['q' => 'joana', 'cursor' => $first->json('meta.next_cursor')])
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Joana '.($this->tag)(1).' Prado')
        ->assertJsonPath('meta.next_cursor', null);
});

test('RN-GER-002: the list and the search never show a patient of another clinic (S-02, CA-PAC-007)', function (): void {
    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    ($this->patient)(['name' => 'Mariana Lopes', 'cpf' => '529.982.247-25'], clinic: $other['clinic']);
    ($this->patient)(['name' => 'Maria Teles']);
    ($this->as)($this->titular);

    expect(($this->names)())->toBe(['Maria Teles'])
        ->and(($this->names)(['q' => 'mariana']))->toBe([])
        ->and(($this->names)(['q' => '52998224725']))->toBe([])
        ->and(($this->autocomplete)('mar')->json('data.*.name'))->toBe(['Maria Teles']);
});

test('RN-PAC-021: a list item has the masked CPF, never the full one, and the age', function (): void {
    $id = ($this->patient)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25', 'mobile' => '(11) 98765-4321', 'birth_date' => '1990-04-02'], '2026-12-01 10:00:00');
    ($this->as)($this->titular);

    ($this->list)()->assertExactJson([
        'data' => [[
            'patient_id' => $id,
            'name' => 'Ana Maria Souza',
            'masked_cpf' => '***.982.247-**',
            'mobile' => '11987654321',
            'birth_date' => '1990-04-02',
            'age' => 36,
            'registered_at' => '2026-12-01T10:00:00.000Z',
        ]],
        'meta' => ['next_cursor' => null, 'per_page' => 25],
    ]);
});

test('RN-PAC-021: a patient without CPF, mobile or birth date is listed with nulls', function (): void {
    ($this->patient)(['name' => 'Ana Maria Souza']);
    ($this->as)($this->titular);

    ($this->list)()
        ->assertJsonPath('data.0.masked_cpf', null)
        ->assertJsonPath('data.0.mobile', null)
        ->assertJsonPath('data.0.birth_date', null)
        ->assertJsonPath('data.0.age', null);
});

test('RN-PAC-021: the autocomplete starts at 3 characters', function (string $term, int $count): void {
    ($this->patient)(['name' => 'Ana Maria Souza']);
    ($this->as)($this->titular);

    ($this->autocomplete)($term)->assertOk()->assertJsonCount($count, 'data');
})->with([
    'empty' => ['', 0],
    '2 letters' => ['an', 0],
    '2 letters among spaces' => ['  an  ', 0],
    '3 letters' => ['ana', 1],
]);

test('RN-PAC-021: the autocomplete brings at most 10 patients, the most recent first, as "Name — masked CPF" (CA-PAC-007)', function (): void {
    for ($day = 1; $day <= 12; $day++) {
        ($this->patient)(['name' => 'Mariana '.($this->tag)($day).' Lopes'], sprintf('2026-11-%02d 10:00:00', $day));
    }
    ($this->patient)(['name' => 'Marcos Lima', 'cpf' => '529.982.247-25'], '2026-11-30 10:00:00');
    ($this->as)($this->titular);

    $found = ($this->autocomplete)('mar')->assertOk()->json('data');

    expect($found)->toHaveCount(10)
        ->and($found[0]['name'])->toBe('Marcos Lima')
        ->and($found[0]['masked_cpf'])->toBe('***.982.247-**')
        ->and($found[9]['name'])->toBe('Mariana '.($this->tag)(4).' Lopes');
});

test('RN-PAC-020: any member of the clinic lists patients, even without patients.manage', function (): void {
    $collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $keys = array_values(array_diff(($this->as)($this->titular)->getJson('/api/v1/me/permissions')->json('data'), ['patients.manage', 'patients.delete']));
    $this->putJson("/api/v1/users/{$collaborator->value}/permissions", ['permissions' => $keys])->assertNoContent();
    ($this->patient)(['name' => 'Ana Maria Souza']);

    ($this->as)($collaborator);
    expect(($this->names)())->toBe(['Ana Maria Souza'])
        ->and(($this->autocomplete)('ana')->json('data.*.name'))->toBe(['Ana Maria Souza']);
});

test('RN-PAC-020: logged out, the list and the autocomplete answer 401', function (): void {
    ($this->list)()->assertUnauthorized();
    ($this->autocomplete)('ana')->assertUnauthorized();
});

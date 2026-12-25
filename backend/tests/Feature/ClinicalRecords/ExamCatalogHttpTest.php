<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Exams\AddCatalogExam;
use OdontoApp\ClinicalRecords\Application\Exams\ChangeCatalogExam;
use OdontoApp\ClinicalRecords\Application\Exams\CreateExamGroup;
use OdontoApp\ClinicalRecords\Application\Exams\ExamCatalogRules;
use OdontoApp\ClinicalRecords\Application\Exams\ExamGroupView;
use OdontoApp\ClinicalRecords\Application\Exams\ListExamCatalog;
use OdontoApp\ClinicalRecords\Application\Exams\RemoveExamGroup;
use OdontoApp\ClinicalRecords\Application\Exams\RenameExamGroup;
use OdontoApp\ClinicalRecords\Domain\Exams\CatalogExam;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroup;
use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamGroupRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamCatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Exam catalog of the clinic: groups and their exams (RN-PRO-020, D-082).
 * Maria Teles is the titular; Rafael Couto is a Professional who will lose
 * catalog.manage.
 */

mutates(
    ListExamCatalog::class,
    CreateExamGroup::class,
    RenameExamGroup::class,
    RemoveExamGroup::class,
    AddCatalogExam::class,
    ChangeCatalogExam::class,
    ExamCatalogRules::class,
    ExamGroupView::class,
    PostgresExamGroupRepository::class,
);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->createGroup = fn (array $body): TestResponse => $this->postJson('/api/v1/exam-groups', $body);
    $this->addExam = fn (string $group, array $body): TestResponse => $this->postJson("/api/v1/exam-groups/{$group}/exams", $body);
    $this->list = fn (): array => $this->getJson('/api/v1/exam-groups')->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->get());
});

test('RN-PRO-020: whoever has catalog.manage creates a group, empty, and the creation is audited', function (): void {
    $response = ($this->createGroup)(['name' => '  Radiografias  extraorais ']);

    $response->assertCreated();
    expect($response->json('data'))->toMatchArray(['name' => 'Radiografias extraorais', 'exams' => [], 'version' => 1]);

    $audit = ($this->audits)('clinical.exam_group_created')->sole();
    expect($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->subject_type)->toBe('clinical.exam_group')
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toBe(['name' => 'Radiografias extraorais']);
});

test('RN-PRO-020: the catalog lists groups and exams by name, active and inactive, for any member of the clinic', function (): void {
    $tomo = ExamCatalogInput::stored($this->clinic, 'Tomografia', ['Tomografia de feixe cônico' => true]);
    $radio = ExamCatalogInput::stored($this->clinic, 'radiografias', ['Radiografia periapical' => true, 'Radiografia oclusal' => false, 'Radiografia panorâmica' => true]);
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    expect(($this->list)())->toBe([
        ['id' => $radio['group']->value, 'name' => 'radiografias', 'exams' => [
            ['id' => $radio['exams']['Radiografia oclusal']->value, 'name' => 'Radiografia oclusal', 'active' => false],
            ['id' => $radio['exams']['Radiografia panorâmica']->value, 'name' => 'Radiografia panorâmica', 'active' => true],
            ['id' => $radio['exams']['Radiografia periapical']->value, 'name' => 'Radiografia periapical', 'active' => true],
        ], 'version' => 1],
        ['id' => $tomo['group']->value, 'name' => 'Tomografia', 'exams' => [
            ['id' => $tomo['exams']['Tomografia de feixe cônico']->value, 'name' => 'Tomografia de feixe cônico', 'active' => true],
        ], 'version' => 1],
    ]);
});

test('RN-PRO-020: a group name is required, up to 100 characters and unique in the clinic, ignoring case and accents', function (): void {
    ($this->createGroup)(['name' => 'Digitalizações'])->assertCreated();

    expect(($this->codes)(($this->createGroup)(['name' => 'DIGITALIZACOES'])->assertStatus(422)))->toBe([['EXAM_GROUP_DUPLICATED', 'name']])
        ->and(($this->codes)(($this->createGroup)([])->assertStatus(422)))->toBe([['CATALOG_NAME_REQUIRED', 'name']])
        ->and(($this->codes)(($this->createGroup)(['name' => str_repeat('a', 101)])->assertStatus(422)))->toBe([['CATALOG_NAME_TOO_LONG', 'name']]);

    ($this->createGroup)(['name' => str_repeat('a', 100)])->assertCreated();
});

test('RN-PRO-020: renaming keeps the group, guarded by the version the user saw; its own name is fine, another group\'s is not', function (): void {
    $id = ($this->createGroup)(['name' => 'Fotografia'])->json('data.id');
    ($this->createGroup)(['name' => 'Cirúrgico'])->assertCreated();

    $renamed = $this->putJson("/api/v1/exam-groups/{$id}", ['version' => 1, 'name' => 'Fotografias'])->assertOk();
    expect($renamed->json('data'))->toBe(['id' => $id, 'name' => 'Fotografias', 'exams' => [], 'version' => 2])
        ->and(($this->list)())->toContain($renamed->json('data'));

    $this->putJson("/api/v1/exam-groups/{$id}", ['version' => 1, 'name' => 'Fotos'])->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->putJson("/api/v1/exam-groups/{$id}", ['version' => 2, 'name' => 'FOTOGRAFIAS'])->assertOk();
    expect(($this->codes)($this->putJson("/api/v1/exam-groups/{$id}", ['version' => 3, 'name' => 'cirurgico'])->assertStatus(422)))->toBe([['EXAM_GROUP_DUPLICATED', 'name']]);

    expect(json_decode((string) ($this->audits)('clinical.exam_group_renamed')->first()->metadata, true))->toEqual(['from' => 'Fotografia', 'to' => 'Fotografias']);
});

test('RN-PRO-020: an added exam is active, its name has 5 to 200 characters and is unique in the group; another group may repeat it', function (): void {
    $radio = ($this->createGroup)(['name' => 'Radiografias'])->json('data.id');
    $digital = ($this->createGroup)(['name' => 'Digitalizações'])->json('data.id');

    $added = ($this->addExam)($radio, ['version' => 1, 'name' => ' Radiografia  panorâmica '])->assertCreated();
    $exam = $added->json('data.exams.0');
    expect($added->json('data.version'))->toBe(2)
        ->and($exam['name'])->toBe('Radiografia panorâmica')
        ->and($exam['active'])->toBeTrue();

    expect(($this->codes)(($this->addExam)($radio, ['version' => 2])->assertStatus(422)))->toBe([['CATALOG_NAME_REQUIRED', 'name']])
        ->and(($this->codes)(($this->addExam)($radio, ['version' => 2, 'name' => 'RX'])->assertStatus(422)))->toBe([['CATALOG_NAME_TOO_SHORT', 'name']])
        ->and(($this->codes)(($this->addExam)($radio, ['version' => 2, 'name' => str_repeat('a', 201)])->assertStatus(422)))->toBe([['CATALOG_NAME_TOO_LONG', 'name']])
        ->and(($this->codes)(($this->addExam)($radio, ['version' => 2, 'name' => 'RADIOGRAFIA PANORAMICA'])->assertStatus(422)))->toBe([['CATALOG_EXAM_DUPLICATED', 'name']]);

    ($this->addExam)($digital, ['version' => 1, 'name' => 'Radiografia panorâmica'])->assertCreated();
    ($this->addExam)($radio, ['version' => 1, 'name' => 'Radiografia oclusal'])->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');

    // Two exams were added at the same frozen instant: pick the one of Radiografias, not the first row.
    $audit = ($this->audits)('clinical.catalog_exam_added')->filter(static fn ($row): bool => json_decode($row->metadata, true)['group'] === 'Radiografias')->sole();
    expect($audit->subject_id)->toBe($exam['id'])
        ->and($audit->subject_type)->toBe('clinical.catalog_exam')
        ->and(json_decode($audit->metadata, true))->toEqual(['group' => 'Radiografias', 'name' => 'Radiografia panorâmica']);
});

test('RN-PRO-020: an exam is renamed, inactivated and reactivated; it stays in the catalog and the change is audited', function (): void {
    $stored = ExamCatalogInput::stored($this->clinic, 'Radiografias', ['Radiografia oclusal' => true, 'Radiografia periapical' => true]);
    $group = $stored['group']->value;
    $exam = $stored['exams']['Radiografia oclusal']->value;

    $inactive = $this->putJson("/api/v1/exam-groups/{$group}/exams/{$exam}", ['version' => 1, 'name' => 'Radiografia oclusal total', 'active' => false])->assertOk();
    expect($inactive->json('data.exams'))->toContain(['id' => $exam, 'name' => 'Radiografia oclusal total', 'active' => false])
        ->and($inactive->json('data.version'))->toBe(2);

    expect(($this->list)()[0]['exams'])->toContain(['id' => $exam, 'name' => 'Radiografia oclusal total', 'active' => false]);

    $this->putJson("/api/v1/exam-groups/{$group}/exams/{$exam}", ['version' => 2, 'name' => 'Radiografia oclusal total', 'active' => true])
        ->assertOk()->assertJsonPath('data.exams.0.active', true);
    expect(($this->list)()[0]['exams'][0])->toBe(['id' => $exam, 'name' => 'Radiografia oclusal total', 'active' => true]);

    expect(($this->codes)($this->putJson("/api/v1/exam-groups/{$group}/exams/{$exam}", ['version' => 3, 'name' => 'radiografia periapical', 'active' => true])->assertStatus(422)))
        ->toBe([['CATALOG_EXAM_DUPLICATED', 'name']]);
    $this->putJson("/api/v1/exam-groups/{$group}/exams/{$exam}", ['version' => 1, 'name' => 'Radiografia oclusal', 'active' => true])->assertStatus(409);
    $this->putJson("/api/v1/exam-groups/{$group}/exams/{$exam}", ['version' => 3, 'name' => 'Radiografia oclusal'])->assertStatus(422);

    expect(json_decode((string) ($this->audits)('clinical.catalog_exam_changed')->first()->metadata, true))->toEqual([
        'group' => 'Radiografias',
        'name_before' => 'Radiografia oclusal',
        'name' => 'Radiografia oclusal total',
        'active_before' => true,
        'active' => false,
    ]);
});

test('RN-PRO-020: an unknown group or an exam of another group is not found', function (): void {
    $radio = ExamCatalogInput::stored($this->clinic, 'Radiografias', ['Radiografia oclusal' => true]);
    $tomo = ExamCatalogInput::stored($this->clinic, 'Tomografia');
    $unknown = '01940000-0000-7000-8000-0000000000ff';
    $exam = $radio['exams']['Radiografia oclusal']->value;

    $this->putJson("/api/v1/exam-groups/{$tomo['group']->value}/exams/{$exam}", ['version' => 1, 'name' => 'Radiografia oclusal', 'active' => false])
        ->assertNotFound()->assertJsonPath('code', 'CATALOG_EXAM_NOT_FOUND');
    $this->putJson("/api/v1/exam-groups/{$unknown}", ['version' => 1, 'name' => 'Raios X'])->assertNotFound()->assertJsonPath('code', 'EXAM_GROUP_NOT_FOUND');
    ($this->addExam)($unknown, ['version' => 1, 'name' => 'Radiografia oclusal'])->assertNotFound();
});

test('D-082: only an empty group is removed, inactive exams included; an old version is refused', function (): void {
    $empty = ($this->createGroup)(['name' => 'Cirúrgico'])->json('data.id');
    $full = ExamCatalogInput::stored($this->clinic, 'Radiografias', ['Radiografia oclusal' => false]);

    $this->deleteJson("/api/v1/exam-groups/{$full['group']->value}", ['version' => 1])->assertStatus(422)->assertJsonPath('code', 'EXAM_GROUP_NOT_EMPTY');
    $this->deleteJson("/api/v1/exam-groups/{$empty}", ['version' => 2])->assertStatus(409);
    $this->deleteJson("/api/v1/exam-groups/{$empty}", ['version' => 1])->assertNoContent();
    $this->deleteJson("/api/v1/exam-groups/{$empty}", ['version' => 1])->assertNotFound();

    expect(array_column(($this->list)(), 'name'))->toBe(['Radiografias'])
        ->and(json_decode((string) ($this->audits)('clinical.exam_group_removed')->sole()->metadata, true))->toBe(['name' => 'Cirúrgico']);
});

test('RN-PRO-020: without catalog.manage nothing changes, and the refusal names the key', function (): void {
    $stored = ExamCatalogInput::stored($this->clinic, 'Radiografias', ['Radiografia oclusal' => true]);
    $group = $stored['group']->value;
    $exam = $stored['exams']['Radiografia oclusal']->value;
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => ['clinical.view', 'clinical.write']])->assertNoContent();
    ($this->as)($this->rafael);

    ($this->createGroup)(['name' => 'Cirúrgico'])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'catalog.manage');
    $this->putJson("/api/v1/exam-groups/{$group}", ['version' => 1, 'name' => 'Raios X'])->assertForbidden();
    $this->deleteJson("/api/v1/exam-groups/{$group}", ['version' => 1])->assertForbidden();
    ($this->addExam)($group, ['version' => 1, 'name' => 'Radiografia periapical'])->assertForbidden();
    $this->putJson("/api/v1/exam-groups/{$group}/exams/{$exam}", ['version' => 1, 'name' => 'Radiografia oclusal', 'active' => false])->assertForbidden();

    expect(($this->list)())->toHaveCount(1)
        ->and(($this->list)()[0]['exams'][0]['active'])->toBeTrue();
});

test('RN-PRO-020: a name taken by another write after the check is refused as a duplicate, not as a server error', function (): void {
    $repository = app(PostgresExamGroupRepository::class);
    $clock = app(Clock::class);

    $codes = InTenant::run($this->clinic, function () use ($repository, $clock): array {
        $codes = [];
        $repository->save(ExamGroup::create(Uuid::generate($clock), $this->clinic, CatalogName::group('Prótese')));
        $saved = ExamGroup::create(Uuid::generate($clock), $this->clinic, CatalogName::group('Modelos'));
        $repository->save($saved);
        // Built around the aggregate's own check, as two writes racing would leave it.
        $group = ExamGroup::restore($saved->id(), $this->clinic, CatalogName::group('Modelos'), [
            new CatalogExam(Uuid::generate($clock), CatalogName::exam('Modelo de estudo'), true),
            new CatalogExam(Uuid::generate($clock), CatalogName::exam('MODELO DE ESTUDO'), true),
        ], 1);

        foreach ([
            fn () => $repository->save(ExamGroup::create(Uuid::generate($clock), $this->clinic, CatalogName::group('PRÓTESE'))),
            static fn () => $repository->save($group),
        ] as $write) {
            try {
                DB::transaction($write);
            } catch (DomainException $error) {
                $codes[] = [$error->errorCode, $error->violations[0]->code];
            }
        }

        return $codes;
    });

    expect($codes)->toBe([['VALIDATION_FAILED', 'EXAM_GROUP_DUPLICATED'], ['VALIDATION_FAILED', 'CATALOG_EXAM_DUPLICATED']]);
});

test('RN-PRO-020: a write that lost the race to another one is refused, both on save and on removal', function (): void {
    $stored = ExamCatalogInput::stored($this->clinic);
    $repository = app(PostgresExamGroupRepository::class);

    $codes = InTenant::run($this->clinic, function () use ($repository, $stored): array {
        $first = $repository->get($stored['group']);
        $stale = $repository->get($stored['group']);
        $first->rename(1, CatalogName::group('Raios X'));
        $repository->save($first);
        $codes = [];

        foreach ([static fn () => $repository->save($stale), static fn () => $repository->remove($stale)] as $write) {
            try {
                $write();
            } catch (DomainException $error) {
                $codes[] = $error->errorCode;
            }
        }

        return $codes;
    });

    expect($codes)->toBe(['VERSION_CONFLICT', 'VERSION_CONFLICT']);
});

test('RN-PRO-020: a renamed exam keeps its new name key in the database, so a racing write cannot take it', function (): void {
    $stored = ExamCatalogInput::stored($this->clinic, 'Modelos', ['Modelo de estudo' => true]);
    $group = $stored['group']->value;
    $exam = $stored['exams']['Modelo de estudo']->value;
    $this->putJson("/api/v1/exam-groups/{$group}/exams/{$exam}", ['version' => 1, 'name' => 'Modelo de gesso', 'active' => true])->assertOk();
    $repository = app(PostgresExamGroupRepository::class);
    $clock = app(Clock::class);

    $code = InTenant::run($this->clinic, function () use ($repository, $clock, $stored): string {
        $current = $repository->get($stored['group']);
        // Built around the aggregate's own check, as two writes racing would leave it.
        $raced = ExamGroup::restore($current->id(), $this->clinic, $current->name(), [
            ...$current->exams(),
            new CatalogExam(Uuid::generate($clock), CatalogName::exam('MODELO DE GESSO'), true),
        ], $current->version());

        try {
            DB::transaction(static fn () => $repository->save($raced));
        } catch (DomainException $error) {
            return $error->violations[0]->code;
        }

        return 'saved';
    });

    expect($code)->toBe('CATALOG_EXAM_DUPLICATED');
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Templates\ChangeNoteTemplateCategory;
use OdontoApp\ClinicalRecords\Application\Templates\CreateNoteTemplateCategory;
use OdontoApp\ClinicalRecords\Application\Templates\ListNoteTemplates;
use OdontoApp\ClinicalRecords\Application\Templates\NoteTemplateRules;
use OdontoApp\ClinicalRecords\Application\Templates\NoteTemplateView;
use OdontoApp\ClinicalRecords\Application\Templates\RemoveNoteTemplateCategory;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateCategory;
use OdontoApp\ClinicalRecords\Domain\ValueObject\TemplateText;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresNoteTemplateRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\TemplateInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Evolution templates of the clinic: categories and their phrases
 * (RN-PRO-003, T-196). Maria Teles is the titular; Rui Almeida is a
 * Professional who will lose catalog.manage.
 */

mutates(
    ListNoteTemplates::class,
    CreateNoteTemplateCategory::class,
    ChangeNoteTemplateCategory::class,
    RemoveNoteTemplateCategory::class,
    NoteTemplateRules::class,
    NoteTemplateView::class,
    NoteTemplateCategory::class,
    TemplateText::class,
    PostgresNoteTemplateRepository::class,
);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->create = fn (array $body): TestResponse => $this->postJson('/api/v1/note-templates', $body);
    $this->list = fn (): array => $this->getJson('/api/v1/note-templates')->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->get());
});

test('RN-PRO-003: whoever has catalog.manage creates a category with its phrases, in the order written', function (): void {
    $response = ($this->create)(['name' => '  Endodontia ', 'phrases' => ['Abertura coronária.', "Odontometria   eletrônica.\n"]])->assertCreated();

    expect($response->json('data'))->toMatchArray([
        'name' => 'Endodontia',
        'phrases' => ['Abertura coronária.', 'Odontometria eletrônica.'],
        'version' => 1,
    ]);

    $audit = ($this->audits)('clinical.template_category_created')->sole();
    expect($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->subject_type)->toBe('clinical.note_template_category')
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toBe(['name' => 'Endodontia']);
});

test('RN-PRO-003: the list has every category by name, each with its phrases, for any member of the clinic', function (): void {
    ($this->create)(['name' => 'Endodontia', 'phrases' => ['Abertura coronária.']])->assertCreated();
    ($this->create)(['name' => 'cirurgia', 'phrases' => []])->assertCreated();
    ($this->create)(['name' => 'Dentística', 'phrases' => ['Isolamento absoluto.', 'Restauração em resina.']])->assertCreated();
    $this->putJson("/api/v1/users/{$this->rui->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rui);

    expect(array_map(static fn (array $category): array => [$category['name'], $category['phrases']], ($this->list)()))->toBe([
        ['cirurgia', []],
        ['Dentística', ['Isolamento absoluto.', 'Restauração em resina.']],
        ['Endodontia', ['Abertura coronária.']],
    ]);
});

test('RN-PRO-003: the name is required, up to 100 characters and unique in the clinic, ignoring case and accents; each phrase is required, up to 250; every broken field comes at once', function (): void {
    ($this->create)(['name' => 'Dentística', 'phrases' => []])->assertCreated();

    expect(($this->codes)(($this->create)(['name' => 'DENTISTICA', 'phrases' => ['Ok.', ' ', str_repeat('a', 251)]])->assertStatus(422)))
        ->toBe([['TEMPLATE_CATEGORY_DUPLICATED', 'name'], ['TEMPLATE_TEXT_REQUIRED', 'phrases.1'], ['TEMPLATE_TEXT_TOO_LONG', 'phrases.2']])
        ->and(($this->codes)(($this->create)([])->assertStatus(422)))
        ->toBe([['TEMPLATE_TEXT_REQUIRED', 'name']])
        ->and(($this->codes)(($this->create)(['name' => str_repeat('a', 101)])->assertStatus(422)))
        ->toBe([['TEMPLATE_TEXT_TOO_LONG', 'name']]);

    ($this->create)(['name' => str_repeat('a', 100), 'phrases' => [str_repeat('b', 250)]])->assertCreated();
});

test('RN-PRO-003: a category takes up to 200 phrases', function (): void {
    ($this->create)(['name' => 'Cirurgia', 'phrases' => array_fill(0, 200, 'Sutura.')])->assertCreated();

    ($this->create)(['name' => 'Endodontia', 'phrases' => array_fill(0, 201, 'Abertura.')])
        ->assertStatus(422)->assertJsonPath('code', 'TEMPLATE_PHRASES_LIMIT');
    $id = ($this->create)(['name' => 'Endodontia', 'phrases' => []])->json('data.id');
    $this->putJson("/api/v1/note-templates/{$id}", ['version' => 1, 'name' => 'Endodontia', 'phrases' => array_fill(0, 201, 'Abertura.')])
        ->assertStatus(422)->assertJsonPath('code', 'TEMPLATE_PHRASES_LIMIT');
});

test('RN-PRO-003: changing renames the category and replaces its phrases; the version the user saw guards the write', function (): void {
    $id = ($this->create)(['name' => 'Endodntia', 'phrases' => ['Abertura coronária.', 'Selamento.']])->json('data.id');

    $changed = $this->putJson("/api/v1/note-templates/{$id}", ['version' => 1, 'name' => 'Endodontia', 'phrases' => ['Selamento provisório.', 'Abertura coronária.', 'Obturação dos canais.']])->assertOk();

    expect($changed->json('data'))->toBe([
        'id' => $id,
        'name' => 'Endodontia',
        'phrases' => ['Selamento provisório.', 'Abertura coronária.', 'Obturação dos canais.'],
        'version' => 2,
    ])->and(($this->list)())->toBe([$changed->json('data')]);

    $this->putJson("/api/v1/note-templates/{$id}", ['version' => 1, 'name' => 'Endo', 'phrases' => []])->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->putJson("/api/v1/note-templates/{$id}", ['version' => 2, 'name' => 'Endodontia', 'phrases' => []])->assertOk()->assertJsonPath('data.phrases', []);

    expect(json_decode((string) ($this->audits)('clinical.template_category_changed')->last()->metadata, true))->toEqual(['name' => 'Endodontia', 'phrases' => 0]);
});

test('RN-PRO-003: a category keeps its own name when changed, but not the name of another one', function (): void {
    $id = ($this->create)(['name' => 'Cirurgia', 'phrases' => []])->json('data.id');
    ($this->create)(['name' => 'Endodontia', 'phrases' => []])->assertCreated();

    $this->putJson("/api/v1/note-templates/{$id}", ['version' => 1, 'name' => 'CIRURGIA', 'phrases' => ['Sutura.']])->assertOk();

    expect(($this->codes)($this->putJson("/api/v1/note-templates/{$id}", ['version' => 2, 'name' => 'endodontia', 'phrases' => [' ']])->assertStatus(422)))
        ->toBe([['TEMPLATE_CATEGORY_DUPLICATED', 'name'], ['TEMPLATE_TEXT_REQUIRED', 'phrases.0']]);
});

test('RN-PRO-003: removing takes the category and its phrases away; an old version or an unknown category is refused', function (): void {
    $id = ($this->create)(['name' => 'Cirurgia', 'phrases' => ['Sutura.']])->json('data.id');
    $kept = ($this->create)(['name' => 'Endodontia', 'phrases' => ['Abertura coronária.']])->json('data');

    $this->deleteJson("/api/v1/note-templates/{$id}", ['version' => 2])->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->deleteJson("/api/v1/note-templates/{$id}", ['version' => 1])->assertNoContent();
    $this->deleteJson("/api/v1/note-templates/{$id}", ['version' => 1])->assertNotFound()->assertJsonPath('code', 'TEMPLATE_CATEGORY_NOT_FOUND');
    $this->putJson("/api/v1/note-templates/{$id}", ['version' => 1, 'name' => 'Cirurgia', 'phrases' => []])->assertNotFound();

    expect(($this->list)())->toBe([$kept])
        ->and(InTenant::run($this->clinic, static fn () => DB::table('clinical.note_template_phrases')->where('category_id', $id)->count()))->toBe(0)
        ->and(json_decode((string) ($this->audits)('clinical.template_category_removed')->sole()->metadata, true))->toBe(['name' => 'Cirurgia']);
});

test('RN-PRO-003: without catalog.manage nothing changes, and the refusal names the key', function (): void {
    $id = TemplateInput::stored($this->clinic);
    $this->putJson("/api/v1/users/{$this->rui->value}/permissions", ['permissions' => ['clinical.view', 'clinical.write']])->assertNoContent();
    ($this->as)($this->rui);

    ($this->create)(['name' => 'Cirurgia', 'phrases' => []])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'catalog.manage');
    $this->putJson("/api/v1/note-templates/{$id->value}", ['version' => 1, 'name' => 'Cirurgia', 'phrases' => []])->assertForbidden();
    $this->deleteJson("/api/v1/note-templates/{$id->value}", ['version' => 1])->assertForbidden();

    expect(array_column(($this->list)(), 'name'))->toBe(['Endodontia']);
});

test('RN-PRO-003: a name taken by another write after the check is refused as a duplicate, not as a server error', function (): void {
    $repository = app(PostgresNoteTemplateRepository::class);
    $clock = app(Clock::class);

    $error = InTenant::run($this->clinic, function () use ($repository, $clock): ?Throwable {
        $repository->save(NoteTemplateCategory::create(Uuid::generate($clock), $this->clinic, TemplateText::categoryName('Prótese'), []));

        try {
            $repository->save(NoteTemplateCategory::create(Uuid::generate($clock), $this->clinic, TemplateText::categoryName('PRÓTESE'), []));
        } catch (Throwable $error) {
            return $error;
        }

        return null;
    });

    expect($error?->getMessage())->toBe('Há dados inválidos. Corrija os campos indicados.');
});

test('RN-PRO-003: a write that lost the race to another one is refused, both on save and on removal', function (): void {
    $id = TemplateInput::stored($this->clinic);
    $repository = app(PostgresNoteTemplateRepository::class);

    $codes = InTenant::run($this->clinic, function () use ($repository, $id): array {
        $first = $repository->get($id);
        $stale = $repository->get($id);
        $first->change(1, TemplateText::categoryName('Endodontia'), [TemplateText::phrase('Selamento.')]);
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

    expect($codes)->toBe(['VERSION_CONFLICT', 'VERSION_CONFLICT'])
        ->and(($this->list)()[0]['phrases'])->toBe(['Selamento.']);
});

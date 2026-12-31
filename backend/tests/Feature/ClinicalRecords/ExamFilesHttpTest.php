<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Exams\DownloadExamFile;
use OdontoApp\ClinicalRecords\Application\Exams\ExamFileView;
use OdontoApp\ClinicalRecords\Application\Exams\IssueExamFileLink;
use OdontoApp\ClinicalRecords\Application\Exams\RemoveExamFile;
use OdontoApp\ClinicalRecords\Application\Exams\ShowExamStorage;
use OdontoApp\ClinicalRecords\Application\Exams\UploadExamFile;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuota;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageUsage;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamFileRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamStorageUsage;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\ClinicalRecords\ExamRequestInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Storage\InMemoryFileStorage;
use Tests\Support\Tenancy\InTenant;

/*
 * Result files of exam requests (RN-PRO-030 to 034, RN-ASS-009, D-082,
 * ADR-0017), stored in the Garage of the Compose. Today is Thursday,
 * 2026-12-24, 09:00 in São Paulo. Maria Teles is the titular; Rui Almeida is
 * a Professional; Mariana Lopes is the patient.
 */

mutates(
    UploadExamFile::class,
    IssueExamFileLink::class,
    DownloadExamFile::class,
    RemoveExamFile::class,
    ShowExamStorage::class,
    ExamFileView::class,
    PostgresExamFileRepository::class,
    PostgresExamStorageUsage::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->examRequest = ExamRequestInput::stored($this->clinic, $this->mariana, $this->maria);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->upload = function (?UploadedFile $file, ?Uuid $request = null): TestResponse {
        $response = $this->call('POST', '/api/v1/exam-requests/'.($request ?? $this->examRequest)->value.'/files', [], [], $file === null ? [] : ['file' => $file], ['HTTP_ACCEPT' => 'application/json']);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->link = fn (string $file): TestResponse => $this->getJson("/api/v1/exam-files/{$file}/link");
    $this->stored = fn (string $file): string => (string) stream_get_contents(app(FileStorage::class)->read(new StorageKey($this->clinic, 'clinical-records/exam-files', new Uuid($file))));
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
    $this->used = fn (): int => (int) InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_storage_usage')->value('used_bytes'));
});

test('RN-PRO-031: a file sent to a request is kept as it came, and the request now has a result; it is audited', function (): void {
    $response = ($this->upload)(ExamFileInput::upload('Panorâmica Mariana.png'))->assertCreated();

    expect($response->json('data'))->toMatchArray(['id' => $this->examRequest->value, 'result_files' => 1, 'may_remove' => false, 'may_annul' => true, 'version' => 2]);
    $file = $response->json('data.files.0');
    expect($file)->toMatchArray([
        'request_id' => $this->examRequest->value,
        'name' => 'Panorâmica Mariana.png',
        'type' => 'png',
        'media_type' => 'image/png',
        'size_bytes' => strlen(ExamFileInput::png()),
        'previewable' => true,
        'uploaded_by' => $this->maria->value,
        'uploaded_by_name' => 'Maria Teles',
        'uploaded_at' => '2026-12-24T09:00:00-03:00',
        'may_remove' => true,
    ])
        ->and(($this->stored)($file['id']))->toBe(ExamFileInput::png())
        ->and(($this->used)())->toBe(strlen(ExamFileInput::png()));

    $audit = ($this->audits)('clinical.exam_file_uploaded')->sole();
    expect($audit->subject_type)->toBe('clinical.exam_file')
        ->and($audit->subject_id)->toBe($file['id'])
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'request_id' => $this->examRequest->value, 'type' => 'png', 'size_bytes' => strlen(ExamFileInput::png())]);

    $this->getJson("/api/v1/patients/{$this->mariana->value}/exam-requests")->assertOk()->assertJsonPath('data.0.files.0.id', $file['id']);
});

test('RN-PRO-031: JPEG, HEIC, PDF and DICOM are accepted by their content, whatever the name', function (): void {
    ($this->upload)(ExamFileInput::upload('foto', ExamFileInput::jpeg()))->assertCreated();
    ($this->upload)(ExamFileInput::upload('IMG_0001.HEIC', ExamFileInput::heic()))->assertCreated();
    ($this->upload)(ExamFileInput::upload('laudo.txt', ExamFileInput::pdf()))->assertCreated();
    $response = ($this->upload)(ExamFileInput::upload('tomografia.dcm', ExamFileInput::dicom()))->assertCreated();

    expect(array_column($response->json('data.files'), 'type'))->toBe(['jpeg', 'heic', 'pdf', 'dicom'])
        ->and(array_column($response->json('data.files'), 'previewable'))->toBe([true, false, false, false])
        ->and($response->json('data.result_files'))->toBe(4);
});

test('RN-PRO-031: a file of another type, empty, missing or above 50 MB is refused, and nothing is stored', function (): void {
    expect(($this->codes)(($this->upload)(ExamFileInput::upload('radiografia.png', "MZ\x90\x00 programa"))->assertUnprocessable()))->toBe([['EXAM_FILE_TYPE_NOT_ALLOWED', 'file']])
        ->and(($this->codes)(($this->upload)(ExamFileInput::upload('vazio.pdf', ''))->assertUnprocessable()))->toBe([['EXAM_FILE_EMPTY', 'file']])
        ->and(($this->codes)(($this->upload)(null)->assertUnprocessable()))->toBe([['EXAM_FILE_REQUIRED', 'file']])
        ->and(($this->codes)(($this->upload)(UploadedFile::fake()->create('grande.pdf', 51_201))->assertUnprocessable()))->toBe([['EXAM_FILE_TOO_LARGE', 'file']]);

    $this->call('POST', "/api/v1/exam-requests/{$this->examRequest->value}/files", ['file' => 'texto'], [], [], ['HTTP_ACCEPT' => 'application/json'])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_files')->count()))->toBe(0)
        ->and(($this->used)())->toBe(0)
        ->and(($this->audits)('clinical.exam_file_uploaded'))->toHaveCount(0);
});

test('RN-PRO-034: a file that would pass the 5 GB of the clinic is refused with PLAN_LIMIT_REACHED; removed files keep counting (RN-ASS-009)', function (): void {
    $limit = 5 * 1_073_741_824;
    $png = strlen(ExamFileInput::png());
    InTenant::run($this->clinic, fn () => DB::table('clinical.exam_storage_usage')->insert(['clinic_id' => $this->clinic->value, 'used_bytes' => $limit - $png]));

    $file = ($this->upload)(ExamFileInput::upload())->assertCreated()->json('data.files.0.id');
    $this->deleteJson("/api/v1/exam-files/{$file}")->assertOk();

    $refused = ($this->upload)(ExamFileInput::upload())->assertUnprocessable();
    expect($refused->json('code'))->toBe('PLAN_LIMIT_REACHED')
        ->and($refused->json('detail'))->toBe('O armazenamento de exames da clínica chegou ao limite de 5 GB. Para enviar mais arquivos, o titular da conta pode pedir a troca de plano.')
        ->and($refused->json('reasons.0'))->toMatchArray(['code' => 'PLAN_LIMIT_REACHED', 'limit' => 'exam_storage', 'limit_bytes' => (string) $limit])
        ->and(($this->used)())->toBe($limit)
        ->and(InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_files')->count()))->toBe(1);

    $this->getJson('/api/v1/exam-storage')->assertOk()->assertExactJson(['data' => ['used_bytes' => $limit, 'limit_bytes' => $limit, 'limit' => '5 GB']]);
});

test('ADR-0017: when the file cannot be recorded, the object already stored is deleted', function (): void {
    $storage = new InMemoryFileStorage;
    $this->app->instance(FileStorage::class, $storage);
    $this->app->instance(ExamStorageUsage::class, new class implements ExamStorageUsage
    {
        public function usedBytes(): int
        {
            return 0;
        }

        public function reserve(ExamStorageQuota $quota, int $bytes): void
        {
            $quota->assertFits($quota->limitBytes, $bytes);
        }
    });

    ($this->upload)(ExamFileInput::upload())->assertUnprocessable()->assertJsonPath('code', 'PLAN_LIMIT_REACHED');

    expect($storage->objects)->toBe([])
        ->and($storage->puts)->toBe(1)
        ->and(InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_files')->count()))->toBe(0);
});

test('RN-PRO-034: with the quota already used up, the file is refused before anything is stored', function (): void {
    $storage = new InMemoryFileStorage;
    $this->app->instance(FileStorage::class, $storage);
    InTenant::run($this->clinic, fn () => DB::table('clinical.exam_storage_usage')->insert(['clinic_id' => $this->clinic->value, 'used_bytes' => 5 * 1_073_741_824]));

    ($this->upload)(ExamFileInput::upload())->assertUnprocessable()->assertJsonPath('code', 'PLAN_LIMIT_REACHED');

    expect($storage->puts)->toBe(0);
});

test('D-082: without clinical.write there is no upload nor removal', function (): void {
    $file = ($this->upload)(ExamFileInput::upload())->json('data.files.0.id');
    $this->putJson("/api/v1/users/{$this->rui->value}/permissions", ['permissions' => ['clinical.view']])->assertNoContent();
    ($this->as)($this->rui);

    ($this->upload)(ExamFileInput::upload())->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.write');
    $this->deleteJson("/api/v1/exam-files/{$file}")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.write');

    expect(InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_files')->whereNull('removed_at')->count()))->toBe(1);
});

test('ADR-0017: storage out of service answers 503 and records nothing', function (): void {
    config(['filesystems.disks.files.endpoint' => 'http://127.0.0.1:9']);
    app('filesystem')->forgetDisk('files');

    ($this->upload)(ExamFileInput::upload())->assertStatus(503)->assertJsonPath('code', 'FILE_STORAGE_UNAVAILABLE');

    expect(InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_files')->count()))->toBe(0)
        ->and(($this->used)())->toBe(0);
});

test('D-082: an annulled request takes no file, and its files stay', function (): void {
    $file = ($this->upload)(ExamFileInput::upload())->json('data.files.0.id');
    $this->postJson("/api/v1/exam-requests/{$this->examRequest->value}/annul", ['version' => 2, 'reason' => 'Paciente errado.'])->assertOk()
        ->assertJsonPath('data.files.0.may_remove', false);

    ($this->upload)(ExamFileInput::upload())->assertUnprocessable()->assertJsonPath('code', 'EXAM_REQUEST_ANNULLED');
    $this->deleteJson("/api/v1/exam-files/{$file}")->assertUnprocessable()->assertJsonPath('code', 'EXAM_REQUEST_ANNULLED');

    expect(InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_files')->whereNull('removed_at')->count()))->toBe(1);
});

test('RN-PRO-030: the link to a file lasts 5 minutes; with it and the session the bytes come, never cached, and the download is audited', function (): void {
    $file = ($this->upload)(ExamFileInput::upload('Panorâmica Mariana.png'))->json('data.files.0.id');
    ($this->as)($this->rui);

    $link = ($this->link)($file)->assertOk()->json('data');
    expect($link['expires_at'])->toBe('2026-12-24T09:06:00-03:00')
        ->and($link['url'])->toStartWith("/api/v1/exam-files/{$file}/content?expires=");

    $response = $this->get($link['url'])->assertOk();

    expect($response->streamedContent())->toBe(ExamFileInput::png())
        ->and($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('Content-Length'))->toBe((string) strlen(ExamFileInput::png()))
        ->and($response->headers->get('Content-Disposition'))->toBe("inline; filename=\"Panor_mica Mariana.png\"; filename*=utf-8''Panor%C3%A2mica%20Mariana.png")
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $audit = ($this->audits)('clinical.exam_file_downloaded')->sole();
    expect($audit->subject_id)->toBe($file)
        ->and($audit->actor_id)->toBe($this->rui->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'request_id' => $this->examRequest->value]);

    $this->clock->advance('PT5M');
    $this->get($link['url'])->assertOk();
});

test('RN-PRO-032: HEIC and DICOM are downloaded, PDF opens in the browser', function (): void {
    $files = ($this->upload)(ExamFileInput::upload('laudo.pdf', ExamFileInput::pdf()))->json('data.files');
    $files = [...$files, ...array_slice(($this->upload)(ExamFileInput::upload('tc.dcm', ExamFileInput::dicom()))->json('data.files'), 1)];
    $disposition = fn (string $id): string => (string) $this->get(($this->link)($id)->json('data.url'))->assertOk()->headers->get('Content-Disposition');

    expect($disposition($files[0]['id']))->toStartWith('inline;')
        ->and($disposition($files[1]['id']))->toStartWith('attachment;');
});

test('CA-PRO-003: a link altered or expired is refused with 403, and nothing is audited', function (): void {
    $file = ($this->upload)(ExamFileInput::upload())->json('data.files.0.id');
    $other = ($this->upload)(ExamFileInput::upload('outra.png'))->json('data.files.1.id');
    $url = ($this->link)($file)->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    $refused = fn (string $uri) => $this->get($uri)->assertForbidden()->assertJsonPath('code', 'EXAM_FILE_LINK_INVALID');

    $refused("/api/v1/exam-files/{$file}/content?expires={$query['expires']}&signature=".str_repeat('0', 64));
    $refused("/api/v1/exam-files/{$file}/content?expires=".((int) $query['expires'] + 60)."&signature={$query['signature']}");
    $refused("/api/v1/exam-files/{$other}/content?expires={$query['expires']}&signature={$query['signature']}");
    $refused("/api/v1/exam-files/{$file}/content");

    $this->clock->advance('PT5M1S');
    $refused($url);

    expect(($this->audits)('clinical.exam_file_downloaded'))->toHaveCount(0);
});

test('RN-PRO-033: removing a file is logical and audited; the object stays and keeps counting; then the request may be removed', function (): void {
    $file = ($this->upload)(ExamFileInput::upload())->json('data.files.0.id');
    ($this->as)($this->rui);

    $response = $this->deleteJson("/api/v1/exam-files/{$file}")->assertOk();
    expect($response->json('data'))->toMatchArray(['files' => [], 'result_files' => 0, 'may_remove' => true, 'may_annul' => false, 'version' => 3]);

    $row = InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_files')->where('file_id', $file)->first());
    expect($row->removed_by)->toBe($this->rui->value)
        ->and($row->removed_at)->not->toBeNull()
        ->and(($this->stored)($file))->toBe(ExamFileInput::png())
        ->and(($this->used)())->toBe(strlen(ExamFileInput::png()));

    $audit = ($this->audits)('clinical.exam_file_removed')->sole();
    expect($audit->subject_id)->toBe($file)
        ->and($audit->actor_id)->toBe($this->rui->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'request_id' => $this->examRequest->value]);

    ($this->link)($file)->assertNotFound()->assertJsonPath('code', 'EXAM_FILE_NOT_FOUND');
    $this->deleteJson("/api/v1/exam-files/{$file}")->assertNotFound();
    $this->deleteJson("/api/v1/exam-requests/{$this->examRequest->value}", ['version' => 3])->assertNoContent();
});

test('RN-PRO-030: without clinical.view there is no link nor download', function (): void {
    $file = ($this->upload)(ExamFileInput::upload())->json('data.files.0.id');
    $url = ($this->link)($file)->json('data.url');
    $this->putJson("/api/v1/users/{$this->rui->value}/permissions", ['permissions' => ['clinical.write']])->assertNoContent();
    ($this->as)($this->rui);

    ($this->link)($file)->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.view');
    $this->get($url)->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.view');
    $this->getJson('/api/v1/exam-storage')->assertForbidden();
});

test('D-082: the files of a removed patient are not found', function (): void {
    $file = ($this->upload)(ExamFileInput::upload())->json('data.files.0.id');
    $url = ($this->link)($file)->json('data.url');
    $removed = AppointmentInput::patient($this->clinic, 'Carlos Eduardo Nunes');
    $hisRequest = ExamRequestInput::stored($this->clinic, $removed, $this->maria);
    $hisFile = ExamFileInput::stored($this->clinic, $hisRequest, $this->maria);
    $hisUrl = "/api/v1/exam-files/{$hisFile->value}/content?".http_build_query(ExamFileInput::link($hisFile));
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    ($this->upload)(ExamFileInput::upload(), $hisRequest)->assertNotFound()->assertJsonPath('code', 'EXAM_REQUEST_NOT_FOUND');
    ($this->link)($hisFile->value)->assertNotFound()->assertJsonPath('code', 'EXAM_REQUEST_NOT_FOUND');
    $this->get($hisUrl)->assertNotFound()->assertJsonPath('code', 'EXAM_REQUEST_NOT_FOUND');
    $this->deleteJson("/api/v1/exam-files/{$hisFile->value}")->assertNotFound()->assertJsonPath('code', 'EXAM_REQUEST_NOT_FOUND');
    $this->get($url)->assertOk();
});

test('ADR-0010: the application role never deletes a file row nor the storage use', function (): void {
    $file = ($this->upload)(ExamFileInput::upload())->json('data.files.0.id');

    $refused = fn (string $sql, array $bindings): bool => InTenant::run($this->clinic, static function () use ($sql, $bindings): bool {
        try {
            DB::transaction(static fn () => DB::statement($sql, $bindings));
        } catch (QueryException $error) {
            return str_contains($error->getMessage(), 'permission denied');
        }

        return false;
    });

    expect($refused('DELETE FROM clinical.exam_files WHERE file_id = ?', [$file]))->toBeTrue()
        ->and($refused('DELETE FROM clinical.exam_storage_usage WHERE clinic_id = ?', [$this->clinic->value]))->toBeTrue();
});

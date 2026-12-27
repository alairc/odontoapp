<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuota;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageUsage;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamFileRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamStorageUsage;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\ClinicalRecords\ExamRequestInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The stores of exam files and of the clinic's storage use, against the real
 * database (RN-PRO-033, RN-PRO-034, ADR-0017 §2).
 */

mutates(PostgresExamFileRepository::class, PostgresExamStorageUsage::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $account = IdentityInput::account();
    $this->clinic = $account['clinic'];
    $this->maria = $account['user'];
    $this->request = ExamRequestInput::stored($this->clinic, AppointmentInput::patient($this->clinic), $this->maria);
});

test('RN-PRO-034: the use grows by each reservation and refuses one that passes the limit, unchanged', function (): void {
    $quota = new ExamStorageQuota(1000);

    InTenant::run($this->clinic, static function () use ($quota): void {
        $usage = app(ExamStorageUsage::class);
        expect($usage->usedBytes())->toBe(0);

        $usage->reserve($quota, 600);
        $usage->reserve($quota, 400);
        expect($usage->usedBytes())->toBe(1000);

        expect(fn () => $usage->reserve($quota, 1))->toThrow(DomainException::class, 'chegou ao limite');
        expect($usage->usedBytes())->toBe(1000);
    });
});

test('RN-PRO-033: a file is saved once, removed by a later save, and a stale copy is refused', function (): void {
    $id = ExamFileInput::stored($this->clinic, $this->request, $this->maria);

    InTenant::run($this->clinic, function () use ($id): void {
        $files = app(ExamFileRepository::class);
        $first = $files->get($id);
        $stale = $files->get($id);
        $at = app(Clock::class)->now();

        expect($first->version())->toBe(1)
            ->and($files->ofRequests([$this->request])[$this->request->value])->toHaveCount(1)
            ->and($files->ofRequests([]))->toBe([]);

        $first->remove($this->maria, $at);
        $files->save($first);
        expect($first->version())->toBe(2);

        $stale->remove($this->maria, $at);
        expect(fn () => $files->save($stale))->toThrow(DomainException::class, 'alterado por outra pessoa');
        expect(fn () => $files->get($id))->toThrow(DomainException::class, 'Arquivo não encontrado.')
            ->and($files->ofRequests([$this->request]))->toBe([]);
    });
});

test('RN-PRO-031: a new file saved twice is inserted once and then updated', function (): void {
    $id = ExamFileInput::stored($this->clinic, $this->request, $this->maria);

    InTenant::run($this->clinic, function () use ($id): void {
        $files = app(ExamFileRepository::class);
        $file = $files->get($id);
        $file->remove($this->maria, app(Clock::class)->now());
        $files->save($file);
        $files->save($file);

        expect($file->version())->toBe(3);
    });
});

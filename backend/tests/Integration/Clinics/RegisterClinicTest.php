<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Clinics\Application\RegisterClinic\RegisterClinic;
use OdontoApp\Clinics\Domain\Clinic;
use OdontoApp\Clinics\Domain\ClinicRepository;
use OdontoApp\Clinics\Domain\ContractorType;
use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Clinics\Domain\ValueObject\Contractor;
use OdontoApp\Clinics\Infrastructure\Persistence\PostgresClinicRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Audit\DatabaseAuditTrail;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\Tenancy\InTenant;

mutates(RegisterClinic::class, PostgresClinicRepository::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-11 09:30:00.250', 'America/Sao_Paulo'));
});

test('RN-IAM-003: a registered company is saved with every field, inside its own tenant', function (): void {
    $id = ClinicInput::register(ClinicInput::company());

    $clinic = InTenant::run($id, fn () => app(ClinicRepository::class)->get($id));
    $contractor = $clinic->contractor();
    $profile = $clinic->profile();

    expect($clinic->id()->equals($id))->toBeTrue()
        ->and($clinic->version())->toBe(1)
        ->and($clinic->registeredAt()->format('Y-m-d H:i:s.v'))->toBe('2026-12-11 12:30:00.250')
        ->and($contractor->type)->toBe(ContractorType::Company)
        ->and($contractor->legalName)->toBe('Clínica Sorriso Exemplo Ltda.')
        ->and($contractor->documentNumber())->toBe('11222333000181')
        ->and($contractor->municipalRegistration?->value)->toBe('1.234.567-8')
        ->and($profile->tradeName->value)->toBe('Clínica Sorriso')
        ->and($profile->commercialPhone->value)->toBe('1134567890')
        ->and($profile->invoiceEmail->value)->toBe('financeiro@sorriso.example')
        ->and($profile->timeZone->getName())->toBe('America/Sao_Paulo')
        ->and($profile->fiscalAddress->cep->value)->toBe('01310100')
        ->and($profile->fiscalAddress->street->value)->toBe('Rua das Acácias')
        ->and($profile->fiscalAddress->number->value)->toBe('100')
        ->and($profile->fiscalAddress->complement?->value)->toBe('Sala 2')
        ->and($profile->fiscalAddress->district->value)->toBe('Jardim Exemplo')
        ->and($profile->fiscalAddress->city->value)->toBe('São Paulo')
        ->and($profile->fiscalAddress->state->value)->toBe('SP')
        ->and($profile->commercialAddress->street->value)->toBe('Avenida Central')
        ->and($profile->commercialAddress->number->value)->toBe('2000')
        ->and($profile->commercialAddress->complement)->toBeNull()
        ->and(app(TenantContext::class)->isActive())->toBeFalse();
});

test('RN-IAM-002: an individual is saved with CPF, without municipal registration and with its own time zone', function (): void {
    $id = ClinicInput::register(ClinicInput::individual(['timeZone' => 'America/Manaus']));

    $clinic = InTenant::run($id, fn () => app(ClinicRepository::class)->get($id), 'America/Manaus');

    expect($clinic->contractor()->type)->toBe(ContractorType::Individual)
        ->and($clinic->contractor()->documentNumber())->toBe('52998224725')
        ->and($clinic->contractor()->municipalRegistration)->toBeNull()
        ->and($clinic->profile()->timeZone->getName())->toBe('America/Manaus');
});

test('RN-IAM-003: registering publishes clinics.clinic_registered.v1 and audits it, in the same transaction', function (): void {
    $id = ClinicInput::register(ClinicInput::company());

    [$outbox, $audit] = InTenant::run($id, fn (): array => [
        DB::table('shared.outbox_messages')->get(),
        DB::table('shared.audit_log')->get(),
    ]);

    expect($outbox)->toHaveCount(1)
        ->and($outbox[0]->event_name)->toBe('clinics.clinic_registered.v1')
        ->and($outbox[0]->clinic_id)->toBe($id->value)
        ->and(json_decode($outbox[0]->payload, true))->toBe([
            'clinic_id' => $id->value,
            'time_zone' => 'America/Sao_Paulo',
            'trade_name' => 'Clínica Sorriso',
            'commercial_city' => 'São Paulo',
            'commercial_state' => 'SP',
        ])
        ->and($audit)->toHaveCount(1)
        ->and($audit[0]->action)->toBe('clinics.clinic_registered')
        ->and($audit[0]->subject_type)->toBe('clinics.clinic')
        ->and($audit[0]->subject_id)->toBe($id->value)
        ->and($audit[0]->actor_id)->toBe('01936a00-0000-7000-8000-0000000000bb')
        ->and(json_decode($audit[0]->metadata, true))->toBe(['contractor_type' => 'company']);
});

test('RN-ASS-022: a second account with the same CNPJ is refused, whatever the mask', function (): void {
    ClinicInput::register(ClinicInput::company());

    try {
        ClinicInput::register(ClinicInput::company(['document' => '11222333000181', 'tradeName' => 'Outra Clínica']));
        test()->fail('Expected CLINIC_DOCUMENT_IN_USE.');
    } catch (DomainException $error) {
        expect($error->errorCode)->toBe('CLINIC_DOCUMENT_IN_USE')
            ->and($error->kind)->toBe(ErrorKind::Conflict);
    }

    expect(app(TenantContext::class)->isActive())->toBeFalse();
});

test('RN-ASS-022: another document registers normally', function (): void {
    $first = ClinicInput::register(ClinicInput::company());
    $second = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));

    expect($first->equals($second))->toBeFalse();
});

test('RN-GER-008: invalid data is refused with every broken field, before any tenant or write', function (): void {
    try {
        ClinicInput::register(ClinicInput::company([
            'legalName' => '',
            'document' => '11.222.333/0001-82',
            'commercialPhone' => '123',
            'fiscalAddress' => ClinicInput::address(['state' => 'XX']),
        ]));
        test()->fail('Expected VALIDATION_FAILED.');
    } catch (DomainException $error) {
        expect($error->errorCode)->toBe('VALIDATION_FAILED')
            ->and(array_map(static fn (Violation $v): array => [$v->code, $v->field], $error->violations))->toBe([
                ['TEXT_REQUIRED', 'legal_name'],
                ['CNPJ_INVALID', 'document'],
                ['PHONE_INVALID', 'commercial_phone'],
                ['STATE_INVALID', 'fiscal_address.state'],
            ]);
    }

    expect(app(TenantContext::class)->isActive())->toBeFalse();
    // Nothing was kept: the same document registers afterwards.
    ClinicInput::register(ClinicInput::company());
});

test('ADR-0001: when the audit fails, the clinic is not kept either', function (): void {
    $this->app->instance(AuditTrail::class, new class implements AuditTrail
    {
        public function record(AuditEntry $entry): void
        {
            throw new RuntimeException('audit down');
        }
    });

    expect(fn () => ClinicInput::register(ClinicInput::company()))->toThrow(RuntimeException::class, 'audit down')
        ->and(app(TenantContext::class)->isActive())->toBeFalse();

    $this->app->forgetInstance(AuditTrail::class);
    $this->app->forgetInstance(RegisterClinic::class);
    $this->app->singleton(AuditTrail::class, DatabaseAuditTrail::class);

    $id = ClinicInput::register(ClinicInput::company());

    expect(InTenant::run($id, fn (): int => DB::table('clinics.clinics')->count()))->toBe(1);
});

test('RN-IAM-001: a clinic is invisible from another tenant and without tenant', function (): void {
    $id = ClinicInput::register(ClinicInput::company());
    $other = ClinicInput::register(ClinicInput::individual());

    expect(fn () => InTenant::run($other, fn () => app(ClinicRepository::class)->get($id)))
        ->toThrow(fn (DomainException $error) => expect($error->errorCode)->toBe('CLINIC_NOT_FOUND')
            ->and($error->kind)->toBe(ErrorKind::NotFound))
        ->and(InTenant::run($other, fn (): int => DB::table('clinics.clinics')->count()))->toBe(1)
        ->and(DB::table('clinics.clinics')->count())->toBe(0);
});

test('RN-IAM-001: a tenant cannot insert a clinic row of another clinic_id', function (): void {
    $id = ClinicInput::register(ClinicInput::company());
    $intruder = new Uuid('01936a00-0000-7000-8000-0000000000ff');

    $row = (array) InTenant::run($id, fn () => DB::table('clinics.clinics')->where('clinic_id', $id->value)->first());

    expect(fn () => InTenant::run($id, fn () => DB::table('clinics.clinics')->insert([
        ...$row,
        'clinic_id' => $intruder->value,
        'document' => '52998224725',
        'contractor_type' => 'individual',
    ])))->toThrow(QueryException::class, 'row-level security');
});

test('ADR-0001: saving a new clinic marks it persisted at version 1, as the stored row', function (): void {
    $id = new Uuid('01936a00-0000-7000-8000-00000000000c');
    $command = ClinicInput::company();
    $clinic = Clinic::register(
        $id,
        Contractor::fromInput($command->contractorType, $command->legalName, $command->document, $command->municipalRegistration),
        ClinicProfile::fromInput($command->tradeName, $command->commercialPhone, $command->fiscalAddress, $command->commercialAddress, $command->invoiceEmail),
        new Uuid('01936a00-0000-7000-8000-0000000000e3'),
        new DateTimeImmutable('2026-12-11 12:30:00 UTC'),
    );

    InTenant::run($id, fn () => app(ClinicRepository::class)->add($clinic));

    expect($clinic->version())->toBe(1)
        ->and(InTenant::run($id, fn () => DB::table('clinics.clinics')->value('version')))->toBe(1);
});

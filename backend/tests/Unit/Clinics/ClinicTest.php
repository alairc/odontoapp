<?php

declare(strict_types=1);

use OdontoApp\Clinics\Contracts\Events\V1\ClinicRegistered as ClinicRegisteredV1;
use OdontoApp\Clinics\Domain\Clinic;
use OdontoApp\Clinics\Domain\Event\ClinicRegistered;
use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Clinics\Domain\ValueObject\Contractor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;

mutates(Clinic::class, ClinicRegisteredV1::class);

function aContractor(): Contractor
{
    return Contractor::fromInput('company', 'Clínica Sorriso Exemplo Ltda.', ClinicInput::CNPJ, '1.234.567-8');
}

function aProfile(): ClinicProfile
{
    return ClinicProfile::fromInput('Clínica Sorriso', '(11) 3456-7890', ClinicInput::address(), ClinicInput::address(), 'financeiro@sorriso.example');
}

test('RN-IAM-003: a registered clinic keeps its data and records ClinicRegistered, never saved yet', function (): void {
    $id = new Uuid('01936a00-0000-7000-8000-00000000000a');
    $eventId = new Uuid('01936a00-0000-7000-8000-0000000000e1');
    $at = new DateTimeImmutable('2026-12-11 09:30:00', new DateTimeZone('America/Sao_Paulo'));
    $contractor = aContractor();
    $profile = aProfile();

    $clinic = Clinic::register($id, $contractor, $profile, $eventId, $at);
    $events = $clinic->releaseEvents();

    expect($clinic->id())->toBe($id)
        ->and($clinic->contractor())->toBe($contractor)
        ->and($clinic->profile())->toBe($profile)
        ->and($clinic->registeredAt())->toBe($at)
        ->and($clinic->version())->toBe(0)
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ClinicRegistered::class)
        ->and($events[0]->eventId)->toBe($eventId)
        ->and($events[0]->aggregateId)->toBe($id)
        ->and($events[0]->occurredAt->format('Y-m-d H:i:s e'))->toBe('2026-12-11 12:30:00 UTC');
});

test('RN-IAM-002: a stored clinic is rebuilt with its version and without events', function (): void {
    $id = new Uuid('01936a00-0000-7000-8000-00000000000a');
    $at = new DateTimeImmutable('2026-12-11 12:30:00 UTC');

    $updated = new DateTimeImmutable('2026-12-12 08:00:00 UTC');

    $clinic = Clinic::restore($id, aContractor(), aProfile(), $at, $updated, 3);

    expect($clinic->version())->toBe(3)
        ->and($clinic->registeredAt())->toBe($at)
        ->and($clinic->updatedAt())->toBe($updated)
        ->and($clinic->pendingEvents())->toBe([]);
});

test('RN-BKO-022: the profile and the contractor change apart, each with the moment of the change and no event', function (): void {
    $at = new DateTimeImmutable('2026-12-11 12:30:00 UTC');
    $clinic = Clinic::restore(new Uuid('01936a00-0000-7000-8000-00000000000a'), aContractor(), aProfile(), $at, $at, 1);
    $contractor = $clinic->contractor();
    $profile = ClinicProfile::fromInput('Sorriso Maria Teles', '(11) 3456-0000', ClinicInput::address(), ClinicInput::address(), 'nf@sorriso.example', 'America/Manaus');
    $later = new DateTimeImmutable('2026-12-13 10:00:00 UTC');

    $clinic->updateProfile($profile, $later);

    expect($clinic->profile())->toBe($profile)
        ->and($clinic->contractor())->toBe($contractor)
        ->and($clinic->updatedAt())->toBe($later)
        ->and($clinic->registeredAt())->toBe($at);

    $individual = Contractor::fromInput('individual', 'Maria Teles', ClinicInput::CPF, null);
    $evenLater = new DateTimeImmutable('2026-12-13 11:00:00 UTC');
    $clinic->changeContractor($individual, $evenLater);

    expect($clinic->contractor())->toBe($individual)
        ->and($clinic->profile())->toBe($profile)
        ->and($clinic->updatedAt())->toBe($evenLater)
        ->and($clinic->pendingEvents())->toBe([]);
});

test('ADR-0001: clinics.clinic_registered.v1 carries trade name, time zone and commercial city, and no document or contact', function (): void {
    $event = new ClinicRegisteredV1(
        new Uuid('01936a00-0000-7000-8000-0000000000e2'),
        new DateTimeImmutable('2026-12-11 12:30:00 UTC'),
        new Uuid('01936a00-0000-7000-8000-00000000000a'),
        'Clínica Sorriso',
        'America/Sao_Paulo',
        'Santos',
        'SP',
    );

    expect(ClinicRegisteredV1::name())->toBe('clinics.clinic_registered.v1')
        ->and($event->eventId()->value)->toBe('01936a00-0000-7000-8000-0000000000e2')
        ->and($event->occurredAt()->format('c'))->toBe('2026-12-11T12:30:00+00:00')
        ->and($event->payload())->toBe([
            'clinic_id' => '01936a00-0000-7000-8000-00000000000a',
            'trade_name' => 'Clínica Sorriso',
            'time_zone' => 'America/Sao_Paulo',
            'commercial_city' => 'Santos',
            'commercial_state' => 'SP',
        ]);
});

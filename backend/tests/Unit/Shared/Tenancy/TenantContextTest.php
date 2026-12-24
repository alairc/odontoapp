<?php

declare(strict_types=1);

use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Tenancy\TenantNotResolved;
use OdontoApp\Shared\Application\Tenancy\TenantSession;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Time\TenantClock;

mutates(TenantContext::class, Tenant::class, TenantClock::class);

/** Records what the context asked of the database session. */
function recordingSession(): TenantSession
{
    return new class implements TenantSession
    {
        /** @var list<string> */
        public array $calls = [];

        public bool $failOnClear = false;

        public function bind(Uuid $clinicId): void
        {
            $this->calls[] = 'bind:'.$clinicId->value;
        }

        public function clear(): void
        {
            $this->calls[] = 'clear';

            if ($this->failOnClear) {
                throw new RuntimeException('connection lost');
            }
        }
    };
}

function tenantOf(string $clinicId, string $timeZone = 'America/Sao_Paulo'): Tenant
{
    return new Tenant(new Uuid($clinicId), new DateTimeZone($timeZone));
}

const CLINIC_A = '01936a00-0000-7000-8000-00000000000a';
const CLINIC_B = '01936a00-0000-7000-8000-00000000000b';

test('ADR-0004: without a tenant the context fails closed', function (): void {
    $context = new TenantContext(recordingSession());

    expect($context->isActive())->toBeFalse()
        ->and(fn () => $context->clinicId())->toThrow(TenantNotResolved::class, 'No tenant')
        ->and(fn () => $context->tenant())->toThrow(TenantNotResolved::class);
});

test('ADR-0004: entering binds the clinic on the database session, leaving clears it', function (): void {
    $session = recordingSession();
    $context = new TenantContext($session);

    $context->enter(tenantOf(CLINIC_A, 'America/Manaus'));

    expect($context->isActive())->toBeTrue()
        ->and($context->clinicId()->value)->toBe(CLINIC_A)
        ->and($context->tenant()->timeZone->getName())->toBe('America/Manaus')
        ->and($session->calls)->toBe(['bind:'.CLINIC_A]);

    $context->leave();

    expect($context->isActive())->toBeFalse()
        ->and($session->calls)->toBe(['bind:'.CLINIC_A, 'clear']);
});

test('ADR-0004: a request or job never switches clinics without leaving first', function (): void {
    $session = recordingSession();
    $context = new TenantContext($session);
    $context->enter(tenantOf(CLINIC_A));

    expect(fn () => $context->enter(tenantOf(CLINIC_B)))->toThrow(TenantNotResolved::class, 'already active')
        ->and(fn () => $context->enter(tenantOf(CLINIC_A)))->toThrow(TenantNotResolved::class)
        ->and($context->clinicId()->value)->toBe(CLINIC_A)
        ->and($session->calls)->toBe(['bind:'.CLINIC_A]);
});

test('ADR-0004: run() leaves the tenant even when the work throws', function (): void {
    $session = recordingSession();
    $context = new TenantContext($session);

    $result = $context->run(tenantOf(CLINIC_A), fn (): string => $context->clinicId()->value);

    expect($result)->toBe(CLINIC_A)->and($context->isActive())->toBeFalse();

    expect(fn () => $context->run(tenantOf(CLINIC_B), fn () => throw new RuntimeException('boom')))
        ->toThrow(RuntimeException::class, 'boom');

    expect($context->isActive())->toBeFalse()
        ->and($session->calls)->toBe(['bind:'.CLINIC_A, 'clear', 'bind:'.CLINIC_B, 'clear']);
});

test('ADR-0004: leaving forgets the tenant even if the database session fails to clear', function (): void {
    $session = recordingSession();
    $session->failOnClear = true;
    $context = new TenantContext($session);
    $context->enter(tenantOf(CLINIC_A));

    expect(fn () => $context->leave())->toThrow(RuntimeException::class, 'connection lost')
        ->and($context->isActive())->toBeFalse();
});

test('ADR-0004: a failed bind leaves no tenant behind', function (): void {
    $session = new class implements TenantSession
    {
        public function bind(Uuid $clinicId): void
        {
            throw new RuntimeException('cannot bind');
        }

        public function clear(): void {}
    };
    $context = new TenantContext($session);

    expect(fn () => $context->enter(tenantOf(CLINIC_A)))->toThrow(RuntimeException::class)
        ->and($context->isActive())->toBeFalse();
});

test('RN-GER-003: the time zone is the clinic\'s, or America/Sao_Paulo outside a tenant', function (): void {
    $context = new TenantContext(recordingSession());

    expect($context->timeZone()->getName())->toBe('America/Sao_Paulo');

    $context->enter(tenantOf(CLINIC_A, 'America/Manaus'));

    expect($context->timeZone()->getName())->toBe('America/Manaus');
});

test('ADR-0004: two tenants are equal only with the same clinic and time zone', function (): void {
    expect(tenantOf(CLINIC_A)->equals(tenantOf(CLINIC_A)))->toBeTrue()
        ->and(tenantOf(CLINIC_A)->equals(tenantOf(CLINIC_B)))->toBeFalse()
        ->and(tenantOf(CLINIC_A)->equals(tenantOf(CLINIC_A, 'America/Manaus')))->toBeFalse();
});

test('RN-GER-003: the container clock reads the zone of the current tenant at every call', function (): void {
    $context = new TenantContext(recordingSession());
    $clock = new TenantClock($context);

    expect($clock->timeZone()->getName())->toBe('America/Sao_Paulo')
        ->and($clock->now()->getTimezone()->getName())->toBe('America/Sao_Paulo');

    $context->enter(tenantOf(CLINIC_A, 'America/Manaus'));

    $today = $clock->today();

    expect($clock->timeZone()->getName())->toBe('America/Manaus')
        ->and($clock->now()->getTimezone()->getName())->toBe('America/Manaus')
        ->and($today->getTimezone()->getName())->toBe('America/Manaus')
        ->and($today->format('H:i:s'))->toBe('00:00:00');
});

test('RN-GER-003: the container clock reads the same instant as the system, only the zone changes', function (): void {
    $context = new TenantContext(recordingSession());
    $context->enter(tenantOf(CLINIC_A, 'Asia/Tokyo'));
    $clock = new TenantClock($context);

    $before = (new FrozenClock('2026-01-01 00:00', 'UTC'))->now();
    $now = $clock->now();

    expect($now > $before)->toBeTrue()
        ->and($clock->inTimeZone(new DateTimeZone('America/Rio_Branco'))->timeZone()->getName())->toBe('America/Rio_Branco')
        ->and($clock->inTimeZone(new DateTimeZone('America/Rio_Branco'))->now()->getTimezone()->getName())->toBe('America/Rio_Branco');
});

test('ADR-0004: reapplying writes the clinic again only when there is one', function (): void {
    $session = recordingSession();
    $context = new TenantContext($session);

    $context->reapply();
    $context->enter(tenantOf(CLINIC_A));
    $context->reapply();

    expect($session->calls)->toBe(['bind:'.CLINIC_A, 'bind:'.CLINIC_A]);
});

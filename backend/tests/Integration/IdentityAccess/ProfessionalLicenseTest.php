<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\IdentityAccess\Application\RemoveUser\RemoveUser;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\IdentityAccess\Contracts\Members\ProfessionalLicense;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresClinicProfessionals;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The name and CRO/UF of a professional, for other modules to issue
 * documents (RN-IAM-016, RN-PRO-044, CA-PRO-005). Maria Teles (titular,
 * CRO-SP 12345) and Rui Almeida (CRO-RJ 54321) are professionals; Juliana
 * Prado is a collaborator.
 */

mutates(PostgresClinicProfessionals::class, ProfessionalLicense::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-25 10:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->license = fn (Uuid $user): ?ProfessionalLicense => InTenant::run($this->clinic, fn () => app(ClinicProfessionals::class)->licenseOf($user));
});

test('RN-IAM-016: an active professional has a name and a CRO/UF, printed as "CRO-UF number"', function (): void {
    $rui = IdentityInput::professionalOf($this->clinic, $this->maria);

    expect(($this->license)($this->maria))->toEqual(new ProfessionalLicense('Maria Teles', '12345', 'SP'))
        ->and(($this->license)($rui))->toEqual(new ProfessionalLicense('Rui Almeida', '54321', 'RJ'))
        ->and(($this->license)($rui)?->label())->toBe('CRO-RJ 54321');
});

test('CA-PRO-005: a collaborator, a professional without CRO, a removed one or an unknown user have no license', function (): void {
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria, 'juliana.prado@sorriso.example');
    $rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $semCro = IdentityInput::professionalOf($this->clinic, $this->maria, 'sem.cro@sorriso.example');
    InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $semCro->value)->update(['cro_number' => null, 'cro_state' => null]));
    $actor = IdentityInput::actor($this->clinic, $this->maria);
    InTenant::run($this->clinic, fn () => app(RemoveUser::class)->handle($actor, $rui));

    expect(($this->license)($juliana))->toBeNull()
        ->and(($this->license)($semCro))->toBeNull()
        ->and(($this->license)($rui))->toBeNull()
        ->and(($this->license)(new Uuid('01940000-0000-7000-8000-0000000000ff')))->toBeNull();
});

test('RN-IAM-001: the professional of another clinic has no license here', function (): void {
    $other = IdentityInput::account(ClinicInput::cnpj(2), 'rafael.couto@outra.example');

    expect(($this->license)($other['user']))->toBeNull()
        ->and(InTenant::run($other['clinic'], fn () => app(ClinicProfessionals::class)->licenseOf($other['user'])))->not->toBeNull();
});

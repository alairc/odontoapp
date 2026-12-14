<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Clinics\Infrastructure\Persistence\PostgresClinicDirectory;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Tenancy\InTenant;
use Tests\TestCase;

mutates(PostgresClinicDirectory::class);

beforeEach(function (): void {
    IdentityInput::mailer();
});

test('ADR-0004: identity.users and identity.invitations are owned by odonto_migrator, with least privilege for odonto_app', function (string $table): void {
    $db = DB::connection(TestCase::MIGRATOR);

    expect($db->scalar('select pg_get_userbyid(relowner) from pg_class where oid = ?::regclass', [$table]))->toBe('odonto_migrator');

    foreach (['SELECT' => true, 'INSERT' => true, 'UPDATE' => true, 'DELETE' => false, 'TRUNCATE' => false] as $privilege => $granted) {
        expect($db->scalar('select has_table_privilege(?, ?, ?)', ['odonto_app', $table, $privilege]))->toBe($granted);
    }

    foreach (['DELETE', 'TRUNCATE'] as $privilege) {
        expect($db->scalar('select has_table_privilege(?, ?, ?)', ['odonto_backoffice', $table, $privilege]))->toBeFalse();
    }
})->with(['identity.users', 'identity.invitations']);

test('T-099: odonto_backoffice reads identity.users only by column, never the password', function (): void {
    $db = DB::connection(TestCase::MIGRATOR);
    $column = static fn (string $name, string $privilege): bool => (bool) $db->scalar(
        'select has_column_privilege(?, ?, ?, ?)',
        ['odonto_backoffice', 'identity.users', $name, $privilege],
    );

    expect($db->scalar('select has_table_privilege(?, ?, ?)', ['odonto_backoffice', 'identity.users', 'SELECT']))->toBeFalse()
        ->and($db->scalar('select has_table_privilege(?, ?, ?)', ['odonto_backoffice', 'identity.users', 'INSERT']))->toBeFalse()
        ->and($column('email', 'SELECT'))->toBeTrue()
        ->and($column('is_titular', 'UPDATE'))->toBeTrue()
        ->and($column('password_hash', 'SELECT'))->toBeFalse()
        ->and($column('password_changed_at', 'SELECT'))->toBeFalse()
        ->and($column('email', 'UPDATE'))->toBeFalse()
        ->and($column('kind', 'UPDATE'))->toBeFalse();
});

test('ADR-0004: the lookup functions run as the owner, with a fixed search_path; the backoffice calls only the two it needs (T-099)', function (string $function, bool $backoffice): void {
    $db = DB::connection(TestCase::MIGRATOR);
    $row = $db->selectOne(
        'select p.prosecdef, pg_get_userbyid(p.proowner) as owner, p.proconfig from pg_proc p where p.oid = ?::regprocedure',
        [$function],
    );

    expect($row->prosecdef)->toBeTrue()
        ->and($row->owner)->toBe('odonto_migrator')
        ->and($row->proconfig)->toStartWith('{"search_path=pg_catalog, ')
        ->and($db->scalar('select has_function_privilege(?, ?, ?)', ['odonto_app', $function, 'EXECUTE']))->toBeTrue()
        ->and($db->scalar('select has_function_privilege(?, ?, ?)', ['odonto_backoffice', $function, 'EXECUTE']))->toBe($backoffice);
})->with([
    ['identity.find_login(text)', false],
    ['identity.find_session_user(uuid)', false],
    ['identity.email_in_use(text)', true],
    ['identity.find_invitation(text)', false],
    ['clinics.clinic_summary(uuid)', true],
]);

test('ADR-0004: odonto_app cannot create objects in public, so nothing shadows citext in the functions search_path', function (): void {
    expect(DB::scalar("select has_schema_privilege('odonto_app', 'public', 'CREATE')"))->toBeFalse()
        ->and(DB::scalar("select has_schema_privilege('odonto_app', 'identity', 'CREATE')"))->toBeFalse();
});

test('ADR-0004 §5: without a tenant odonto_app sees no row, but the functions find the login, the session user and the link', function (): void {
    $account = IdentityInput::account();
    $token = IdentityInput::inviteCollaborator($account['clinic'], $account['user']);

    expect(DB::table('identity.users')->count())->toBe(0)
        ->and(DB::table('identity.invitations')->count())->toBe(0)
        ->and(DB::selectOne('select * from identity.find_login(?)', ['MARIA.teles@sorriso.example']))->toEqual((object) [
            'user_id' => $account['user']->value,
            'clinic_id' => $account['clinic']->value,
            'password_hash' => InTenant::run($account['clinic'], fn () => DB::table('identity.users')->value('password_hash')),
        ])
        ->and(DB::selectOne('select clinic_id from identity.find_session_user(?::uuid)', [$account['user']->value])->clinic_id)->toBe($account['clinic']->value)
        ->and(DB::scalar('select identity.email_in_use(?)', ['Maria.Teles@Sorriso.Example']))->toBeTrue()
        ->and(DB::scalar('select identity.email_in_use(?)', ['outra@sorriso.example']))->toBeFalse()
        ->and(DB::selectOne('select clinic_id from identity.find_invitation(?)', [hash('sha256', $token)])->clinic_id)->toBe($account['clinic']->value)
        ->and(DB::select('select * from identity.find_invitation(?)', [hash('sha256', 'outro')]))->toBe([]);
});

test('T-069: the owner_lookup policy does not widen what odonto_app sees inside another clinic', function (): void {
    $account = IdentityInput::account();
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));

    expect(InTenant::run($other, fn (): int => DB::table('identity.users')->count()))->toBe(0)
        ->and(InTenant::run($other, fn (): int => DB::table('clinics.clinics')->count()))->toBe(1)
        ->and(InTenant::run($account['clinic'], fn (): int => DB::table('identity.users')->count()))->toBe(1);
});

test('RN-IAM-001: odonto_app cannot write a user into another clinic, nor move one there', function (): void {
    $account = IdentityInput::account();
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));

    expect(fn () => InTenant::run($account['clinic'], fn () => DB::table('identity.users')->insert(IdentityInput::userRow($other))))
        ->toThrow(QueryException::class, 'row-level security')
        ->and(fn () => InTenant::run($account['clinic'], fn () => DB::table('identity.users')->update(['clinic_id' => $other->value])))
        ->toThrow(QueryException::class, 'row-level security');
});

test('RN-IAM-011: the database refuses a second user with the same e-mail in any case, in any clinic', function (): void {
    IdentityInput::account();
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));

    expect(fn () => InTenant::run($other, fn () => DB::table('identity.users')->insert(IdentityInput::userRow($other, ['email' => 'Maria.TELES@sorriso.example']))))
        ->toThrow(QueryException::class, 'users_email_unique');
});

test('RN-IAM-014: the database refuses a second titular in the same clinic', function (): void {
    $account = IdentityInput::account();

    expect(fn () => InTenant::run($account['clinic'], fn () => DB::table('identity.users')->insert(IdentityInput::userRow($account['clinic'], [
        'is_titular' => true,
        'kind' => 'professional',
        'agenda_color' => 'red',
    ]))))->toThrow(QueryException::class, 'users_one_titular_per_clinic');
});

test('RN-IAM-016: the database refuses agenda colour or CRO on a collaborator, and a professional without colour', function (array $overrides, string $constraint): void {
    $clinic = ClinicInput::register();

    expect(fn () => InTenant::run($clinic, fn () => DB::table('identity.users')->insert(IdentityInput::userRow($clinic, $overrides))))
        ->toThrow(QueryException::class, $constraint);
})->with([
    'collaborator with colour' => [['agenda_color' => 'red'], 'users_professional_fields_check'],
    'collaborator with CRO' => [['cro_number' => '123', 'cro_state' => 'SP'], 'users_professional_fields_check'],
    'professional without colour' => [['kind' => 'professional'], 'users_professional_fields_check'],
    'CRO without state' => [['kind' => 'professional', 'agenda_color' => 'red', 'cro_number' => '123'], 'users_cro_check'],
    'unknown colour' => [['kind' => 'professional', 'agenda_color' => 'pink'], 'users_agenda_color_check'],
    'unknown kind' => [['kind' => 'admin'], 'users_kind_check'],
]);

test('RN-IAM-010: the database keeps only the hash of the token, and refuses anything else', function (): void {
    $account = IdentityInput::account();

    expect(fn () => InTenant::run($account['clinic'], fn () => DB::table('identity.invitations')->update(['token_hash' => str_repeat('A', 43)])))
        ->toThrow(QueryException::class, 'invitations_token_hash');
});

test('T-068: the clinic directory gives the name and time zone of a clinic, with or without a tenant', function (): void {
    $clinic = ClinicInput::register(ClinicInput::company(['timeZone' => 'America/Manaus']));
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));
    $directory = app(ClinicDirectory::class);

    $summary = $directory->find($clinic);
    $fromAnother = InTenant::run($other, fn () => $directory->find($clinic));

    expect($summary->clinicId->equals($clinic))->toBeTrue()
        ->and($summary->tradeName)->toBe('Clínica Sorriso')
        ->and($summary->timeZone->getName())->toBe('America/Manaus')
        ->and($fromAnother?->timeZone->getName())->toBe('America/Manaus')
        ->and($directory->find(new Uuid('01936a00-0000-7000-8000-0000000000ff')))->toBeNull();
});

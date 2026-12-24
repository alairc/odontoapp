<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\SecretCipher;
use OdontoApp\Backoffice\Infrastructure\Persistence\PostgresBackofficeAudit;
use OdontoApp\Backoffice\Infrastructure\Persistence\PostgresBackofficeTransaction;
use OdontoApp\Backoffice\Infrastructure\Persistence\PostgresLoginAttemptLog;
use OdontoApp\Backoffice\Infrastructure\Persistence\PostgresOperatorRepository;
use OdontoApp\Backoffice\Infrastructure\Security\TotpKeyCipher;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\Operators;
use Tests\TestCase;

mutates(PostgresOperatorRepository::class, PostgresLoginAttemptLog::class, PostgresBackofficeAudit::class, PostgresBackofficeTransaction::class, TotpKeyCipher::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(Operators::NOW, 'UTC'));
    $this->operators = app(OperatorRepository::class);
});

test('RN-BKO-001: the application role cannot read the backoffice schema', function (string $table): void {
    expect(fn () => DB::connection('pgsql')->table("backoffice.{$table}")->count())
        ->toThrow(QueryException::class, 'permission denied');
})->with(['operators', 'login_attempts', 'audit_log']);

test('RN-BKO-010: the audit log is append only, for the backoffice role and for the owner', function (string $connection, string $statement): void {
    BackofficeFlow::create();

    expect(DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->count())->toBe(1)
        ->and(fn () => DB::connection($connection)->statement($statement))->toThrow(QueryException::class);
    expect(DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->count())->toBe(1);
})->with([
    'backoffice update' => ['pgsql_backoffice', "update backoffice.audit_log set reason = 'apagado'"],
    'backoffice delete' => ['pgsql_backoffice', 'delete from backoffice.audit_log'],
    'owner update' => [TestCase::MIGRATOR, "update backoffice.audit_log set reason = 'apagado'"],
    'owner delete' => [TestCase::MIGRATOR, 'delete from backoffice.audit_log'],
]);

test('RN-BKO-006: login attempts cannot be changed or deleted by the backoffice role', function (string $statement): void {
    expect(fn () => DB::connection('pgsql_backoffice')->statement($statement))
        ->toThrow(QueryException::class, 'permission denied');
})->with(['update backoffice.login_attempts set ip = null', 'delete from backoffice.login_attempts', 'delete from backoffice.operators']);

test('RN-BKO-008: an operator survives the round trip to the database', function (): void {
    $operator = Operators::enrolled();
    $this->operators->add($operator);

    $read = $this->operators->get($operator->id());

    expect($read->email()->value)->toBe(Operators::EMAIL)
        ->and($read->name()->value)->toBe($operator->name()->value)
        ->and($read->status())->toBe($operator->status())
        ->and($read->mustChangePassword())->toBeFalse()
        ->and($read->encryptedTotpSecret())->toBe($operator->encryptedTotpSecret())
        ->and($read->totpConfirmedAt())->toEqual($operator->totpConfirmedAt())
        ->and($read->lastTotpStep())->toBe($operator->lastTotpStep())
        ->and($read->recoveryCodeHashes())->toBe($operator->recoveryCodeHashes())
        ->and($read->failedAttempts())->toBe(0)
        ->and($read->lockedUntil())->toBeNull()
        ->and($read->createdAt())->toEqual($operator->createdAt())
        ->and($read->passwordHash()->value)->toBe($operator->passwordHash()->value)
        ->and($this->operators->findByEmail(new Email('HELENA.operacao@odontoapp.example'))?->id()->value)->toBe($operator->id()->value)
        ->and($this->operators->findByEmail(new Email('ninguem@odontoapp.example')))->toBeNull();
});

test('RN-BKO-008: the e-mail of an operator is unique, whatever the case', function (): void {
    $this->operators->add(Operators::fresh());

    expect(BackofficeFlow::errorOf(fn () => BackofficeFlow::create(strtoupper(Operators::EMAIL))))->toBe('OPERATOR_EMAIL_IN_USE');
});

test('RN-BKO-013: a stale copy of the operator is refused on save', function (): void {
    $operator = Operators::enrolled();
    $this->operators->add($operator);
    $first = $this->operators->get($operator->id());
    $second = $this->operators->get($operator->id());

    $first->recordFailure(Operators::at());
    $this->operators->save($first);
    $second->recordFailure(Operators::at());

    expect(BackofficeFlow::errorOf(fn () => $this->operators->save($second)))->toBe('VERSION_CONFLICT')
        ->and($this->operators->get($operator->id())->failedAttempts())->toBe(1);
});

test('RN-BKO-008: an unknown operator is not found', function (): void {
    expect(BackofficeFlow::errorOf(fn () => $this->operators->get(Uuid::generate(app(Clock::class)))))->toBe('OPERATOR_NOT_FOUND');
});

test('RN-BKO-011: the cipher refuses a tampered secret and a key equal to APP_KEY', function (): void {
    $cipher = app(SecretCipher::class);
    $sealed = $cipher->encrypt(str_repeat('k', 20));

    expect($cipher->decrypt($sealed))->toBe(str_repeat('k', 20))
        ->and($sealed)->not->toContain(str_repeat('k', 20))
        ->and($cipher->encrypt(str_repeat('k', 20)))->not->toBe($sealed)
        ->and(fn () => $cipher->decrypt(substr($sealed, 0, -2).'AA'))->toThrow(RuntimeException::class)
        ->and(fn () => (new TotpKeyCipher((string) config('app.key'), (string) config('app.key')))->encrypt('x'))->toThrow(RuntimeException::class, 'differ from APP_KEY')
        ->and(fn () => (new TotpKeyCipher('base64:'.base64_encode('curta'), (string) config('app.key')))->encrypt('x'))->toThrow(RuntimeException::class, 'missing or invalid')
        ->and(fn () => (new TotpKeyCipher(null, (string) config('app.key')))->decrypt('x'))->toThrow(RuntimeException::class, 'missing or invalid');
});

test('RN-BKO-010: a write that fails rolls back the audit of the same transaction', function (): void {
    $transaction = app(PostgresBackofficeTransaction::class);

    expect(fn () => $transaction->run(function (): void {
        BackofficeFlow::create();

        throw new RuntimeException('falha no meio');
    }))->toThrow(RuntimeException::class);

    expect(DB::connection('pgsql_backoffice')->table('backoffice.operators')->count())->toBe(0)
        ->and(BackofficeFlow::audit())->toBe([])
        ->and($transaction->run(fn (): int => 7))->toBe(7);
});

test('RN-BKO-001: the backoffice tables are not tables of an account', function (): void {
    expect(DB::connection(TestCase::MIGRATOR)->scalar("select count(*) from information_schema.columns where table_schema = 'backoffice' and column_name = 'clinic_id'"))->toBe(0);
});

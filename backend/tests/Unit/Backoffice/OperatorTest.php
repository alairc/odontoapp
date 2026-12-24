<?php

declare(strict_types=1);

use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Backoffice\Domain\OperatorStatus;
use OdontoApp\Backoffice\Domain\Totp;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPassword;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use OdontoApp\Backoffice\Domain\ValueObject\RecoveryCode;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use Tests\Support\Backoffice\Operators;
use Tests\Support\IdentityAccess\Violated;

mutates(Operator::class, OperatorPassword::class, OperatorPasswordHash::class, OnboardingStep::class);

test('RN-BKO-011: a new operator is active, with a provisional password to change and no authenticator', function (): void {
    $operator = Operators::fresh();

    expect($operator->status())->toBe(OperatorStatus::Active)
        ->and($operator->isActive())->toBeTrue()
        ->and($operator->mustChangePassword())->toBeTrue()
        ->and($operator->nextStep())->toBe(OnboardingStep::ChangePassword)
        ->and($operator->encryptedTotpSecret())->toBeNull()
        ->and($operator->totpConfirmedAt())->toBeNull()
        ->and($operator->recoveryCodeHashes())->toBe([])
        ->and($operator->failedAttempts())->toBe(0)
        ->and($operator->createdAt())->toEqual(Operators::at())
        ->and($operator->updatedAt())->toEqual(Operators::at())
        ->and($operator->version())->toBe(0);
});

test('CA-BKO-012: the password first, then the authenticator, then the code at every login', function (): void {
    $operator = Operators::fresh();
    $later = Operators::at('2026-12-13 10:05:00');

    $operator->replaceProvisionalPassword(new OperatorPasswordHash('$argon2id$definitiva'), $later);
    expect($operator->nextStep())->toBe(OnboardingStep::EnrollAuthenticator)
        ->and($operator->passwordHash()->value)->toBe('$argon2id$definitiva')
        ->and($operator->updatedAt())->toEqual($later);

    $operator->beginEnrollment('cifrado', $later);
    expect($operator->nextStep())->toBe(OnboardingStep::EnrollAuthenticator)
        ->and($operator->encryptedTotpSecret())->toBe('cifrado');

    $operator->confirmEnrollment(Operators::secret(), Operators::codeAt($later), Operators::recoveryCodes(), $later);
    expect($operator->nextStep())->toBe(OnboardingStep::EnterCode)
        ->and($operator->totpConfirmedAt())->toEqual($later)
        ->and($operator->lastTotpStep())->toBe(Totp::step($later))
        ->and($operator->lastSecondFactorAt())->toEqual($later)
        ->and($operator->recoveryCodeHashes())->toBe(array_map(static fn (RecoveryCode $code): string => $code->hash(), Operators::recoveryCodes()));
});

test('RN-BKO-011: the provisional password is replaced only once', function (): void {
    $operator = Operators::fresh();
    $operator->replaceProvisionalPassword(new OperatorPasswordHash('$argon2id$definitiva'), Operators::at());

    expect(Violated::fields(fn () => $operator->replaceProvisionalPassword(new OperatorPasswordHash('$argon2id$outra'), Operators::at())))
        ->toBe([['OPERATOR_PASSWORD_ALREADY_CHANGED', null]]);
});

test('RN-BKO-011: the authenticator needs the password changed and a secret; a new secret replaces the one not confirmed', function (): void {
    $operator = Operators::fresh();

    expect(fn () => $operator->confirmEnrollment(Operators::secret(), Operators::codeAt(Operators::at()), Operators::recoveryCodes(), Operators::at()))
        ->toThrow(InvalidArgumentException::class, 'password changed and a secret');

    $operator->replaceProvisionalPassword(new OperatorPasswordHash('$argon2id$definitiva'), Operators::at());
    expect(fn () => $operator->confirmEnrollment(Operators::secret(), Operators::codeAt(Operators::at()), Operators::recoveryCodes(), Operators::at()))
        ->toThrow(InvalidArgumentException::class, 'password changed and a secret')
        ->and(fn () => $operator->beginEnrollment('  ', Operators::at()))->toThrow(InvalidArgumentException::class, 'cannot be empty');

    $operator->beginEnrollment('primeiro', Operators::at());
    $operator->beginEnrollment('segundo', Operators::at());
    expect($operator->encryptedTotpSecret())->toBe('segundo')
        ->and(fn () => $operator->confirmEnrollment(Operators::secret(), Operators::codeAt(Operators::at()), array_slice(Operators::recoveryCodes(), 1), Operators::at()))
        ->toThrow(InvalidArgumentException::class, 'exactly 10 recovery codes');
});

test('RN-BKO-011: a wrong code does not activate the authenticator and counts as a failure', function (): void {
    $operator = Operators::fresh();
    $operator->replaceProvisionalPassword(new OperatorPasswordHash('$argon2id$definitiva'), Operators::at());
    $operator->beginEnrollment('cifrado', Operators::at());

    expect(Violated::fields(fn () => $operator->confirmEnrollment(Operators::secret(), '000000', Operators::recoveryCodes(), Operators::at())))->toBe([['SECOND_FACTOR_INVALID', null]])
        ->and($operator->totpConfirmedAt())->toBeNull()
        ->and($operator->failedAttempts())->toBe(1)
        ->and($operator->nextStep())->toBe(OnboardingStep::EnrollAuthenticator);
});

test('RN-BKO-011: an active authenticator is not registered again', function (): void {
    $operator = Operators::enrolled();

    expect(Violated::fields(fn () => $operator->beginEnrollment('outro', Operators::at())))->toBe([['SECOND_FACTOR_ALREADY_ACTIVE', null]])
        ->and(Violated::fields(fn () => $operator->confirmEnrollment(Operators::secret(), '000000', Operators::recoveryCodes(), Operators::at())))->toBe([['SECOND_FACTOR_ALREADY_ACTIVE', null]]);
});

test('CA-BKO-005: five failures in a row lock for 15 minutes; then even the right attempt is refused', function (): void {
    $operator = Operators::enrolled();
    $now = Operators::at('2026-12-13 11:00:00');

    for ($i = 1; $i <= 4; $i++) {
        $operator->recordFailure($now);
        expect($operator->failedAttempts())->toBe($i)->and($operator->isLocked($now))->toBeFalse();
    }

    $operator->recordFailure($now);
    $error = Violated::error(fn () => $operator->assertNotLocked($now->modify('+1 minute')));

    expect($operator->isLocked($now))->toBeTrue()
        ->and($operator->lockedUntil())->toEqual($now->modify('+15 minutes'))
        ->and($operator->failedAttempts())->toBe(0)
        ->and($error->errorCode)->toBe('OPERATOR_LOCKED')
        ->and($error->kind)->toBe(ErrorKind::NotAllowed)
        ->and($error->getMessage())->toBe('Acesso bloqueado por excesso de tentativas. Tente de novo em 14 min.')
        ->and($operator->isLocked($now->modify('+14 minutes 59 seconds')))->toBeTrue()
        ->and($operator->isLocked($now->modify('+15 minutes')))->toBeFalse()
        ->and(Violated::error(fn () => $operator->assertNotLocked($now->modify('+14 minutes 59 seconds')))->getMessage())->toEndWith('em 1 min.');

    $operator->assertNotLocked($now->modify('+15 minutes'));
});

test('RN-BKO-006: after the lock expires the count starts again from zero', function (): void {
    $operator = Operators::enrolled();
    $now = Operators::at('2026-12-13 11:00:00');

    for ($i = 0; $i < 5; $i++) {
        $operator->recordFailure($now);
    }

    $operator->recordFailure($now->modify('+15 minutes'));

    expect($operator->lockedUntil())->toBeNull()
        ->and($operator->failedAttempts())->toBe(1);
});

test('CA-BKO-010: a code of the authenticator works once; the same code again is refused and counts', function (): void {
    $operator = Operators::enrolled();
    $now = Operators::at('2026-12-13 11:00:00');
    $code = Operators::codeAt($now);

    $operator->verifyCode(Operators::secret(), $code, $now);
    expect($operator->lastTotpStep())->toBe(Totp::step($now))
        ->and($operator->lastSecondFactorAt())->toEqual($now)
        ->and(Violated::fields(fn () => $operator->verifyCode(Operators::secret(), $code, $now->modify('+10 seconds'))))->toBe([['SECOND_FACTOR_INVALID', null]])
        ->and($operator->failedAttempts())->toBe(1);
});

test('RN-BKO-013: a right code clears the failures counted before it', function (): void {
    $operator = Operators::enrolled();
    $now = Operators::at('2026-12-13 11:00:00');
    $operator->recordFailure($now);
    $operator->recordFailure($now);

    $operator->verifyCode(Operators::secret(), Operators::codeAt($now), $now);

    expect($operator->failedAttempts())->toBe(0)->and($operator->updatedAt())->toEqual($now);
});

test('CA-BKO-011: a recovery code works once, whatever the case and the hyphen', function (): void {
    $operator = Operators::enrolled();
    $now = Operators::at('2026-12-13 11:00:00');
    $code = Operators::recoveryCodes()[3]->value;

    $operator->useRecoveryCode(strtoupper(str_replace('-', ' ', $code)), $now);

    expect($operator->recoveryCodeHashes())->toHaveCount(9)
        ->and($operator->recoveryCodeHashes())->not->toContain(RecoveryCode::hashOf($code))
        ->and($operator->lastSecondFactorAt())->toEqual($now)
        ->and($operator->lastTotpStep())->toBe(Totp::step(Operators::at()))
        ->and(Violated::fields(fn () => $operator->useRecoveryCode($code, $now)))->toBe([['SECOND_FACTOR_INVALID', null]])
        ->and($operator->failedAttempts())->toBe(1);
});

test('RN-BKO-009: without an active authenticator there is no code to check', function (): void {
    $operator = Operators::fresh();

    expect(fn () => $operator->verifyCode(Operators::secret(), '123456', Operators::at()))->toThrow(InvalidArgumentException::class, 'no active second factor')
        ->and(fn () => $operator->useRecoveryCode('abcde-fghij', Operators::at()))->toThrow(InvalidArgumentException::class, 'no active second factor');
});

test('CA-BKO-013: a sensitive action needs a second factor from the last 15 minutes', function (): void {
    $operator = Operators::enrolled();
    $error = Violated::error(fn () => $operator->assertRecentSecondFactor(Operators::at('2026-12-13 10:15:01')));

    $operator->assertRecentSecondFactor(Operators::at('2026-12-13 10:15:00'));

    expect($error->errorCode)->toBe('STEP_UP_REQUIRED')
        ->and($error->kind)->toBe(ErrorKind::NotAllowed)
        ->and(Violated::fields(fn () => Operators::fresh()->assertRecentSecondFactor(Operators::at())))->toBe([['STEP_UP_REQUIRED', null]]);
});

test('RN-BKO-008: a reset password is provisional again, and lifts the lock', function (): void {
    $operator = Operators::enrolled();
    $now = Operators::at('2026-12-13 11:00:00');
    for ($i = 0; $i < 5; $i++) {
        $operator->recordFailure($now);
    }

    $operator->resetPassword(new OperatorPasswordHash('$argon2id$nova-provisoria'), $now);

    expect($operator->mustChangePassword())->toBeTrue()
        ->and($operator->nextStep())->toBe(OnboardingStep::ChangePassword)
        ->and($operator->isLocked($now))->toBeFalse()
        ->and($operator->failedAttempts())->toBe(0)
        ->and($operator->totpConfirmedAt())->not->toBeNull();
});

test('RN-BKO-014: a reset of the second factor clears the authenticator and the recovery codes', function (): void {
    $operator = Operators::enrolled();
    $now = Operators::at('2026-12-13 11:00:00');

    $operator->resetSecondFactor($now);

    expect($operator->nextStep())->toBe(OnboardingStep::EnrollAuthenticator)
        ->and($operator->encryptedTotpSecret())->toBeNull()
        ->and($operator->totpConfirmedAt())->toBeNull()
        ->and($operator->lastTotpStep())->toBeNull()
        ->and($operator->recoveryCodeHashes())->toBe([])
        ->and($operator->lastSecondFactorAt())->toBeNull()
        ->and($operator->updatedAt())->toEqual($now);
});

test('RN-BKO-008: a deactivated operator is no longer active', function (): void {
    $operator = Operators::enrolled();
    $operator->deactivate(Operators::at('2026-12-13 11:00:00'));

    expect($operator->isActive())->toBeFalse()
        ->and($operator->status())->toBe(OperatorStatus::Disabled)
        ->and($operator->updatedAt())->toEqual(Operators::at('2026-12-13 11:00:00'));
});

test('RN-BKO-005: an operator password has at least 12 characters, at most 128, typed twice the same', function (): void {
    $max = str_repeat('a', 128);

    expect(OperatorPassword::fromInput('Sorriso#2026', 'Sorriso#2026')->value)->toBe('Sorriso#2026')
        ->and(OperatorPassword::fromInput('çãéíõúâêôàüï', 'çãéíõúâêôàüï')->value)->toBe('çãéíõúâêôàüï')
        ->and(OperatorPassword::fromInput($max, $max)->value)->toBe($max)
        ->and(Violated::fields(fn () => OperatorPassword::fromInput('Sorriso#202', 'Sorriso#202')))->toBe([['OPERATOR_PASSWORD_TOO_SHORT', 'password']])
        ->and(Violated::fields(fn () => OperatorPassword::fromInput($max.'a', $max.'a')))->toBe([['PASSWORD_TOO_LONG', 'password']])
        ->and(Violated::fields(fn () => OperatorPassword::fromInput('curta', 'outra')))->toBe([
            ['OPERATOR_PASSWORD_TOO_SHORT', 'password'],
            ['PASSWORD_CONFIRMATION_MISMATCH', 'password_confirmation'],
        ])
        ->and(fn () => new OperatorPasswordHash(' '))->toThrow(InvalidArgumentException::class);
});

test('ADR-0001: a stored operator comes back as it was saved', function (): void {
    $saved = Operators::enrolled();

    $restored = Operator::restore(
        $saved->id(), $saved->email(), $saved->name(), $saved->status(), $saved->passwordHash(), $saved->mustChangePassword(),
        $saved->encryptedTotpSecret(), $saved->totpConfirmedAt(), $saved->lastTotpStep(), $saved->recoveryCodeHashes(),
        $saved->failedAttempts(), $saved->lockedUntil(), $saved->lastSecondFactorAt(), $saved->createdAt(), $saved->updatedAt(), 3,
    );

    expect($restored->version())->toBe(3)
        ->and($restored->email()->value)->toBe(Operators::EMAIL)
        ->and($restored->name()->value)->toBe('Helena Prado')
        ->and($restored->nextStep())->toBe(OnboardingStep::EnterCode)
        ->and($restored->recoveryCodeHashes())->toBe($saved->recoveryCodeHashes());
});

<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Domain\Event\InvitationIssued;
use OdontoApp\IdentityAccess\Domain\Event\UserJoined;
use OdontoApp\IdentityAccess\Domain\Invitation;
use OdontoApp\IdentityAccess\Domain\User;
use OdontoApp\IdentityAccess\Domain\ValueObject\InvitationToken;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\Violated;

mutates(Invitation::class, InvitationToken::class, User::class);

beforeEach(function (): void {
    $this->clinic = new Uuid('01936a00-0000-7000-8000-0000000000c1');
    $this->now = new DateTimeImmutable('2026-12-12 10:00:00.500', new DateTimeZone('America/Sao_Paulo'));
    $this->issue = fn (bool $titular = false): Invitation => Invitation::issue(
        new Uuid('01936a00-0000-7000-8000-000000000101'),
        $this->clinic,
        str_repeat('a', 64),
        new Email('Joana@Sorriso.example'),
        MemberProfile::fromInput('Joana Lima', 'collaborator'),
        $titular,
        new Uuid('01936a00-0000-7000-8000-0000000000aa'),
        new Uuid('01936a00-0000-7000-8000-000000000e01'),
        $this->now,
    );
});

test('RN-IAM-010: an invitation is valid for 72 hours from its issue and records that it was issued', function (): void {
    $invitation = ($this->issue)();

    expect($invitation->expiresAt()->format('Y-m-d H:i:s.u'))->toBe('2026-12-15 10:00:00.500000')
        ->and($invitation->issuedAt())->toBe($this->now)
        ->and($invitation->clinicId())->toBe($this->clinic)
        ->and($invitation->tokenHash())->toBe(str_repeat('a', 64))
        ->and($invitation->email()->value)->toBe('joana@sorriso.example')
        ->and($invitation->isForTitular())->toBeFalse()
        ->and($invitation->invitedBy()?->value)->toBe('01936a00-0000-7000-8000-0000000000aa')
        ->and($invitation->acceptedAt())->toBeNull()
        ->and($invitation->acceptedBy())->toBeNull()
        ->and($invitation->version())->toBe(0)
        ->and($invitation->pendingEvents())->toHaveCount(1)
        ->and($invitation->pendingEvents()[0])->toBeInstanceOf(InvitationIssued::class);
});

test('RN-IAM-010: the link works until the last microsecond before 72 hours, never at 72 hours', function (): void {
    $invitation = ($this->issue)();

    $invitation->assertUsable($this->now->modify('+72 hours -1 microsecond'));

    $error = Violated::error(fn () => $invitation->assertUsable($this->now->modify('+72 hours')));

    expect($error->errorCode)->toBe('INVITATION_EXPIRED')
        ->and($error->kind)->toBe(ErrorKind::BusinessRule);
});

test('RN-IAM-010: an accepted link is single-use', function (): void {
    $invitation = ($this->issue)();
    $user = new Uuid('01936a00-0000-7000-8000-000000000201');

    $invitation->accept($user, $this->now->modify('+1 hour'));

    expect($invitation->acceptedAt()?->format('H:i'))->toBe('11:00')
        ->and($invitation->acceptedBy())->toBe($user);

    $error = Violated::error(fn () => $invitation->accept($user, $this->now->modify('+2 hours')));

    expect($error->errorCode)->toBe('INVITATION_ALREADY_USED')
        ->and($error->kind)->toBe(ErrorKind::Conflict)
        ->and(Violated::error(fn () => $invitation->accept($user, $this->now->modify('+80 hours')))->errorCode)->toBe('INVITATION_ALREADY_USED');
});

test('RN-IAM-010: an expired link cannot be accepted', function (): void {
    $invitation = ($this->issue)();

    expect(Violated::error(fn () => $invitation->accept(new Uuid('01936a00-0000-7000-8000-000000000201'), $this->now->modify('+73 hours')))->errorCode)
        ->toBe('INVITATION_EXPIRED')
        ->and($invitation->acceptedAt())->toBeNull();
});

test('RN-IAM-014: the user of an accepted invitation keeps its clinic, e-mail, profile and titular flag', function (bool $titular): void {
    $invitation = ($this->issue)($titular);
    $id = new Uuid('01936a00-0000-7000-8000-000000000201');

    $user = User::join($id, $invitation, new PasswordHash('hash'), new Uuid('01936a00-0000-7000-8000-000000000e02'), $this->now);

    expect($user->id())->toBe($id)
        ->and($user->clinicId())->toBe($this->clinic)
        ->and($user->email()->value)->toBe('joana@sorriso.example')
        ->and($user->profile()->name->value)->toBe('Joana Lima')
        ->and($user->isTitular())->toBe($titular)
        ->and($user->passwordHash()->value)->toBe('hash')
        ->and($user->joinedAt())->toBe($this->now)
        ->and($user->passwordChangedAt())->toBe($this->now)
        ->and($user->pendingEvents()[0])->toBeInstanceOf(UserJoined::class);
})->with(['titular' => true, 'not titular' => false]);

test('RN-IAM-018: changing the password keeps the new hash and when it changed', function (): void {
    $user = User::join(new Uuid('01936a00-0000-7000-8000-000000000201'), ($this->issue)(), new PasswordHash('old'), new Uuid('01936a00-0000-7000-8000-000000000e02'), $this->now);
    $later = $this->now->modify('+1 day');

    $user->changePassword(new PasswordHash('new'), $later);

    expect($user->passwordHash()->value)->toBe('new')
        ->and($user->passwordChangedAt())->toBe($later)
        ->and($user->joinedAt())->toBe($this->now);
});

test('RN-IAM-010: a token is 32 random bytes in base64url, and only its SHA-256 is stored', function (): void {
    $token = InvitationToken::generate();

    expect($token->value)->toMatch('/^[A-Za-z0-9_-]{43}$/')
        ->and($token->hash())->toBe(hash('sha256', $token->value))
        ->and($token->hash())->toMatch('/^[0-9a-f]{64}$/')
        ->and(InvitationToken::generate()->value)->not->toBe($token->value)
        ->and(InvitationToken::fromInput($token->value)->value)->toBe($token->value);
});

test('RN-IAM-010: a malformed token is answered as an unknown invitation', function (string $token): void {
    $error = Violated::error(fn () => InvitationToken::fromInput($token));

    expect($error->errorCode)->toBe('INVITATION_NOT_FOUND')
        ->and($error->kind)->toBe(ErrorKind::NotFound);
})->with([
    'too short' => [str_repeat('a', 42)],
    'too long' => [str_repeat('a', 44)],
    'other characters' => [str_repeat('a', 42).'+'],
    'trailing newline' => [str_repeat('a', 43)."\n"],
    'empty' => [''],
]);

test('RN-BKO-021: a revoked invitation stops working; revoking twice keeps the first moment', function (): void {
    $invitation = ($this->issue)(true);
    $later = $this->now->modify('+1 hour');

    $invitation->revoke($this->now);
    $invitation->revoke($later);
    $error = Violated::error(fn () => $invitation->accept(new Uuid('01936a00-0000-7000-8000-0000000000d1'), $this->now));

    expect($invitation->revokedAt())->toBe($this->now)
        ->and($error->errorCode)->toBe('INVITATION_REVOKED')
        ->and($error->kind)->toBe(ErrorKind::BusinessRule)
        ->and($invitation->acceptedAt())->toBeNull();
});

test('RN-BKO-021: an accepted invitation cannot be revoked', function (): void {
    $invitation = ($this->issue)(true);
    $invitation->accept(new Uuid('01936a00-0000-7000-8000-0000000000d1'), $this->now);

    $error = Violated::error(fn () => $invitation->revoke($this->now));

    expect($error->errorCode)->toBe('INVITATION_ALREADY_USED')
        ->and($invitation->revokedAt())->toBeNull();
});

test('RN-IAM-010: an accepted invitation reports already used before revoked', function (): void {
    $invitation = Invitation::restore(
        new Uuid('01936a00-0000-7000-8000-000000000101'),
        $this->clinic,
        str_repeat('a', 64),
        new Email('joana@sorriso.example'),
        MemberProfile::fromInput('Joana Lima', 'collaborator'),
        true,
        null,
        $this->now,
        $this->now->modify('+72 hours'),
        $this->now,
        new Uuid('01936a00-0000-7000-8000-0000000000d1'),
        // Both marks, which the CHECK of the table never lets happen: the used one wins.
        $this->now,
        2,
    );

    expect(Violated::error(fn () => $invitation->assertUsable($this->now))->errorCode)->toBe('INVITATION_ALREADY_USED')
        ->and($invitation->version())->toBe(2);
});

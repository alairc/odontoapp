<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Signup\AcceptedTerms;
use OdontoApp\Subscriptions\Domain\Signup\DisposableEmail;
use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupClinic;
use OdontoApp\Subscriptions\Domain\Signup\SignupContact;
use OdontoApp\Subscriptions\Domain\Signup\SignupStatus;
use OdontoApp\Subscriptions\Domain\Signup\SignupToken;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\Violated;

mutates(Signup::class, SignupContact::class, SignupToken::class, DisposableEmail::class);

beforeEach(function (): void {
    $this->at = static fn (string $time): DateTimeImmutable => new DateTimeImmutable($time, new DateTimeZone('UTC'));
    $this->operator = new Uuid('01936c00-0000-7000-8000-0000000000bb');
    $this->account = new Uuid('01936c00-0000-7000-8000-0000000000aa');
    $this->signup = Signup::request(
        new Uuid('01936c00-0000-7000-8000-000000000001'),
        new Uuid('01936c00-0000-7000-8000-000000000002'),
        new SignupClinic('company', 'Clínica Sorriso Vivo Ltda.', '11222333000181', '123', 'Clínica Sorriso Vivo', '1134567890', ClinicInput::address(), ClinicInput::address(), 'nota@sorrisovivo.example', 'America/Sao_Paulo'),
        SignupContact::fromInput('Maria Teles', 'maria.teles@sorrisovivo.example', '(11) 98765-4321'),
        new AcceptedTerms('1', '1', ($this->at)('2027-03-01 10:00'), '203.0.113.10'),
        'hash-1',
        ($this->at)('2027-03-01 10:00'),
    );
    $this->error = static fn (Closure $work): string => Violated::error($work)->errorCode;
});

test('RN-ASS-021: the link works for 24 hours, once', function (): void {
    expect($this->signup->status())->toBe(SignupStatus::Unconfirmed)
        ->and($this->signup->linkExpiresAt())->toEqual(($this->at)('2027-03-02 10:00'))
        ->and(($this->error)(fn () => $this->signup->confirm('outro', ($this->at)('2027-03-01 11:00'))))->toBe('SIGNUP_LINK_INVALID')
        ->and(($this->error)(fn () => $this->signup->confirm('hash-1', ($this->at)('2027-03-02 10:00'))))->toBe('SIGNUP_LINK_EXPIRED')
        ->and($this->signup->status())->toBe(SignupStatus::Unconfirmed);

    $this->signup->confirm('hash-1', ($this->at)('2027-03-02 09:59:59'));

    expect($this->signup->status())->toBe(SignupStatus::Pending)
        ->and($this->signup->confirmedAt())->toEqual(($this->at)('2027-03-02 09:59:59'))
        ->and($this->signup->updatedAt())->toEqual(($this->at)('2027-03-02 09:59:59'))
        ->and(($this->error)(fn () => $this->signup->confirm('hash-1', ($this->at)('2027-03-02 09:59:59'))))->toBe('SIGNUP_LINK_INVALID');
});

test('RN-ASS-021: a new link replaces the earlier one, until the 7th day', function (): void {
    $this->signup->renewLink('hash-2', ($this->at)('2027-03-08 09:59:59'));

    expect($this->signup->tokenHash())->toBe('hash-2')
        ->and($this->signup->linkExpiresAt())->toEqual(($this->at)('2027-03-09 09:59:59'))
        ->and($this->signup->updatedAt())->toEqual(($this->at)('2027-03-08 09:59:59'))
        ->and(($this->error)(fn () => $this->signup->confirm('hash-1', ($this->at)('2027-03-08 10:00'))))->toBe('SIGNUP_LINK_INVALID')
        ->and(($this->error)(fn () => $this->signup->renewLink('hash-3', ($this->at)('2027-03-08 10:00'))))->toBe('SIGNUP_NOT_FOUND');

    $this->signup->confirm('hash-2', ($this->at)('2027-03-08 10:00'));
    expect(($this->error)(fn () => $this->signup->renewLink('hash-3', ($this->at)('2027-03-08 10:00'))))->toBe('SIGNUP_NOT_FOUND');
});

test('RN-ASS-031, RN-ASS-032: only a request in analysis is decided, once', function (): void {
    $now = ($this->at)('2027-03-02 10:00');
    expect(($this->error)(fn () => $this->signup->approve($this->account, $this->operator, $now)))->toBe('SIGNUP_ALREADY_DECIDED');

    $this->signup->confirm('hash-1', ($this->at)('2027-03-01 11:00'));
    $rejected = clone $this->signup;
    $this->signup->approve($this->account, $this->operator, $now);
    $rejected->reject('Telefone não atende', $this->operator, $now);

    expect([$this->signup->status(), $this->signup->accountId(), $this->signup->decidedBy(), $this->signup->rejectionReason()])->toEqual([SignupStatus::Approved, $this->account, $this->operator, null])
        ->and([$this->signup->decidedAt(), $this->signup->updatedAt()])->toEqual([$now, $now])
        ->and([$rejected->status(), $rejected->accountId(), $rejected->decidedBy(), $rejected->rejectionReason()])->toEqual([SignupStatus::Rejected, null, $this->operator, 'Telefone não atende'])
        ->and(($this->error)(fn () => $this->signup->reject('Tarde', $this->operator, $now)))->toBe('SIGNUP_ALREADY_DECIDED')
        ->and($this->signup->expire(($this->at)('2028-01-01')))->toBeFalse();
});

test('RN-ASS-033: 30 days after the confirmation the request expires, and nobody decides it any more', function (): void {
    expect($this->signup->expire(($this->at)('2028-01-01')))->toBeFalse();
    $this->signup->confirm('hash-1', ($this->at)('2027-03-01 11:00'));

    expect($this->signup->expire(($this->at)('2027-03-31 10:59:59')))->toBeFalse()
        ->and(($this->error)(fn () => $this->signup->approve($this->account, $this->operator, ($this->at)('2027-03-31 11:00'))))->toBe('SIGNUP_EXPIRED')
        ->and(($this->error)(fn () => $this->signup->reject('Tarde', $this->operator, ($this->at)('2027-03-31 11:00'))))->toBe('SIGNUP_EXPIRED')
        ->and($this->signup->status())->toBe(SignupStatus::Pending)
        ->and($this->signup->expire(($this->at)('2027-03-31 11:00')))->toBeTrue()
        ->and([$this->signup->status(), $this->signup->decidedBy(), $this->signup->rejectionReason()])->toEqual([SignupStatus::Expired, null, null])
        ->and($this->signup->decidedAt())->toEqual(($this->at)('2027-03-31 11:00'));
});

test('RN-ASS-020: name, e-mail and mobile of the titular, every broken field at once', function (): void {
    expect(Violated::fields(fn () => SignupContact::fromInput('', 'sem-arroba', '(11) 3456-7890')))->toBe([
        ['PERSON_NAME_REQUIRED', 'titular.name'], ['EMAIL_INVALID', 'titular.email'], ['MOBILE_INVALID', 'titular.mobile'],
    ]);
});

test('RN-ASS-021: each link has its own secret, and only its hash is stored', function (): void {
    $token = SignupToken::generate();

    expect($token->value)->toMatch('/^[\w-]{43}$/')
        ->and($token->hash())->toBe(hash('sha256', $token->value))
        ->and(SignupToken::hashOf($token->value))->toBe($token->hash())
        ->and(SignupToken::generate()->value)->not->toBe($token->value);
});

test('RN-ASS-030: the e-mail of a disposable service is recognised, in a subdomain too', function (string $email, bool $disposable): void {
    expect(DisposableEmail::matches(new Email($email)))->toBe($disposable);
})->with([
    ['maria@mailinator.com', true], ['maria@caixa.yopmail.com', true], ['maria@sorriso.example', false], ['maria@naomailinator.com', false], ['mailinator.com@sorriso.example', false],
]);

<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Domain\TitularChange;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\Violated;

mutates(TitularChange::class);

beforeEach(function (): void {
    $this->maria = new Uuid('01936a00-0000-7000-8000-0000000000a1');
    $this->rui = new Uuid('01936a00-0000-7000-8000-0000000000a2');
});

test('RN-BKO-025: another user of the account may become titular', function (): void {
    TitularChange::assertAllowed($this->maria, $this->rui, true);

    expect(true)->toBeTrue();
});

test('RN-BKO-025: the new titular must be a user of the account, checked first', function (): void {
    $error = Violated::error(fn () => TitularChange::assertAllowed(null, $this->rui, false));

    expect([$error->errorCode, $error->kind])->toBe(['USER_NOT_FOUND', ErrorKind::NotFound]);
});

test('RN-BKO-025: an account without titular cannot change it: invite the titular instead', function (): void {
    $error = Violated::error(fn () => TitularChange::assertAllowed(null, $this->rui, true));

    expect([$error->errorCode, $error->kind])->toBe(['TITULAR_NOT_FOUND', ErrorKind::Conflict]);
});

test('RN-BKO-025: the titular cannot be changed to themselves', function (): void {
    $error = Violated::error(fn () => TitularChange::assertAllowed($this->maria, new Uuid($this->maria->value), true));

    expect([$error->errorCode, $error->kind])->toBe(['TITULAR_UNCHANGED', ErrorKind::BusinessRule]);
});

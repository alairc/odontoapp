<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Domain\ValueObject\Email;

mutates(Violations::class);

test('RN-GER-008: every invalid field is reported at once, not only the first', function (): void {
    $violations = new Violations;

    $cpf = $violations->collect('cpf', fn () => new Cpf('111.444.777-00'));
    $email = $violations->collect('email', fn () => new Email('sem-arroba'));
    $valid = $violations->collect('email_2', fn () => new Email('ana@clinica.example'));

    expect($cpf)->toBeNull()
        ->and($email)->toBeNull()
        ->and($valid)->toBeInstanceOf(Email::class)
        ->and($violations->isEmpty())->toBeFalse()
        ->and(array_map(fn (Violation $v): array => [$v->field, $v->code, $v->message], $violations->all()))->toBe([
            ['cpf', 'CPF_INVALID', 'CPF inválido.'],
            ['email', 'EMAIL_INVALID', 'E-mail inválido.'],
        ]);

    try {
        $violations->throwIfAny();
        $this->fail('Expected a DomainException.');
    } catch (DomainException $error) {
        expect($error->kind)->toBe(ErrorKind::BusinessRule)
            ->and($error->errorCode)->toBe('VALIDATION_FAILED')
            ->and($error->getMessage())->toBe(Violations::DEFAULT_MESSAGE)
            ->and($error->violations)->toBe($violations->all());
    }
});

test('RN-GER-008: the caller may name the error that groups the violations', function (): void {
    $violations = new Violations;
    $violations->add(new Violation('TRADE_NAME_REQUIRED', 'Informe o nome fantasia.', 'trade_name'));

    expect(fn () => $violations->throwIfAny('SIGNUP_INVALID', 'Cadastro inválido.'))
        ->toThrow(DomainException::class, 'Cadastro inválido.');
});

test('RN-GER-008: nothing is thrown when there is no violation', function (): void {
    $violations = new Violations;

    expect($violations->collect('cpf', fn () => new Cpf('111.444.777-35')))->toBeInstanceOf(Cpf::class)
        ->and($violations->isEmpty())->toBeTrue()
        ->and($violations->all())->toBe([]);

    $violations->throwIfAny();
});

test('RN-GER-008: nested violations keep their own fields under the parent', function (): void {
    $violations = new Violations;

    $violations->collect('address', fn () => throw DomainException::businessRule(
        'ADDRESS_INVALID',
        'Endereço inválido.',
        new Violation('CEP_INVALID', 'CEP inválido.', 'cep'),
        new Violation('CITY_REQUIRED', 'Informe a cidade.', 'city'),
    ));

    expect(array_map(fn (Violation $v): ?string => $v->field, $violations->all()))->toBe(['address.cep', 'address.city']);
});

test('RN-GER-008: collectAll keeps the fields a composite value object already named', function (): void {
    $violations = new Violations;

    $result = $violations->collectAll(fn () => throw DomainException::businessRule(
        'VALIDATION_FAILED',
        'Há dados inválidos.',
        new Violation('CPF_INVALID', 'CPF inválido.', 'document'),
        new Violation('TEXT_REQUIRED', 'Preencha este campo.', 'fiscal_address.city'),
    ));
    $violations->collectAll(fn () => throw DomainException::businessRule('NAME_REQUIRED', 'Informe o nome.'));

    expect($result)->toBeNull()
        ->and(array_map(fn (Violation $v): array => [$v->code, $v->field], $violations->all()))->toBe([
            ['CPF_INVALID', 'document'],
            ['TEXT_REQUIRED', 'fiscal_address.city'],
            ['NAME_REQUIRED', null],
        ])
        ->and($violations->all()[2]->message)->toBe('Informe o nome.')
        ->and($violations->collectAll(fn (): string => 'ok'))->toBe('ok');
});

test('ADR-0002: collectAll never swallows errors that are not business rules', function (): void {
    $violations = new Violations;

    expect(fn () => $violations->collectAll(fn () => throw DomainException::conflict('OTHER', 'Outro erro.')))
        ->toThrow(DomainException::class, 'Outro erro.')
        ->and($violations->isEmpty())->toBeTrue();
});

test('ADR-0002: errors that are not business rules are never swallowed', function (ErrorKind $kind): void {
    $violations = new Violations;

    expect(fn () => $violations->collect('x', fn () => throw new DomainException($kind, 'OTHER', 'Outro erro.')))
        ->toThrow(DomainException::class, 'Outro erro.')
        ->and($violations->isEmpty())->toBeTrue();
})->with([ErrorKind::NotAllowed, ErrorKind::NotFound, ErrorKind::Conflict, ErrorKind::PaymentRequired, ErrorKind::Unavailable]);

test('ADR-0002: other exceptions go up untouched', function (): void {
    expect(fn () => (new Violations)->collect('x', fn () => throw new LogicException('bug')))
        ->toThrow(LogicException::class, 'bug');
});

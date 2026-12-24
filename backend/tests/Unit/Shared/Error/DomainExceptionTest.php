<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorCode;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Error\Violation;

mutates(DomainException::class, ErrorKind::class, ErrorCode::class, Violation::class, Reason::class);

test('ADR-0002: each ErrorKind maps to its HTTP status, PaymentRequired to 402', function (ErrorKind $kind, int $status): void {
    expect($kind->httpStatus())->toBe($status);
})->with([
    'BusinessRule' => [ErrorKind::BusinessRule, 422],
    'NotAllowed' => [ErrorKind::NotAllowed, 403],
    'NotFound' => [ErrorKind::NotFound, 404],
    'Conflict' => [ErrorKind::Conflict, 409],
    'PaymentRequired' => [ErrorKind::PaymentRequired, 402],
    'Unavailable' => [ErrorKind::Unavailable, 503],
]);

test('ADR-0002: every ErrorKind has a status (no case left out of the map)', function (): void {
    expect(ErrorKind::cases())->toHaveCount(6);
});

test('ADR-0002: each named constructor sets its kind, code and message', function (Closure $make, ErrorKind $kind): void {
    $error = $make();

    expect($error)->toBeInstanceOf(DomainException::class)
        ->and($error)->toBeInstanceOf(\DomainException::class)
        ->and($error->kind)->toBe($kind)
        ->and($error->errorCode)->toBe('SOME_CODE')
        ->and($error->getMessage())->toBe('Mensagem.')
        ->and($error->getCode())->toBe(0)
        ->and($error->violations)->toBe([]);
})->with([
    'businessRule' => [fn () => DomainException::businessRule('SOME_CODE', 'Mensagem.'), ErrorKind::BusinessRule],
    'notAllowed' => [fn () => DomainException::notAllowed('SOME_CODE', 'Mensagem.'), ErrorKind::NotAllowed],
    'notFound' => [fn () => DomainException::notFound('SOME_CODE', 'Mensagem.'), ErrorKind::NotFound],
    'conflict' => [fn () => DomainException::conflict('SOME_CODE', 'Mensagem.'), ErrorKind::Conflict],
    'paymentRequired' => [fn () => DomainException::paymentRequired('SOME_CODE', 'Mensagem.'), ErrorKind::PaymentRequired],
    'unavailable' => [fn () => DomainException::unavailable('SOME_CODE', 'Mensagem.'), ErrorKind::Unavailable],
]);

test('ADR-0002: a business-rule error carries every violation at once, in order', function (): void {
    $error = DomainException::businessRule(
        'VALIDATION_FAILED',
        'Há dados inválidos.',
        new Violation('CPF_INVALID', 'CPF inválido.', 'cpf'),
        new Violation('EMAIL_INVALID', 'E-mail inválido.', 'email'),
    );

    expect(array_map(fn (Violation $v): string => "{$v->field}:{$v->code}", $error->violations))
        ->toBe(['cpf:CPF_INVALID', 'email:EMAIL_INVALID']);
});

test('ADR-0002: violations are always a list, even when passed by name', function (): void {
    $violation = new Violation('CPF_INVALID', 'CPF inválido.', 'cpf');

    expect(DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos.', cpf: $violation)->violations)->toBe([$violation]);
});

test('ADR-0002: unavailable keeps the cause for the logs', function (): void {
    $cause = new RuntimeException('timeout');

    expect(DomainException::unavailable('GATEWAY_DOWN', 'Serviço indisponível.', $cause)->getPrevious())->toBe($cause);
});

test('ADR-0002: the error code must be SCREAMING_SNAKE_CASE', function (string $code): void {
    expect(fn () => DomainException::businessRule($code, 'Mensagem.'))
        ->toThrow(InvalidArgumentException::class, 'SCREAMING_SNAKE_CASE');
})->with(['lower case' => 'cpf_invalid', 'camel case' => 'CpfInvalid', 'leading digit' => '1_CODE', 'double underscore' => 'CPF__INVALID', 'trailing underscore' => 'CPF_', 'space' => 'CPF INVALID', 'empty' => '', 'prefixed' => 'X CPF_INVALID', 'suffixed' => 'CPF_INVALID!']);

test('ADR-0002: valid codes are accepted', function (string $code): void {
    expect(DomainException::conflict($code, 'Mensagem.')->errorCode)->toBe($code);
})->with(['CONFLICT', 'VERSION_CONFLICT', 'RN2_CODE_3', 'A']);

test('RN-GER-008: an error without a message for the user is refused', function (string $message): void {
    expect(fn () => DomainException::notFound('NOT_FOUND', $message))
        ->toThrow(InvalidArgumentException::class, 'NOT_FOUND needs a message');
})->with(['empty' => '', 'blank' => "  \n "]);

test('ADR-0002: a violation validates its code and message too', function (): void {
    expect(fn () => new Violation('bad code', 'Mensagem.'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Violation('CODE', ''))->toThrow(InvalidArgumentException::class);
});

test('ADR-0002: a violation placed under a parent field gets a dotted path', function (): void {
    $withField = new Violation('STREET_REQUIRED', 'Informe a rua.', 'street');
    $withoutField = new Violation('ADDRESS_INVALID', 'Endereço inválido.');

    expect($withField->under('address')->field)->toBe('address.street')
        ->and($withField->under('address')->code)->toBe('STREET_REQUIRED')
        ->and($withField->under('address')->message)->toBe('Informe a rua.')
        ->and($withoutField->under('address')->field)->toBe('address')
        ->and($withoutField->field)->toBeNull();
});

test('RN-IAM-020: a refusal carries its reasons, in order, and other kinds carry none', function (): void {
    $error = DomainException::notAllowed(
        'FORBIDDEN',
        'Você não tem permissão para esta ação.',
        new Reason('MISSING_PERMISSION', 'Falta a permissão “Ver usuários”.', ['missing_permission' => 'users.view']),
        new Reason('MISSING_PERMISSION', 'Falta a permissão “Convidar usuários”.', ['missing_permission' => 'users.create']),
    );

    expect(array_map(static fn (Reason $reason): array => $reason->toArray(), $error->reasons))->toBe([
        ['code' => 'MISSING_PERMISSION', 'message' => 'Falta a permissão “Ver usuários”.', 'missing_permission' => 'users.view'],
        ['code' => 'MISSING_PERMISSION', 'message' => 'Falta a permissão “Convidar usuários”.', 'missing_permission' => 'users.create'],
    ])->and($error->violations)->toBe([])
        ->and(DomainException::businessRule('X_Y', 'Mensagem.')->reasons)->toBe([]);
});

test('ADR-0002: a reason validates its code, its message and its detail keys', function (string $code, string $message, array $details): void {
    expect(fn () => new Reason($code, $message, $details))->toThrow(InvalidArgumentException::class);
})->with([
    'lower-case code' => ['missing', 'Mensagem.', []],
    'empty message' => ['MISSING', ' ', []],
    'detail named code' => ['MISSING', 'Mensagem.', ['code' => 'x']],
    'detail named message' => ['MISSING', 'Mensagem.', ['message' => 'x']],
    'camelCase detail' => ['MISSING', 'Mensagem.', ['missingPermission' => 'x']],
    'detail starting with a digit' => ['MISSING', 'Mensagem.', ['1st' => 'x']],
]);

test('ADR-0002: a reason without details is just its code and message', function (): void {
    expect((new Reason('MISSING', 'Mensagem.'))->toArray())->toBe(['code' => 'MISSING', 'message' => 'Mensagem.']);
});

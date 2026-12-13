<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Interfaces\Http\ProblemDetails;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

mutates(ProblemDetails::class);

/*
 * ADR-0002 §3: every API error is application/problem+json (RFC 9457) with a
 * stable code, every violation at once and the correlation ID.
 */

const PROBLEM_KEYS = ['type', 'title', 'status', 'detail', 'code', 'reasons', 'violations', 'correlation_id'];

beforeEach(function (): void {
    Route::middleware('api')->prefix('api/v1/_test')->group(function (): void {
        Route::get('throw/{kind}', function (string $kind): never {
            throw match ($kind) {
                'business' => DomainException::businessRule('APPOINTMENT_CONFLICT', 'Já existe um agendamento neste horário.'),
                'violations' => DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', new Violation('CPF_INVALID', 'CPF inválido.', 'cpf'), new Violation('PHONE_INVALID', 'Telefone inválido. Informe o DDD e o número.', 'phone')),
                'not-allowed' => DomainException::notAllowed('FORBIDDEN', 'Você não tem permissão para esta ação.'),
                'reasons' => DomainException::notAllowed('FORBIDDEN', 'Você não tem permissão para esta ação.', new Reason('MISSING_PERMISSION', 'Falta a permissão “Convidar usuários”.', ['missing_permission' => 'users.create'])),
                'not-found' => DomainException::notFound('PATIENT_NOT_FOUND', 'Paciente não encontrado.'),
                'conflict' => DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.'),
                'payment' => DomainException::paymentRequired('ACCOUNT_DELINQUENT', 'Há faturas em aberto.'),
                'unavailable' => DomainException::unavailable('STORAGE_UNAVAILABLE', 'Armazenamento fora do ar.'),
                'authorization' => new AuthorizationException('policy says no'),
                'model' => new ModelNotFoundException('No query results for model [Patient] 42'),
                'throttle' => new TooManyRequestsHttpException(30),
                'gateway' => new HttpException(502, 'upstream at 10.0.0.5 failed'),
                'teapot' => new HttpException(418, "I'm a teapot"),
                default => new RuntimeException('SQLSTATE[42P01] relation "patients.patients" at /var/www/src/Secret.php:12'),
            };
        });
        Route::get('cpf/{cpf}', fn (string $cpf) => ['cpf' => (new Cpf($cpf))->value]);
        Route::post('form', function (Request $request): array {
            $request->validate(['email' => ['required', 'email'], 'name' => ['required', 'string', 'max:5'], 'age' => ['integer']]);

            return ['ok' => true];
        });
        Route::post('rule-object', function (Request $request): array {
            Validator::make($request->all(), ['code' => [new class implements ValidationRule
            {
                public function validate(string $attribute, mixed $value, Closure $fail): void
                {
                    $fail('Código recusado.');
                }
            }]])->validate();

            return ['ok' => true];
        });
        Route::get('private', fn () => ['ok' => true])->middleware('auth');
    });
});

test('ADR-0002: a DomainException becomes problem+json with the status of its kind', function (string $kind, int $status, string $code, string $title): void {
    $response = $this->getJson("/api/v1/_test/throw/{$kind}");

    $response->assertStatus($status)
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertExactJsonStructure(PROBLEM_KEYS)
        ->assertJson(['type' => 'about:blank', 'status' => $status, 'code' => $code, 'title' => $title, 'violations' => []]);

    expect($response->json('correlation_id'))->toBe($response->headers->get('X-Correlation-Id'));
})->with([
    'BusinessRule → 422' => ['business', 422, 'APPOINTMENT_CONFLICT', 'Dados inválidos'],
    'NotAllowed → 403' => ['not-allowed', 403, 'FORBIDDEN', 'Acesso negado'],
    'NotFound → 404' => ['not-found', 404, 'PATIENT_NOT_FOUND', 'Não encontrado'],
    'Conflict → 409' => ['conflict', 409, 'VERSION_CONFLICT', 'Conflito'],
    'PaymentRequired → 402' => ['payment', 402, 'ACCOUNT_DELINQUENT', 'Pagamento pendente'],
    'Unavailable → 503' => ['unavailable', 503, 'STORAGE_UNAVAILABLE', 'Serviço indisponível'],
]);

test('RN-IAM-020: a refusal carries its reasons, such as the missing permission, in reasons[]', function (): void {
    $this->getJson('/api/v1/_test/throw/reasons')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN')
        ->assertJsonPath('reasons', [[
            'code' => 'MISSING_PERMISSION',
            'message' => 'Falta a permissão “Convidar usuários”.',
            'missing_permission' => 'users.create',
        ]])
        ->assertJsonPath('violations', []);
});

test('ADR-0002: reasons[] is always there, empty when the error has none', function (): void {
    $this->getJson('/api/v1/_test/throw/business')->assertJsonPath('reasons', []);
});

test('ADR-0002: the domain message goes in "detail", in pt-BR', function (): void {
    $this->getJson('/api/v1/_test/throw/business')
        ->assertJsonPath('detail', 'Já existe um agendamento neste horário.');
});

test('RN-GER-008: every violation comes at once, with field, code and message', function (): void {
    $this->getJson('/api/v1/_test/throw/violations')
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('violations', [
            ['field' => 'cpf', 'code' => 'CPF_INVALID', 'message' => 'CPF inválido.'],
            ['field' => 'phone', 'code' => 'PHONE_INVALID', 'message' => 'Telefone inválido. Informe o DDD e o número.'],
        ]);
});

test('ADR-0002: a value object refused at the edge answers 422 with its own code', function (): void {
    $this->getJson('/api/v1/_test/cpf/111.111.111-11')
        ->assertStatus(422)
        ->assertJsonPath('code', 'CPF_INVALID')
        ->assertJsonPath('detail', 'CPF inválido.');
});

test('RN-GER-008: form validation lists every failed rule of every field, coded by rule, in pt-BR', function (): void {
    $this->postJson('/api/v1/_test/form', ['email' => 'not-an-email', 'name' => 'Nome longo demais', 'age' => 'x'])
        ->assertStatus(422)
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('detail', 'Há dados inválidos. Corrija os campos indicados.')
        ->assertJsonPath('violations', [
            ['field' => 'email', 'code' => 'EMAIL', 'message' => 'O campo email deve ser um e-mail válido.'],
            ['field' => 'name', 'code' => 'MAX', 'message' => 'O campo name pode ter no máximo 5 caracteres.'],
            ['field' => 'age', 'code' => 'INTEGER', 'message' => 'O campo age deve ser um número inteiro.'],
        ]);
});

test('RN-GER-008: a missing field is coded REQUIRED', function (): void {
    $this->postJson('/api/v1/_test/form', [])
        ->assertStatus(422)
        ->assertJsonPath('violations.0', ['field' => 'email', 'code' => 'REQUIRED', 'message' => 'O campo email é obrigatório.'])
        ->assertJsonPath('violations.1.code', 'REQUIRED');
});

test('RN-GER-008: a rule object is coded by its class name, or INVALID when it has none', function (): void {
    $this->postJson('/api/v1/_test/rule-object', ['code' => 'x'])
        ->assertStatus(422)
        ->assertJsonPath('violations', [['field' => 'code', 'code' => 'INVALID', 'message' => 'Código recusado.']]);
});

test('ADR-0002: not authenticated is 401 UNAUTHENTICATED, decided by the framework', function (): void {
    $this->getJson('/api/v1/_test/private')
        ->assertStatus(401)
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJson(['code' => 'UNAUTHENTICATED', 'title' => 'Não autenticado', 'detail' => 'Faça login para continuar.']);
});

test('ADR-0002: framework errors keep their status with a stable code', function (string $call, int $status, string $code): void {
    [$method, $uri] = explode(' ', $call);

    $this->json($method, $uri)
        ->assertStatus($status)
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJsonPath('code', $code);
})->with([
    'policy refusal' => ['GET /api/v1/_test/throw/authorization', 403, 'FORBIDDEN'],
    'model not found' => ['GET /api/v1/_test/throw/model', 404, 'NOT_FOUND'],
    'unknown route' => ['GET /api/v1/_test/does-not-exist', 404, 'NOT_FOUND'],
    'wrong method' => ['DELETE /api/v1/_test/form', 405, 'METHOD_NOT_ALLOWED'],
    'throttled' => ['GET /api/v1/_test/throw/throttle', 429, 'TOO_MANY_REQUESTS'],
    'other 4xx' => ['GET /api/v1/_test/throw/teapot', 418, 'HTTP_ERROR'],
]);

test('ADR-0002: headers of the HTTP error are kept (Retry-After, Allow)', function (): void {
    $this->getJson('/api/v1/_test/throw/throttle')->assertHeader('Retry-After', '30');
    $this->deleteJson('/api/v1/_test/form')->assertHeader('Allow', 'POST');
});

test('S-10: an unexpected error answers 500 INTERNAL_ERROR without its message, SQL or path', function (string $kind): void {
    $response = $this->getJson("/api/v1/_test/throw/{$kind}");

    $response->assertStatus(500)
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertExactJsonStructure(PROBLEM_KEYS)
        ->assertJson(['code' => 'INTERNAL_ERROR', 'title' => 'Erro interno']);

    expect($response->getContent())->not->toContain('SQLSTATE', 'patients.patients', '/var/www', 'Secret.php', '10.0.0.5', 'upstream')
        ->and($response->json('detail'))->toContain('código de correlação');
})->with(['unexpected' => ['boom'], 'server error' => ['gateway']]);

test('ADR-0002: a client asking for JSON outside /api also gets problem+json', function (): void {
    $this->getJson('/nowhere')
        ->assertStatus(404)
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJsonPath('code', 'NOT_FOUND');
});

test('ADR-0002: an unknown status gets the title of its class', function (): void {
    expect((new ProblemDetails(418, 'HTTP_ERROR', 'x'))->title())->toBe('Requisição inválida')
        ->and((new ProblemDetails(499, 'HTTP_ERROR', 'x'))->title())->toBe('Requisição inválida')
        ->and((new ProblemDetails(500, 'INTERNAL_ERROR', 'x'))->title())->toBe('Erro interno')
        ->and((new ProblemDetails(507, 'INTERNAL_ERROR', 'x'))->title())->toBe('Erro interno');
});

test('ADR-0002: every framework HTTP status maps to its code; a 5xx other than 503 hides as INTERNAL_ERROR', function (int $status, int $expectedStatus, string $code, string $title): void {
    $problem = ProblemDetails::fromThrowable(new HttpException($status, 'texto interno do framework'));

    expect($problem->status)->toBe($expectedStatus)
        ->and($problem->code)->toBe($code)
        ->and($problem->title())->toBe($title)
        ->and($problem->detail)->not->toContain('texto interno');
})->with([
    [400, 400, 'BAD_REQUEST', 'Requisição inválida'],
    [401, 401, 'UNAUTHENTICATED', 'Não autenticado'],
    [403, 403, 'FORBIDDEN', 'Acesso negado'],
    [404, 404, 'NOT_FOUND', 'Não encontrado'],
    [405, 405, 'METHOD_NOT_ALLOWED', 'Método não permitido'],
    [413, 413, 'PAYLOAD_TOO_LARGE', 'Conteúdo grande demais'],
    [415, 415, 'UNSUPPORTED_MEDIA_TYPE', 'Formato não suportado'],
    [419, 419, 'SESSION_EXPIRED', 'Sessão expirada'],
    [429, 429, 'TOO_MANY_REQUESTS', 'Muitas requisições'],
    [499, 499, 'HTTP_ERROR', 'Requisição inválida'],
    [500, 500, 'INTERNAL_ERROR', 'Erro interno'],
    [501, 500, 'INTERNAL_ERROR', 'Erro interno'],
    [503, 503, 'SERVICE_UNAVAILABLE', 'Serviço indisponível'],
    [504, 500, 'INTERNAL_ERROR', 'Erro interno'],
]);

test('ADR-0002: the titles of the domain statuses are in pt-BR', function (int $status, string $title): void {
    expect((new ProblemDetails($status, 'X', 'x'))->title())->toBe($title);
})->with([
    [402, 'Pagamento pendente'],
    [409, 'Conflito'],
    [422, 'Dados inválidos'],
]);

test('ADR-0002: the text of problem+json is sent as UTF-8, not escaped', function (): void {
    expect($this->getJson('/api/v1/_test/throw/business')->getContent())->toContain('Já existe um agendamento neste horário.');
});

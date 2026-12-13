<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Interfaces\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Error\Violation;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Error response of the API (ADR-0002 §3): application/problem+json, RFC 9457.
 *
 *     { "type": "about:blank", "title": "Dados inválidos", "status": 422,
 *       "detail": "Há dados inválidos. Corrija os campos indicados.",
 *       "code": "VALIDATION_FAILED", "reasons": [],
 *       "violations": [{ "field": "cpf", "code": "CPF_INVALID", "message": "CPF inválido." }],
 *       "correlation_id": "0193…" }
 *
 * Laravel's handler turns ModelNotFoundException, AuthorizationException,
 * TokenMismatchException and friends into HTTP exceptions before this runs
 * (Handler::prepareException), so they arrive here by status.
 *
 * The front translates from "code", never from the text. Messages are in pt-BR.
 * An unexpected error never shows its own message or trace: only the
 * correlation ID, which finds it in the logs.
 */
final readonly class ProblemDetails
{
    public const string CONTENT_TYPE = 'application/problem+json';

    private const string INTERNAL_MESSAGE = 'Ocorreu um erro inesperado. Tente de novo; se continuar, informe o código de correlação ao suporte.';

    private const string VALIDATION_MESSAGE = 'Há dados inválidos. Corrija os campos indicados.';

    /**
     * @param  list<Violation>  $violations
     * @param  array<array-key, mixed>  $headers
     * @param  list<Reason>  $reasons
     */
    public function __construct(
        public int $status,
        public string $code,
        public string $detail,
        public array $violations = [],
        public array $headers = [],
        public array $reasons = [],
    ) {}

    public static function fromThrowable(Throwable $error): self
    {
        return match (true) {
            $error instanceof DomainException => new self(
                $error->kind->httpStatus(),
                $error->errorCode,
                $error->getMessage(),
                $error->violations,
                [],
                $error->reasons,
            ),
            $error instanceof ValidationException => new self(422, 'VALIDATION_FAILED', self::VALIDATION_MESSAGE, self::violationsOf($error)),
            $error instanceof AuthenticationException => self::http(401),
            $error instanceof HttpExceptionInterface => self::http($error->getStatusCode(), $error->getHeaders()),
            default => new self(500, 'INTERNAL_ERROR', self::INTERNAL_MESSAGE),
        };
    }

    /** Title of the status, in pt-BR (RFC 9457 §3.1.4: "may be localized"). */
    public function title(): string
    {
        return match ($this->status) {
            401 => 'Não autenticado',
            402 => 'Pagamento pendente',
            403 => 'Acesso negado',
            404 => 'Não encontrado',
            405 => 'Método não permitido',
            409 => 'Conflito',
            413 => 'Conteúdo grande demais',
            415 => 'Formato não suportado',
            419 => 'Sessão expirada',
            422 => 'Dados inválidos',
            429 => 'Muitas requisições',
            503 => 'Serviço indisponível',
            default => $this->status >= 500 ? 'Erro interno' : 'Requisição inválida',
        };
    }

    /**
     * @return array{type: string, title: string, status: int, detail: string, code: string, reasons: list<array<string, string>>, violations: list<array{field: string|null, code: string, message: string}>, correlation_id: string}
     */
    public function toArray(string $correlationId): array
    {
        return [
            'type' => 'about:blank',
            'title' => $this->title(),
            'status' => $this->status,
            'detail' => $this->detail,
            'code' => $this->code,
            'reasons' => array_map(static fn (Reason $reason): array => $reason->toArray(), $this->reasons),
            'violations' => array_map(
                static fn (Violation $violation): array => [
                    'field' => $violation->field,
                    'code' => $violation->code,
                    'message' => $violation->message,
                ],
                $this->violations,
            ),
            'correlation_id' => $correlationId,
        ];
    }

    public function toResponse(string $correlationId): JsonResponse
    {
        return new JsonResponse(
            $this->toArray($correlationId),
            $this->status,
            [...$this->headers, 'Content-Type' => self::CONTENT_TYPE],
            JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * Code and message of an HTTP error raised by the framework. A 5xx other than
     * 503 (maintenance) is an internal error: its message is never shown.
     *
     * @param  array<array-key, mixed>  $headers
     */
    private static function http(int $status, array $headers = []): self
    {
        if ($status >= 500 && $status !== 503) {
            return new self(500, 'INTERNAL_ERROR', self::INTERNAL_MESSAGE, [], $headers);
        }

        [$code, $message] = match ($status) {
            400 => ['BAD_REQUEST', 'A requisição não pôde ser entendida.'],
            401 => ['UNAUTHENTICATED', 'Faça login para continuar.'],
            403 => ['FORBIDDEN', 'Você não tem permissão para esta ação.'],
            404 => ['NOT_FOUND', 'Não encontrado.'],
            405 => ['METHOD_NOT_ALLOWED', 'Esta operação não é aceita neste endereço.'],
            413 => ['PAYLOAD_TOO_LARGE', 'O conteúdo enviado é grande demais.'],
            415 => ['UNSUPPORTED_MEDIA_TYPE', 'Formato de conteúdo não suportado.'],
            419 => ['SESSION_EXPIRED', 'Sua sessão expirou. Recarregue a página e tente de novo.'],
            429 => ['TOO_MANY_REQUESTS', 'Muitas tentativas. Aguarde um pouco e tente de novo.'],
            503 => ['SERVICE_UNAVAILABLE', 'Serviço indisponível no momento. Tente de novo em instantes.'],
            default => ['HTTP_ERROR', 'A requisição não pôde ser atendida.'],
        };

        return new self($status, $code, $message, [], $headers);
    }

    /**
     * Every failed rule of every field, in the order of the form (RN-GER-008).
     * The code is the rule's name (Required → REQUIRED, RequiredIf → REQUIRED_IF;
     * a rule object → INVALID); the message is the validator's, in pt-BR.
     *
     * @return list<Violation>
     */
    private static function violationsOf(ValidationException $error): array
    {
        $failed = $error->validator->failed();
        $violations = [];

        foreach ($error->errors() as $field => $messages) {
            /** @var list<string> $rules rule names, in the order the messages were added */
            $rules = array_map(strval(...), array_keys($failed[$field] ?? []));

            foreach ($messages as $index => $message) {
                $violations[] = new Violation(self::ruleCode($rules[$index] ?? ''), $message, $field);
            }
        }

        return $violations;
    }

    private static function ruleCode(string $rule): string
    {
        $code = Str::upper(Str::snake($rule));

        return preg_match('/^[A-Z][A-Z0-9]*(_[A-Z0-9]+)*$/D', $code) === 1 ? $code : 'INVALID';
    }
}

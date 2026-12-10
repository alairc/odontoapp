<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use OdontoApp\Shared\Interfaces\Http\Middleware\AssignCorrelationId;

mutates(CorrelationId::class, AssignCorrelationId::class);

/*
 * ADR-0002 §2: X-Correlation-Id in the response, the logs, the jobs and the
 * outbox (the last two are covered in OutboxTest and OutboxRelayTest).
 */

beforeEach(function (): void {
    Route::middleware('api')->get('api/v1/_test/correlation', function () {
        Log::channel('capture')->info('dentro da requisição');

        return ['seen' => app(CorrelationId::class)->current()];
    });

    config(['logging.channels.capture' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
});

test('ADR-0002: a request without X-Correlation-Id gets a new UUIDv7, the same seen by the code and returned', function (): void {
    $response = $this->getJson('/api/v1/_test/correlation')->assertOk();
    $id = $response->headers->get('X-Correlation-Id');

    expect(new Uuid((string) $id))->toBeInstanceOf(Uuid::class)
        ->and($response->json('seen'))->toBe($id);
});

test('ADR-0002: a UUID sent by the client is adopted, in lower case', function (): void {
    $this->getJson('/api/v1/_test/correlation', ['X-Correlation-Id' => ' 0E5B1F9A-3C1D-4F7E-9A2B-1C2D3E4F5A6B '])
        ->assertHeader('X-Correlation-Id', '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b')
        ->assertJsonPath('seen', '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b');
});

test('ADR-0002: anything else sent as correlation ID is replaced (no text injected into the logs)', function (string $received): void {
    $response = $this->getJson('/api/v1/_test/correlation', ['X-Correlation-Id' => $received]);
    $id = (string) $response->headers->get('X-Correlation-Id');

    expect($id)->not->toBe($received)
        ->and(new Uuid($id))->toBeInstanceOf(Uuid::class);
})->with([
    'free text' => ['abc'],
    'log injection' => ["0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b\nERROR fake"],
    'too long' => [str_repeat('a', 300)],
    'prefixed uuid' => ['x0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b'],
]);

test('ADR-0002: error responses carry the correlation ID too', function (): void {
    $response = $this->getJson('/api/v1/_test/missing', ['X-Correlation-Id' => '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b']);

    $response->assertNotFound()
        ->assertHeader('X-Correlation-Id', '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b')
        ->assertJsonPath('correlation_id', '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b');
});

test('ADR-0002: every log line written during the request has the correlation ID', function (): void {
    $this->getJson('/api/v1/_test/correlation', ['X-Correlation-Id' => '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b']);

    /** @var TestHandler $handler */
    $handler = Log::channel('capture')->getLogger()->getHandlers()[0];
    $record = collect($handler->getRecords())->firstWhere('message', 'dentro da requisição');

    expect($record?->extra['correlation_id'] ?? null)->toBe('0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b');
});

test('ADR-0002: outside a request (console, scheduler) a correlation ID is created on demand and kept', function (): void {
    $correlation = app(CorrelationId::class);

    expect($correlation->current())->toBeNull();

    $id = $correlation->currentOrNew();

    expect(new Uuid($id))->toBeInstanceOf(Uuid::class)
        ->and($correlation->currentOrNew())->toBe($id)
        ->and($correlation->current())->toBe($id);
});

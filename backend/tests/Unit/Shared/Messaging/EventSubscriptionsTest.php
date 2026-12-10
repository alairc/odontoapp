<?php

declare(strict_types=1);

use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use Tests\Support\Messaging\AddingConsumer;

mutates(EventSubscriptions::class, IntegrationMessage::class);

test('ADR-0001: consumers subscribe to an event name, once each', function (): void {
    $subscriptions = new EventSubscriptions;

    $subscriptions->subscribe('testing.something_happened.v1', AddingConsumer::class);
    $subscriptions->subscribe('testing.something_happened.v1', AddingConsumer::class);

    expect($subscriptions->consumersOf('testing.something_happened.v1'))->toBe([AddingConsumer::class])
        ->and($subscriptions->consumersOf('testing.other_thing.v1'))->toBe([]);
});

test('ADR-0001: only an IntegrationEventConsumer can subscribe', function (): void {
    expect(fn () => (new EventSubscriptions)->subscribe('testing.something_happened.v1', stdClass::class))
        ->toThrow(InvalidArgumentException::class, 'stdClass must implement OdontoApp\\Shared\\Application\\Messaging\\IntegrationEventConsumer.');
});

test('ADR-0001: a consumer receives the instant of the event in UTC', function (): void {
    $message = new IntegrationMessage(
        new Uuid('01936a00-0000-7000-8000-000000000001'),
        'testing.something_happened.v1',
        new Uuid('01936a00-0000-7000-8000-00000000000a'),
        new DateTimeImmutable('2026-03-10 23:30', new DateTimeZone('America/Manaus')),
        ['counter' => 'x'],
    );

    expect($message->occurredAt->format('Y-m-d H:i e'))->toBe('2026-03-11 03:30 UTC')
        ->and($message->correlationId)->toBeNull();
});

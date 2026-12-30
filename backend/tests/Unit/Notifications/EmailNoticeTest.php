<?php

declare(strict_types=1);

use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Domain\DeliverySchedule;

mutates(EmailNotice::class, DeliverySchedule::class);

test('RN-NOT-003: five attempts in six hours: at once, then 5 min, 30 min, 2 h and 6 h later', function (): void {
    $now = new DateTimeImmutable('2026-12-30 09:00:00');
    $times = [];

    for ($failed = 1; ($next = DeliverySchedule::nextAttempt($failed, $now)) !== null; $failed++) {
        $times[] = $next->format('H:i');
        $now = $next;
    }

    expect($times)->toBe(['09:05', '09:30', '11:00', '15:00'])->and($failed)->toBe(5);
});

test('RN-NOT-001: a notice names its type and needs a key, an address, a subject and a text', function (array $changes, string $message): void {
    $fields = ['type' => 'identity.titular_changed', 'key' => 'k', 'email' => 'a@b.example', 'name' => 'Ana', 'subject' => 'Assunto', 'text' => 'Texto'];

    expect(fn () => new EmailNotice(...[...$fields, ...$changes]))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'type without module' => [['type' => 'titular_changed'], 'Invalid notice type'],
    'type in upper case' => [['type' => 'Identity.changed'], 'Invalid notice type'],
    'type with a tail' => [['type' => "identity.changed\n"], 'Invalid notice type'],
    'type with a head' => [['type' => ' identity.changed'], 'Invalid notice type'],
    'key' => [['key' => ' '], 'its key'],
    'email' => [['email' => ''], 'its email'],
    'subject' => [['subject' => ' '], 'its subject'],
    'text' => [['text' => "\n"], 'its text'],
]);

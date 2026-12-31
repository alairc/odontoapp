<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Domain\PlanSeats;
use OdontoApp\IdentityAccess\Domain\UserKind;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Reason;

/* The seats of the plan (RN-ASS-007, RN-ASS-008, RN-ASS-010, RN-ASS-011), without the database. */

mutates(PlanSeats::class);

/** @return array{string, list<array<string, string>>}|null the message and the reasons, or null when there is room */
function refusedSeat(callable $attempt): ?array
{
    try {
        $attempt();
    } catch (DomainException $error) {
        expect([$error->errorCode, $error->kind])->toBe(['PLAN_LIMIT_REACHED', ErrorKind::BusinessRule]);

        return [$error->getMessage(), array_map(static fn (Reason $reason): array => $reason->toArray(), $error->reasons)];
    }

    return null;
}

const SEAT_ADVICE = 'Para abrir vaga, remova um usuário ou cancele um convite. O titular da conta também pode pedir a troca de plano.';

test('RN-ASS-007: the last seat of dentist is free to take, and the next is refused', function (): void {
    expect(refusedSeat(fn () => (new PlanSeats(2, 5, 1, 3))->assertRoomForMember(UserKind::Professional)))->toBeNull()
        ->and(refusedSeat(fn () => (new PlanSeats(2, 5, 1, 3))->assertRoomForProfessional()))->toBeNull();

    $message = 'O plano da clínica permite 2 dentistas, e não há vaga. '.SEAT_ADVICE;
    $refusal = [$message, [['code' => 'PLAN_LIMIT_REACHED', 'message' => $message, 'limit' => 'professionals', 'max' => '2', 'used' => '2']]];

    expect(refusedSeat(fn () => (new PlanSeats(2, 5, 2, 3))->assertRoomForMember(UserKind::Professional)))->toBe($refusal)
        ->and(refusedSeat(fn () => (new PlanSeats(2, 5, 2, 3))->assertRoomForProfessional()))->toBe($refusal);
});

test('RN-ASS-008: a collaborator needs only a seat of user', function (): void {
    $message = 'O plano da clínica permite 5 usuários, e não há vaga. '.SEAT_ADVICE;

    expect(refusedSeat(fn () => (new PlanSeats(2, 5, 2, 4))->assertRoomForMember(UserKind::Collaborator)))->toBeNull()
        ->and(refusedSeat(fn () => (new PlanSeats(2, 5, 1, 5))->assertRoomForMember(UserKind::Collaborator)))
        ->toBe([$message, [['code' => 'PLAN_LIMIT_REACHED', 'message' => $message, 'limit' => 'users', 'max' => '5', 'used' => '5']]]);
});

test('RN-ASS-007: a user who becomes a Professional takes no seat of user', function (): void {
    expect(refusedSeat(fn () => (new PlanSeats(2, 5, 1, 5))->assertRoomForProfessional()))->toBeNull();
});

test('RN-ASS-008: both limits full are told at once', function (): void {
    [$message, $reasons] = refusedSeat(fn () => (new PlanSeats(1, 1, 1, 1))->assertRoomForMember(UserKind::Professional));

    expect($message)->toBe('O plano da clínica permite 1 dentista e 1 usuário, e não há vaga. '.SEAT_ADVICE)
        ->and(array_column($reasons, 'limit'))->toBe(['professionals', 'users'])
        ->and(array_column($reasons, 'message'))->toBe([
            'O plano da clínica permite 1 dentista, e não há vaga. '.SEAT_ADVICE,
            'O plano da clínica permite 1 usuário, e não há vaga. '.SEAT_ADVICE,
        ]);
});

test('RN-ASS-011: a clinic above the limit adds no one until it is below again', function (): void {
    expect(refusedSeat(fn () => (new PlanSeats(2, 5, 4, 9))->assertRoomForMember(UserKind::Professional))[1])
        ->sequence(
            fn ($reason) => $reason->toMatchArray(['limit' => 'professionals', 'max' => '2', 'used' => '4']),
            fn ($reason) => $reason->toMatchArray(['limit' => 'users', 'max' => '5', 'used' => '9']),
        );
});

test('RN-ASS-004: an empty limit is unlimited', function (): void {
    expect(refusedSeat(fn () => (new PlanSeats(null, null, 999, 9999))->assertRoomForMember(UserKind::Professional)))->toBeNull()
        ->and(refusedSeat(fn () => (new PlanSeats(null, 1, 999, 1))->assertRoomForProfessional()))->toBeNull();
});

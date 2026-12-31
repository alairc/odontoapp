<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Reason;

/**
 * The seats of the plan against the ones in use (RN-ASS-007, RN-ASS-008). Only
 * an addition is refused: a clinic already above the limit keeps everyone it
 * has (RN-ASS-010, RN-ASS-011). A null limit is unlimited.
 */
final readonly class PlanSeats
{
    private const string ADVICE = 'Para abrir vaga, remova um usuário ou cancele um convite. O titular da conta também pode pedir a troca de plano.';

    public function __construct(
        private ?int $maxProfessionals,
        private ?int $maxUsers,
        private int $professionals,
        private int $users,
    ) {}

    /**
     * One more person: an invitation or a removed user back.
     *
     * @throws DomainException PLAN_LIMIT_REACHED, with each full limit in reasons[]
     */
    public function assertRoomForMember(UserKind $kind): void
    {
        self::refuse([
            ...($kind === UserKind::Professional ? $this->fullOfProfessionals() : []),
            ...self::full('users', $this->maxUsers, $this->users, 'usuário', 'usuários'),
        ]);
    }

    /**
     * A user of the clinic who becomes a Professional: no new user.
     *
     * @throws DomainException PLAN_LIMIT_REACHED
     */
    public function assertRoomForProfessional(): void
    {
        self::refuse($this->fullOfProfessionals());
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    private function fullOfProfessionals(): array
    {
        return self::full('professionals', $this->maxProfessionals, $this->professionals, 'dentista', 'dentistas');
    }

    /**
     * @return array<string, array{string, array<string, string>}> what the plan allows and the details, by limit; empty when there is room
     */
    private static function full(string $limit, ?int $max, int $used, string $one, string $many): array
    {
        if ($max === null || $used < $max) {
            return [];
        }

        return [$limit => [$max.' '.($max === 1 ? $one : $many), ['limit' => $limit, 'max' => (string) $max, 'used' => (string) $used]]];
    }

    /**
     * @param  array<string, array{string, array<string, string>}>  $full
     *
     * @throws DomainException PLAN_LIMIT_REACHED
     */
    private static function refuse(array $full): void
    {
        if ($full === []) {
            return;
        }

        throw new DomainException(
            ErrorKind::BusinessRule,
            'PLAN_LIMIT_REACHED',
            self::message(implode(' e ', array_column($full, 0))),
            reasons: array_map(
                static fn (array $limit): Reason => new Reason('PLAN_LIMIT_REACHED', self::message($limit[0]), $limit[1]),
                array_values($full),
            ),
        );
    }

    private static function message(string $allowed): string
    {
        return "O plano da clínica permite {$allowed}, e não há vaga. ".self::ADVICE;
    }
}

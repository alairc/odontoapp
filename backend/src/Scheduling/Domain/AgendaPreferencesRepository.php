<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** One row per user of the clinic, written whole (T-154). */
interface AgendaPreferencesRepository
{
    public function find(Uuid $userId): ?AgendaPreferences;

    public function save(Uuid $clinicId, Uuid $userId, AgendaPreferences $preferences, DateTimeImmutable $now): void;
}

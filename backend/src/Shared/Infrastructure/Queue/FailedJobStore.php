<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Queue;

use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;

/**
 * Laravel's "database-uuids" failer orders by an "id" column that
 * shared.failed_jobs does not have (no database-generated IDs, ADR-0001 §4).
 * Same behaviour, ordered by failure time.
 */
final class FailedJobStore extends DatabaseUuidFailedJobProvider
{
    /**
     * @param  string|null  $queue
     * @return list<string>
     */
    public function ids($queue = null)
    {
        /** @var list<string> */
        return $this->getTable()
            ->when($queue !== null, fn ($query) => $query->where('queue', $queue))
            ->orderByDesc('failed_at')
            ->orderByDesc('uuid')
            ->pluck('uuid')
            ->all();
    }

    /**
     * @return list<object>
     */
    public function all()
    {
        /** @var list<object> */
        return $this->getTable()
            ->orderByDesc('failed_at')
            ->orderByDesc('uuid')
            ->get()
            ->map(static function (object $record): object {
                // Same shape as Laravel's: the job UUID is exposed as "id".
                $fields = (array) $record;
                $fields['id'] = $fields['uuid'];
                unset($fields['uuid']);

                return (object) $fields;
            })
            ->all();
    }
}

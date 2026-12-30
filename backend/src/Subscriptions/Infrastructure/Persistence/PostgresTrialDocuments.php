<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Subscriptions\Application\Port\TrialDocuments;

/** Reads across accounts through a view that only the backoffice role may read (T-100). */
final readonly class PostgresTrialDocuments implements TrialDocuments
{
    public const string VIEW = 'subscriptions.backoffice_trial_documents';

    public function __construct(private DatabaseManager $db) {}

    public function hadTrial(string $document): bool
    {
        return $this->db->connection()->table(self::VIEW)->where('trial_document', $document)->exists();
    }
}

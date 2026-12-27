<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkLocation;
use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkLocator;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** clinical.find_anamnesis_link(): token hash → link and clinic IDs, nothing else (ADR-0004 §5). */
final readonly class PostgresAnamnesisLinkLocator implements AnamnesisLinkLocator
{
    public function __construct(private DatabaseManager $db) {}

    public function locate(string $tokenHash): ?AnamnesisLinkLocation
    {
        $row = $this->db->connection()->selectOne(
            'select link_id, clinic_id from clinical.find_anamnesis_link(?)',
            [$tokenHash],
        );

        return $row === null ? null : new AnamnesisLinkLocation(new Uuid($row->link_id), new Uuid($row->clinic_id));
    }
}

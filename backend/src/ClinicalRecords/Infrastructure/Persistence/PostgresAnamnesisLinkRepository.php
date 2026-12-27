<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLink;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * clinical.anamnesis_links under RLS: another clinic's link is never found
 * (ADR-0004). A link is inserted new (neither used nor revoked); afterwards
 * only its use or revocation changes. A second open link of a patient breaks anamnesis_links_one_open
 * and comes out as a version conflict.
 */
final readonly class PostgresAnamnesisLinkRepository implements AnamnesisLinkRepository
{
    public const string TABLE = 'clinical.anamnesis_links';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): AnamnesisLink
    {
        $row = $this->db->connection()->table(self::TABLE)->where('link_id', $id->value)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('ANAMNESIS_LINK_NOT_FOUND', 'Link de anamnese não encontrado.');
        }

        return self::restore($row);
    }

    public function save(AnamnesisLink $link): void
    {
        if ($link->version() === 0) {
            try {
                $this->db->connection()->table(self::TABLE)->insert([
                    'link_id' => $link->id()->value,
                    'clinic_id' => $link->clinicId()->value,
                    'patient_id' => $link->patientId()->value,
                    'token_hash' => $link->tokenHash(),
                    'issued_by' => $link->issuedBy()->value,
                    'issued_at' => Timestamp::of($link->issuedAt()),
                    'expires_at' => Timestamp::of($link->expiresAt()),
                    'version' => 1,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw self::conflict();
            }
        } else {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('link_id', $link->id()->value)
                ->where('version', $link->version())
                ->update([
                    'used_at' => Timestamp::ofNullable($link->usedAt()),
                    'anamnesis_id' => $link->anamnesisId()?->value,
                    'revoked_by' => $link->revokedBy()?->value,
                    'revoked_at' => Timestamp::ofNullable($link->revokedAt()),
                    'version' => $link->version() + 1,
                ]);

            if ($updated !== 1) {
                throw self::conflict();
            }
        }

        $link->markPersisted();
    }

    public function openOf(Uuid $patientId): ?AnamnesisLink
    {
        $row = $this->db->connection()->table(self::TABLE)
            ->where('patient_id', $patientId->value)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->first();

        return $row instanceof stdClass ? self::restore($row) : null;
    }

    private static function conflict(): DomainException
    {
        return DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
    }

    private static function restore(stdClass $row): AnamnesisLink
    {
        return AnamnesisLink::restore(
            new Uuid((string) $row->link_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            (string) $row->token_hash,
            new Uuid((string) $row->issued_by),
            Timestamp::parse((string) $row->issued_at),
            Timestamp::parse((string) $row->expires_at),
            $row->used_at === null ? null : Timestamp::parse((string) $row->used_at),
            $row->anamnesis_id === null ? null : new Uuid((string) $row->anamnesis_id),
            $row->revoked_by === null ? null : new Uuid((string) $row->revoked_by),
            $row->revoked_at === null ? null : Timestamp::parse((string) $row->revoked_at),
            (int) $row->version,
        );
    }
}

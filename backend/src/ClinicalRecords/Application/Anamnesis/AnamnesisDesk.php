<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Domain\Anamnesis\Anamnesis;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the anamnesis use cases share: the patient must be an active patient of
 * the clinic (another clinic's or a removed one answers 404, ADR-0004, D-081),
 * and versions are shown with the names of the users they mention.
 *
 * @phpstan-import-type AnamnesisData from AnamnesisView
 */
final readonly class AnamnesisDesk
{
    public function __construct(
        private ClinicPatients $patients,
        private ClinicProfessionals $users,
        private AnamnesisRepository $anamneses,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException PATIENT_NOT_FOUND (404)
     */
    public function assertActivePatient(Uuid $patientId): void
    {
        if (! $this->patients->isActivePatient($patientId)) {
            throw DomainException::notFound('PATIENT_NOT_FOUND', 'Paciente não encontrado.');
        }
    }

    /**
     * A version of an active patient of the clinic.
     *
     * @throws DomainException ANAMNESIS_NOT_FOUND (404)
     */
    public function get(Uuid $id): Anamnesis
    {
        $anamnesis = $this->anamneses->get($id);

        if (! $this->patients->isActivePatient($anamnesis->patientId())) {
            throw DomainException::notFound('ANAMNESIS_NOT_FOUND', 'Anamnese não encontrada.');
        }

        return $anamnesis;
    }

    /** Whether the version is the newest of its patient (RN-PRO-012). */
    public function isCurrent(Anamnesis $anamnesis): bool
    {
        $versions = $this->anamneses->ofPatient($anamnesis->patientId());

        return $versions !== [] && $versions[0]->id()->equals($anamnesis->id());
    }

    /**
     * @param  list<Anamnesis>  $versions  newest first
     * @return list<AnamnesisData>
     */
    public function history(array $versions, Actor $actor): array
    {
        $names = $this->namesOf($versions);
        $now = $this->clock->now();
        $views = [];

        foreach ($versions as $index => $anamnesis) {
            $views[] = AnamnesisView::of($anamnesis, $names, $actor, $now, $index === 0, false);
        }

        return $views;
    }

    /**
     * @return AnamnesisData
     */
    public function view(Anamnesis $anamnesis, Actor $actor, bool $current): array
    {
        return AnamnesisView::of($anamnesis, $this->namesOf([$anamnesis]), $actor, $this->clock->now(), $current, true);
    }

    /**
     * @param  list<Anamnesis>  $versions
     * @return array<string, string>
     */
    private function namesOf(array $versions): array
    {
        return $this->users->names(array_map(static fn (string $id): Uuid => new Uuid($id), AnamnesisView::userIdsOf($versions)));
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Agenda;

use OdontoApp\ClinicalRecords\Contracts\PatientAlerts;
use OdontoApp\ClinicalRecords\Contracts\Permissions as ClinicalPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The anamnesis alerts of the patients an agenda shows (RN-PRO-011, D-076),
 * read from ClinicalRecords. They are health data: a user without
 * clinical.view gets null and sees no alert (D-081); the Authorizer decides.
 *
 * @phpstan-import-type AgendaDayData from AgendaDays
 */
final readonly class AgendaPatientAlerts
{
    public function __construct(
        private Authorizer $authorizer,
        private PatientAlerts $alerts,
    ) {}

    /**
     * @param  list<AgendaDayData>  $days
     * @return array<string, list<string>>|null patient id => alerts
     */
    public function ofDays(Actor $actor, array $days): ?array
    {
        if (! $this->mayView($actor)) {
            return null;
        }

        $ids = [];

        foreach ($days as $day) {
            foreach ($day['appointments'] as $appointment) {
                if ($appointment['patient_id'] !== null) {
                    $ids[$appointment['patient_id']] = new Uuid($appointment['patient_id']);
                }
            }
        }

        return $this->alerts->of(array_values($ids));
    }

    /**
     * @return list<string>|null the patient's alerts; none for a commitment
     */
    public function ofPatient(Actor $actor, ?Uuid $patientId): ?array
    {
        if (! $this->mayView($actor)) {
            return null;
        }

        return $patientId === null ? [] : ($this->alerts->of([$patientId])[$patientId->value] ?? []);
    }

    private function mayView(Actor $actor): bool
    {
        try {
            $this->authorizer->check($actor, new Permission(ClinicalPermissions::CLINICAL_VIEW));
        } catch (DomainException $error) {
            if ($error->kind === ErrorKind::NotAllowed) {
                return false;
            }

            throw $error;
        }

        return true;
    }
}

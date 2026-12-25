<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Certificates;

use OdontoApp\ClinicalRecords\Domain\Certificates\Certificate;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateRepository;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateTerms;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the certificate use cases share: the patient must be an active patient
 * of the clinic (another clinic's or a removed one answers 404, ADR-0004,
 * T-209), the Professional of a draft is one of the clinic's, and the
 * certificates are shown with the names they mention.
 *
 * @phpstan-import-type CertificateData from CertificateView
 */
final readonly class CertificatesDesk
{
    public function __construct(
        private ClinicPatients $patients,
        private ClinicProfessionals $users,
        private CertificateRepository $certificates,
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
     * A certificate of an active patient of the clinic.
     *
     * @throws DomainException CERTIFICATE_NOT_FOUND (404), also for a removed patient
     */
    public function get(Uuid $id): Certificate
    {
        $certificate = $this->certificates->get($id);

        if (! $this->patients->isActivePatient($certificate->patientId())) {
            throw DomainException::notFound('CERTIFICATE_NOT_FOUND', 'Atestado não encontrado.');
        }

        return $certificate;
    }

    /**
     * The Professional and the terms typed, every broken field at once; the
     * consent to the ICD code is required with a code (RN-PRO-043, RN-PRO-046).
     *
     * @return array{0: Uuid, 1: CertificateTerms}
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function read(Actor $actor, CertificateInput $input): array
    {
        $violations = new Violations;
        $professional = $this->professional($actor, $input->professionalId, $violations);
        $today = $this->clock->today()->format('Y-m-d');
        $terms = $violations->collectAll(static fn (): CertificateTerms => CertificateTerms::fromInput(
            $input->date,
            $input->startTime,
            $input->endTime,
            $input->leaveDays,
            $input->purpose,
            $input->otherPurpose,
            $input->cid,
            $today,
        ));

        if (trim((string) $input->cid) !== '' && ! $input->cidConsent) {
            foreach (Certificate::consentRequired()->violations as $violation) {
                $violations->add($violation);
            }
        }

        $violations->throwIfAny();

        /** @var Uuid $professional */
        /** @var CertificateTerms $terms */
        return [$professional, $terms];
    }

    /**
     * @param  list<Certificate>  $certificates
     * @return list<CertificateData>
     */
    public function list(array $certificates, Actor $actor): array
    {
        $names = $this->users->names(array_map(static fn (string $id): Uuid => new Uuid($id), CertificateView::userIdsOf($certificates)));
        $patientIds = [];

        foreach ($certificates as $certificate) {
            $patientIds[$certificate->patientId()->value] = $certificate->patientId();
        }

        $patients = $this->patients->activeNames(array_values($patientIds));
        $now = $this->clock->now();

        return array_map(
            static fn (Certificate $certificate): array => CertificateView::of($certificate, $patients[$certificate->patientId()->value] ?? '', $names, $actor, $now),
            $certificates,
        );
    }

    /**
     * @return CertificateData
     */
    public function view(Certificate $certificate, Actor $actor): array
    {
        return $this->list([$certificate], $actor)[0];
    }

    /** The Professional chosen, or the user when a Professional (RN-PRO-046). */
    private function professional(Actor $actor, ?string $professionalId, Violations $violations): ?Uuid
    {
        if ($professionalId === null || $professionalId === '') {
            if ($this->users->isActiveProfessional($actor->userId)) {
                return $actor->userId;
            }

            $violations->add(new Violation('CERTIFICATE_PROFESSIONAL_REQUIRED', 'Escolha o profissional do atestado.', 'professional_id'));

            return null;
        }

        $id = $violations->collect('professional_id', static fn (): Uuid => new Uuid($professionalId));

        if ($id instanceof Uuid && ! $this->users->isActiveProfessional($id)) {
            $violations->add(new Violation('CERTIFICATE_PROFESSIONAL_INVALID', 'O atestado precisa ser de um profissional da clínica.', 'professional_id'));

            return null;
        }

        return $id;
    }
}

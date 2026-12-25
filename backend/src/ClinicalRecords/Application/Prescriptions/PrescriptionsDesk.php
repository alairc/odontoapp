<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\Prescription;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionItem;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionRepository;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the prescription use cases share: the patient must be an active
 * patient of the clinic (another clinic's or a removed one answers 404,
 * ADR-0004, T-209), the Professional of a draft is one of the clinic's, and
 * the prescriptions are shown with the names they mention.
 *
 * @phpstan-import-type PrescriptionData from PrescriptionView
 */
final readonly class PrescriptionsDesk
{
    public function __construct(
        private ClinicPatients $patients,
        private ClinicProfessionals $users,
        private PrescriptionRepository $prescriptions,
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
     * A prescription of an active patient of the clinic.
     *
     * @throws DomainException PRESCRIPTION_NOT_FOUND (404), also for a removed patient
     */
    public function get(Uuid $id): Prescription
    {
        $prescription = $this->prescriptions->get($id);

        if (! $this->patients->isActivePatient($prescription->patientId())) {
            throw DomainException::notFound('PRESCRIPTION_NOT_FOUND', 'Receita não encontrada.');
        }

        return $prescription;
    }

    /**
     * The Professional, the items and the guidance typed, every broken field
     * at once (RN-PRO-042, RN-PRO-046). An item's fields are named
     * "items.{n}.{field}", counted from 0.
     *
     * @return array{0: Uuid, 1: list<PrescriptionItem>, 2: PrescriptionText|null}
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function read(Actor $actor, PrescriptionInput $input): array
    {
        $violations = new Violations;
        $professional = $this->professional($actor, $input->professionalId, $violations);
        $items = [];

        foreach ($input->items as $n => $item) {
            $items[] = $this->item("items.{$n}", $item, $violations);
        }

        $violations->collectAll(static fn () => Prescription::checkCount(count($input->items)));
        $guidance = $violations->collect('guidance', static fn (): ?PrescriptionText => PrescriptionText::guidance($input->guidance));
        $violations->throwIfAny();

        /** @var Uuid $professional */
        /** @var list<PrescriptionItem> $items no item is broken past throwIfAny() */
        return [$professional, $items, $guidance];
    }

    /**
     * @param  list<Prescription>  $prescriptions
     * @return list<PrescriptionData>
     */
    public function list(array $prescriptions, Actor $actor): array
    {
        $names = $this->users->names(array_map(static fn (string $id): Uuid => new Uuid($id), PrescriptionView::userIdsOf($prescriptions)));
        $now = $this->clock->now();

        return array_map(static fn (Prescription $prescription): array => PrescriptionView::of($prescription, $names, $actor, $now), $prescriptions);
    }

    /**
     * @return PrescriptionData
     */
    public function view(Prescription $prescription, Actor $actor): array
    {
        return $this->list([$prescription], $actor)[0];
    }

    /** An item, or null when a field is broken (each one reported under its own name). */
    private function item(string $at, PrescriptionItemInput $input, Violations $violations): ?PrescriptionItem
    {
        $medication = $violations->collect("{$at}.medication", static fn (): PrescriptionText => PrescriptionText::medication($input->medication ?? ''));
        $concentration = $violations->collect("{$at}.concentration", static fn (): ?PrescriptionText => PrescriptionText::optionalLine($input->concentration));
        $presentation = $violations->collect("{$at}.presentation", static fn (): ?PrescriptionText => PrescriptionText::optionalLine($input->presentation));
        $posology = $violations->collect("{$at}.posology", static fn (): ?PrescriptionText => PrescriptionText::optionalText($input->posology));
        $use = PrescriptionUse::tryFrom($input->use ?? '');

        if ($use === null) {
            $violations->add(new Violation('PRESCRIPTION_USE_INVALID', 'Escolha uso interno ou externo.', "{$at}.use"));
        }

        return $medication instanceof PrescriptionText && $use !== null
            ? new PrescriptionItem($medication, $concentration, $presentation, $posology, $use)
            : null;
    }

    /**
     * The Professional chosen, or the user when a Professional (RN-PRO-046).
     * A blank professional_id arrives as null (ConvertEmptyStringsToNull).
     */
    private function professional(Actor $actor, ?string $professionalId, Violations $violations): ?Uuid
    {
        if ($professionalId === null) {
            if ($this->users->isActiveProfessional($actor->userId)) {
                return $actor->userId;
            }

            $violations->add(new Violation('PRESCRIPTION_PROFESSIONAL_REQUIRED', 'Escolha o profissional da receita.', 'professional_id'));

            return null;
        }

        $id = $violations->collect('professional_id', static fn (): Uuid => new Uuid($professionalId));

        if ($id instanceof Uuid && ! $this->users->isActiveProfessional($id)) {
            $violations->add(new Violation('PRESCRIPTION_PROFESSIONAL_INVALID', 'A receita precisa ser de um profissional da clínica.', 'professional_id'));
        }

        return $id;
    }
}

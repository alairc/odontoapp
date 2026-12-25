<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Prescriptions;

use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A prescription template of the clinic (RN-PRO-040, D-085): a medicine with
 * its use, concentration, presentation, posology and description. It is a
 * catalog: a prescription copies it into its items, so changing or removing a
 * template never changes a prescription.
 */
final class PrescriptionTemplate extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private PrescriptionText $name,
        private PrescriptionUse $use,
        private ?PrescriptionText $concentration,
        private ?PrescriptionText $presentation,
        private ?PrescriptionText $posology,
        private ?PrescriptionText $description,
    ) {}

    public static function create(
        Uuid $id,
        Uuid $clinicId,
        PrescriptionText $name,
        PrescriptionUse $use,
        ?PrescriptionText $concentration,
        ?PrescriptionText $presentation,
        ?PrescriptionText $posology,
        ?PrescriptionText $description,
    ): self {
        return new self($id, $clinicId, $name, $use, $concentration, $presentation, $posology, $description);
    }

    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        PrescriptionText $name,
        PrescriptionUse $use,
        ?PrescriptionText $concentration,
        ?PrescriptionText $presentation,
        ?PrescriptionText $posology,
        ?PrescriptionText $description,
        int $version,
    ): self {
        $template = new self($id, $clinicId, $name, $use, $concentration, $presentation, $posology, $description);
        $template->restoreVersion($version);

        return $template;
    }

    /**
     * Replaces every field, as the user left them on screen.
     *
     * @throws DomainException VERSION_CONFLICT
     */
    public function change(
        int $seenVersion,
        PrescriptionText $name,
        PrescriptionUse $use,
        ?PrescriptionText $concentration,
        ?PrescriptionText $presentation,
        ?PrescriptionText $posology,
        ?PrescriptionText $description,
    ): void {
        $this->assertVersion($seenVersion);
        $this->name = $name;
        $this->use = $use;
        $this->concentration = $concentration;
        $this->presentation = $presentation;
        $this->posology = $posology;
        $this->description = $description;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function name(): PrescriptionText
    {
        return $this->name;
    }

    public function use(): PrescriptionUse
    {
        return $this->use;
    }

    public function concentration(): ?PrescriptionText
    {
        return $this->concentration;
    }

    public function presentation(): ?PrescriptionText
    {
        return $this->presentation;
    }

    public function posology(): ?PrescriptionText
    {
        return $this->posology;
    }

    public function description(): ?PrescriptionText
    {
        return $this->description;
    }
}

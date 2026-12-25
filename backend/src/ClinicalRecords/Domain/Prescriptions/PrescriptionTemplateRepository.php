<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Prescriptions;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The prescription templates of the current clinic (RN-PRO-040). */
interface PrescriptionTemplateRepository
{
    /**
     * @throws DomainException PRESCRIPTION_TEMPLATE_NOT_FOUND (404)
     */
    public function get(Uuid $id): PrescriptionTemplate;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first
     */
    public function save(PrescriptionTemplate $template): void;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first
     */
    public function remove(PrescriptionTemplate $template): void;

    /**
     * Every template of the clinic, by name.
     *
     * @return list<PrescriptionTemplate>
     */
    public function all(): array;

    /** Whether another template of the clinic has this name key (PrescriptionText::key()). */
    public function nameTaken(string $key, Uuid $except): bool;
}

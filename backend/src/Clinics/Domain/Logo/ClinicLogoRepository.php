<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\Logo;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The logo of each clinic, one at most (D-082). */
interface ClinicLogoRepository
{
    /** The current logo of the clinic, or null. */
    public function find(Uuid $clinicId): ?ClinicLogo;

    /** The current logo, with the clinic locked until the transaction ends, so changes of the logo come one at a time. */
    public function findForUpdate(Uuid $clinicId): ?ClinicLogo;

    /** Records the logo in place of the clinic's current one. */
    public function replace(ClinicLogo $logo): void;

    /** Forgets the clinic's logo. */
    public function remove(Uuid $clinicId): void;
}

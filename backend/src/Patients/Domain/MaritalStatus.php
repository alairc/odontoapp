<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain;

/** Marital status of the patient, optional (RN-PAC-007, D-046). Stored as text + CHECK. */
enum MaritalStatus: string
{
    case Single = 'single';
    case Married = 'married';
    case StableUnion = 'stable_union';
    case Divorced = 'divorced';
    case Widowed = 'widowed';
}

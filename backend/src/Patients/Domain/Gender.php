<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain;

/** Gender of the patient, optional (RN-PAC-007, D-046). Stored as text + CHECK. */
enum Gender: string
{
    case Female = 'female';
    case Male = 'male';
    case Other = 'other';
    case NotInformed = 'not_informed';
}

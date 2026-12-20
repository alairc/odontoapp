<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

/**
 * What an entry of the agenda is (PRD-003 §1): a treatment, which needs a
 * patient (RN-AGE-011), or a commitment, which has a description instead
 * (RN-AGE-012). A one-off block is not an appointment (RN-AGE-022).
 */
enum AppointmentKind: string
{
    case Treatment = 'treatment';
    case Commitment = 'commitment';
}

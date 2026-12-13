<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Domain;

/** An operator is active until deactivated by command (RN-BKO-008). */
enum OperatorStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';
}

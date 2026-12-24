<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain\Event;

use OdontoApp\Shared\Domain\Event\DomainEvent;

/** A patient was removed, logically (RN-PAC-030). */
final readonly class PatientRemoved extends DomainEvent {}

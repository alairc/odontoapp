<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain\Event;

use OdontoApp\Shared\Domain\Event\DomainEvent;

/** A patient was registered in the clinic (RN-PAC-001, RN-PAC-002). */
final readonly class PatientRegistered extends DomainEvent {}

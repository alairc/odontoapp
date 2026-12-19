<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain\Event;

use OdontoApp\Shared\Domain\Event\DomainEvent;

/** The record of a patient was edited (PRD-002 §2.1). */
final readonly class PatientUpdated extends DomainEvent {}

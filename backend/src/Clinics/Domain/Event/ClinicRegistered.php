<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\Event;

use OdontoApp\Shared\Domain\Event\DomainEvent;

/** A new account (clinic) was registered (RN-IAM-003, RN-BKO-020). */
final readonly class ClinicRegistered extends DomainEvent {}

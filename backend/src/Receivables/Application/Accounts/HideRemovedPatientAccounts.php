<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Messaging\IntegrationEventConsumer;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use UnexpectedValueException;

/**
 * On patients.patient_removed.v1, the patient's accounts leave the list of
 * accounts (RN-PAC-030, RN-FIN-023); nothing is deleted. Running it again
 * changes nothing (rule 6).
 */
#[NoPermissionRequired(reason: 'Runs for the system on a removal already authorized by Patients (RN-PAC-030).')]
final readonly class HideRemovedPatientAccounts implements IntegrationEventConsumer
{
    public function __construct(private PlanAccountRepository $accounts) {}

    public function handle(IntegrationMessage $message): void
    {
        $patientId = $message->payload['patient_id'] ?? null;

        if (! is_string($patientId)) {
            throw new UnexpectedValueException('Missing patient_id in patients.patient_removed.v1.');
        }

        $this->accounts->markPatientRemoved(new Uuid($patientId));
    }
}

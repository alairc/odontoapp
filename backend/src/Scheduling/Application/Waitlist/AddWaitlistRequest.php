<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\WaitlistRequest;
use OdontoApp\Scheduling\Domain\WaitlistRequestRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Puts a patient on the waiting list, with schedule.manage (RN-AGE-050,
 * RN-AGE-048).
 *
 * @phpstan-import-type WaitlistRequestData from WaitlistRequestView
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class AddWaitlistRequest
{
    public function __construct(
        private Authorizer $authorizer,
        private WaitlistForm $form,
        private WaitlistRequestRepository $requests,
        private WaitlistBoard $board,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return WaitlistRequestData
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED with every broken field
     */
    public function handle(WaitlistRequestCommand $command): array
    {
        $this->authorizer->check($command->actor, new Permission(Permissions::SCHEDULE_MANAGE));

        $violations = new Violations;
        $patientId = $this->form->patient($command->patientId, $violations);
        $professionalId = $this->form->professional($command->professionalId, $violations);
        $today = $this->board->today();

        if ($patientId === null) {
            WaitlistRequest::assertValid($command->preferences, $today, $violations);
            $violations->throwIfAny();
        }

        /** @var Uuid $patientId */
        $request = WaitlistRequest::add(
            Uuid::generate($this->clock),
            $this->tenant->clinicId(),
            $patientId,
            $professionalId,
            $command->preferences,
            $today,
            $command->actor->userId,
            $this->clock->now(),
            $violations,
        );

        return $this->transactions->transactional(function () use ($command, $request, $today): array {
            $this->requests->save($request);

            $this->audit->record(new AuditEntry('scheduling.waitlist_request_added', 'scheduling.waitlist_request', $request->id(), $command->actor->userId, [
                'patient_id' => $request->patientId()->value,
                'professional_id' => $request->professionalId()?->value,
            ]));

            return WaitlistRequestView::of($request, $this->board->contactsOf([$request]), $today, $this->clock->timeZone());
        });
    }
}

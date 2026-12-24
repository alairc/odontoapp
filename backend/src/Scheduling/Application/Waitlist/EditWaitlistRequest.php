<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\WaitlistRequestRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Changes a request still on the list, with schedule.manage (RN-AGE-050):
 * professional, weekdays, shift, last day and note. The patient stays.
 *
 * @phpstan-import-type WaitlistRequestData from WaitlistRequestView
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class EditWaitlistRequest
{
    public function __construct(
        private Authorizer $authorizer,
        private WaitlistForm $form,
        private WaitlistRequestRepository $requests,
        private WaitlistBoard $board,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return WaitlistRequestData
     *
     * @throws DomainException FORBIDDEN, WAITLIST_REQUEST_NOT_FOUND, VERSION_CONFLICT,
     *                         WAITLIST_REQUEST_CLOSED or VALIDATION_FAILED with every broken field
     */
    public function handle(WaitlistRequestCommand $command, Uuid $requestId, int $version): array
    {
        $this->authorizer->check($command->actor, new Permission(Permissions::SCHEDULE_MANAGE));

        return $this->transactions->transactional(function () use ($command, $requestId, $version): array {
            $request = $this->requests->get($requestId);
            $request->assertVersion($version);
            $today = $this->board->today();

            $violations = new Violations;
            $professionalId = $this->form->professional($command->professionalId, $violations);
            $request->edit($professionalId, $command->preferences, $today, $this->clock->now(), $violations);
            $this->requests->save($request);

            $this->audit->record(new AuditEntry('scheduling.waitlist_request_edited', 'scheduling.waitlist_request', $request->id(), $command->actor->userId, [
                'professional_id' => $request->professionalId()?->value,
            ]));

            return WaitlistRequestView::of($request, $this->board->contactsOf([$request]), $today, $this->clock->timeZone());
        });
    }
}

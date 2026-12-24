<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\WaitlistRequestRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Takes a request off the list by hand, without a reason, with
 * schedule.manage (RN-AGE-052, D-066). It stays in the patient's history;
 * this is also how a request is removed (RN-AGE-050, T-184).
 *
 * @phpstan-import-type WaitlistRequestData from WaitlistRequestView
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class CloseWaitlistRequest
{
    public function __construct(
        private Authorizer $authorizer,
        private WaitlistRequestRepository $requests,
        private WaitlistBoard $board,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return WaitlistRequestData
     *
     * @throws DomainException FORBIDDEN, WAITLIST_REQUEST_NOT_FOUND, VERSION_CONFLICT or WAITLIST_REQUEST_CLOSED
     */
    public function handle(Actor $actor, Uuid $requestId, int $version): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::SCHEDULE_MANAGE));

        return $this->transactions->transactional(function () use ($actor, $requestId, $version): array {
            $request = $this->requests->get($requestId);
            $request->assertVersion($version);
            $today = $this->board->today();

            $request->close($actor->userId, $today, $this->clock->now());
            $this->requests->save($request);

            $this->audit->record(new AuditEntry('scheduling.waitlist_request_closed', 'scheduling.waitlist_request', $request->id(), $actor->userId, [
                'patient_id' => $request->patientId()->value,
            ]));

            return WaitlistRequestView::of($request, $this->board->contactsOf([$request]), $today, $this->clock->timeZone());
        });
    }
}

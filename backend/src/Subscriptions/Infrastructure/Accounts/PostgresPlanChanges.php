<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Accounts;

use DateTimeZone;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicSeats;
use OdontoApp\IdentityAccess\Contracts\Members\SeatsInUse;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Application\ChangePlan\ConfirmPlanChange;
use OdontoApp\Subscriptions\Application\ChangePlan\RejectPlanChange;
use OdontoApp\Subscriptions\Contracts\Accounts\ExceededLimit;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChangePage;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChangeRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChanges;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChangeSide;
use stdClass;

/** PlanChanges for the backoffice: writes through the use cases, reads through the view across accounts (T-100). */
final readonly class PostgresPlanChanges implements PlanChanges
{
    public const string VIEW = 'subscriptions.backoffice_plan_changes';

    private const int BYTES_PER_GB = 1024 ** 3;

    public function __construct(
        private DatabaseManager $db,
        private ClinicDirectory $directory,
        private ClinicSeats $seats,
        private TenantContext $tenant,
        private ConfirmPlanChange $confirmPlanChange,
        private RejectPlanChange $rejectPlanChange,
    ) {}

    public function search(?string $status, int $page, int $perPage): PlanChangePage
    {
        $query = $this->db->connection()->table(self::VIEW);

        if ($status !== null) {
            $query->where('status', $status);
        }

        $total = $query->count();
        $direction = $status === PlanChangeRecord::OPEN ? 'asc' : 'desc';
        $rows = $query->orderBy('requested_at', $direction)->orderBy('request_id', $direction)->forPage($page, $perPage)->get()->all();

        return new PlanChangePage(array_values(array_map(self::record(...), $rows)), $total);
    }

    public function find(Uuid $requestId): ?PlanChangeRecord
    {
        $row = $this->db->connection()->table(self::VIEW)->where('request_id', $requestId->value)->first();

        return $row instanceof stdClass ? self::record($row) : null;
    }

    public function exceededLimits(PlanChangeRecord $request): array
    {
        $timeZone = $this->directory->find($request->clinicId)->timeZone ?? new DateTimeZone(Clock::DEFAULT_TIME_ZONE);
        $seats = $this->tenant->run(new Tenant($request->clinicId, $timeZone), fn (): SeatsInUse => $this->seats->inUse());
        $gigabytes = $request->to->maxExamStorageGb;
        $exceeded = [];

        foreach ([
            [ExceededLimit::PROFESSIONALS, $seats->professionals, $request->to->maxProfessionals],
            [ExceededLimit::USERS, $seats->users, $request->to->maxUsers],
            [ExceededLimit::EXAM_STORAGE, $request->examStorageBytes, $gigabytes === null ? null : $gigabytes * self::BYTES_PER_GB],
        ] as [$limit, $used, $max]) {
            if ($max !== null && $used > $max) {
                $exceeded[] = new ExceededLimit($limit, $used, $max);
            }
        }

        return $exceeded;
    }

    public function confirm(Uuid $clinicId, Uuid $requestId): void
    {
        $this->confirmPlanChange->handle($clinicId, $requestId);
    }

    public function reject(Uuid $clinicId, Uuid $requestId, string $reason): void
    {
        $this->rejectPlanChange->handle($clinicId, $requestId, $reason);
    }

    private static function record(stdClass $row): PlanChangeRecord
    {
        return new PlanChangeRecord(
            new Uuid($row->request_id),
            new Uuid($row->clinic_id),
            $row->status,
            new PlanChangeSide($row->from_plan_name, $row->from_plan_version, $row->from_price_cents, $row->from_billing_period, $row->from_max_professionals, $row->from_max_users, $row->from_max_exam_storage_gb),
            new PlanChangeSide($row->plan_name, $row->plan_version, $row->price_cents, $row->billing_period, $row->max_professionals, $row->max_users, $row->max_exam_storage_gb),
            $row->plan_active,
            $row->exam_storage_bytes,
            Timestamp::parse($row->requested_at),
            Timestamp::parseNullable($row->decided_at),
            $row->rejection_reason,
        );
    }
}

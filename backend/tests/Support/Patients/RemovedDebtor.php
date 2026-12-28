<?php

declare(strict_types=1);

namespace Tests\Support\Patients;

use Illuminate\Support\Facades\DB;
use OdontoApp\Patients\Contracts\Events\V1\PatientRemoved;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/**
 * A patient removed while still owing, as could happen before RN-PAC-031
 * looked at the installments: the API refuses it now, but the removed ones
 * remain and the other modules must keep hiding them (RN-PAC-030).
 */
final class RemovedDebtor
{
    public static function remove(Uuid $clinic, Uuid $patient, Uuid $by): void
    {
        InTenant::run($clinic, static fn () => DB::transaction(static function () use ($clinic, $patient, $by): void {
            $clock = app(Clock::class);
            DB::table('patients.patients')->where('patient_id', $patient->value)->update(['removed_at' => $clock->now()->format('Y-m-d H:i:sP'), 'removed_by' => $by->value]);
            app(EventPublisher::class)->publish(new PatientRemoved(Uuid::generate($clock), $clock->now(), $patient, $clinic));
        }));
    }
}

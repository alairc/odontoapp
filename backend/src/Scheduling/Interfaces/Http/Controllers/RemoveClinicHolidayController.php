<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Holidays\RemoveClinicHoliday;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/clinic-holidays/{holiday}: removes a holiday of the clinic's own (204), with schedule.configure. */
final readonly class RemoveClinicHolidayController
{
    public function __construct(
        private RemoveClinicHoliday $removeHoliday,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $holiday): Response
    {
        $this->removeHoliday->handle($this->actor->get(), new Uuid($holiday));

        return new Response(status: 204);
    }
}

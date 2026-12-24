<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\Clinics\Application\ClinicData\UpdateClinicData;
use OdontoApp\Clinics\Application\ClinicData\UpdateClinicDataCommand;
use OdontoApp\Clinics\Interfaces\Http\Requests\UpdateClinicDataRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** PUT /api/v1/clinic: the titular changes the clinic data (204, RN-IAM-007). */
final readonly class UpdateClinicDataController
{
    public function __construct(
        private UpdateClinicData $updateClinicData,
        private CurrentActor $actor,
    ) {}

    public function __invoke(UpdateClinicDataRequest $request): Response
    {
        $this->updateClinicData->handle($this->actor->get(), new UpdateClinicDataCommand(
            $request->string('trade_name')->toString(),
            $request->string('commercial_phone')->toString(),
            $request->commercialAddress(),
            $request->string('time_zone')->toString(),
        ));

        return new Response(status: 204);
    }
}

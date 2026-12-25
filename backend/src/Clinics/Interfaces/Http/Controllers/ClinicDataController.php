<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Clinics\Application\ClinicData\GetClinicData;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** GET /api/v1/clinic: the data of the user's clinic; "editable" only for the titular (RN-IAM-007). */
final readonly class ClinicDataController
{
    public function __construct(
        private GetClinicData $getClinicData,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        $view = $this->getClinicData->handle($this->actor->get());

        return new JsonResponse(['data' => [
            'trade_name' => $view->tradeName,
            'commercial_phone' => $view->commercialPhone,
            'time_zone' => $view->timeZone,
            'commercial_address' => $view->commercialAddress,
            'contractor' => [
                'type' => $view->contractorType,
                'legal_name' => $view->legalName,
                'document' => $view->document,
                'municipal_registration' => $view->municipalRegistration,
                'fiscal_address' => $view->fiscalAddress,
                'invoice_email' => $view->invoiceEmail,
            ],
            'logo' => $view->logo,
            'document_settings' => ['paper_size' => $view->documentPaperSize],
            'editable' => $view->editable,
        ]], 200, [], JSON_UNESCAPED_UNICODE);
    }
}

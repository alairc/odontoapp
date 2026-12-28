<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\PreviewAmendment;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\AmendmentRequest;

/** POST /api/v1/treatment-plans/{plan}/amendment-preview: the installments before and after an amendment, nothing saved (RN-PLA-033). */
final readonly class AmendmentPreviewController
{
    public function __construct(
        private PreviewAmendment $previewAmendment,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AmendmentRequest $input, string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->previewAmendment->handle($this->actor->get(), new Uuid($plan), $input->toInput())]);
    }
}

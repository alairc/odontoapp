<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\DiscardPlan;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\VersionRequest;

/** DELETE /api/v1/treatment-plans/{plan}: discards a budget (RN-PLA-025, RN-PLA-040). */
final readonly class DiscardPlanController
{
    public function __construct(
        private DiscardPlan $discardPlan,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $input, string $plan): Response
    {
        $this->discardPlan->handle($this->actor->get(), new Uuid($plan), $input->version());

        return new Response(status: 204);
    }
}

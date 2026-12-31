<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Subscriptions\Application\ShowSitePlans\ShowSitePlans;
use OdontoApp\Subscriptions\Contracts\SitePlan;

/** GET /api/v1/public/plans: the plans of the site, cheapest first, the legal texts in force and the e-mail of the support (RN-ASS-003, RN-ASS-020, RN-ASS-022). */
final readonly class SitePlansController
{
    public function __construct(private ShowSitePlans $showPlans) {}

    public function __invoke(): JsonResponse
    {
        $view = $this->showPlans->handle();

        return new JsonResponse([
            'data' => array_map(static fn (SitePlan $plan): array => [
                'plan_id' => $plan->planId->value,
                'name' => $plan->name,
                'description' => $plan->description,
                'price_cents' => $plan->priceCents,
                'billing_period' => $plan->billingPeriod,
                'max_professionals' => $plan->maxProfessionals,
                'max_users' => $plan->maxUsers,
                'max_exam_storage_gb' => $plan->maxExamStorageGb,
            ], $view->plans),
            'meta' => ['terms_version' => $view->termsVersion, 'privacy_version' => $view->privacyVersion, 'support_email' => $view->supportEmail],
        ]);
    }
}

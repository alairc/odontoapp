<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Interfaces\Http\PdfResponse;
use OdontoApp\TreatmentPlans\Application\Plans\PrintQuote;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\ProposalRequest;

/**
 * GET /api/v1/treatment-plans/{plan}/pdf: the PDF of a plan (RN-PLA-022);
 * a quote takes the proposed terms in the query, as the installment proposal.
 */
final readonly class QuotePdfController
{
    public function __construct(
        private PrintQuote $printQuote,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ProposalRequest $input, string $plan): Response
    {
        return PdfResponse::of($this->printQuote->handle($this->actor->get(), new Uuid($plan), $input->count(), $input->firstDueDate(), $input->paymentMethod()));
    }
}

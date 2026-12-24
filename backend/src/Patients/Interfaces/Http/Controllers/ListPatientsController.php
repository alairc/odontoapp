<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Patients\Application\ListPatients\ListPatients;
use OdontoApp\Patients\Interfaces\Http\Requests\PatientSearchRequest;

/**
 * GET /api/v1/patients?q=&cursor=: the patients of the clinic, 25 a page, the
 * most recent first (RN-PAC-020, RN-PAC-022). meta.next_cursor is null on the
 * last page.
 */
final readonly class ListPatientsController
{
    public function __construct(private ListPatients $listPatients) {}

    public function __invoke(PatientSearchRequest $request): JsonResponse
    {
        $page = $this->listPatients->handle($request->term(), $request->cursor());

        return new JsonResponse([
            'data' => array_map(PatientSummaryJson::of(...), $page->patients),
            'meta' => ['next_cursor' => $page->next?->encode(), 'per_page' => ListPatients::PER_PAGE],
        ]);
    }
}

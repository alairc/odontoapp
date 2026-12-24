<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\ListProfessionals\ListProfessionals;
use OdontoApp\IdentityAccess\Application\ListProfessionals\ProfessionalView;

/** GET /api/v1/professionals: the active professionals of the clinic, by name, for every member (T-151). */
final readonly class ListProfessionalsController
{
    public function __construct(private ListProfessionals $listProfessionals) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => array_map(static fn (ProfessionalView $professional): array => [
            'user_id' => $professional->userId,
            'name' => $professional->name,
            'agenda_color' => $professional->agendaColor,
        ], $this->listProfessionals->handle())]);
    }
}

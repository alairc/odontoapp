<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Receivables\Application\Accounts\ListAccounts;
use OdontoApp\Receivables\Interfaces\Http\Requests\AccountListRequest;

/** GET /api/v1/plan-accounts: the plans and accounts to receive, with filters and totals (RN-FIN-023). */
final readonly class ListAccountsController
{
    public function __construct(
        private ListAccounts $listAccounts,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AccountListRequest $request): JsonResponse
    {
        return new JsonResponse($this->listAccounts->handle($this->actor->get(), $request->filters()));
    }
}

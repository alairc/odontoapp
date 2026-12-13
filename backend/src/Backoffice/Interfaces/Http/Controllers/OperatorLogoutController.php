<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Http\Controllers;

use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use OdontoApp\Backoffice\Application\Session\LogOutOperator;

/**
 * "Sair" of the panel: takes the place of Filament's logout controller, so the
 * logout goes through the use case and into the audit (RN-BKO-010).
 */
final readonly class OperatorLogoutController
{
    public function __construct(private LogOutOperator $logOut) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $this->logOut->handle($request->ip());

        return new RedirectResponse(Filament::getLoginUrl() ?? '/');
    }
}

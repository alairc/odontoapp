<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use OdontoApp\Backoffice\Infrastructure\Auth\LaravelOperatorSession;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountsPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\CreateAccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\ChangeProvisionalPasswordPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\EnrollAuthenticatorPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Home;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicePage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicesPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\OperatorLogin;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans\CreatePlanPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans\PlanChangesPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans\PlanPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans\PlansPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\SecondFactorChallenge;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Signups\SignupPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Signups\SignupsPage;
use OdontoApp\Backoffice\Interfaces\Http\Middleware\RenewBackofficeSession;
use OdontoApp\Backoffice\Interfaces\Http\Middleware\RestrictToAllowedIps;

/**
 * The backoffice panel (ADR-0016 §1, §6): its own host, guard and session; no
 * registration, password reset, profile nor Resources. The IP check and the
 * authentication are persistent, so Livewire updates pass through them too.
 */
final class BackofficePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('backoffice')
            ->default()
            ->domain((string) config('backoffice.domain'))
            ->path('')
            ->brandName('OdontoApp · Backoffice')
            ->colors(['primary' => Color::Teal])
            ->authGuard(LaravelOperatorSession::GUARD)
            ->login(OperatorLogin::class)
            ->pages([Home::class, AccountsPage::class, CreateAccountPage::class, AccountPage::class, SignupsPage::class, SignupPage::class, PlansPage::class, CreatePlanPage::class, PlanPage::class, InvoicesPage::class, InvoicePage::class, PlanChangesPage::class])
            ->routes(static function (): void {
                Route::name('auth.')->group(static function (): void {
                    Route::get('entrar/senha', ChangeProvisionalPasswordPage::class)->name('change-password');
                    Route::get('entrar/autenticador', EnrollAuthenticatorPage::class)->name('enroll-authenticator');
                    Route::get('entrar/codigo', SecondFactorChallenge::class)->name('second-factor');
                });
            })
            ->middleware([
                RestrictToAllowedIps::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
                RenewBackofficeSession::class,
            ], isPersistent: true);
    }
}

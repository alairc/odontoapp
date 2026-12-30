<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ShowSubscriptionStatus;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Subscriptions\Application\Port\AccountStandings;
use OdontoApp\Subscriptions\Domain\Account\AccountStanding;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructionsRepository;

/**
 * The situation of the account for the screens (RN-ASS-062): every user learns
 * whether it is blocked; the overdue invoice and how to pay go only to the
 * titular and to who has reports.financial (RN-ASS-060, RN-ASS-063); the trial,
 * only to the titular (RN-ASS-042).
 *
 * @phpstan-type OverdueData array{due_on: string, days_overdue: int, regularize_by: string}
 * @phpstan-type StatusData array{status: string, trial: array{ends_on: string, days_left: int}|null, overdue: OverdueData|null, sees_invoices: bool, payment_instructions: string|null, support_email: string|null}
 */
#[NoPermissionRequired(reason: 'Every user learns the situation of the account; the financial part is checked here (RN-ASS-063).')]
final readonly class ShowSubscriptionStatus
{
    /** @param  string|null  $supportEmail  null until the platform has one */
    public function __construct(
        private AccountStandings $standings,
        private PaymentInstructionsRepository $instructions,
        private Authorizer $authorizer,
        private ?string $supportEmail,
    ) {}

    /**
     * @return StatusData
     */
    public function handle(Actor $actor): array
    {
        $standing = $this->standings->current();
        $seesInvoices = $this->seesInvoices($actor);
        $overdue = $seesInvoices ? self::overdue($standing) : null;
        $daysLeft = $standing->trialDaysLeft();

        return [
            'status' => $standing->state()->value,
            'trial' => ! $actor->titular || $standing->trialEndsOn === null || $daysLeft === null ? null : [
                'ends_on' => $standing->trialEndsOn->format('Y-m-d'),
                'days_left' => $daysLeft,
            ],
            'overdue' => $overdue,
            'sees_invoices' => $seesInvoices,
            'payment_instructions' => $overdue === null ? null : $this->instructions->current()?->text,
            'support_email' => $this->supportEmail,
        ];
    }

    private function seesInvoices(Actor $actor): bool
    {
        try {
            $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL));

            return true;
        } catch (DomainException $error) {
            return $error->kind === ErrorKind::NotAllowed ? false : throw $error;
        }
    }

    /** @return OverdueData|null */
    private static function overdue(AccountStanding $standing): ?array
    {
        $regularizeBy = $standing->regularizeBy();

        return $standing->oldestDueOn === null || $regularizeBy === null ? null : [
            'due_on' => $standing->oldestDueOn->format('Y-m-d'),
            'days_overdue' => (int) $standing->oldestDueOn->diff($standing->today)->days,
            'regularize_by' => $regularizeBy->format('Y-m-d'),
        ];
    }
}

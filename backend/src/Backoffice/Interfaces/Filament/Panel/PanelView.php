<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Panel;

use DateTimeImmutable;
use Filament\Actions\Action;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use OdontoApp\Backoffice\Application\Panel\PanelAccount;
use OdontoApp\Backoffice\Application\Panel\PanelNumbers;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicePage;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanView;
use OdontoApp\Subscriptions\Contracts\Accounts\ExpectedRevenue;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupQueue;

/** How the panel shows its numbers and lists, in pt-BR (RN-BKO-030). */
final class PanelView
{
    private const array MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public static function money(int $cents): string
    {
        return 'R$ '.PlanView::amount($cents);
    }

    public static function month(DateTimeImmutable $month): string
    {
        return self::MONTHS[(int) $month->format('n') - 1];
    }

    /** The colour of a number: grey while nothing waits. */
    public static function alert(int $waiting, string $color): string
    {
        return $waiting === 0 ? 'gray' : $color;
    }

    public static function lateSignups(SignupQueue $signups): string
    {
        return $signups->late === 0 ? 'Nenhum esperando há mais de 20 dias' : "{$signups->late} esperando há mais de 20 dias";
    }

    public static function endingTrials(int $total): string
    {
        return match ($total) {
            0 => 'Nenhuma termina em 7 dias',
            1 => '1 termina em até 7 dias',
            default => "{$total} terminam em até 7 dias",
        };
    }

    public static function revenue(ExpectedRevenue $revenue): string
    {
        return 'Pago '.self::money($revenue->paidCents).' · em aberto '.self::money($revenue->openCents).' · a emitir '.self::money($revenue->toIssueCents);
    }

    /** @return list<Component> */
    public static function trialLines(PanelNumbers $panel): array
    {
        return self::accounts($panel->endingTrials, $panel->endingTrialsTotal, static fn (PanelAccount $account): string => match ($account->days) {
            0 => 'termina hoje',
            1 => 'termina amanhã',
            default => "termina em {$account->days} dias, em {$account->day->format('d/m/Y')}",
        });
    }

    /** @return list<Component> */
    public static function delinquentLines(PanelNumbers $panel): array
    {
        return self::accounts($panel->delinquent, $panel->delinquentTotal, static fn (PanelAccount $account): string => 'bloqueada há '
            .($account->days === 1 ? '1 dia' : "{$account->days} dias").", desde {$account->day->format('d/m/Y')}");
    }

    /** @return list<Component> */
    public static function graceLines(PanelNumbers $panel): array
    {
        $lines = array_map(static fn (InvoiceRecord $invoice): Component => self::line(
            'invoice-'.$invoice->number,
            ($panel->accountNames[$invoice->clinicId->value] ?? '—')." · fatura nº {$invoice->number} · ".self::money($invoice->amountCents())
                ." · venceu em {$invoice->dueOn->format('d/m/Y')}, carência até {$invoice->graceEndsOn->format('d/m/Y')}",
            InvoicePage::getUrl(['invoiceId' => $invoice->invoiceId->value]),
        ), $panel->inGrace->invoices);

        return [...$lines, ...self::rest(count($lines), $panel->inGrace->total)];
    }

    /**
     * @param  list<PanelAccount>  $accounts
     * @param  callable(PanelAccount): string  $tell
     * @return list<Component>
     */
    private static function accounts(array $accounts, int $total, callable $tell): array
    {
        $lines = array_map(static fn (PanelAccount $account): Component => self::line(
            'account-'.$account->clinicId,
            "{$account->tradeName} · ".$tell($account),
            AccountPage::getUrl(['clinicId' => $account->clinicId]),
        ), $accounts);

        return [...$lines, ...self::rest(count($lines), $total)];
    }

    private static function line(string $name, string $text, string $url): Component
    {
        return Actions::make([Action::make($name)->label($text)->link()->url($url)]);
    }

    /** @return list<Component> */
    private static function rest(int $shown, int $total): array
    {
        return $total > $shown ? [Text::make('E mais '.($total - $shown).'.')] : [];
    }
}

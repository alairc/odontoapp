<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Widgets\StatsOverviewWidget\Stat;
use OdontoApp\Backoffice\Application\Panel\ViewPanel;
use OdontoApp\Backoffice\Application\Session\GetCurrentOperator;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountsPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicesPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Signups\SignupsPage;
use OdontoApp\Backoffice\Interfaces\Filament\Panel\PanelView;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituationRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;

/** The panel of the backoffice (RN-BKO-030): the numbers, each one a way to its list, and who needs attention. */
final class Home extends Page
{
    protected static ?string $slug = '/';

    protected static ?string $navigationLabel = 'Início';

    public string $operatorName = '';

    public int $recoveryCodesLeft = 0;

    public function mount(GetCurrentOperator $current): void
    {
        $operator = $current->handle();
        $this->operatorName = $operator === null ? '' : $operator->name;
        $this->recoveryCodesLeft = $operator === null ? 0 : $operator->recoveryCodesLeft;
    }

    public function getTitle(): string
    {
        return 'Início';
    }

    public function content(Schema $schema): Schema
    {
        $panel = app(ViewPanel::class)->handle();

        return $schema->components([
            Text::make("Olá, {$this->operatorName}."),
            Grid::make(['default' => 1, 'md' => 2, 'xl' => 5])->schema([
                Stat::make('Cadastros em análise', (string) $panel->signups->total)
                    ->description(PanelView::lateSignups($panel->signups))
                    ->color(PanelView::alert($panel->signups->late, 'danger'))
                    ->url(SignupsPage::getUrl()),
                Stat::make('Contas em teste', (string) $panel->trials)
                    ->description(PanelView::endingTrials($panel->endingTrialsTotal))
                    ->color(PanelView::alert($panel->endingTrialsTotal, 'warning'))
                    ->url(AccountsPage::getUrl(['situacao' => AccountSituationRecord::TRIAL])),
                Stat::make('Faturas em carência', (string) $panel->inGrace->total)
                    ->description('Vencidas, ainda sem bloqueio')
                    ->color(PanelView::alert($panel->inGrace->total, 'warning'))
                    ->url(InvoicesPage::getUrl(['situacao' => InvoiceRecord::IN_GRACE])),
                Stat::make('Contas inadimplentes', (string) $panel->delinquentTotal)
                    ->description('Com o acesso bloqueado')
                    ->color(PanelView::alert($panel->delinquentTotal, 'danger'))
                    ->url(AccountsPage::getUrl(['situacao' => AccountSituationRecord::DELINQUENT])),
                Stat::make('Receita prevista de '.PanelView::month($panel->revenue->month), PanelView::money($panel->revenue->totalCents()))
                    ->description(PanelView::revenue($panel->revenue)),
            ]),
            self::section('Testes que terminam em até '.ViewPanel::TRIAL_ENDING_DAYS.' dias', PanelView::trialLines($panel), 'Nenhum teste termina nos próximos dias.'),
            self::section('Faturas em carência', PanelView::graceLines($panel), 'Nenhuma fatura em carência.'),
            self::section('Contas inadimplentes', PanelView::delinquentLines($panel), 'Nenhuma conta inadimplente.'),
            Text::make("Códigos de recuperação ainda não usados: {$this->recoveryCodesLeft}."),
        ]);
    }

    /** @param  list<Component>  $lines */
    private static function section(string $heading, array $lines, string $empty): Section
    {
        return Section::make($heading)->schema($lines === [] ? [Text::make($empty)] : $lines);
    }
}

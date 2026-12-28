<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Contracts;

/**
 * The permissions Reporting owns (PRD-001 §2.3), as plain data, like
 * Receivables\Contracts\Permissions. They left IdentityAccess's planned list
 * with the same keys and meaning (T-079, RN-IAM-030). reports.financial is
 * shown under "Financeiro".
 */
final class Permissions
{
    public const string REPORTS_FINANCIAL = 'reports.financial';

    public const string REPORTS_VIEW = 'reports.view';

    /**
     * Key, area shown on screen and description, in the order of the screen.
     *
     * @return list<array{key: string, area: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            ['key' => self::REPORTS_FINANCIAL, 'area' => 'Financeiro', 'description' => 'Indicadores financeiros do painel e relatórios de inadimplentes e de recebimentos'],
            ['key' => self::REPORTS_VIEW, 'area' => 'Relatórios', 'description' => 'Relatórios de pacientes (aniversariantes, retorno, atendidos)'],
        ];
    }
}

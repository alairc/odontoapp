<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Plans;

use OdontoApp\Subscriptions\Contracts\Accounts\PlanRecord;

/** How the backoffice screens show a plan: price, period and limits in pt-BR. */
final class PlanView
{
    /** 123456 => "1.234,56" */
    public static function amount(int $cents): string
    {
        return number_format(intdiv($cents, 100), 0, ',', '.').','.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function price(int $cents, string $period): string
    {
        return $cents === 0 ? 'Cortesia, sem fatura' : 'R$ '.self::amount($cents).($period === 'yearly' ? ' por ano' : ' por mês');
    }

    public static function limits(?int $professionals, ?int $users, ?int $examStorageGb): string
    {
        return implode(' · ', [
            'Dentistas: '.self::limit($professionals),
            'Usuários: '.self::limit($users),
            'Exames: '.self::limit($examStorageGb).($examStorageGb === null ? '' : ' GB'),
        ]);
    }

    /** "Essencial · R$ 199,90 por mês", for choosing a plan. */
    public static function option(PlanRecord $record): string
    {
        return $record->plan->name.' · '.self::price((int) $record->plan->priceCents, $record->plan->billingPeriod);
    }

    private static function limit(?int $limit): string
    {
        return $limit === null ? 'ilimitado' : number_format($limit, 0, ',', '.');
    }
}

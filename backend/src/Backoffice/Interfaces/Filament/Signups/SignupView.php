<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Signups;

use OdontoApp\Subscriptions\Contracts\Accounts\SignupRecord;

/** The labels of a sign-up on the backoffice screens. */
final class SignupView
{
    /** @return list<string> */
    public static function alerts(SignupRecord $signup): array
    {
        return array_map(static fn (string $alert): string => match ($alert) {
            SignupRecord::DISPOSABLE_EMAIL => 'E-mail descartável',
            SignupRecord::DOCUMENT_IN_USE => 'CPF ou CNPJ já tem conta',
            SignupRecord::EMAIL_IN_USE => 'E-mail do titular já tem usuário',
            SignupRecord::TRIAL_USED => 'Já usou o período de teste',
            SignupRecord::PLAN_INACTIVE => 'Plano pedido foi desativado',
            default => $alert,
        }, $signup->alerts);
    }

    public static function waiting(int $days): string
    {
        return match ($days) {
            0 => 'Hoje',
            1 => '1 dia',
            default => "{$days} dias",
        };
    }
}

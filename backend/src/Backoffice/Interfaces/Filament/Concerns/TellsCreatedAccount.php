<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Concerns;

use Filament\Notifications\Notification;
use OdontoApp\Backoffice\Application\Accounts\CreatedAccount;

/** The notices after an account was created: what worked, and what is left to do on its page (Q4). */
trait TellsCreatedAccount
{
    protected static function tellCreated(CreatedAccount $created, string $done): void
    {
        if ($created->invitationFailure === null && $created->emailed) {
            Notification::make()->title("{$done} O convite foi enviado ao titular.")->success()->send();
        } else {
            Notification::make()
                ->title(rtrim($done, '.').', mas o convite do titular não foi enviado.')
                ->body(trim("{$created->invitationFailure?->getMessage()} Use \"Reenviar convite\" na conta."))
                ->warning()
                ->persistent()
                ->send();
        }

        if ($created->planFailure !== null) {
            Notification::make()
                ->title('A conta ficou sem plano.')
                ->body("{$created->planFailure->getMessage()} Use \"Definir plano\" na conta.")
                ->warning()
                ->persistent()
                ->send();
        }
    }
}

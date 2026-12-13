<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Console;

use Illuminate\Console\Command;
use OdontoApp\Backoffice\Application\Operators\ResetOperatorSecondFactor;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Clears the authenticator of an operator who lost it and the recovery codes,
 * only here, on the server (RN-BKO-014):
 * `make backoffice-operator-reset-2fa c="--email=… --reason=…"`.
 */
final class ResetSecondFactorCommand extends Command
{
    /** @var string */
    protected $signature = 'backoffice:operator-reset-2fa
        {--email= : e-mail do operador}
        {--reason= : motivo, para a auditoria}';

    /** @var string */
    protected $description = 'Redefine o 2FA de um operador do backoffice (RN-BKO-014)';

    public function handle(ResetOperatorSecondFactor $reset): int
    {
        try {
            $reset->handle((string) $this->option('email'), (string) $this->option('reason'));
        } catch (DomainException $error) {
            $this->error(ErrorReport::of($error));

            return self::FAILURE;
        }

        $this->info('Autenticador redefinido. No próximo acesso, o operador cadastra um novo.');

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Console;

use Illuminate\Console\Command;
use OdontoApp\Backoffice\Application\Operators\CreateOperator;
use OdontoApp\Backoffice\Application\Operators\DeactivateOperator;
use OdontoApp\Backoffice\Application\Operators\ProvisionalPassword;
use OdontoApp\Backoffice\Application\Operators\ResetOperatorPassword;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Operators are created, deactivated and get a new password only here, on the
 * server (RN-BKO-008): `make backoffice-operator c="create --email=… --name=…"`.
 * There is no route for it (CA-BKO-007).
 */
final class OperatorCommand extends Command
{
    /** @var string */
    protected $signature = 'backoffice:operator
        {action : create, deactivate ou reset-password}
        {--email= : e-mail do operador}
        {--name= : nome (só em create)}
        {--reason= : motivo, para a auditoria (deactivate e reset-password)}';

    /** @var string */
    protected $description = 'Cria, desativa ou redefine a senha de um operador do backoffice (RN-BKO-008)';

    public function handle(): int
    {
        $email = (string) $this->option('email');
        $reason = (string) $this->option('reason');

        try {
            return match ((string) $this->argument('action')) {
                'create' => $this->showProvisional('Operador criado.', app(CreateOperator::class)->handle($email, (string) $this->option('name'))),
                'deactivate' => $this->done(static fn () => app(DeactivateOperator::class)->handle($email, $reason), 'Operador desativado.'),
                'reset-password' => $this->showProvisional('Senha redefinida.', app(ResetOperatorPassword::class)->handle($email, $reason)),
                default => $this->refuse('Ação desconhecida: use create, deactivate ou reset-password.'),
            };
        } catch (DomainException $error) {
            return $this->refuse(ErrorReport::of($error));
        }
    }

    private function showProvisional(string $message, ProvisionalPassword $provisional): int
    {
        $this->info($message);
        $this->line("Senha provisória (mostrada só agora): {$provisional->value}");
        $this->line('No primeiro acesso, o operador troca a senha e cadastra o autenticador.');

        return self::SUCCESS;
    }

    /**
     * @param  callable(): void  $useCase
     */
    private function done(callable $useCase, string $message): int
    {
        $useCase();
        $this->info($message);

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}

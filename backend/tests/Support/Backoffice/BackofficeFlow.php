<?php

declare(strict_types=1);

namespace Tests\Support\Backoffice;

use Illuminate\Support\Facades\DB;
use OdontoApp\Backoffice\Application\Login\BeginAuthenticatorEnrollment;
use OdontoApp\Backoffice\Application\Login\ChangeProvisionalPassword;
use OdontoApp\Backoffice\Application\Login\ConfirmAuthenticatorEnrollment;
use OdontoApp\Backoffice\Application\Login\StartOperatorLogin;
use OdontoApp\Backoffice\Application\Operators\CreateOperator;
use OdontoApp\Backoffice\Domain\Totp;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use RuntimeException;

/**
 * An operator taken through the real use cases, with fictitious data: created by
 * command, then the first access (password, authenticator).
 */
final class BackofficeFlow
{
    public const string EMAIL = 'helena.operacao@odontoapp.example';

    public const string NAME = 'Helena Prado';

    public const string PASSWORD = 'Backoffice#Seguro2026';

    public const string IP = '127.0.0.1';

    /** Creates the operator; returns the provisional password. */
    public static function create(string $email = self::EMAIL): string
    {
        return app(CreateOperator::class)->handle($email, self::NAME)->value;
    }

    /**
     * Creates the operator and completes the first access, which logs them in.
     *
     * @return array{secret: TotpSecret, recovery: list<string>}
     */
    public static function enrolled(string $email = self::EMAIL): array
    {
        $provisional = self::create($email);
        app(StartOperatorLogin::class)->handle($email, $provisional, self::IP);
        app(ChangeProvisionalPassword::class)->handle(self::PASSWORD, self::PASSWORD, self::IP);
        $secret = TotpSecret::fromBase32(app(BeginAuthenticatorEnrollment::class)->handle()->secret);
        $recovery = app(ConfirmAuthenticatorEnrollment::class)->handle(self::code($secret), self::IP);

        return ['secret' => $secret, 'recovery' => $recovery];
    }

    /** The code the authenticator shows now. */
    public static function code(TotpSecret $secret): string
    {
        return Totp::codeAt($secret, Totp::step(app(Clock::class)->now()));
    }

    /**
     * The backoffice audit, oldest first, as [action, actor, reason]. Entries
     * of one instant keep the order of insertion: the table is append only, so
     * the physical order (ctid) is that order.
     *
     * @return list<array{string, string, ?string}>
     */
    public static function audit(): array
    {
        return array_map(
            static fn (object $row): array => [$row->action, $row->actor, $row->reason],
            DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->orderBy('occurred_at')->orderByRaw('ctid')->get()->all(),
        );
    }

    /**
     * The login attempts, oldest first, as [email, outcome, ip, has operator].
     *
     * @return list<array{string, string, string, bool}>
     */
    public static function attempts(): array
    {
        return array_map(
            static fn (object $row): array => [$row->email, $row->outcome, $row->ip, $row->operator_id !== null],
            DB::connection('pgsql_backoffice')->table('backoffice.login_attempts')->orderBy('attempted_at')->orderByRaw('ctid')->get()->all(),
        );
    }

    /** @return array{string, string, ?string}|null the last audit entry */
    public static function lastAudit(): ?array
    {
        $audit = self::audit();

        return $audit === [] ? null : $audit[count($audit) - 1];
    }

    /** @return array{string, string, string, bool}|null the last login attempt */
    public static function lastAttempt(): ?array
    {
        $attempts = self::attempts();

        return $attempts === [] ? null : $attempts[count($attempts) - 1];
    }

    /** The code of the domain error the call throws; fails when none. */
    public static function errorOf(callable $call): string
    {
        try {
            $call();
        } catch (DomainException $error) {
            return $error->errorCode;
        }

        throw new RuntimeException('Expected a DomainException.');
    }
}

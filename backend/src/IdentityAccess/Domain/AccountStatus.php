<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Reason;

/**
 * Situation of the account as the login sees it (RN-IAM-005). Subscriptions owns
 * it (PRD-009 §8); IdentityAccess only reads it through a port (ADR-0013 §4).
 */
enum AccountStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Delinquent = 'delinquent';
    case Refused = 'refused';
    case Suspended = 'suspended';
    case Closed = 'closed';

    /**
     * Active accounts log in normally; delinquent ones log in only to reach the
     * delinquency screen (RN-ASS-062). The others do not log in.
     */
    public function allowsLogin(): bool
    {
        return match ($this) {
            self::Active, self::Delinquent => true,
            self::Pending, self::Refused, self::Suspended, self::Closed => false,
        };
    }

    /** ACCOUNT_NOT_ACTIVE, with the situation in reasons[] (CA-IAM-006, CA-BKO-006). */
    public function refusal(): DomainException
    {
        $message = "Esta conta está {$this->label()}. Fale com o suporte do OdontoApp.";

        return DomainException::notAllowed('ACCOUNT_NOT_ACTIVE', $message, new Reason('ACCOUNT_STATUS', $message, ['status' => $this->value]));
    }

    /** Situation shown to whoever tries to log in, in pt-BR. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'aguardando aprovação',
            self::Active => 'ativa',
            self::Delinquent => 'com pagamento em atraso',
            self::Refused => 'recusada',
            self::Suspended => 'suspensa',
            self::Closed => 'encerrada',
        };
    }
}

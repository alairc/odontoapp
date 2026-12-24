<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Domain;

use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use OdontoApp\Backoffice\Domain\ValueObject\RecoveryCode;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use SensitiveParameter;

/**
 * A person of the OdontoApp team who operates the backoffice (PRD-008 §2). Never
 * a user of a clinic. Created, deactivated and reset only by command (RN-BKO-008,
 * RN-BKO-014).
 *
 * - Access needs the password and then a second factor (RN-BKO-009); a new or
 *   reset operator first changes the provisional password and registers the
 *   authenticator (RN-BKO-011).
 * - Five failures in a row, of password or of code, lock the operator for
 *   15 minutes (RN-BKO-006, RN-BKO-013); a completed login clears the count.
 * - Sensitive actions need a second factor from the last 15 minutes (RN-BKO-016).
 *
 * The TOTP secret is held encrypted (RN-BKO-015): the application decrypts it
 * and hands the plain secret in only to check a code.
 */
final class Operator extends AggregateRoot
{
    public const int MAX_FAILURES = 5;

    public const int LOCK_MINUTES = 15;

    public const int STEP_UP_MINUTES = 15;

    /**
     * @param  list<string>  $recoveryCodeHashes  hashes of the unused recovery codes
     */
    private function __construct(
        private readonly Uuid $id,
        private readonly Email $email,
        private readonly PersonName $name,
        private OperatorStatus $status,
        private OperatorPasswordHash $passwordHash,
        private bool $mustChangePassword,
        private ?string $encryptedTotpSecret,
        private ?DateTimeImmutable $totpConfirmedAt,
        private ?int $lastTotpStep,
        private array $recoveryCodeHashes,
        private int $failedAttempts,
        private ?DateTimeImmutable $lockedUntil,
        private ?DateTimeImmutable $lastSecondFactorAt,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {}

    /** A new operator, with a provisional password and no authenticator yet (RN-BKO-008, RN-BKO-011). */
    public static function create(Uuid $id, Email $email, PersonName $name, OperatorPasswordHash $provisional, DateTimeImmutable $now): self
    {
        return new self($id, $email, $name, OperatorStatus::Active, $provisional, true, null, null, null, [], 0, null, null, $now, $now);
    }

    /**
     * Rebuilds a stored operator (repository only).
     *
     * @param  list<string>  $recoveryCodeHashes
     */
    public static function restore(
        Uuid $id,
        Email $email,
        PersonName $name,
        OperatorStatus $status,
        OperatorPasswordHash $passwordHash,
        bool $mustChangePassword,
        ?string $encryptedTotpSecret,
        ?DateTimeImmutable $totpConfirmedAt,
        ?int $lastTotpStep,
        array $recoveryCodeHashes,
        int $failedAttempts,
        ?DateTimeImmutable $lockedUntil,
        ?DateTimeImmutable $lastSecondFactorAt,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        int $version,
    ): self {
        $operator = new self($id, $email, $name, $status, $passwordHash, $mustChangePassword, $encryptedTotpSecret, $totpConfirmedAt, $lastTotpStep, $recoveryCodeHashes, $failedAttempts, $lockedUntil, $lastSecondFactorAt, $createdAt, $updatedAt);
        $operator->restoreVersion($version);

        return $operator;
    }

    /**
     * Refuses any attempt while locked, even with the right password (CA-BKO-005).
     *
     * @throws DomainException OPERATOR_LOCKED
     */
    public function assertNotLocked(DateTimeImmutable $now): void
    {
        if ($this->isLocked($now)) {
            /** @var DateTimeImmutable $until */
            $until = $this->lockedUntil;
            $minutes = max(1, (int) ceil(($until->getTimestamp() - $now->getTimestamp()) / 60));

            throw DomainException::notAllowed('OPERATOR_LOCKED', "Acesso bloqueado por excesso de tentativas. Tente de novo em {$minutes} min.");
        }
    }

    public function isLocked(DateTimeImmutable $now): bool
    {
        return $this->lockedUntil !== null && $now < $this->lockedUntil;
    }

    /** A wrong password or code (RN-BKO-006, RN-BKO-013): the fifth in a row locks for 15 minutes. */
    public function recordFailure(DateTimeImmutable $now): void
    {
        if ($this->lockedUntil !== null && $now >= $this->lockedUntil) {
            $this->lockedUntil = null;
            $this->failedAttempts = 0;
        }

        $this->failedAttempts++;

        if ($this->failedAttempts >= self::MAX_FAILURES) {
            $this->lockedUntil = $now->add(new DateInterval('PT'.self::LOCK_MINUTES.'M'));
            $this->failedAttempts = 0;
        }

        $this->updatedAt = $now;
    }

    public function isActive(): bool
    {
        return $this->status === OperatorStatus::Active;
    }

    /** What the operator must do after a right password (RN-BKO-011). */
    public function nextStep(): OnboardingStep
    {
        return match (true) {
            $this->mustChangePassword => OnboardingStep::ChangePassword,
            $this->totpConfirmedAt === null => OnboardingStep::EnrollAuthenticator,
            default => OnboardingStep::EnterCode,
        };
    }

    /**
     * The provisional password is replaced before anything else (RN-BKO-011).
     *
     * @throws DomainException OPERATOR_PASSWORD_ALREADY_CHANGED when there is no provisional password
     */
    public function replaceProvisionalPassword(OperatorPasswordHash $hash, DateTimeImmutable $now): void
    {
        if (! $this->mustChangePassword) {
            throw DomainException::conflict('OPERATOR_PASSWORD_ALREADY_CHANGED', 'A senha provisória já foi trocada.');
        }

        $this->passwordHash = $hash;
        $this->mustChangePassword = false;
        $this->updatedAt = $now;
    }

    /**
     * Keeps the secret of an authenticator being registered; a new one replaces
     * it until a code confirms it (RN-BKO-011).
     *
     * @throws DomainException SECOND_FACTOR_ALREADY_ACTIVE once confirmed
     */
    public function beginEnrollment(string $encryptedSecret, DateTimeImmutable $now): void
    {
        $this->assertNotEnrolled();

        if (trim($encryptedSecret) === '') {
            throw new InvalidArgumentException('An encrypted secret cannot be empty.');
        }

        $this->encryptedTotpSecret = $encryptedSecret;
        $this->updatedAt = $now;
    }

    /**
     * Activates the second factor with a valid code of the secret being registered,
     * and keeps the hashes of the new recovery codes (RN-BKO-011, RN-BKO-012).
     * A wrong code counts as a failure.
     *
     * @param  list<RecoveryCode>  $recoveryCodes
     *
     * @throws DomainException SECOND_FACTOR_INVALID or SECOND_FACTOR_ALREADY_ACTIVE
     */
    public function confirmEnrollment(TotpSecret $secret, #[SensitiveParameter] string $code, array $recoveryCodes, DateTimeImmutable $now): void
    {
        $this->assertNotEnrolled();

        if ($this->mustChangePassword || $this->encryptedTotpSecret === null) {
            throw new InvalidArgumentException('Enrollment needs the password changed and a secret registered.');
        }

        if (count($recoveryCodes) !== RecoveryCode::COUNT) {
            throw new InvalidArgumentException('Enrollment issues exactly '.RecoveryCode::COUNT.' recovery codes.');
        }

        $step = Totp::match($secret, $code, $now, null) ?? $this->failSecondFactor($now);

        $this->totpConfirmedAt = $now;
        $this->recoveryCodeHashes = array_map(static fn (RecoveryCode $recovery): string => $recovery->hash(), $recoveryCodes);
        $this->secondFactorPassed($step, $now);
    }

    /**
     * Checks the code of the authenticator; a code already accepted, or older,
     * is refused (RN-BKO-013). A wrong code counts as a failure.
     *
     * @throws DomainException SECOND_FACTOR_INVALID
     */
    public function verifyCode(TotpSecret $secret, #[SensitiveParameter] string $code, DateTimeImmutable $now): void
    {
        $this->assertEnrolled();

        $step = Totp::match($secret, $code, $now, $this->lastTotpStep) ?? $this->failSecondFactor($now);

        $this->secondFactorPassed($step, $now);
    }

    /**
     * A recovery code works once (RN-BKO-012, CA-BKO-011). A wrong one counts as
     * a failure.
     *
     * @throws DomainException SECOND_FACTOR_INVALID
     */
    public function useRecoveryCode(#[SensitiveParameter] string $typed, DateTimeImmutable $now): void
    {
        $this->assertEnrolled();

        $hash = RecoveryCode::hashOf($typed);

        if (! in_array($hash, $this->recoveryCodeHashes, true)) {
            $this->failSecondFactor($now);
        }

        $this->recoveryCodeHashes = array_values(array_filter($this->recoveryCodeHashes, static fn (string $kept): bool => $kept !== $hash));
        $this->secondFactorPassed($this->lastTotpStep, $now);
    }

    /**
     * Sensitive actions need a second factor from the last 15 minutes, even with
     * the session open (RN-BKO-016).
     *
     * @throws DomainException STEP_UP_REQUIRED
     */
    public function assertRecentSecondFactor(DateTimeImmutable $now): void
    {
        $limit = $now->sub(new DateInterval('PT'.self::STEP_UP_MINUTES.'M'));

        if ($this->lastSecondFactorAt === null || $this->lastSecondFactorAt < $limit) {
            throw DomainException::notAllowed('STEP_UP_REQUIRED', 'Digite de novo o código do autenticador para confirmar esta ação.');
        }
    }

    /** By command only (RN-BKO-008). */
    public function deactivate(DateTimeImmutable $now): void
    {
        $this->status = OperatorStatus::Disabled;
        $this->updatedAt = $now;
    }

    /**
     * A new provisional password, by command only (RN-BKO-008): the operator
     * changes it at the next login, and the lock is lifted.
     */
    public function resetPassword(OperatorPasswordHash $provisional, DateTimeImmutable $now): void
    {
        $this->passwordHash = $provisional;
        $this->mustChangePassword = true;
        $this->failedAttempts = 0;
        $this->lockedUntil = null;
        $this->updatedAt = $now;
    }

    /**
     * After losing the authenticator and the recovery codes, by command only
     * (RN-BKO-014): the next login registers a new authenticator.
     */
    public function resetSecondFactor(DateTimeImmutable $now): void
    {
        $this->encryptedTotpSecret = null;
        $this->totpConfirmedAt = null;
        $this->lastTotpStep = null;
        $this->recoveryCodeHashes = [];
        $this->lastSecondFactorAt = null;
        $this->updatedAt = $now;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function email(): Email
    {
        return $this->email;
    }

    public function name(): PersonName
    {
        return $this->name;
    }

    public function status(): OperatorStatus
    {
        return $this->status;
    }

    public function passwordHash(): OperatorPasswordHash
    {
        return $this->passwordHash;
    }

    public function mustChangePassword(): bool
    {
        return $this->mustChangePassword;
    }

    public function encryptedTotpSecret(): ?string
    {
        return $this->encryptedTotpSecret;
    }

    public function totpConfirmedAt(): ?DateTimeImmutable
    {
        return $this->totpConfirmedAt;
    }

    public function lastTotpStep(): ?int
    {
        return $this->lastTotpStep;
    }

    /**
     * @return list<string>
     */
    public function recoveryCodeHashes(): array
    {
        return $this->recoveryCodeHashes;
    }

    public function failedAttempts(): int
    {
        return $this->failedAttempts;
    }

    public function lockedUntil(): ?DateTimeImmutable
    {
        return $this->lockedUntil;
    }

    public function lastSecondFactorAt(): ?DateTimeImmutable
    {
        return $this->lastSecondFactorAt;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function assertEnrolled(): void
    {
        if ($this->totpConfirmedAt === null || $this->encryptedTotpSecret === null) {
            throw new InvalidArgumentException('The operator has no active second factor.');
        }
    }

    private function assertNotEnrolled(): void
    {
        if ($this->totpConfirmedAt !== null) {
            throw DomainException::conflict('SECOND_FACTOR_ALREADY_ACTIVE', 'O autenticador já está ativo.');
        }
    }

    private function secondFactorPassed(?int $step, DateTimeImmutable $now): void
    {
        $this->lastTotpStep = $step;
        $this->lastSecondFactorAt = $now;
        $this->failedAttempts = 0;
        $this->lockedUntil = null;
        $this->updatedAt = $now;
    }

    /**
     * @throws DomainException SECOND_FACTOR_INVALID, always
     */
    private function failSecondFactor(DateTimeImmutable $now): never
    {
        $this->recordFailure($now);

        throw DomainException::businessRule('SECOND_FACTOR_INVALID', 'Código inválido ou já usado.');
    }
}

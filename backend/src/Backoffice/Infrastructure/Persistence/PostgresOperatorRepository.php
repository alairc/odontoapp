<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Persistence;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Backoffice\Domain\OperatorStatus;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** backoffice.operators on the backoffice connection (odonto_backoffice). */
final readonly class PostgresOperatorRepository implements OperatorRepository
{
    public const string TABLE = 'backoffice.operators';

    public function __construct(private BackofficeConnection $connection) {}

    public function add(Operator $operator): void
    {
        try {
            $this->query()->insert([
                'operator_id' => $operator->id()->value,
                'email' => $operator->email()->value,
                'name' => $operator->name()->value,
                'version' => 1,
                'created_at' => Timestamp::of($operator->createdAt()),
                ...$this->state($operator),
            ]);
        } catch (UniqueConstraintViolationException $error) {
            if (! str_contains($error->getMessage(), 'operators_email_unique')) {
                throw $error;
            }

            throw DomainException::conflict('OPERATOR_EMAIL_IN_USE', 'Já existe um operador com este e-mail.');
        }

        $operator->markPersisted();
    }

    public function save(Operator $operator): void
    {
        $updated = $this->query()
            ->where('operator_id', $operator->id()->value)
            ->where('version', $operator->version())
            ->update([...$this->state($operator), 'version' => $operator->version() + 1]);

        if ($updated !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        $operator->markPersisted();
    }

    public function get(Uuid $operatorId): Operator
    {
        $row = $this->query()->where('operator_id', $operatorId->value)->first();

        return $row === null
            ? throw DomainException::notFound('OPERATOR_NOT_FOUND', 'Operador não encontrado.')
            : self::restore($row);
    }

    public function findByEmail(Email $email): ?Operator
    {
        $row = $this->query()->where('email', $email->value)->first();

        return $row === null ? null : self::restore($row);
    }

    /**
     * @return array<string, mixed> the columns that change
     */
    private function state(Operator $operator): array
    {
        return [
            'status' => $operator->status()->value,
            'password_hash' => $operator->passwordHash()->value,
            'must_change_password' => $operator->mustChangePassword(),
            'totp_secret' => $operator->encryptedTotpSecret(),
            'totp_confirmed_at' => Timestamp::ofNullable($operator->totpConfirmedAt()),
            'last_totp_step' => $operator->lastTotpStep(),
            'recovery_code_hashes' => '{'.implode(',', $operator->recoveryCodeHashes()).'}',
            'failed_attempts' => $operator->failedAttempts(),
            'locked_until' => Timestamp::ofNullable($operator->lockedUntil()),
            'last_second_factor_at' => Timestamp::ofNullable($operator->lastSecondFactorAt()),
            'updated_at' => Timestamp::of($operator->updatedAt()),
        ];
    }

    private static function restore(stdClass $row): Operator
    {
        $hashes = trim((string) $row->recovery_code_hashes, '{}');

        return Operator::restore(
            new Uuid($row->operator_id),
            new Email($row->email),
            new PersonName($row->name),
            OperatorStatus::from($row->status),
            new OperatorPasswordHash($row->password_hash),
            (bool) $row->must_change_password,
            $row->totp_secret,
            Timestamp::parseNullable($row->totp_confirmed_at),
            $row->last_totp_step === null ? null : (int) $row->last_totp_step,
            $hashes === '' ? [] : explode(',', $hashes),
            (int) $row->failed_attempts,
            Timestamp::parseNullable($row->locked_until),
            Timestamp::parseNullable($row->last_second_factor_at),
            Timestamp::parse($row->created_at),
            Timestamp::parse($row->updated_at),
            (int) $row->version,
        );
    }

    private function query(): Builder
    {
        return $this->connection->get()->table(self::TABLE);
    }
}

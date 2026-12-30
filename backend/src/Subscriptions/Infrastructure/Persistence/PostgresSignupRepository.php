<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Phone;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Domain\Signup\AcceptedTerms;
use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupClinic;
use OdontoApp\Subscriptions\Domain\Signup\SignupContact;
use OdontoApp\Subscriptions\Domain\Signup\SignupRepository;
use OdontoApp\Subscriptions\Domain\Signup\SignupStatus;
use stdClass;

/**
 * subscriptions.signups. The site runs on odonto_app, which reads only through
 * the two functions of the migration; the decisions and the cleaning run on the
 * backoffice role.
 */
final readonly class PostgresSignupRepository implements SignupRepository
{
    public const string TABLE = 'subscriptions.signups';

    public function __construct(private DatabaseManager $db) {}

    public function add(Signup $signup): void
    {
        $this->db->connection()->table(self::TABLE)->insert([
            'signup_id' => $signup->id()->value,
            'plan_id' => $signup->planId()->value,
            'document' => $signup->clinic()->document,
            'clinic' => json_encode(get_object_vars($signup->clinic()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'titular_name' => $signup->titular()->name->value,
            'titular_email' => $signup->titular()->email->value,
            'titular_mobile' => $signup->titular()->mobile->value,
            'terms_version' => $signup->terms()->termsVersion,
            'privacy_version' => $signup->terms()->privacyVersion,
            'terms_accepted_at' => Timestamp::of($signup->terms()->acceptedAt),
            'terms_accepted_ip' => $signup->terms()->ip,
            'requested_at' => Timestamp::of($signup->requestedAt()),
            ...self::stateOfSite($signup),
        ]);

        $signup->markPersisted();
    }

    public function findUnconfirmed(Uuid $id): ?Signup
    {
        $row = $this->db->connection()->selectOne('select * from subscriptions.find_unconfirmed_signup(?::uuid)', [$id->value]);

        return $row instanceof stdClass ? self::restore($row) : null;
    }

    public function isTaken(string $document, string $email): bool
    {
        return (bool) $this->db->connection()->scalar('select subscriptions.signup_taken(?, ?)', [$document, $email]);
    }

    public function saveUnconfirmed(Signup $signup): void
    {
        try {
            $this->update($signup, self::stateOfSite($signup));
        } catch (UniqueConstraintViolationException) {
            throw Signup::notPossible();
        }
    }

    public function getPending(Uuid $id): Signup
    {
        $row = $this->db->connection()->table(self::TABLE)->where('signup_id', $id->value)->where('status', SignupStatus::Pending->value)->lockForUpdate()->first();

        return $row instanceof stdClass ? self::restore($row) : throw Signup::notFound();
    }

    public function saveDecision(Signup $signup): void
    {
        $this->update($signup, [
            'status' => $signup->status()->value,
            'decided_at' => Timestamp::ofNullable($signup->decidedAt()),
            'decided_by' => $signup->decidedBy()?->value,
            'rejection_reason' => $signup->rejectionReason(),
            'account_id' => $signup->accountId()?->value,
            'version' => $signup->version() + 1,
            'updated_at' => Timestamp::of($signup->updatedAt()),
        ]);
    }

    public function pendingConfirmedUntil(DateTimeImmutable $instant): array
    {
        /** @var list<string> $ids */
        $ids = $this->db->connection()->table(self::TABLE)
            ->where('status', SignupStatus::Pending->value)
            ->where('confirmed_at', '<=', Timestamp::of($instant))
            ->orderBy('confirmed_at')
            ->pluck('signup_id')
            ->all();

        return array_map(static fn (string $id): Uuid => new Uuid($id), $ids);
    }

    public function deleteUnconfirmedUntil(DateTimeImmutable $instant): int
    {
        return $this->db->connection()->table(self::TABLE)
            ->where('status', SignupStatus::Unconfirmed->value)
            ->where('requested_at', '<=', Timestamp::of($instant))
            ->delete();
    }

    public function eraseDecidedUntil(DateTimeImmutable $instant): int
    {
        return $this->db->connection()->table(self::TABLE)
            ->whereIn('status', [SignupStatus::Rejected->value, SignupStatus::Expired->value])
            ->where('decided_at', '<=', Timestamp::of($instant))
            ->whereNotNull('document')
            ->update(array_fill_keys(['document', 'clinic', 'titular_name', 'titular_email', 'titular_mobile', 'terms_accepted_ip'], null));
    }

    /**
     * What the site writes: the columns odonto_app may update.
     *
     * @return array<string, int|string|null>
     */
    private static function stateOfSite(Signup $signup): array
    {
        return [
            'status' => $signup->status()->value,
            'link_token_hash' => $signup->tokenHash(),
            'link_expires_at' => Timestamp::of($signup->linkExpiresAt()),
            'confirmed_at' => Timestamp::ofNullable($signup->confirmedAt()),
            'version' => $signup->version() + 1,
            'updated_at' => Timestamp::of($signup->updatedAt()),
        ];
    }

    /**
     * @param  array<string, int|string|null>  $row
     */
    private function update(Signup $signup, array $row): void
    {
        if ($this->db->connection()->table(self::TABLE)->where('signup_id', $signup->id()->value)->where('version', $signup->version())->update($row) !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        $signup->markPersisted();
    }

    private static function restore(stdClass $row): Signup
    {
        return Signup::restore(
            new Uuid($row->signup_id),
            new Uuid($row->plan_id),
            self::clinic($row->clinic),
            new SignupContact(new PersonName($row->titular_name), new Email($row->titular_email), new Phone($row->titular_mobile)),
            new AcceptedTerms($row->terms_version, $row->privacy_version, Timestamp::parse($row->terms_accepted_at), $row->terms_accepted_ip),
            SignupStatus::from($row->status),
            $row->link_token_hash,
            Timestamp::parse($row->link_expires_at),
            Timestamp::parse($row->requested_at),
            Timestamp::parseNullable($row->confirmed_at),
            Timestamp::parse($row->updated_at),
            $row->version,
        );
    }

    public static function clinic(string $json): SignupClinic
    {
        /** @var array{contractorType: string, legalName: string, document: string, municipalRegistration: ?string, tradeName: string, commercialPhone: string, fiscalAddress: array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}, commercialAddress: array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}, invoiceEmail: string, timeZone: string} $data */
        $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);

        return new SignupClinic(...$data);
    }
}

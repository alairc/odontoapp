<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Contracts\EmailNotices;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/** Writes on the connection of the request, so the notice commits with its cause (ADR-0012 §3). */
final readonly class PostgresEmailNotices implements EmailNotices
{
    public const string TABLE = 'notifications.email_notices';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    public function queue(EmailNotice $notice): void
    {
        // The unique key of the account makes a repeated notice a no-op (RN-NOT-004).
        $this->db->connection()->table(self::TABLE)->insertOrIgnore([
            ...self::row($notice, $this->clock),
            'clinic_id' => $this->tenant->clinicId()->value,
        ]);
    }

    /**
     * A notice waiting for its first attempt, with or without an account.
     *
     * @return array<string, int|string>
     */
    public static function row(EmailNotice $notice, Clock $clock): array
    {
        $now = Timestamp::of($clock->now());

        return [
            'notice_id' => Uuid::generate($clock)->value,
            'type' => $notice->type,
            'dedupe_key' => $notice->key,
            'recipient_email' => $notice->email,
            'recipient_name' => $notice->name,
            'subject' => $notice->subject,
            'body' => $notice->text,
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => $now,
            'next_attempt_at' => $now,
        ];
    }
}

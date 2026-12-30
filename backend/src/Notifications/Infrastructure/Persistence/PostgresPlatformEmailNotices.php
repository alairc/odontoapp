<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Contracts\PlatformEmailNotices;
use OdontoApp\Shared\Domain\Time\Clock;

/** Writes on the connection of the request, so the notice commits with its cause (ADR-0012 §3 and §9). */
final readonly class PostgresPlatformEmailNotices implements PlatformEmailNotices
{
    public const string TABLE = 'notifications.platform_email_notices';

    public function __construct(
        private DatabaseManager $db,
        private Clock $clock,
    ) {}

    public function queue(EmailNotice $notice): void
    {
        $this->db->connection()->table(self::TABLE)->insertOrIgnore(PostgresEmailNotices::row($notice, $this->clock));
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Infrastructure\Delivery;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Notifications\Domain\DeliverySchedule;
use OdontoApp\Notifications\Infrastructure\Persistence\PostgresEmailNotices;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Mail\PlainTextMail;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * Sends the notices that are due, of every account, and deletes the old ones
 * (RN-NOT-003, RN-NOT-005, ADR-0012). It crosses accounts, so it connects as
 * odonto_system and is listed in config/system-jobs.php (ADR-0004 §4).
 *
 * - One transaction per notice, with the row locked while it is sent: a crash in
 *   the middle leaves it waiting, and it goes again (at least once, RN-NOT-004).
 * - FOR UPDATE SKIP LOCKED: two runs at once take different notices.
 * - The text is erased as soon as the notice is sent or fails for good.
 */
final readonly class EmailDispatcher
{
    public const string CONNECTION = 'pgsql_system';

    /** Days a record is kept (RN-NOT-005). */
    private const int RETENTION_DAYS = 180;

    public function __construct(
        private DatabaseManager $db,
        private PlainTextMail $mail,
        private Clock $clock,
    ) {}

    /**
     * Stops at the first failure: the server is probably down, and waiting for a
     * timeout on each notice would hold the worker. The next run goes on.
     *
     * @return int notices sent
     */
    public function sendDue(int $limit): int
    {
        for ($sent = 0; $sent < $limit; $sent++) {
            if ($this->sendNext() !== true) {
                break;
            }
        }

        return $sent;
    }

    /** @return int records deleted */
    public function purge(): int
    {
        return $this->db->connection(self::CONNECTION)->table(PostgresEmailNotices::TABLE)
            ->where('status', '<>', 'pending')
            ->where('created_at', '<', Timestamp::of($this->clock->now()->modify('-'.self::RETENTION_DAYS.' days')))
            ->delete();
    }

    /** @return bool|null whether the next due notice was sent; null when none is due */
    private function sendNext(): ?bool
    {
        $connection = $this->db->connection(self::CONNECTION);

        return $connection->transaction(function () use ($connection): ?bool {
            /** @var object{notice_id: string, type: string, recipient_email: string, recipient_name: string, subject: string, body: string, attempts: int}|null $notice */
            $notice = $connection->table(PostgresEmailNotices::TABLE)
                ->where('status', 'pending')
                ->where('next_attempt_at', '<=', Timestamp::of($this->clock->now()))
                ->orderBy('next_attempt_at')
                ->orderBy('notice_id')
                ->lock('for update skip locked')
                ->first();

            if ($notice === null) {
                return null;
            }

            $sent = $this->mail->send($notice->type, $notice->recipient_email, $notice->recipient_name, $notice->subject, $notice->body);
            $now = $this->clock->now();
            $attempts = $notice->attempts + 1;
            $next = $sent ? null : DeliverySchedule::nextAttempt($attempts, $now);

            $connection->table(PostgresEmailNotices::TABLE)->where('notice_id', $notice->notice_id)->update($next !== null
                ? ['attempts' => $attempts, 'next_attempt_at' => Timestamp::of($next)]
                : [
                    'status' => $sent ? 'sent' : 'failed',
                    'attempts' => $attempts,
                    'next_attempt_at' => null,
                    'finished_at' => Timestamp::of($now),
                    'recipient_name' => null,
                    'subject' => null,
                    'body' => null,
                ]);

            return $sent;
        });
    }
}

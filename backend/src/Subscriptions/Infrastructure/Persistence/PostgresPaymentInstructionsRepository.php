<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructions;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructionsRepository;

/** subscriptions.payment_instructions: one row for the platform, on the backoffice role. */
final readonly class PostgresPaymentInstructionsRepository implements PaymentInstructionsRepository
{
    private const string TABLE = 'subscriptions.payment_instructions';

    public function __construct(private DatabaseManager $db, private Clock $clock) {}

    public function current(): ?PaymentInstructions
    {
        /** @var string|null $text */
        $text = $this->db->connection()->table(self::TABLE)->value('instructions');

        return $text === null ? null : new PaymentInstructions($text);
    }

    public function save(PaymentInstructions $instructions): void
    {
        $this->db->connection()->table(self::TABLE)->upsert(
            ['singleton' => true, 'instructions' => $instructions->text, 'updated_at' => Timestamp::of($this->clock->now())],
            ['singleton'],
        );
    }
}

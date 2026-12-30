<?php

declare(strict_types=1);

namespace Tests\Support\Mail;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/** The mail server of the test: takes the messages, or refuses them all while down. */
final class BrokenMailServer implements TransportInterface
{
    public bool $down = true;

    /** @var list<RawMessage> what it took */
    public array $taken = [];

    public int $attempts = 0;

    /** Replaces the default mailer of the application by this server, down. */
    public static function install(): self
    {
        $server = new self;
        app('mail.manager')->extend('broken', static fn (): self => $server);
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
        app()->forgetInstance('mailer');

        return $server;
    }

    public function send(RawMessage $message, mixed $envelope = null): ?SentMessage
    {
        $this->attempts++;

        if ($this->down) {
            throw new TransportException('Connection refused for maria.teles@sorriso.example');
        }

        $this->taken[] = $message;

        return null;
    }

    public function __toString(): string
    {
        return 'broken://test';
    }
}

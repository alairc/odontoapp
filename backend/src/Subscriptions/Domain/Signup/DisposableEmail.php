<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Signup;

use OdontoApp\Shared\Domain\ValueObject\Email;

/**
 * E-mails of services that give a mailbox for a few minutes (RN-ASS-030). Only
 * an alert to the operator, never a refusal: the list is short and never complete.
 */
final class DisposableEmail
{
    private const array DOMAINS = [
        '10minutemail.com', '33mail.com', 'burnermail.io', 'discard.email', 'dispostable.com', 'emailondeck.com',
        'fakeinbox.com', 'getnada.com', 'grr.la', 'guerrillamail.com', 'guerrillamail.info', 'mail-temp.com', 'mail.tm',
        'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailnesia.com', 'minuteinbox.com', 'mohmal.com', 'moakt.com',
        'sharklasers.com', 'spam4.me', 'temp-mail.org', 'tempail.com', 'tempmail.com', 'tempmail.net', 'tempmailo.com',
        'throwawaymail.com', 'trashmail.com', 'yopmail.com', 'yopmail.fr',
    ];

    /** The domain itself or a subdomain of it. */
    public static function matches(Email $email): bool
    {
        $domain = substr((string) strrchr($email->value, '@'), 1);

        foreach (self::DOMAINS as $disposable) {
            if ($domain === $disposable || str_ends_with($domain, ".{$disposable}")) {
                return true;
            }
        }

        return false;
    }
}

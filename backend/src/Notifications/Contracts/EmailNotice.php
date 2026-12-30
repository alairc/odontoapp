<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Contracts;

use InvalidArgumentException;

/**
 * An e-mail without secrets, in plain text (RN-NOT-001, RN-NOT-007). The key
 * names the fact it tells, such as "invoice-issued:<id>", and is unique in the account
 * (RN-NOT-004).
 */
final readonly class EmailNotice
{
    public function __construct(
        public string $type,
        public string $key,
        public string $email,
        public string $name,
        public string $subject,
        public string $text,
    ) {
        if (preg_match('/^[a-z][a-z_]*\.[a-z][a-z_]*$/D', $type) !== 1) {
            throw new InvalidArgumentException("Invalid notice type: {$type}. Use module.what_happened.");
        }

        foreach (['key' => $key, 'email' => $email, 'subject' => $subject, 'text' => $text] as $field => $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException("A notice needs its {$field}.");
            }
        }
    }
}

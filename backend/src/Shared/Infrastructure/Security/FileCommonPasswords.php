<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Security;

use OdontoApp\Shared\Application\Security\CommonPasswords;
use RuntimeException;
use SensitiveParameter;

/**
 * A local list of common leaked passwords (RN-IAM-012, RN-BKO-005), versioned with the code.
 * Local on purpose: no third-party call with anything derived from the password.
 */
final class FileCommonPasswords implements CommonPasswords
{
    public const string DEFAULT_FILE = __DIR__.'/common-passwords.txt';

    /** @var array<string, true>|null */
    private ?array $passwords = null;

    public function __construct(private readonly string $file = self::DEFAULT_FILE) {}

    public function contains(#[SensitiveParameter] string $password): bool
    {
        return isset($this->passwords()[mb_strtolower($password)]);
    }

    /**
     * @return array<string, true>
     */
    private function passwords(): array
    {
        if ($this->passwords !== null) {
            return $this->passwords;
        }

        $lines = is_file($this->file) ? file($this->file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;

        if ($lines === false) {
            throw new RuntimeException("Common password list not found: {$this->file}");
        }

        $this->passwords = [];
        foreach ($lines as $line) {
            $line = trim($line);

            if ($line !== '' && ! str_starts_with($line, '#')) {
                $this->passwords[mb_strtolower($line)] = true;
            }
        }

        return $this->passwords;
    }
}

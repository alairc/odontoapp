<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Storage;

use InvalidArgumentException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Temporary links to read a stored file (RN-PRO-030, ADR-0017 §2). The
 * application signs `<resource>|<expires>` with HMAC-SHA256 and checks the
 * signature and the expiry itself, with the Clock: nothing depends on the S3
 * provider signing URLs, and the download stays on the app's own origin (CSP).
 */
final readonly class SignedLinks
{
    /** Validity of a link, in seconds (RN-PRO-030: 5 minutes). */
    public const int TTL_SECONDS = 300;

    public function __construct(
        #[\SensitiveParameter] private string $key,
        private Clock $clock,
    ) {
        if (strlen($key) < 32) {
            throw new InvalidArgumentException('The link signing key needs at least 32 bytes.');
        }
    }

    /** Signs a link to the resource (e.g. "exam-files/<id>"), valid for 5 minutes from now. */
    public function sign(string $resource): SignedLink
    {
        $expires = $this->clock->now()->getTimestamp() + self::TTL_SECONDS;

        return new SignedLink($expires, $this->signature($resource, $expires));
    }

    /**
     * True only for the signature of this resource and this expiry, not yet
     * expired. Every input comes straight from the query string.
     */
    public function verify(string $resource, string $expires, string $signature): bool
    {
        if (preg_match('/^[1-9][0-9]{0,11}$/', $expires) !== 1) {
            return false;
        }

        $expiresAt = (int) $expires;

        return hash_equals($this->signature($resource, $expiresAt), $signature)
            && $this->clock->now()->getTimestamp() <= $expiresAt;
    }

    private function signature(string $resource, int $expires): string
    {
        return hash_hmac('sha256', "{$resource}|{$expires}", $this->key);
    }
}

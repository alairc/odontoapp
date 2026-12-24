<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Security;

use DateInterval;
use DateTimeImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use InvalidArgumentException;
use OdontoApp\IdentityAccess\Application\Port\CaptchaChallenge;
use OdontoApp\IdentityAccess\Application\Port\CaptchaChallenges;
use OdontoApp\IdentityAccess\Domain\ProofOfWork;
use OdontoApp\Shared\Domain\Time\Clock;
use SensitiveParameter;

/**
 * Stateless, signed proof-of-work challenges (D-032):
 *
 *     v1.<nonce>.<expires unix>.<difficulty>.<HMAC-SHA256 of the rest>
 *
 * The server keeps nothing until a challenge is redeemed; then its nonce is
 * remembered until it expires, so a solved challenge works once.
 */
final readonly class HmacCaptchaChallenges implements CaptchaChallenges
{
    private const string VERSION = 'v1';

    private const string USED = 'identity:captcha-used:';

    public function __construct(
        #[SensitiveParameter] private string $key,
        private int $difficulty,
        private int $ttlSeconds,
        private Cache $cache,
        private Clock $clock,
    ) {
        if ($key === '') {
            throw new InvalidArgumentException('The captcha needs a signing key (APP_KEY).');
        }
    }

    public function issue(): CaptchaChallenge
    {
        $expiresAt = $this->clock->now()->add(new DateInterval("PT{$this->ttlSeconds}S"));
        $body = implode('.', [self::VERSION, bin2hex(random_bytes(16)), $expiresAt->format('U'), (string) $this->difficulty]);

        return new CaptchaChallenge("{$body}.{$this->sign($body)}", $this->difficulty, $expiresAt);
    }

    public function redeem(string $challenge, string $solution): bool
    {
        $parts = explode('.', $challenge);

        if (count($parts) !== 5 || $parts[0] !== self::VERSION) {
            return false;
        }

        [, $nonce, $expires, $difficulty, $signature] = $parts;
        $body = implode('.', [self::VERSION, $nonce, $expires, $difficulty]);

        if (! hash_equals($this->sign($body), $signature) || ! ctype_digit($expires) || ! ctype_digit($difficulty)) {
            return false;
        }

        $now = $this->clock->now();
        $expiresAt = new DateTimeImmutable("@{$expires}");

        if ($now >= $expiresAt || ! ProofOfWork::isSolved($challenge, $solution, (int) $difficulty)) {
            return false;
        }

        // add() writes only if absent: the second redemption of the same nonce fails.
        return $this->cache->add(self::USED.$nonce, true, max(1, (int) $expires - (int) $now->format('U')));
    }

    private function sign(string $body): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $body, $this->key, true)), '+/', '-_'), '=');
    }
}

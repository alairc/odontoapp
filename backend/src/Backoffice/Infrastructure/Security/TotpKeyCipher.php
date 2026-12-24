<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Security;

use Illuminate\Encryption\Encrypter;
use OdontoApp\Backoffice\Application\Port\SecretCipher;
use RuntimeException;
use SensitiveParameter;

/**
 * AES-256-GCM with BACKOFFICE_TOTP_KEY, a key of its own outside the database
 * and apart from APP_KEY (RN-BKO-015). Without a valid key it refuses to work:
 * no secret is ever stored with a weaker or a shared key.
 */
final class TotpKeyCipher implements SecretCipher
{
    private const string CIPHER = 'aes-256-gcm';

    private ?Encrypter $encrypter = null;

    public function __construct(
        #[SensitiveParameter] private readonly ?string $key,
        #[SensitiveParameter] private readonly ?string $appKey,
    ) {}

    public function encrypt(#[SensitiveParameter] string $plain): string
    {
        return $this->encrypter()->encryptString($plain);
    }

    public function decrypt(string $encrypted): string
    {
        return $this->encrypter()->decryptString($encrypted);
    }

    private function encrypter(): Encrypter
    {
        if ($this->encrypter !== null) {
            return $this->encrypter;
        }

        $key = (string) $this->key;
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : false;

        if ($raw === false || ! Encrypter::supported($raw, self::CIPHER)) {
            throw new RuntimeException('BACKOFFICE_TOTP_KEY is missing or invalid: "base64:" followed by 32 random bytes (RN-BKO-015).');
        }

        if (hash_equals((string) $this->appKey, $key)) {
            throw new RuntimeException('BACKOFFICE_TOTP_KEY must differ from APP_KEY (RN-BKO-015).');
        }

        return $this->encrypter = new Encrypter($raw, self::CIPHER);
    }
}

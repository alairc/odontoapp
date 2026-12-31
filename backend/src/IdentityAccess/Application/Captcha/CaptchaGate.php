<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Captcha;

use OdontoApp\IdentityAccess\Application\Port\CaptchaChallenges;
use OdontoApp\IdentityAccess\Contracts\Signup\HumanCheck;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;

/** Redeems the challenge of a public form (RN-IAM-017, RN-ASS-023, D-032). */
final readonly class CaptchaGate implements HumanCheck
{
    public function __construct(private CaptchaChallenges $captchas) {}

    public function assertPassed(?string $challenge, ?string $solution): void
    {
        if ($challenge === null || $solution === null) {
            throw DomainException::businessRule('CAPTCHA_REQUIRED', 'Confirme que você não é um robô para continuar.', new Violation('CAPTCHA_REQUIRED', 'Resolva o desafio de segurança.', 'captcha'));
        }

        if (! $this->captchas->redeem($challenge, $solution)) {
            throw DomainException::businessRule('CAPTCHA_INVALID', 'O desafio de segurança expirou ou não foi resolvido. Tente de novo.', new Violation('CAPTCHA_INVALID', 'Desafio de segurança inválido.', 'captcha'));
        }
    }
}

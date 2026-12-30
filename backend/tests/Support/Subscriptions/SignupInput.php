<?php

declare(strict_types=1);

namespace Tests\Support\Subscriptions;

use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\IdentityAccess\Application\Port\CaptchaChallenges;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ConfirmSignup\ConfirmSignup;
use OdontoApp\Subscriptions\Application\RequestSignup\RequestSignup;
use OdontoApp\Subscriptions\Application\RequestSignup\RequestSignupCommand;
use PHPUnit\Framework\AssertionFailedError;
use Symfony\Component\Mime\Email;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\Captcha;
use Tests\Support\Mail\BrokenMailServer;

/** A fictitious sign-up of the site: Clínica Sorriso Vivo, titular Dra. Maria Teles. The link is read from the e-mail. */
final class SignupInput
{
    public const string EMAIL = 'maria.teles@sorrisovivo.example';

    /**
     * The body of POST /public/signups, without the captcha.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(Uuid $planId, array $overrides = []): array
    {
        return [
            'plan_id' => $planId->value,
            'contractor_type' => 'company',
            'legal_name' => 'Clínica Sorriso Vivo Ltda.',
            'document' => ClinicInput::CNPJ,
            'municipal_registration' => '1.234.567-8',
            'trade_name' => 'Clínica Sorriso Vivo',
            'commercial_phone' => '(11) 3456-7890',
            'fiscal_address' => ClinicInput::address(),
            'commercial_address' => ClinicInput::address(['number' => '200']),
            'titular' => ['name' => 'Maria Teles', 'email' => self::EMAIL, 'mobile' => '(11) 98765-4321'],
            'terms_version' => config('site.terms_version'),
            'privacy_version' => config('site.privacy_version'),
            ...$overrides,
        ];
    }

    /** @return array{challenge: string, solution: string} */
    public static function captcha(): array
    {
        $challenge = app(CaptchaChallenges::class)->issue();

        return ['challenge' => $challenge->challenge, 'solution' => Captcha::solve($challenge->challenge, $challenge->difficulty)];
    }

    /**
     * A request through the use case, still without a confirmed e-mail.
     *
     * @param  array<string, mixed>  $overrides  of body()
     */
    public static function request(Uuid $planId, array $overrides = []): Uuid
    {
        $body = self::body($planId, $overrides);
        $captcha = self::captcha();

        return app(RequestSignup::class)->handle(new RequestSignupCommand(
            $body['plan_id'],
            new ContractorData($body['contractor_type'], $body['legal_name'], $body['document'], $body['municipal_registration']),
            new ProfileData($body['trade_name'], $body['commercial_phone'], $body['fiscal_address'], $body['commercial_address'], $body['invoice_email'] ?? '', null),
            $body['titular']['name'],
            $body['titular']['email'],
            $body['titular']['mobile'],
            $body['terms_version'],
            $body['privacy_version'],
            $captcha['challenge'],
            $captcha['solution'],
            '203.0.113.10',
        ))->signupId;
    }

    /**
     * A request with the e-mail confirmed: in analysis.
     *
     * @param  array<string, mixed>  $overrides  of body()
     */
    public static function pending(BrokenMailServer $server, Uuid $planId, array $overrides = []): Uuid
    {
        $signupId = self::request($planId, $overrides);
        app(ConfirmSignup::class)->handle($signupId, self::token($server));

        return $signupId;
    }

    /** The secret of the link in the last e-mail that has one. */
    public static function token(BrokenMailServer $server): string
    {
        foreach (array_reverse($server->taken) as $message) {
            if ($message instanceof Email && preg_match('~/cadastro/confirmar#[0-9a-f-]{36}\.([\w-]+)~', (string) $message->getTextBody(), $found) === 1) {
                return $found[1];
            }
        }

        throw new AssertionFailedError('No link was mailed.');
    }
}

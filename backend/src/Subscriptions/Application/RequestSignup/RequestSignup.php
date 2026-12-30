<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\RequestSignup;

use OdontoApp\IdentityAccess\Contracts\Signup\HumanCheck;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\SignupMailer;
use OdontoApp\Subscriptions\Contracts\SitePlans;
use OdontoApp\Subscriptions\Domain\Signup\AcceptedTerms;
use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupClinic;
use OdontoApp\Subscriptions\Domain\Signup\SignupContact;
use OdontoApp\Subscriptions\Domain\Signup\SignupRepository;
use OdontoApp\Subscriptions\Domain\Signup\SignupToken;

/**
 * A sign-up on the site (RN-ASS-020 to RN-ASS-023): a request, with no clinic,
 * user nor password. It waits for the e-mail to be confirmed.
 *
 * Every broken field comes back at once, before the captcha is spent. Whether
 * the document or the e-mail is taken is asked only after it.
 */
#[NoPermissionRequired(reason: 'Public: the sign-up of the site, before there is a user (RN-ASS-020).')]
final readonly class RequestSignup
{
    public function __construct(
        private SitePlans $plans,
        private SignupClinicInput $clinics,
        private LegalTexts $texts,
        private HumanCheck $human,
        private SignupAvailability $availability,
        private SignupRepository $signups,
        private SignupMailer $mailer,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException VALIDATION_FAILED, CAPTCHA_REQUIRED, CAPTCHA_INVALID or SIGNUP_NOT_POSSIBLE
     */
    public function handle(RequestSignupCommand $command): RequestedSignup
    {
        $now = $this->clock->now();
        $violations = new Violations;

        $plan = $violations->collectAll(fn (): Uuid => $this->plan($command->planId));
        $clinic = $violations->collectAll(fn (): SignupClinic => $this->clinics->check($command->contractor, $command->profile, $command->titularEmail));
        $titular = $violations->collectAll(static fn (): SignupContact => SignupContact::fromInput($command->titularName, $command->titularEmail, $command->titularMobile));
        $terms = $violations->collectAll(fn (): AcceptedTerms => $this->texts->accept($command->termsVersion, $command->privacyVersion, $command->ip, $now));

        $violations->throwIfAny();

        /** @var Uuid $plan */
        /** @var SignupClinic $clinic */
        /** @var SignupContact $titular */
        /** @var AcceptedTerms $terms */
        $this->human->assertPassed($command->captchaChallenge, $command->captchaSolution);
        $this->availability->assertAvailable($clinic->document, $titular->email);

        $token = SignupToken::generate();
        $signup = Signup::request(Uuid::generate($this->clock), $plan, $clinic, $titular, $terms, $token->hash(), $now);
        $this->transactions->transactional(fn () => $this->signups->add($signup));

        return new RequestedSignup($signup->id(), $titular->email->value, $this->mailer->confirmation($signup, $token));
    }

    /** Only a plan the site shows (CA-ASS-009). */
    private function plan(string $planId): Uuid
    {
        if (trim($planId) === '') {
            throw self::onPlan('SUBSCRIPTION_PLAN_REQUIRED', 'Escolha o plano.');
        }

        foreach ($this->plans->all() as $plan) {
            if ($plan->planId->value === strtolower($planId)) {
                return $plan->planId;
            }
        }

        throw self::onPlan('SUBSCRIPTION_PLAN_UNAVAILABLE', 'Este plano não está mais disponível. Escolha outro.');
    }

    private static function onPlan(string $code, string $message): DomainException
    {
        return DomainException::businessRule(Violations::DEFAULT_CODE, Violations::DEFAULT_MESSAGE, new Violation($code, $message, 'plan_id'));
    }
}

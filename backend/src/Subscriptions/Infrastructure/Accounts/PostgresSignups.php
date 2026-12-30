<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Accounts;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Clinics\Contracts\Accounts\AccountRegistration;
use OdontoApp\IdentityAccess\Contracts\Signup\LoginEmails;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Application\DecideSignup\ApproveSignup;
use OdontoApp\Subscriptions\Application\DecideSignup\RejectSignup;
use OdontoApp\Subscriptions\Application\Port\TrialDocuments;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupQueue;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\Signups;
use OdontoApp\Subscriptions\Domain\Signup\DisposableEmail;
use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupStatus;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSignupRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionPlanRepository;
use stdClass;

/** Signups for the backoffice: writes through the use cases, reads on the connection of the request. */
final readonly class PostgresSignups implements Signups
{
    public function __construct(
        private DatabaseManager $db,
        private ApproveSignup $approveSignup,
        private RejectSignup $rejectSignup,
        private AccountRegistration $accounts,
        private LoginEmails $emails,
        private TrialDocuments $trials,
        private Clock $clock,
    ) {}

    public function pending(): array
    {
        return array_values(array_map($this->record(...), $this->rows()->orderBy('s.confirmed_at')->orderBy('s.signup_id')->get()->all()));
    }

    public function queue(): SignupQueue
    {
        $pending = $this->db->connection()->table(PostgresSignupRepository::TABLE)->where('status', SignupStatus::Pending->value);
        $late = $this->clock->now()->modify('-'.(SignupRecord::DAYS_ON_TIME + 1).' days');

        return new SignupQueue((clone $pending)->count(), $pending->where('confirmed_at', '<=', Timestamp::of($late))->count());
    }

    public function findPending(Uuid $signupId): ?SignupRecord
    {
        $row = $this->rows()->where('s.signup_id', $signupId->value)->first();

        return $row instanceof stdClass ? $this->record($row) : null;
    }

    public function approve(Uuid $signupId, Uuid $accountId): void
    {
        $this->approveSignup->handle($signupId, $accountId);
    }

    public function reject(Uuid $signupId, string $reason): void
    {
        $this->rejectSignup->handle($signupId, $reason);
    }

    private function rows(): Builder
    {
        return $this->db->connection()->table(PostgresSignupRepository::TABLE.' as s')
            ->join(PostgresSubscriptionPlanRepository::TABLE.' as p', 'p.plan_id', '=', 's.plan_id')
            ->where('s.status', SignupStatus::Pending->value)
            ->select(['s.*', 'p.name as plan_name', 'p.active as plan_active']);
    }

    private function record(stdClass $row): SignupRecord
    {
        $clinic = PostgresSignupRepository::clinic($row->clinic);
        $confirmedAt = Timestamp::parse($row->confirmed_at);

        return new SignupRecord(
            new Uuid($row->signup_id),
            new Uuid($row->plan_id),
            $row->plan_name,
            $clinic->contractorType,
            $clinic->legalName,
            $clinic->document,
            $clinic->municipalRegistration,
            $clinic->tradeName,
            $clinic->commercialPhone,
            $clinic->fiscalAddress,
            $clinic->commercialAddress,
            $clinic->invoiceEmail,
            $clinic->timeZone,
            $row->titular_name,
            $row->titular_email,
            $row->titular_mobile,
            $row->terms_version,
            $row->privacy_version,
            Timestamp::parse($row->terms_accepted_at),
            $confirmedAt,
            $confirmedAt->modify('+'.Signup::PENDING_DAYS.' days'),
            (int) $confirmedAt->diff($this->clock->now())->format('%a'),
            $this->alerts($clinic->document, new Email($row->titular_email), $row->plan_active),
        );
    }

    /**
     * RN-ASS-030. The document was checked when the clinic signed up, so what is
     * left to warn about is what happened since, and the e-mail.
     *
     * @return list<string>
     */
    private function alerts(string $document, Email $email, bool $planActive): array
    {
        return array_keys(array_filter([
            SignupRecord::DISPOSABLE_EMAIL => DisposableEmail::matches($email),
            SignupRecord::DOCUMENT_IN_USE => $this->accounts->documentInUse($document),
            SignupRecord::EMAIL_IN_USE => $this->emails->inUse($email),
            SignupRecord::TRIAL_USED => $this->trials->hadTrial($document),
            SignupRecord::PLAN_INACTIVE => ! $planActive,
        ]));
    }
}

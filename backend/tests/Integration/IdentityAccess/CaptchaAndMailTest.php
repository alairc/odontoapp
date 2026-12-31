<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use OdontoApp\IdentityAccess\Application\Port\InvitationLetter;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetLetter;
use OdontoApp\IdentityAccess\Application\Port\TitularChangeNotice;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularWelcome;
use OdontoApp\IdentityAccess\Infrastructure\Mail\MailInvitationMailer;
use OdontoApp\IdentityAccess\Infrastructure\Mail\MailPasswordResetMailer;
use OdontoApp\IdentityAccess\Infrastructure\Mail\NoticeTitularChangeMailer;
use OdontoApp\IdentityAccess\Infrastructure\Security\HmacCaptchaChallenges;
use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Contracts\EmailNotices;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Mail\PlainTextMail;
use Psr\Log\NullLogger;
use Tests\Support\IdentityAccess\Captcha;

mutates(HmacCaptchaChallenges::class, MailInvitationMailer::class, NoticeTitularChangeMailer::class, MailPasswordResetMailer::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-12 09:00:00', 'America/Sao_Paulo');
    $this->captchas = new HmacCaptchaChallenges('chave-de-teste', 4, 120, new Repository(new ArrayStore), $this->clock);
});

test('D-032: a solved challenge is accepted once; the second use is refused', function (): void {
    $challenge = $this->captchas->issue();
    $solution = Captcha::solve($challenge->challenge, 4);

    expect($this->captchas->redeem($challenge->challenge, $solution))->toBeTrue()
        ->and($this->captchas->redeem($challenge->challenge, $solution))->toBeFalse();
});

test('D-032: a challenge is refused when not solved, expired, tampered or of another key', function (string $case): void {
    $challenge = $this->captchas->issue()->challenge;
    $solution = Captcha::solve($challenge, 4);
    [$version, $nonce, $expires, $difficulty, $signature] = explode('.', $challenge);

    [$tried, $answer] = match ($case) {
        'not solved' => [$challenge, Captcha::wrong($challenge, 4)],
        'not a number' => [$challenge, "{$solution}a"],
        'expired' => (function () use ($challenge, $solution): array {
            $this->clock->advance('PT120S');

            return [$challenge, $solution];
        })(),
        'easier' => ["{$version}.{$nonce}.{$expires}.0.{$signature}", '0'],
        'longer life' => ["{$version}.{$nonce}.".((int) $expires + 3600).".{$difficulty}.{$signature}", $solution],
        'other version' => ["v2.{$nonce}.{$expires}.{$difficulty}.{$signature}", $solution],
        'missing part' => ["{$version}.{$nonce}.{$expires}.{$signature}", $solution],
        'other key' => [(new HmacCaptchaChallenges('outra-chave', 0, 120, new Repository(new ArrayStore), $this->clock))->issue()->challenge, '0'],
    };

    expect($this->captchas->redeem($tried, $answer))->toBeFalse();
})->with(['not solved', 'not a number', 'expired', 'easier', 'longer life', 'other version', 'missing part', 'other key']);

test('D-032: a challenge works until a second before it expires', function (): void {
    $challenge = $this->captchas->issue();
    $this->clock->advance('PT119S');

    expect($challenge->expiresAt->format('H:i:s'))->toBe('09:02:00')
        ->and($challenge->difficulty)->toBe(4)
        ->and($this->captchas->redeem($challenge->challenge, Captcha::solve($challenge->challenge, 4)))->toBeTrue();
});

test('D-032: the challenge is not signed without a key', function (): void {
    expect(fn () => new HmacCaptchaChallenges('', 4, 120, new Repository(new ArrayStore), $this->clock))
        ->toThrow(InvalidArgumentException::class, 'APP_KEY');
});

test('RN-IAM-010: the invitation e-mail carries the link, the clinic, the role and the expiry in the clinic time zone', function (bool $titular, string $role): void {
    config(['mail.default' => 'array']);
    $mailer = app('mail.manager')->mailer('array');
    $letter = new InvitationLetter(
        new Uuid('01936a00-0000-7000-8000-0000000000aa'),
        'maria.teles@sorriso.example',
        'Maria Teles',
        'Clínica Sorriso',
        $titular,
        str_repeat('A', 43),
        new DateTimeImmutable('2026-12-15 09:00:00', new DateTimeZone('America/Sao_Paulo')),
    );

    (new MailInvitationMailer(new PlainTextMail($mailer, new NullLogger), 'https://app.odonto.example/'))->send($letter);

    $sent = $mailer->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect($sent->getTo()[0]->getAddress())->toBe('maria.teles@sorriso.example')
        ->and($sent->getTo()[0]->getName())->toBe('Maria Teles')
        ->and($sent->getSubject())->toBe('Convite para a Clínica Sorriso no OdontoApp')
        ->and($sent->getTextBody())->toContain('Olá, Maria Teles.')
        ->and($sent->getTextBody())->toContain("Você foi convidado(a) {$role} da Clínica Sorriso no OdontoApp.")
        ->and($sent->getTextBody())->toContain('https://app.odonto.example/convite/'.str_repeat('A', 43))
        ->and($sent->getTextBody())->toContain('O link vale até 15/12/2026 às 09:00 (horário da clínica)');
})->with([
    'titular' => [true, 'como titular da conta'],
    'team' => [false, 'para a equipe'],
]);

test('RN-ASS-031: the welcome of an approved sign-up carries the link of the password and what comes about the invoices', function (TitularWelcome $welcome, ?string $billing): void {
    config(['mail.default' => 'array']);
    $mailer = app('mail.manager')->mailer('array');
    $letter = new InvitationLetter(
        new Uuid('01936a00-0000-7000-8000-0000000000aa'),
        'maria.teles@sorriso.example',
        'Maria Teles',
        'Clínica Sorriso',
        true,
        str_repeat('A', 43),
        new DateTimeImmutable('2026-12-15 09:00:00', new DateTimeZone('America/Sao_Paulo')),
        $welcome,
    );

    (new MailInvitationMailer(new PlainTextMail($mailer, new NullLogger), 'https://app.odonto.example/'))->send($letter);

    $sent = $mailer->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect($sent->getSubject())->toBe('A conta da Clínica Sorriso no OdontoApp foi aprovada')
        ->and($sent->getTextBody())->toBe(implode("\n", [
            'Olá, Maria Teles.', '',
            'O cadastro da Clínica Sorriso foi aprovado, e a conta no OdontoApp já está ativa.', '',
            ...($billing === null ? [] : [$billing, '']),
            'Para criar sua senha e entrar, abra o link abaixo:', 'https://app.odonto.example/convite/'.str_repeat('A', 43), '',
            'O link vale até 15/12/2026 às 09:00 (horário da clínica) e só pode ser usado uma vez.', 'Se ele vencer, responda a este e-mail para receber outro.',
        ]));
})->with([
    'trial' => [new TitularWelcome(trialEndsOn: new DateTimeImmutable('2027-02-12')), 'O período de teste vai até 12/02/2027. Não há cobrança durante o teste.'],
    'trial used' => [new TitularWelcome(firstInvoiceOn: new DateTimeImmutable('2026-12-15')), 'Este CPF ou CNPJ já usou o período de teste. A primeira fatura sai em 15/12/2026.'],
    'no plan' => [new TitularWelcome, null],
]);

test('RN-IAM-035: the password reset e-mail carries the link, the clinic and the expiry in the clinic time zone', function (): void {
    config(['mail.default' => 'array']);
    $mailer = app('mail.manager')->mailer('array');
    $letter = new PasswordResetLetter(
        'maria.teles@sorriso.example',
        'Maria Teles',
        'Clínica Sorriso',
        str_repeat('B', 43),
        new DateTimeImmutable('2026-12-15 10:00:00', new DateTimeZone('America/Sao_Paulo')),
    );

    (new MailPasswordResetMailer(new PlainTextMail($mailer, new NullLogger), 'https://app.odonto.example/'))->send($letter);

    $sent = $mailer->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect($sent->getTo()[0]->getAddress())->toBe('maria.teles@sorriso.example')
        ->and($sent->getSubject())->toBe('Nova senha do OdontoApp')
        ->and($sent->getTextBody())->toContain('Olá, Maria Teles.')
        ->and($sent->getTextBody())->toContain('acesso à Clínica Sorriso no OdontoApp')
        ->and($sent->getTextBody())->toContain('https://app.odonto.example/redefinir-senha/'.str_repeat('B', 43))
        ->and($sent->getTextBody())->toContain('O link vale até 15/12/2026 às 10:00 (horário da clínica)')
        ->and($sent->getTextBody())->toContain('sua senha continua a mesma');
});

test('RN-BKO-025: after a titular change both people get a notice, the old titular told to report a change not recognized', function (): void {
    $notices = new class implements EmailNotices
    {
        /** @var list<EmailNotice> */
        public array $queued = [];

        public function queue(EmailNotice $notice): void
        {
            $this->queued[] = $notice;
        }
    };
    $maria = new AccountMember(new Uuid('01936a00-0000-7000-8000-0000000000a1'), 'Maria Teles', 'maria.teles@sorriso.example', 'professional', false);
    $rui = new AccountMember(new Uuid('01936a00-0000-7000-8000-0000000000a2'), 'Rui Almeida', 'rui.dentista@sorriso.example', 'professional', true);
    $change = new Uuid('01936a00-0000-7000-8000-0000000000c1');

    (new NoticeTitularChangeMailer($notices))->send(new TitularChangeNotice($change, 'Clínica Sorriso', $maria, $rui));

    [$old, $new] = $notices->queued;

    expect($notices->queued)->toHaveCount(2)
        ->and([$old->type, $old->key])->toBe(['identity.titular_changed', "titular-changed:{$change->value}:{$maria->userId->value}"])
        ->and($new->key)->toBe("titular-changed:{$change->value}:{$rui->userId->value}")
        ->and([$old->email, $old->name])->toBe(['maria.teles@sorriso.example', 'Maria Teles'])
        ->and($old->subject)->toBe('Você deixou de ser titular da Clínica Sorriso')
        ->and($old->text)->toContain('Olá, Maria Teles.')
        ->and($old->text)->toContain('para Rui Almeida')
        ->and($old->text)->toContain('mesmas permissões de hoje')
        ->and($old->text)->toContain('Se você não reconhece esta mudança')
        ->and([$new->email, $new->name])->toBe(['rui.dentista@sorriso.example', 'Rui Almeida'])
        ->and($new->subject)->toBe('Você agora é titular da Clínica Sorriso')
        ->and($new->text)->toContain('decide as permissões dos outros usuários');
});

<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Message;
use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkLetter;
use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkMailer;

/**
 * Sends the anamnesis link as plain text, right away (not queued): the token
 * must not sit in a queue payload (RN-PRO-018). The e-mail has only the
 * patient's first name and no health data.
 */
final readonly class MailAnamnesisLinkMailer implements AnamnesisLinkMailer
{
    public function __construct(private Mailer $mailer) {}

    public function send(AnamnesisLinkLetter $letter): void
    {
        $expires = $letter->expiresAt->format('d/m/Y \à\s H:i');

        $text = <<<TEXT
            Olá, {$letter->firstName}.

            A {$letter->clinicName} pede que você responda o questionário de saúde (anamnese) antes da consulta.
            Leva uns 3 minutos. Abra o link abaixo:
            {$letter->url}

            O link é pessoal, vale até {$expires} (horário da clínica) e só pode ser usado uma vez.
            Se você não esperava esta mensagem, ignore este e-mail.
            TEXT;

        $this->mailer->send([], [], static function (Message $message) use ($letter, $text): void {
            $message->to($letter->email, $letter->firstName)
                ->subject("Questionário de saúde da {$letter->clinicName}")
                ->text($text);
        });
    }
}

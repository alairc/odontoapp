<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Mail;

use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkLetter;
use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkMailer;
use OdontoApp\Shared\Infrastructure\Mail\PlainTextMail;

/**
 * Sends the anamnesis link as plain text, right away (not queued): the token
 * must not sit in a queue payload (RN-PRO-018). The e-mail has only the
 * patient's first name and no health data.
 */
final readonly class MailAnamnesisLinkMailer implements AnamnesisLinkMailer
{
    public function __construct(private PlainTextMail $mail) {}

    public function send(AnamnesisLinkLetter $letter): bool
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

        return $this->mail->send('clinical.anamnesis_link', $letter->email, $letter->firstName, "Questionário de saúde da {$letter->clinicName}", $text);
    }
}

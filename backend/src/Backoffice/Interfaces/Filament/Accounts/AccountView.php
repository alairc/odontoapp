<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Accounts;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituationRecord;

/** How the backoffice screens show the data of an account: labels and masks in pt-BR. */
final class AccountView
{
    /** The operators work in Brasília time (RN-GER-003). */
    public const string TIME_ZONE = 'America/Sao_Paulo';

    /** The situations of an account that exists; "pendente" and "recusada" are of the sign-up (D-094). */
    public const array SITUATIONS = [
        AccountSituationRecord::TRIAL => 'Em teste',
        AccountSituationRecord::ACTIVE => 'Ativa',
        AccountSituationRecord::DELINQUENT => 'Inadimplente',
        AccountSituationRecord::SUSPENDED => 'Suspensa',
    ];

    public static function titularState(string $state): string
    {
        return match ($state) {
            AccountTitular::ACTIVE => 'Ativo',
            AccountTitular::INVITED => 'Convite enviado',
            AccountTitular::EXPIRED => 'Convite expirado',
            default => 'Sem titular',
        };
    }

    public static function titularColor(string $state): string
    {
        return match ($state) {
            AccountTitular::ACTIVE => 'success',
            AccountTitular::INVITED => 'info',
            AccountTitular::EXPIRED => 'warning',
            default => 'danger',
        };
    }

    /** The situation in a word (PRD-009 §8). */
    public static function situation(AccountSituationRecord $situation): string
    {
        return self::SITUATIONS[$situation->state];
    }

    public static function situationColor(AccountSituationRecord $situation): string
    {
        return match ($situation->state) {
            AccountSituationRecord::TRIAL => 'info',
            AccountSituationRecord::DELINQUENT, AccountSituationRecord::SUSPENDED => 'danger',
            default => $situation->graceEndsOn === null ? 'success' : 'warning',
        };
    }

    /** What the overdue invoice does to the account (RN-ASS-060, RN-ASS-066); null without one. */
    public static function overdue(AccountSituationRecord $situation): ?string
    {
        if ($situation->delinquentSince !== null) {
            $days = $situation->daysDelinquent === 1 ? '1 dia' : "{$situation->daysDelinquent} dias";

            return "Inadimplente há {$days}, desde {$situation->delinquentSince->format('d/m/Y')}";
        }

        return $situation->graceEndsOn === null ? null : "Fatura vencida: carência até {$situation->graceEndsOn->format('d/m/Y')}";
    }

    /** 1536 => "1,5 KB": one decimal, in units of 1024, as the plans count (RN-ASS-009). */
    public static function storage(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $size = $bytes;
        $unit = 0;

        while ($size >= 1024 && $unit < 3) {
            $size /= 1024;
            $unit++;
        }

        return str_replace(',0', '', number_format($size, 1, ',', '.')).' '.$units[$unit];
    }

    public static function count(int $total): string
    {
        return number_format($total, 0, ',', '.');
    }

    /** CPF 000.000.000-00; CNPJ 00.000.000/0000-00, letters included (RN-ASS-022). */
    public static function document(string $type, string $document): string
    {
        if ($type === 'individual' && strlen($document) === 11) {
            return substr($document, 0, 3).'.'.substr($document, 3, 3).'.'.substr($document, 6, 3).'-'.substr($document, 9, 2);
        }

        if ($type === 'company' && strlen($document) === 14) {
            return substr($document, 0, 2).'.'.substr($document, 2, 3).'.'.substr($document, 5, 3).'/'.substr($document, 8, 4).'-'.substr($document, 12, 2);
        }

        return $document;
    }

    public static function date(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone(self::TIME_ZONE))->format('d/m/Y');
    }

    public static function dateTime(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone(self::TIME_ZONE))->format('d/m/Y H:i');
    }

    public static function contractorType(string $type): string
    {
        return AccountForm::CONTRACTOR_TYPES[$type] ?? $type;
    }

    public static function kind(string $kind): string
    {
        return AccountForm::KINDS[$kind] ?? $kind;
    }

    /**
     * @param  array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}  $address
     */
    public static function address(array $address): string
    {
        $complement = $address['complement'] === null || $address['complement'] === '' ? '' : ", {$address['complement']}";

        return "{$address['street']}, {$address['number']}{$complement} · {$address['district']} · {$address['city']}/{$address['state']} · CEP {$address['cep']}";
    }
}

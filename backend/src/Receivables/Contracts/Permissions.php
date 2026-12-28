<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Contracts;

/**
 * The permissions Receivables owns (PRD-001 §2.3, area Financeiro), as plain
 * data, like TreatmentPlans\Contracts\Permissions. payments.manage left
 * IdentityAccess's planned list with the same key and text (T-079).
 */
final class Permissions
{
    public const string PAYMENTS_MANAGE = 'payments.manage';

    /**
     * @return list<array{key: string, area: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            ['key' => self::PAYMENTS_MANAGE, 'area' => 'Financeiro', 'description' => 'Registrar, alterar e estornar pagamentos'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Contracts;

/**
 * The permission Catalog owns (PRD-001 §2.3, area Catálogos), as plain data,
 * like Patients\Contracts\Permissions (T-140). It left IdentityAccess's planned
 * list with the same key and text (T-079). Reading the catalog has no key
 * (RN-CAT-020); ClinicalRecords also guards its templates and exam catalog
 * with it.
 */
final class Permissions
{
    public const string CATALOG_MANAGE = 'catalog.manage';

    /**
     * Key, area shown on screen and description, in the order of the screen.
     *
     * @return list<array{key: string, area: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            ['key' => self::CATALOG_MANAGE, 'area' => 'Catálogos', 'description' => 'Procedimentos, grupos, tabelas de preço, modelos de evolução/receita, exames'],
        ];
    }
}

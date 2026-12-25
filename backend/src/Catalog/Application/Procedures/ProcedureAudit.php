<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Procedures;

use OdontoApp\Catalog\Application\CatalogView;

/**
 * The fields of a procedure kept in the audit log (RN-CAT-020): the view
 * without id and version.
 *
 * @phpstan-import-type ProcedureData from CatalogView
 */
final class ProcedureAudit
{
    /**
     * @param  ProcedureData  $data
     * @return array{group_id: string, name: string, code: string|null, tuss_code: string|null, active: bool}
     */
    public static function fields(array $data): array
    {
        return [
            'group_id' => $data['group_id'],
            'name' => $data['name'],
            'code' => $data['code'],
            'tuss_code' => $data['tuss_code'],
            'active' => $data['active'],
        ];
    }

    /**
     * The fields after the change, and the old value of each one that changed, as "<field>_before".
     *
     * @param  ProcedureData  $before
     * @param  ProcedureData  $after
     * @return array<string, string|bool|null>
     */
    public static function change(array $before, array $after): array
    {
        $old = self::fields($before);
        $new = self::fields($after);
        $metadata = $new;

        foreach ($new as $field => $value) {
            if ($old[$field] !== $value) {
                $metadata[$field.'_before'] = $old[$field];
            }
        }

        return $metadata;
    }
}

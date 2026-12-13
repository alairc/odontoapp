<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts;

use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionDefinition;

/** The permissions IdentityAccess owns (PRD-001 §2.3, area Usuários). */
final class Permissions
{
    public const string USERS_VIEW = 'users.view';

    public const string USERS_CREATE = 'users.create';

    public const string USERS_EDIT = 'users.edit';

    public const string USERS_DELETE = 'users.delete';

    public static function of(string $key): Permission
    {
        return new Permission($key);
    }

    /**
     * @return list<PermissionDefinition>
     */
    public static function definitions(): array
    {
        return [
            new PermissionDefinition(self::USERS_VIEW, 'Usuários', 'Ver usuários da conta'),
            new PermissionDefinition(self::USERS_CREATE, 'Usuários', 'Convidar usuários'),
            new PermissionDefinition(self::USERS_EDIT, 'Usuários', 'Editar dados de usuários (nome, cor, CRO)'),
            new PermissionDefinition(self::USERS_DELETE, 'Usuários', 'Remover usuários'),
        ];
    }
}

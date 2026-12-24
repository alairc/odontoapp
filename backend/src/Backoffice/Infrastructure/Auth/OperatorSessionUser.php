<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Auth;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The operator as the "backoffice" session guard sees it: an ID and a name for
 * the panel header. No password (the session never re-checks it) and never a
 * user of a clinic (RN-BKO-001).
 *
 * The avatar is drawn here, with the initials: Filament's default one would ask
 * an outside service, sending the operator's name.
 */
final readonly class OperatorSessionUser implements Authenticatable, FilamentUser, HasAvatar, HasName
{
    public function __construct(
        private string $operatorId,
        private string $name,
    ) {}

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'backoffice';
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    /** The initials on a plain circle, as an inline SVG: no request leaves the panel. */
    public function getFilamentAvatarUrl(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        $initials = mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : ''));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="32" cy="32" r="32" fill="#0f766e"/>'
            .'<text x="32" y="41" font-family="sans-serif" font-size="26" fill="#ffffff" text-anchor="middle">'
            .htmlspecialchars($initials, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Filament names the user by key (the channel of its notifications). */
    public function getKey(): string
    {
        return $this->operatorId;
    }

    public function getAuthIdentifierName(): string
    {
        return 'operator_id';
    }

    public function getAuthIdentifier(): string
    {
        return $this->operatorId;
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    /** No "remember me" (RN-BKO-007). */
    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return '';
    }
}

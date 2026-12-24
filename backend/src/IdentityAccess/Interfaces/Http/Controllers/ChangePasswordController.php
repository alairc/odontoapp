<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\ChangePassword\ChangePassword;
use OdontoApp\IdentityAccess\Application\ChangePassword\ChangePasswordCommand;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\ChangePasswordRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/me/password: changes one's own password (204); other sessions end (RN-IAM-018). */
final readonly class ChangePasswordController
{
    public function __construct(private ChangePassword $changePassword) {}

    public function __invoke(ChangePasswordRequest $request): Response
    {
        $this->changePassword->handle(new ChangePasswordCommand(
            new Uuid((string) $request->user()?->getAuthIdentifier()),
            $request->string('current_password')->toString(),
            $request->string('password')->toString(),
            $request->string('password_confirmation')->toString(),
        ));

        return new Response(status: 204);
    }
}

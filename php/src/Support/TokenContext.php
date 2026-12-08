<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

use Tds\Frontend\Contract\UserContext;

/**
 * The principal behind a personal API token: the user who issued it, holding
 * only the token's scopes. Never an admin, so no permission check is bypassed.
 *
 * It exists only inside the AI routes. The core's auth middleware does not know
 * these tokens, so a token sent to any other route is anonymous there.
 */
final class TokenContext implements UserContext
{
    /** @param list<string> $scopes */
    public function __construct(
        private readonly int $userId,
        private readonly ?string $email,
        private readonly array $scopes,
    ) {
    }

    public function isAuthenticated(): bool
    {
        return true;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function isAdmin(): bool
    {
        return false;
    }

    public function permissions(): array
    {
        return $this->scopes;
    }

    public function has(string $permission): bool
    {
        return in_array($permission, $this->scopes, true);
    }

    public function activeCompanyId(): ?int
    {
        return null;
    }
}

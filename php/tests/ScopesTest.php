<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Tests;

use PHPUnit\Framework\TestCase;
use Tds\Ext\Ai\Support\Scopes;
use Tds\Ext\Ai\Support\TokenContext;

/** A token never holds more than its issuer, and a write scope brings its read scope. */
final class ScopesTest extends TestCase
{
    public function test_only_known_scopes_the_user_holds_are_granted(): void
    {
        $user = new TokenContext(1, null, ['blog:read', 'blog:write', 'shop:read']);
        self::assertSame(
            ['blog:read', 'blog:write', 'shop:read'],
            Scopes::grant(['blog:write', 'shop:read', 'shop:write', 'admin', 7], $user),
        );
    }

    public function test_writing_brings_reading(): void
    {
        $user = new TokenContext(1, null, ['shop:read', 'shop:write']);
        self::assertSame(['shop:read', 'shop:write'], Scopes::grant(['shop:write'], $user));
    }

    public function test_the_token_principal_is_never_an_admin(): void
    {
        $principal = new TokenContext(1, null, ['blog:read']);
        self::assertFalse($principal->isAdmin());
        self::assertFalse($principal->has('blog:write'));
    }
}

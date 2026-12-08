<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Tests;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use Tds\Ext\Ai\Domain\TokenRepository;

/** A token is stored as a hash, works until its end date and stops for good when revoked. */
final class TokenRepositoryTest extends TestCase
{
    private PDO $pdo;
    private TokenRepository $tokens;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE ai_token (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, user_email TEXT NULL,'
            . ' label TEXT NOT NULL, token_hash TEXT NOT NULL UNIQUE, token_hint TEXT NOT NULL, scopes TEXT NOT NULL,'
            . ' created_at TEXT NOT NULL, expires_at TEXT NOT NULL, last_used_at TEXT NULL, revoked_at TEXT NULL)',
        );
        $this->tokens = new TokenRepository($this->pdo);
        $this->now = new DateTimeImmutable('2026-12-08 12:00:00', new \DateTimeZone('UTC'));
    }

    /** @return array{id:int, token:string} */
    private function issue(string $expires = '+30 days'): array
    {
        return $this->tokens->issue(4, 'a@example.test', 'Laptop', ['blog:read', 'blog:write'], $this->now->modify($expires), $this->now);
    }

    public function test_the_token_itself_is_never_stored(): void
    {
        $issued = $this->issue();
        self::assertStringStartsWith(TokenRepository::PREFIX, $issued['token']);
        $row = $this->pdo->query('SELECT token_hash, token_hint FROM ai_token')->fetch(PDO::FETCH_ASSOC);
        self::assertSame(hash('sha256', $issued['token']), $row['token_hash']);
        self::assertSame(substr($issued['token'], 0, 12), $row['token_hint']);
    }

    public function test_a_live_token_resolves_to_its_user_and_scopes(): void
    {
        $issued = $this->issue();
        $resolved = $this->tokens->resolve($issued['token'], $this->now);
        self::assertSame(4, $resolved['user_id']);
        self::assertSame(['blog:read', 'blog:write'], $resolved['scopes']);
        self::assertNull($this->tokens->resolve($issued['token'] . 'x', $this->now));
        self::assertNull($this->tokens->resolve('Bearer-something', $this->now));
    }

    public function test_an_expired_token_stops_working(): void
    {
        $issued = $this->issue('+1 hour');
        self::assertNull($this->tokens->resolve($issued['token'], $this->now->modify('+1 hour')));
    }

    public function test_only_the_owner_revokes_and_a_revoked_token_stops_working(): void
    {
        $issued = $this->issue();
        self::assertFalse($this->tokens->revoke($issued['id'], 5, $this->now));
        self::assertTrue($this->tokens->revoke($issued['id'], 4, $this->now));
        self::assertFalse($this->tokens->revoke($issued['id'], 4, $this->now));
        self::assertNull($this->tokens->resolve($issued['token'], $this->now));
    }

    public function test_the_list_shows_the_hint_never_the_token(): void
    {
        $issued = $this->issue();
        $this->tokens->touch($issued['id'], $this->now);
        $list = $this->tokens->listFor(4);
        self::assertCount(1, $list);
        self::assertSame('2026-12-08T12:00:00Z', $list[0]['lastUsedAt']);
        self::assertStringNotContainsString($issued['token'], json_encode($list, JSON_THROW_ON_ERROR));
        self::assertSame([], $this->tokens->listFor(5));
    }
}

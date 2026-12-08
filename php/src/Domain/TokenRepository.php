<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Domain;

use DateTimeImmutable;
use PDO;

/**
 * Personal API tokens.
 *
 * Only the SHA-256 of a token is stored; the token itself is shown once, when it
 * is issued. A token has an end date and can be revoked; neither can be undone.
 * Times are UTC strings written by PHP, so the same SQL runs on MySQL and on the
 * SQLite the tests use.
 */
final class TokenRepository
{
    public const PREFIX = 'tds_pat_';

    /** How much of the token the panel shows to tell tokens apart. */
    private const HINT_LENGTH = 12;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param  list<string> $scopes
     * @return array{id:int, token:string}
     */
    public function issue(int $userId, ?string $email, string $label, array $scopes, DateTimeImmutable $expiresAt, DateTimeImmutable $now): array
    {
        $token = self::PREFIX . bin2hex(random_bytes(24));
        $stmt = $this->pdo->prepare(
            'INSERT INTO ai_token (user_id, user_email, label, token_hash, token_hint, scopes, created_at, expires_at)'
            . ' VALUES (:user, :email, :label, :hash, :hint, :scopes, :created, :expires)',
        );
        $stmt->execute([
            'user' => $userId,
            'email' => $email,
            'label' => $label,
            'hash' => self::hash($token),
            'hint' => substr($token, 0, self::HINT_LENGTH),
            'scopes' => implode(' ', $scopes),
            'created' => self::utc($now),
            'expires' => self::utc($expiresAt),
        ]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'token' => $token];
    }

    /**
     * The live token behind a presented string, or null when it is unknown,
     * revoked or past its end date.
     *
     * @return array{id:int, user_id:int, user_email:?string, scopes:list<string>}|null
     */
    public function resolve(string $token, DateTimeImmutable $now): ?array
    {
        if (!str_starts_with($token, self::PREFIX)) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, user_email, scopes, expires_at, revoked_at FROM ai_token WHERE token_hash = :hash',
        );
        $stmt->execute(['hash' => self::hash($token)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false || $row['revoked_at'] !== null || (string) $row['expires_at'] <= self::utc($now)) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'user_email' => $row['user_email'] === null ? null : (string) $row['user_email'],
            'scopes' => self::scopes((string) $row['scopes']),
        ];
    }

    public function touch(int $id, DateTimeImmutable $now): void
    {
        $this->pdo->prepare('UPDATE ai_token SET last_used_at = :now WHERE id = :id')
            ->execute(['now' => self::utc($now), 'id' => $id]);
    }

    /** @return list<array{id:int, label:string, hint:string, scopes:list<string>, createdAt:string, expiresAt:string, lastUsedAt:?string, revokedAt:?string}> */
    public function listFor(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, label, token_hint, scopes, created_at, expires_at, last_used_at, revoked_at'
            . ' FROM ai_token WHERE user_id = :user ORDER BY created_at DESC, id DESC',
        );
        $stmt->execute(['user' => $userId]);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'label' => (string) $row['label'],
                'hint' => (string) $row['token_hint'],
                'scopes' => self::scopes((string) $row['scopes']),
                'createdAt' => self::iso($row['created_at']),
                'expiresAt' => self::iso($row['expires_at']),
                'lastUsedAt' => $row['last_used_at'] === null ? null : self::iso($row['last_used_at']),
                'revokedAt' => $row['revoked_at'] === null ? null : self::iso($row['revoked_at']),
            ];
        }
        return $rows;
    }

    /** Revoke one of the user's own live tokens. False when there is none to revoke. */
    public function revoke(int $id, int $userId, DateTimeImmutable $now): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE ai_token SET revoked_at = :now WHERE id = :id AND user_id = :user AND revoked_at IS NULL',
        );
        $stmt->execute(['now' => self::utc($now), 'id' => $id, 'user' => $userId]);
        return $stmt->rowCount() > 0;
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function utc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function iso(mixed $utc): string
    {
        return str_replace(' ', 'T', (string) $utc) . 'Z';
    }

    /** @return list<string> */
    private static function scopes(string $stored): array
    {
        return array_values(array_filter(explode(' ', $stored), static fn (string $s): bool => $s !== ''));
    }
}

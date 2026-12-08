<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Personal API tokens for the AI tools (Claude Code, ChatGPT).
 *
 * `token_hash` is the SHA-256 of the token; the token itself is never stored.
 * `token_hint` is its first twelve characters, enough to tell two apart in the
 * panel and useless for signing in. `user_id` has no foreign key: users live in
 * the auth service's database.
 */
final class CreateAiToken extends AbstractMigration
{
    public function change(): void
    {
        $this->table('ai_token', ['id' => true, 'engine' => 'InnoDB', 'collation' => 'utf8mb4_unicode_ci'])
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('user_email', 'string', ['limit' => 190, 'null' => true])
            ->addColumn('label', 'string', ['limit' => 80])
            ->addColumn('token_hash', 'string', ['limit' => 64])
            ->addColumn('token_hint', 'string', ['limit' => 16])
            ->addColumn('scopes', 'string', ['limit' => 200])
            ->addColumn('created_at', 'datetime')
            ->addColumn('expires_at', 'datetime')
            ->addColumn('last_used_at', 'datetime', ['null' => true])
            ->addColumn('revoked_at', 'datetime', ['null' => true])
            ->addIndex(['token_hash'], ['unique' => true, 'name' => 'uniq_ai_token_hash'])
            ->addIndex(['user_id'], ['name' => 'idx_ai_token_user'])
            ->create();
    }
}

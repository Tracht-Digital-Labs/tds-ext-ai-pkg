# AGENTS.md — tds-ext-ai-pkg

**KI-Zugänge.** AI clients create and edit drafts in the journal and the shop: Claude Code
through the MCP server at `/mcp`, a custom GPT through the Actions at `/ai/v1/tools/*`
(described by `/ai/v1/openapi.json`). Both authenticate with a personal API token issued
under *Einstellungen → KI-Zugänge*. The clients live in `tds-ai-claude-plugin` and
`tds-ai-chatgpt-gpt`.

Read `tds-frontend-contract-pkg/AGENTS.md` and `tds-core-frontend-api/AGENTS.md` first.

## Commands

```bash
npm install --no-package-lock   # never npm ci
npm run type-check
npm run lint:primitives
npm run test:run                # vitest
npm run build                   # tsup
composer install && composer test   # phpunit (SQLite, no MariaDB needed)
```

## Hard rules

- **Drafts by default.** No tool publishes, unpublishes, deletes, or touches prices and offers. The draft tools refuse live content; only `*_update_published` edits it, under its own `*:edit-published` scope, and never changes the publication state.
- Tools go through the panel's own routes (`InProcessDispatcher`), never around them to a repository. The one exception is the shop's readiness check, which has no route.
- An edit reads the record and lays the given fields over it; the panel routes write whole records.
- A token is stored as SHA-256 only and shown once. Its scopes never exceed its issuer's permissions.
- The token principal (`TokenContext`) exists only inside `/mcp` and `/ai/v1/tools/*`; the core's auth middleware must never learn these tokens.
- One tool list (`ContentTools::definitions()`) feeds MCP and OpenAPI. Never describe a tool twice.
- Migrations: band `20261209`, file name maps to class, class prefixed `Ai`/`CreateAi`/`AddAi`.
- `apiFetch`/`sendJson`, never a relative `fetch`. No CSS. Never mount a `ToastHost`.
- Stay in the `0.1.x` line. Versions move via the release workflow only.
- Follows the TDS quality standard (`../tds-ops/standards/quality.md`): no AI slop, clean code.

## Topic files

| File | Read before |
|---|---|
| [docs/agents/architecture.md](docs/agents/architecture.md) | Changing tools, tokens, MCP or OpenAPI |
| [docs/agents/frontend-conventions.md](docs/agents/frontend-conventions.md) | Touching the settings island |
| [docs/agents/lint-primitives.md](docs/agents/lint-primitives.md) | Chasing a lint finding |
| [docs/agents/testing.md](docs/agents/testing.md) | Writing or changing tests |
| [docs/agents/release.md](docs/agents/release.md) | Releasing or changing CI |

Workspace rules: `../CLAUDE.md`. Cross-repo state: `../MIGRATION-STATUS.md`.

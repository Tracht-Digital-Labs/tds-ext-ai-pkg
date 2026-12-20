# Architecture

## Request path

```
Claude Code ──POST /mcp (JSON-RPC)──────────┐
ChatGPT ─────POST /ai/v1/tools/{name}───────┤
                                            ▼
                         AiModule: Bearer token → TokenContext
                                            ▼
                         ContentTools: draft rules, merge
                                            ▼
                InProcessDispatcher: panel route of blog-cms / shop
```

- `AiModule::principal()` resolves `Authorization: Bearer tds_pat_…` through
  `TokenRepository::resolve()` and stamps `last_used_at`.
- `InProcessDispatcher` resolves the panel route with Slim's route resolver and runs it
  directly, so the global middleware (which would make the principal anonymous) is skipped.
  It swaps the container's `UserContext` for the call and restores it in `finally`.
- No `dependsOn` on `blog-cms` and `shop`: a route is resolved when a tool runs, after every
  module is mounted, and the core's `ApiReferenceTest` mounts each module alone.
- The core forbids modules to verify tokens; these tokens are its one documented exception
  (`tds-core-frontend-api/docs/agents/architecture.md`). Verified in the core, they would open
  every panel route.

## Tools

| Tool | Scope | Route |
|---|---|---|
| `blog_list_posts`, `blog_get_post` | `blog:read` | `GET /blogs/{blog}/posts[/{slug}]` |
| `blog_save_draft` | `blog:write` | `PUT /blogs/{blog}/posts/{slug}` with `draft: true` |
| `shop_list_categories`, `shop_list_products`, `shop_get_product` | `shop:read` | `GET /shop/…` |
| `shop_check_product` | `shop:read` | `ProductRepository::problems()` (no route exists) |
| `shop_create_product` | `shop:write` | `POST /shop/products` (always a draft) |
| `shop_update_product` | `shop:write` | `PUT /shop/products/{id}`, no `status` sent |
| `blog_update_published` | `blog:edit-published` | `PUT /blogs/{blog}/posts/{slug}` with `draft: false`, no `published_at` |
| `shop_update_published` | `shop:edit-published` | `PUT /shop/products/{id}`, no `status` sent |

Why the draft rules are here and not in the routes:

- `PUT /blogs/…/posts/{slug}` with `draft: true` on a published article takes it **off** the
  journal. `blog_save_draft` therefore refuses a published target.
- A product edit is visible at once, so `shop_update_product` refuses a `published` product.
- Live content changes only through `*_update_published`, gated by `*:edit-published`. These
  scopes exist only on tokens; the issuer needs the panel's `*:write`, and they imply `write`
  and `read` (`Scopes::implied`). The tools refuse a draft and never change the state: the
  blog route keeps `published_at` on a non-draft save, the shop route keeps `status` when none
  is sent.
- Both routes write whole records: a missing `category` becomes `allgemein`, a missing
  `kind` becomes `affiliate`. The tools read first and merge.
- The same holds for an article's answer blocks (`short_answer`, `related_product`, `faq`,
  blog-cms 0.3.11): left out of a PUT they are erased, so both article tools send the stored
  values for every block the call does not name. `blog_get_post` returns them as the panel
  route reads them.

A tool without `blog` uses the only blog; with several it asks for one.

## MCP

Streamable HTTP, stateless, JSON responses only (`McpServer`). `initialize` echoes a
supported protocol version (`2025-06-18`, `2025-03-26`, `2024-11-05`), `tools/list` shows
only the token's tools, and a refused call is a result with `isError: true` so the model
can read why. `GET /mcp` is 405: there is no server-initiated stream.

## OpenAPI

`/ai/v1/openapi.json` is public (it describes, it grants nothing). The server URL is the
origin the request reached. Writing operations carry `x-openai-isConsequential: true`, so
ChatGPT asks before it runs them. GPT Actions reject descriptions over 300 characters;
`OpenApiTest` holds that.

## Tokens

`ai_token` stores `token_hash` (SHA-256), `token_hint` (first 12 characters), scopes,
end date (30, 90 or 365 days) and `revoked_at`. `Scopes::grant()` keeps only scopes the
issuer holds and adds the read scope to a write scope. Only the issuer lists and revokes
their tokens (`ai:tokens`; admins hold it implicitly).

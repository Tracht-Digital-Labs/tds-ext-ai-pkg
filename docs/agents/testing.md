# Testing

- **PHP** (`composer test`): no database server. `TokenRepositoryTest` uses SQLite in
  memory; the tool tests use `FakeForwarder`, which answers panel routes from a table and
  records what was sent. `InProcessDispatcherTest` mounts a real Slim route.
- `AiApiDocsTest` asserts `php/docs/api.php` documents exactly the mounted routes.
- `AiMigrationsTest` holds the band and class-name rules of the shared `phinxlog`.
- **TS** (`npm run test:run`): the manifest and the published surface.
- On Windows with Smart App Control, vitest may fail to load rolldown's native binding;
  CI (Linux) is the reference run.

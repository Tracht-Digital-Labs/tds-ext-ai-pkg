# tds-ext-ai

KI-Zugänge für Ratgeber und Shop von Tracht Digital Solutions.

- **Claude Code** verbindet sich über MCP mit `https://api.tracht-digital.de/mcp`
  (Plugin: [`tds-ai-claude-plugin`](https://github.com/Tracht-Digital-Labs/tds-ai-claude-plugin)).
- **ChatGPT** nutzt ein Custom GPT, dessen Aktionen aus
  `https://api.tracht-digital.de/ai/v1/openapi.json` kommen
  (Anleitung: [`tds-ai-chatgpt-gpt`](https://github.com/Tracht-Digital-Labs/tds-ai-chatgpt-gpt)).

Beide melden sich mit einem persönlichen API-Token an, der im Admin-Panel unter
*Einstellungen → KI-Zugänge* ausgestellt wird. Über diese Zugänge entstehen Entwürfe;
veröffentlicht wird im Panel, Preise und Angebote bleiben dort. Veröffentlichte Artikel und
freigegebene Produkte überarbeitet ein Token nur mit dem eigens angekreuzten Recht
„… überarbeiten (sofort live)“; ihr Status bleibt dabei unverändert.

Paket für `tds-core-frontend-api` (PHP-Modul) und `tds-admin-frontend` (Einstellungsseite).
Aufbau und Regeln: [AGENTS.md](AGENTS.md).

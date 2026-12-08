import { defineExtension } from "@tracht-digital-labs/tds-frontend-contract";

/**
 * KI-Zugänge: personal API tokens for the AI tools.
 *
 * Claude Code reaches the journal and the shop through the MCP server at
 * `/mcp`, a custom GPT through the Actions described at `/ai/v1/openapi.json`.
 * Both authenticate with a token issued here, carry only the scopes chosen for
 * it, and create or edit drafts; live content only under the opt-in
 * `*:edit-published` scopes.
 *
 * Issuing a token is done once per device or assistant, so it lives under
 * Einstellungen rather than in the navigation.
 */
export default defineExtension({
  id: "ai",
  name: "KI-Zugänge",
  version: "0.1.0",
  permissions: [{ id: "ai:tokens", label: "Eigene API-Tokens für KI-Werkzeuge verwalten", group: "ai" }],
  settings: [
    {
      id: "ai",
      label: "KI-Zugänge",
      island: "@tracht-digital-labs/tds-ext-ai/islands/Settings.astro",
      permission: "ai:tokens",
      order: 160,
    },
  ],
  i18n: {
    de: { "ai.title": "KI-Zugänge" },
    en: { "ai.title": "AI access" },
  },
});

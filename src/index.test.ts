import { describe, expect, it } from "vitest";
import { composeExtensions } from "@tracht-digital-labs/tds-frontend-contract";
import manifest from "./index";

/** The manifest is what the admin product folds in; a collision fails there, not here. */
describe("manifest", () => {
  it("declares the id the API module uses", () => {
    expect(manifest.id).toBe("ai");
  });

  it("declares the permission the token routes check", () => {
    expect(manifest.permissions?.map((p) => p.id)).toEqual(["ai:tokens"]);
  });

  it("puts the token screen under Einstellungen, behind that permission", () => {
    expect(manifest.settings).toEqual([
      expect.objectContaining({ id: "ai", permission: "ai:tokens", island: "@tracht-digital-labs/tds-ext-ai/islands/Settings.astro" }),
    ]);
    expect(manifest.nav ?? []).toHaveLength(0);
  });

  it("composes standalone", () => {
    expect(() => composeExtensions([manifest])).not.toThrow();
  });
});

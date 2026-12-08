import { useState } from "react";

import { apiUrl, describeFailureFrom, sendJson } from "@tracht-digital-labs/tds-shared/api";
import { copyText } from "@tracht-digital-labs/tds-shared/clipboard";
import { Alert, ConfirmDialog, Spinner, toast } from "@tracht-digital-labs/tds-shared/components";
import { invalidate, staleClass, useCachedJson } from "@tracht-digital-labs/tds-shared/data";
import { formatDate } from "@tracht-digital-labs/tds-shared/format";

/**
 * Einstellungen → KI-Zugänge: personal API tokens for Claude Code and ChatGPT.
 *
 * A token is shown once, right after it is issued, in the flow rather than in a
 * toast: it has to be copied, and nothing shows it again. The list only carries
 * its first characters.
 */

const PATH = "/ai/tokens";
const DAYS = [30, 90, 365] as const;

interface Scope {
  id: string;
  label: string;
}

interface TokenRow {
  id: number;
  label: string;
  hint: string;
  scopes: string[];
  createdAt: string;
  expiresAt: string;
  lastUsedAt: string | null;
  revokedAt: string | null;
}

interface Issued {
  token: string;
  expiresAt: string;
}

function isLive(row: TokenRow): boolean {
  return row.revokedAt === null && new Date(row.expiresAt).getTime() > Date.now();
}

function state(row: TokenRow): string {
  if (row.revokedAt !== null) return `widerrufen am ${formatDate(row.revokedAt)}`;
  if (!isLive(row)) return `abgelaufen am ${formatDate(row.expiresAt)}`;
  return `gültig bis ${formatDate(row.expiresAt)}`;
}

function Connect() {
  const mcp = apiUrl("/mcp");
  const openapi = apiUrl("/ai/v1/openapi.json");
  return (
    <div className="tds-stack tds-stack--tight">
      <h3>So verbinden Sie die Werkzeuge</h3>
      <p>
        <strong>Claude Code:</strong> Plugin <code>tds-content</code> aus dem Repository
        <code> Tracht-Digital-Labs/tds-ai-claude-plugin</code> installieren und den Token als Umgebungsvariable
        <code> TDS_API_TOKEN</code> setzen. MCP-Adresse: <code>{mcp}</code>
      </p>
      <p>
        <strong>ChatGPT:</strong> Im GPT-Editor unter „Aktionen“ das Schema von <code>{openapi}</code> importieren,
        Authentifizierung „API-Schlüssel“, Typ „Bearer“, und den Token eintragen.
      </p>
      <p className="marginalia">
        Über diese Zugänge entstehen Entwürfe. Veröffentlicht wird weiterhin hier im Panel; Preise und Angebote
        bleiben ebenfalls hier. Veröffentlichtes ändert ein Token nur mit einem Recht „… überarbeiten (sofort live)“.
      </p>
    </div>
  );
}

export default function TokenSettings() {
  const query = useCachedJson<{ tokens: TokenRow[]; scopes: Scope[] }>(PATH);
  const [label, setLabel] = useState("");
  const [chosen, setChosen] = useState<string[]>([]);
  const [days, setDays] = useState<(typeof DAYS)[number]>(90);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [issued, setIssued] = useState<Issued | null>(null);
  const [revoking, setRevoking] = useState<TokenRow | null>(null);
  const [revokeBusy, setRevokeBusy] = useState(false);

  const scopes = query.data?.scopes ?? [];
  const tokens = query.data?.tokens ?? [];

  const toggle = (id: string, on: boolean): void => {
    setChosen((current) => (on ? [...current, id] : current.filter((s) => s !== id)));
  };

  const issue = async (): Promise<void> => {
    setBusy(true);
    setError(null);
    setIssued(null);
    try {
      const res = await sendJson(PATH, "POST", { label, scopes: chosen, days });
      if (!res.ok) {
        setError(await describeFailureFrom(res, "Token konnte nicht ausgestellt werden"));
        return;
      }
      setIssued((await res.json()) as Issued);
      setLabel("");
      setChosen([]);
      invalidate(PATH);
      query.refresh();
    } catch {
      setError(await describeFailureFrom(null, "Token konnte nicht ausgestellt werden"));
    } finally {
      setBusy(false);
    }
  };

  const copy = async (): Promise<void> => {
    if (issued && (await copyText(issued.token))) {
      toast.success("Token kopiert.");
    } else {
      toast.danger("Kopieren nicht möglich. Bitte den Token markieren und kopieren.");
    }
  };

  const revoke = async (): Promise<void> => {
    if (!revoking) return;
    setRevokeBusy(true);
    try {
      const res = await sendJson(`${PATH}/${revoking.id}`, "DELETE");
      if (!res.ok) {
        toast.danger(await describeFailureFrom(res, "Widerrufen fehlgeschlagen"));
        return;
      }
      toast.success(`„${revoking.label}“ widerrufen.`);
      invalidate(PATH);
      query.refresh();
    } catch {
      toast.danger(await describeFailureFrom(null, "Widerrufen fehlgeschlagen"));
    } finally {
      setRevokeBusy(false);
      setRevoking(null);
    }
  };

  if (query.loading) return <Spinner />;
  if (query.error && !query.data) {
    return <Alert tone="danger">KI-Zugänge konnten nicht geladen werden ({query.error.message}).</Alert>;
  }

  return (
    <div className={`tds-stack tds-stack--loose ${staleClass(query.stale)}`}>
      <Connect />

      <form
        className="tds-stack"
        onSubmit={(e) => {
          e.preventDefault();
          void issue();
        }}
      >
        <h3>Neuen Token ausstellen</h3>
        <label className="tds-field-row">
          <span>Bezeichnung</span>
          <input
            className="field-boxed"
            type="text"
            required
            maxLength={80}
            placeholder="z. B. Claude Code Laptop"
            value={label}
            onChange={(e) => setLabel(e.target.value)}
          />
        </label>
        {scopes.length === 0 ? (
          <Alert tone="info">Ihr Konto hat kein Recht für Ratgeber oder Shop, das ein Token tragen könnte.</Alert>
        ) : (
          scopes.map((scope) => (
            <label key={scope.id} className="tds-toggle-row">
              <span>{scope.label}</span>
              <input
                type="checkbox"
                checked={chosen.includes(scope.id)}
                onChange={(e) => toggle(scope.id, e.target.checked)}
              />
            </label>
          ))
        )}
        <label className="tds-field-row">
          <span>Gültigkeit</span>
          <select
            className="field-boxed"
            value={days}
            onChange={(e) => setDays(Number(e.target.value) as (typeof DAYS)[number])}
          >
            {DAYS.map((d) => (
              <option key={d} value={d}>
                {d} Tage
              </option>
            ))}
          </select>
        </label>
        {error ? <Alert tone="danger">{error}</Alert> : null}
        <div className="tds-toolbar">
          <button className="btn btn-primary" type="submit" disabled={busy || label.trim() === "" || chosen.length === 0}>
            {busy ? "Wird ausgestellt …" : "Token ausstellen"}
          </button>
        </div>
      </form>

      {issued ? (
        <Alert tone="success">
          <div className="tds-stack tds-stack--tight">
            <p>
              Ihr neuer Token, gültig bis {formatDate(issued.expiresAt)}. Er wird nur jetzt angezeigt.
            </p>
            <code>{issued.token}</code>
            <div className="tds-toolbar">
              <button className="btn btn-ghost" type="button" onClick={() => void copy()}>
                Kopieren
              </button>
            </div>
          </div>
        </Alert>
      ) : null}

      <div className="tds-stack">
        <h3>Ihre Tokens</h3>
        {tokens.length === 0 ? (
          <p className="tds-empty">Noch kein Token ausgestellt.</p>
        ) : (
          <ul className="tds-list">
            {tokens.map((row) => (
              <li key={row.id} className="tds-list__row">
                <div className="tds-row tds-row--between">
                  <div className="tds-stack tds-stack--tight">
                    <strong>{row.label}</strong>
                    <span className="marginalia">
                      <code>{row.hint}…</code> · {row.scopes.join(", ")} · {state(row)}
                      {row.lastUsedAt ? ` · zuletzt benutzt ${formatDate(row.lastUsedAt)}` : " · noch nie benutzt"}
                    </span>
                  </div>
                  {isLive(row) ? (
                    <button className="btn btn-danger" type="button" onClick={() => setRevoking(row)}>
                      Widerrufen
                    </button>
                  ) : null}
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>

      <ConfirmDialog
        open={revoking !== null}
        title={`„${revoking?.label ?? ""}“ widerrufen?`}
        message="Werkzeuge mit diesem Token verlieren sofort den Zugang. Das lässt sich nicht rückgängig machen."
        confirmLabel="Widerrufen"
        busy={revokeBusy}
        onConfirm={() => void revoke()}
        onCancel={() => setRevoking(null)}
      />
    </div>
  );
}

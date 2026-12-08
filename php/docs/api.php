<?php
/**
 * API documentation for this module's routes, rendered in the admin frontend's
 * API reference (`GET /wiki.json`). `php/tests/AiApiDocsTest.php` asserts
 * documented and mounted routes are the same set; `pattern` is the Slim
 * pattern verbatim.
 */

declare(strict_types=1);

$bearer = ['in' => 'header', 'name' => 'Authorization', 'description' => '`Bearer tds_pat_…`, ein persönlicher API-Token aus Einstellungen → KI-Zugänge.'];

return [
    [
        'method' => 'GET',
        'pattern' => '/ai/tokens',
        'summary' => 'Eigene API-Tokens auflisten',
        'description' => 'Nur Hinweis (erste zwölf Zeichen), Rechte und Daten; der Token selbst wird nie wieder gezeigt. '
            . '`scopes` sind die Rechte, die der angemeldete Nutzer vergeben kann.',
        'tag' => 'KI-Zugänge',
        'auth' => 'permission',
        'permission' => 'ai:tokens',
        'responses' => [
            ['status' => 200, 'description' => '`{tokens: [{id, label, hint, scopes, createdAt, expiresAt, lastUsedAt, revokedAt}], scopes: [{id, label}]}`'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/ai/tokens',
        'summary' => 'API-Token ausstellen',
        'description' => 'Gibt den Token genau einmal zurück. Rechte werden auf die eigenen beschränkt; ein Schreibrecht bringt das Leserecht mit.',
        'tag' => 'KI-Zugänge',
        'auth' => 'permission',
        'permission' => 'ai:tokens',
        'params' => [
            ['in' => 'body', 'name' => 'label', 'description' => 'Wofür der Token ist, z. B. „Claude Code Laptop“ (höchstens 80 Zeichen).'],
            ['in' => 'body', 'name' => 'scopes', 'description' => 'Liste aus `blog:read`, `blog:write`, `shop:read`, `shop:write`.'],
            ['in' => 'body', 'name' => 'days', 'description' => 'Gültigkeit: 30, 90 oder 365.'],
        ],
        'responses' => [
            ['status' => 201, 'description' => '`{id, token, scopes, expiresAt}`'],
            ['status' => 422, 'description' => 'Bezeichnung, Gültigkeit oder Rechte ungültig: `{error}`'],
        ],
    ],
    [
        'method' => 'DELETE',
        'pattern' => '/ai/tokens/{id:[0-9]+}',
        'summary' => 'API-Token widerrufen',
        'description' => 'Endgültig. Nur eigene, noch aktive Tokens.',
        'tag' => 'KI-Zugänge',
        'auth' => 'permission',
        'permission' => 'ai:tokens',
        'params' => [['in' => 'path', 'name' => 'id', 'description' => 'ID aus `GET /ai/tokens`.']],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ['status' => 404, 'description' => 'Kein aktiver eigener Token mit dieser ID.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/ai/v1/openapi.json',
        'summary' => 'OpenAPI-Beschreibung der KI-Werkzeuge',
        'description' => 'Für die Actions eines Custom GPT. Eine Operation je Werkzeug unter `POST /ai/v1/tools/{name}`.',
        'tag' => 'KI-Werkzeuge',
        'auth' => 'public',
        'responses' => [['status' => 200, 'description' => 'OpenAPI 3.1']],
    ],
    [
        'method' => 'POST',
        'pattern' => '/ai/v1/tools/{name:[a-z_]+}',
        'summary' => 'KI-Werkzeug aufrufen (ChatGPT)',
        'description' => 'Body sind die Argumente des Werkzeugs. Werkzeuge lesen Ratgeber und Shop und legen nur Entwürfe an oder ändern sie.',
        'tag' => 'KI-Werkzeuge',
        'auth' => 'token',
        'params' => [
            ['in' => 'path', 'name' => 'name', 'description' => 'Werkzeugname, z. B. `blog_save_draft`; Liste in der OpenAPI-Beschreibung.'],
            $bearer,
        ],
        'responses' => [
            ['status' => 200, 'description' => 'Ergebnis des Werkzeugs (JSON-Objekt).'],
            ['status' => 401, 'description' => 'Token fehlt, ist abgelaufen oder widerrufen.'],
            ['status' => 403, 'description' => 'Dem Token fehlt das Recht des Werkzeugs.'],
            ['status' => 404, 'description' => 'Unbekanntes Werkzeug.'],
            ['status' => 422, 'description' => 'Nicht möglich, wie angefragt: `{error}`'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/mcp',
        'summary' => 'MCP-Server (Claude Code)',
        'description' => 'Model Context Protocol über Streamable HTTP, zustandslos: eine JSON-RPC-Nachricht je POST, Antwort als JSON. '
            . 'Methoden `initialize`, `ping`, `tools/list`, `tools/call`; dieselben Werkzeuge wie unter `/ai/v1/tools`.',
        'tag' => 'KI-Werkzeuge',
        'auth' => 'token',
        'params' => [$bearer],
        'responses' => [
            ['status' => 200, 'description' => 'JSON-RPC-Antwort'],
            ['status' => 202, 'description' => 'Benachrichtigung angenommen, keine Antwort.'],
            ['status' => 400, 'description' => 'Kein JSON.'],
            ['status' => 401, 'description' => 'Token fehlt, ist abgelaufen oder widerrufen.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/mcp',
        'summary' => 'MCP: kein Ereignis-Stream',
        'description' => 'Der Server sendet nichts von sich aus; die Antwort ist immer 405.',
        'tag' => 'KI-Werkzeuge',
        'auth' => 'public',
        'responses' => [['status' => 405, 'description' => 'Nur POST.']],
    ],
];

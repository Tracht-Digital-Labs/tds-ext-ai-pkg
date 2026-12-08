<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

use Tds\Frontend\Contract\UserContext;

/**
 * The Model Context Protocol over Streamable HTTP, stateless: each POST carries
 * one JSON-RPC message and gets its answer as plain JSON. There are no server
 * notifications to stream, so no session and no SSE.
 *
 * Methods: `initialize`, `ping`, `tools/list`, `tools/call`. A notification
 * (no `id`) gets no answer. A failed tool call is a RESULT with `isError`, not a
 * protocol error, so the model reads the message and can correct itself.
 */
final class McpServer
{
    /** Newest first; the client's version is echoed when it is one of these. */
    public const PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public const INSTRUCTIONS = 'Inhalte von Tracht Digital Solutions: der Ratgeber (blog.tracht-digital.de) und der Shop '
        . '(shop.tracht-digital.de). Deutsch zuerst. Neue Inhalte entstehen als Entwurf; veröffentlicht wird im Panel. Die Werkzeuge *_update_published ändern Veröffentlichtes sofort live: '
        . 'nur auf ausdrücklichen Auftrag und nach Zeigen der Änderung. '
        . 'Vor dem Schreiben bestehende Inhalte lesen, um Ton, Kategorien und Adressen zu übernehmen.';

    public function __construct(
        private readonly ContentTools $tools,
        private readonly UserContext $principal,
        private readonly string $version,
    ) {
    }

    /**
     * @return array<string,mixed>|null the answer, or null for a notification
     */
    public function handle(mixed $message): ?array
    {
        if (!is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || !is_string($message['method'] ?? null)) {
            return self::error(null, -32600, 'Invalid Request');
        }
        if (!array_key_exists('id', $message)) {
            return null;
        }
        $id = $message['id'];
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($message['method']) {
            'initialize' => self::result($id, $this->initialize($params)),
            'ping' => self::result($id, new \stdClass()),
            'tools/list' => self::result($id, ['tools' => $this->listTools()]),
            'tools/call' => $this->callTool($id, $params),
            default => self::error($id, -32601, "Method not found: {$message['method']}"),
        };
    }

    /** @param array<string,mixed> $params @return array<string,mixed> */
    private function initialize(array $params): array
    {
        $asked = $params['protocolVersion'] ?? null;
        return [
            'protocolVersion' => in_array($asked, self::PROTOCOL_VERSIONS, true) ? $asked : self::PROTOCOL_VERSIONS[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'tds-content', 'title' => 'Tracht Digital Inhalte', 'version' => $this->version],
            'instructions' => self::INSTRUCTIONS,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function listTools(): array
    {
        return array_map(static fn (Tool $tool): array => [
            'name' => $tool->name,
            'title' => $tool->title,
            'description' => $tool->description,
            'inputSchema' => $tool->inputSchema,
            'annotations' => [
                'title' => $tool->title,
                'readOnlyHint' => $tool->readOnly,
                'destructiveHint' => false,
                'idempotentHint' => $tool->readOnly,
                'openWorldHint' => false,
            ],
        ], ContentTools::availableTo($this->principal));
    }

    /** @param array<string,mixed> $params @return array<string,mixed> */
    private function callTool(mixed $id, array $params): array
    {
        $name = is_string($params['name'] ?? null) ? $params['name'] : '';
        $tool = ContentTools::find($name);
        if ($tool === null) {
            return self::error($id, -32602, "Unknown tool: {$name}");
        }
        if (!$this->principal->has($tool->scope)) {
            return self::result($id, self::toolText("Dieser Token hat das Recht {$tool->scope} nicht.", true));
        }
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        try {
            $output = $this->tools->call($name, $args);
        } catch (ToolError $e) {
            return self::result($id, self::toolText($e->getMessage(), true));
        }
        return self::result($id, self::toolText(self::encode($output), false) + ['structuredContent' => $output === [] ? new \stdClass() : $output]);
    }

    /** @return array<string,mixed> */
    private static function toolText(string $text, bool $isError): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }

    /** @return array<string,mixed> */
    private static function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /** @return array<string,mixed> */
    private static function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}

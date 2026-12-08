<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Tests;

use PHPUnit\Framework\TestCase;
use Tds\Ext\Ai\Support\ContentTools;
use Tds\Ext\Ai\Support\McpServer;
use Tds\Ext\Ai\Support\TokenContext;
use Tds\Ext\Ai\Tests\Support\FakeForwarder;

/** The JSON-RPC exchange Claude Code has with `/mcp`. */
final class McpServerTest extends TestCase
{
    /** @param list<string> $scopes */
    private static function server(array $scopes, ?FakeForwarder $api = null): McpServer
    {
        return new McpServer(new ContentTools($api ?? new FakeForwarder()), new TokenContext(1, null, $scopes), '0.1.0');
    }

    /** @param array<string,mixed> $params @return array<string,mixed> */
    private static function ask(McpServer $server, string $method, array $params = []): array
    {
        $answer = $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
        self::assertIsArray($answer);
        return $answer;
    }

    public function test_initialize_echoes_a_known_protocol_version_and_offers_tools(): void
    {
        $result = self::ask(self::server(['blog:read']), 'initialize', ['protocolVersion' => '2025-03-26'])['result'];
        self::assertSame('2025-03-26', $result['protocolVersion']);
        self::assertArrayHasKey('tools', $result['capabilities']);
    }

    public function test_an_unknown_protocol_version_gets_the_newest(): void
    {
        $result = self::ask(self::server([]), 'initialize', ['protocolVersion' => '1999-01-01'])['result'];
        self::assertSame(McpServer::PROTOCOL_VERSIONS[0], $result['protocolVersion']);
    }

    public function test_tools_list_shows_only_what_the_token_may_call(): void
    {
        $tools = self::ask(self::server(['shop:read']), 'tools/list')['result']['tools'];
        foreach ($tools as $tool) {
            self::assertStringStartsWith('shop_', $tool['name']);
            self::assertTrue($tool['annotations']['readOnlyHint']);
        }
        self::assertNotSame([], $tools);
    }

    public function test_a_tool_outside_the_scopes_is_an_error_result(): void
    {
        $result = self::ask(self::server(['blog:read']), 'tools/call', ['name' => 'shop_list_products'])['result'];
        self::assertTrue($result['isError']);
    }

    public function test_a_refused_call_is_a_result_the_model_can_read(): void
    {
        $api = new FakeForwarder(['GET /shop/products/5' => ['status' => 200, 'body' => ['product' => ['status' => 'published']]]]);
        $result = self::ask(self::server(['shop:read', 'shop:write'], $api), 'tools/call', ['name' => 'shop_update_product', 'arguments' => ['id' => 5]])['result'];
        self::assertTrue($result['isError']);
        self::assertStringContainsString('freigegeben', $result['content'][0]['text']);
    }

    public function test_a_successful_call_carries_text_and_structured_content(): void
    {
        $api = new FakeForwarder(['GET /shop/categories' => ['status' => 200, 'body' => ['categories' => [['slug' => 'webauftritt']]]]]);
        $result = self::ask(self::server(['shop:read'], $api), 'tools/call', ['name' => 'shop_list_categories', 'arguments' => []])['result'];
        self::assertFalse($result['isError']);
        self::assertSame('webauftritt', $result['structuredContent']['categories'][0]['slug']);
        self::assertStringContainsString('webauftritt', $result['content'][0]['text']);
    }

    public function test_notifications_get_no_answer_and_unknown_methods_an_error(): void
    {
        self::assertNull(self::server([])->handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']));
        self::assertSame(-32601, self::ask(self::server([]), 'resources/list')['error']['code']);
        self::assertSame(-32602, self::ask(self::server([]), 'tools/call', ['name' => 'nope'])['error']['code']);
        self::assertSame(-32600, self::server([])->handle(['id' => 1])['error']['code']);
    }
}

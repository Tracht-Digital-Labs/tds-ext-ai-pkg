<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tds\Ext\Ai\Support\InProcessDispatcher;
use Tds\Ext\Ai\Support\TokenContext;
use Tds\Ext\Ai\Support\ToolError;
use Tds\Ext\Ai\Tests\Support\TestContainer;
use Tds\Frontend\Contract\UserContext;

/** A panel route runs as the token's principal, and the previous principal comes back afterwards. */
final class InProcessDispatcherTest extends TestCase
{
    public function test_the_route_sees_the_token_principal_its_arguments_and_body(): void
    {
        $anonymous = new TokenContext(0, null, []);
        $container = new TestContainer([UserContext::class => $anonymous]);
        $app = AppFactory::create(null, $container);
        $app->put('/blogs/{blog:[a-z]+}/posts/{slug:[a-z-]+}', function (Request $req, Response $res, array $args) use ($container): Response {
            $res->getBody()->write(json_encode([
                'user' => $container->get(UserContext::class)->userId(),
                'blog' => $args['blog'],
                'title' => $req->getParsedBody()['title'] ?? null,
                'lang' => $req->getQueryParams()['lang'] ?? null,
            ], JSON_THROW_ON_ERROR));
            return $res->withStatus(201);
        });

        $origin = (new ServerRequestFactory())->createServerRequest('POST', 'https://api.example.test/mcp');
        $answer = (new InProcessDispatcher($app, $origin, new TokenContext(9, null, ['blog:write'])))
            ->call('PUT', '/blogs/journal/posts/router-wechseln', ['lang' => 'de'], ['title' => 'Router']);

        self::assertSame(201, $answer['status']);
        self::assertSame(['user' => 9, 'blog' => 'journal', 'title' => 'Router', 'lang' => 'de'], $answer['body']);
        self::assertSame($anonymous, $container->get(UserContext::class));
    }

    public function test_an_unknown_route_is_a_tool_error(): void
    {
        $container = new TestContainer([UserContext::class => new TokenContext(0, null, [])]);
        $app = AppFactory::create(null, $container);
        $origin = (new ServerRequestFactory())->createServerRequest('POST', 'https://api.example.test/mcp');

        $this->expectException(ToolError::class);
        (new InProcessDispatcher($app, $origin, new TokenContext(9, null, [])))->call('GET', '/nowhere');
    }
}

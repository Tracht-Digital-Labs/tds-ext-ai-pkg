<?php
declare(strict_types=1);

namespace Tds\Ext\Ai;

use DateTimeImmutable;
use PDO;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Tds\Ext\Ai\Domain\TokenRepository;
use Tds\Ext\Ai\Support\ContentTools;
use Tds\Ext\Ai\Support\InProcessDispatcher;
use Tds\Ext\Ai\Support\McpServer;
use Tds\Ext\Ai\Support\OpenApi;
use Tds\Ext\Ai\Support\Scopes;
use Tds\Ext\Ai\Support\TokenContext;
use Tds\Ext\Ai\Support\ToolError;
use Tds\Ext\Shop\Domain\ProductRepository;
use Tds\Frontend\Contract\AbstractModule;
use Tds\Frontend\Contract\ApiDocSource;
use Tds\Frontend\Contract\ModuleHttp;
use Tds\Frontend\Contract\PermissionDef;
use Tds\Frontend\Contract\UserContext;

/**
 * AI access to the journal and the shop: Claude Code through MCP (`/mcp`),
 * ChatGPT through a custom GPT's Actions (`/ai/v1/tools/*`, described by
 * `/ai/v1/openapi.json`). Both run the same tools ({@see ContentTools}), which
 * create and edit drafts only.
 *
 * ### Two kinds of credential
 *
 * - The token routes (`/ai/tokens`) are panel routes: the panel's JWT and the
 *   `ai:tokens` permission.
 * - The tool routes take a personal API token (`Authorization: Bearer
 *   tds_pat_…`) and nothing else. Its principal ({@see TokenContext}) exists
 *   only inside these routes; elsewhere the token is not recognised. This is
 *   the core's one documented exception to "modules never verify tokens":
 *   verified there, these tokens would open every panel route.
 *
 * No `dependsOn` on blog-cms and shop although the tools call their routes:
 * a route is resolved when a tool runs, after every module is mounted, and a
 * declared dependency would stop the core from mounting this module alone.
 */
final class AiModule extends AbstractModule implements ApiDocSource
{
    use ModuleHttp;

    private const TOKEN_DAYS = [30, 90, 365];

    private const LABEL_MAX = 80;

    public function id(): string
    {
        return 'ai';
    }

    /** @return PermissionDef[] */
    public function permissions(): array
    {
        return [new PermissionDef('ai:tokens', 'Eigene API-Tokens für KI-Werkzeuge verwalten', 'ai')];
    }

    /** @return string[] */
    public function migrations(): array
    {
        return [__DIR__ . '/../db/migrations'];
    }

    /** @return list<array<string,mixed>> */
    public function apiDocs(): array
    {
        return require __DIR__ . '/../docs/api.php';
    }

    public function register(App $app): void
    {
        $c = $app->getContainer();
        if ($c === null) {
            throw new \LogicException('AiModule needs a container.');
        }

        $app->get('/ai/tokens', function (Request $req, Response $res) use ($c): Response {
            $user = $c->get(UserContext::class);
            if (($deny = self::require($user, 'ai:tokens', $res)) !== null) {
                return $deny;
            }
            return self::json($res, [
                'tokens' => self::tokens($c)->listFor((int) $user->userId()),
                'scopes' => self::grantableScopes($user),
            ]);
        });

        $app->post('/ai/tokens', function (Request $req, Response $res) use ($c): Response {
            $user = $c->get(UserContext::class);
            if (($deny = self::require($user, 'ai:tokens', $res)) !== null) {
                return $deny;
            }
            $body = (array) ($req->getParsedBody() ?? []);
            $label = trim((string) ($body['label'] ?? ''));
            if ($label === '' || mb_strlen($label) > self::LABEL_MAX) {
                return self::json($res, ['error' => 'Bezeichnung fehlt oder ist länger als ' . self::LABEL_MAX . ' Zeichen.'], 422);
            }
            $days = (int) ($body['days'] ?? 0);
            if (!in_array($days, self::TOKEN_DAYS, true)) {
                return self::json($res, ['error' => 'Gültigkeit ist 30, 90 oder 365 Tage.'], 422);
            }
            $scopes = Scopes::grant(array_values((array) ($body['scopes'] ?? [])), $user);
            if ($scopes === []) {
                return self::json($res, ['error' => 'Mindestens ein Recht wählen, das du selbst hast.'], 422);
            }
            $now = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $expires = $now->modify("+{$days} days");
            $issued = self::tokens($c)->issue((int) $user->userId(), $user->email(), $label, $scopes, $expires, $now);
            return self::json($res, [
                'id' => $issued['id'],
                'token' => $issued['token'],
                'scopes' => $scopes,
                'expiresAt' => $expires->format('Y-m-d\TH:i:s\Z'),
            ], 201);
        });

        $app->delete('/ai/tokens/{id:[0-9]+}', function (Request $req, Response $res, array $args) use ($c): Response {
            $user = $c->get(UserContext::class);
            if (($deny = self::require($user, 'ai:tokens', $res)) !== null) {
                return $deny;
            }
            $revoked = self::tokens($c)->revoke((int) $args['id'], (int) $user->userId(), new DateTimeImmutable('now', new \DateTimeZone('UTC')));
            return $revoked
                ? self::json($res, ['ok' => true])
                : self::json($res, ['error' => 'Kein aktiver Token mit dieser ID.'], 404);
        });

        $app->get('/ai/v1/openapi.json', function (Request $req, Response $res): Response {
            return self::json($res, OpenApi::document(self::serverUrl($req), self::version()));
        });

        $app->post('/ai/v1/tools/{name:[a-z_]+}', function (Request $req, Response $res, array $args) use ($c, $app): Response {
            $principal = self::principal($c, $req);
            if ($principal === null) {
                return self::unauthorized($res);
            }
            $tool = ContentTools::find((string) $args['name']);
            if ($tool === null) {
                return self::json($res, ['error' => 'Unbekanntes Werkzeug.'], 404);
            }
            if (!$principal->has($tool->scope)) {
                return self::json($res, ['error' => "Dem Token fehlt das Recht {$tool->scope}."], 403);
            }
            try {
                $output = self::contentTools($c, $app, $req, $principal)->call($tool->name, (array) ($req->getParsedBody() ?? []));
            } catch (ToolError $e) {
                return self::json($res, ['error' => $e->getMessage()], 422);
            }
            return self::json($res, $output === [] ? new \stdClass() : $output);
        });

        $app->post('/mcp', function (Request $req, Response $res) use ($c, $app): Response {
            $principal = self::principal($c, $req);
            if ($principal === null) {
                return self::unauthorized($res);
            }
            $message = $req->getParsedBody();
            if (!is_array($message)) {
                return self::json($res, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']], 400);
            }
            $server = new McpServer(self::contentTools($c, $app, $req, $principal), $principal, self::version());

            // A batch (protocol versions before 2025-06-18) is answered as one.
            $isBatch = array_is_list($message) && $message !== [];
            $answers = array_values(array_filter(
                array_map([$server, 'handle'], $isBatch ? $message : [$message]),
                static fn (?array $a): bool => $a !== null,
            ));
            if ($answers === []) {
                return $res->withStatus(202);
            }
            return self::json($res, $isBatch ? $answers : $answers[0]);
        });

        // No server-initiated stream: the tools answer within the POST.
        $app->get('/mcp', function (Request $req, Response $res): Response {
            return $res->withStatus(405)->withHeader('Allow', 'POST');
        });
    }

    /** The principal behind the request's bearer token, or null. */
    private static function principal(ContainerInterface $c, Request $req): ?TokenContext
    {
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($req->getHeaderLine('Authorization')), $m) !== 1) {
            return null;
        }
        $now = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $tokens = self::tokens($c);
        $token = $tokens->resolve($m[1], $now);
        if ($token === null) {
            return null;
        }
        $tokens->touch($token['id'], $now);
        return new TokenContext($token['user_id'], $token['user_email'], $token['scopes']);
    }

    private static function contentTools(ContainerInterface $c, App $app, Request $req, TokenContext $principal): ContentTools
    {
        return new ContentTools(
            new InProcessDispatcher($app, $req, $principal),
            static function (int $id) use ($c): ?array {
                /** @var list<string>|null */
                return $c->get(ProductRepository::class)->problems($id);
            },
        );
    }

    private static function tokens(ContainerInterface $c): TokenRepository
    {
        return new TokenRepository($c->get(PDO::class));
    }

    /** @return list<array{id:string, label:string}> */
    private static function grantableScopes(UserContext $user): array
    {
        $scopes = [];
        foreach (Scopes::ALL as $id => $label) {
            if ($user->has(Scopes::requiredPermission($id))) {
                $scopes[] = ['id' => $id, 'label' => $label];
            }
        }
        return $scopes;
    }

    private static function unauthorized(Response $res): Response
    {
        return self::json($res, ['error' => 'Gültigen API-Token als Bearer senden (Einstellungen → KI-Zugänge).'], 401)
            ->withHeader('WWW-Authenticate', 'Bearer realm="tds", error="invalid_token"');
    }

    /** The public origin this request reached, which is what a GPT must call. */
    private static function serverUrl(Request $req): string
    {
        $uri = $req->getUri();
        $scheme = $req->getHeaderLine('X-Forwarded-Proto') ?: $uri->getScheme();
        $port = $uri->getPort();
        $host = $uri->getHost() . ($port !== null && !in_array($port, [80, 443], true) ? ":{$port}" : '');
        return ($scheme === 'http' ? 'http' : 'https') . '://' . $host;
    }

    private static function version(): string
    {
        try {
            return \Composer\InstalledVersions::getPrettyVersion('tracht-digital-solutions/tds-ext-ai') ?? 'dev';
        } catch (\Throwable) {
            return 'dev';
        }
    }
}

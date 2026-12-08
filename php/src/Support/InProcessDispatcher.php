<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Routing\RouteContext;
use Slim\Routing\RoutingResults;
use Tds\Frontend\Contract\UserContext;

/**
 * Runs a panel route inside the current request, as the token's principal.
 *
 * The route is resolved with Slim's own resolver and run directly, without the
 * global middleware: the core's auth middleware would replace the principal
 * with an anonymous one, because it only knows the panel's JWTs. For the length
 * of the call the container's {@see UserContext} is the token's, and the
 * previous one is put back afterwards, also when the route throws.
 */
final class InProcessDispatcher implements Forwarder
{
    public function __construct(
        private readonly App $app,
        private readonly ServerRequestInterface $origin,
        private readonly UserContext $principal,
    ) {
    }

    public function call(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $resolver = $this->app->getRouteResolver();
        $routing = $resolver->computeRoutingResults($path, $method);
        if ($routing->getRouteStatus() !== RoutingResults::FOUND) {
            throw new ToolError("Interne Route nicht gefunden: {$method} {$path}");
        }
        $route = $resolver->resolveRoute((string) $routing->getRouteIdentifier());
        $route->prepare($routing->getRouteArguments());

        $request = $this->origin
            ->withMethod($method)
            ->withUri($this->origin->getUri()->withPath($path)->withQuery(http_build_query($query)))
            ->withQueryParams($query)
            ->withParsedBody($body)
            ->withAttribute(RouteContext::ROUTE, $route)
            ->withAttribute(RouteContext::ROUTING_RESULTS, $routing);

        $container = $this->app->getContainer();
        if ($container === null || !method_exists($container, 'set')) {
            throw new \LogicException('The container cannot swap the user context.');
        }
        $previous = $container->get(UserContext::class);
        $container->set(UserContext::class, $this->principal);
        try {
            $response = $route->run($request);
        } finally {
            $container->set(UserContext::class, $previous);
        }

        $raw = (string) $response->getBody();
        return [
            'status' => $response->getStatusCode(),
            'body' => $raw === '' ? null : json_decode($raw, true),
        ];
    }
}

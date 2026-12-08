<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Factory\AppFactory;
use Tds\Ext\Ai\AiModule;
use Tds\Ext\Ai\Tests\Support\TestContainer;
use Tds\Frontend\Contract\ModuleRegistry;

/**
 * The route documentation in the admin frontend's API reference describes
 * exactly the routes this module mounts, and every entry is complete.
 */
final class AiApiDocsTest extends TestCase
{
    public function test_documents_exactly_the_routes_it_mounts(): void
    {
        $app = AppFactory::create(null, new TestContainer());
        $registry = new ModuleRegistry([new AiModule()]);
        $registry->registerAll($app);
        $mounted = array_keys($registry->routeOwners());
        $documented = array_map(
            static fn (array $doc): string => strtoupper((string) $doc['method']) . ' ' . $doc['pattern'],
            (new AiModule())->apiDocs(),
        );
        sort($mounted);
        sort($documented);

        self::assertSame($mounted, $documented);
    }

    public function test_every_entry_is_complete(): void
    {
        $missing = [];
        foreach ((new AiModule())->apiDocs() as $doc) {
            $where = "{$doc['method']} {$doc['pattern']}";
            if (trim((string) ($doc['summary'] ?? '')) === '' || ($doc['responses'] ?? []) === []) {
                $missing[] = "{$where}: summary/responses";
            }
            if (($doc['auth'] ?? '') === 'permission' && ($doc['permission'] ?? '') !== 'ai:tokens') {
                $missing[] = "{$where}: permission";
            }
            preg_match_all('/\{([a-zA-Z_]\w*)/', (string) $doc['pattern'], $m);
            $paths = array_column(array_filter($doc['params'] ?? [], static fn (array $p): bool => $p['in'] === 'path'), 'name');
            foreach (array_diff($m[1], $paths) as $placeholder) {
                $missing[] = "{$where}: {$placeholder}";
            }
        }
        self::assertSame([], $missing);
    }
}

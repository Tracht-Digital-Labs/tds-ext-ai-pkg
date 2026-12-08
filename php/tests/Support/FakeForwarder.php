<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Tests\Support;

use Tds\Ext\Ai\Support\Forwarder;

/** Answers panel routes from a table and records every call. */
final class FakeForwarder implements Forwarder
{
    /** @var list<array{method:string, path:string, query:array<string,string>, body:array<string,mixed>|null}> */
    public array $calls = [];

    /** @param array<string, array{status:int, body:mixed}> $answers keyed "METHOD path" */
    public function __construct(private array $answers = [])
    {
    }

    public function call(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $this->calls[] = ['method' => $method, 'path' => $path, 'query' => $query, 'body' => $body];
        return $this->answers["{$method} {$path}"] ?? ['status' => 200, 'body' => ['ok' => true]];
    }

    /** @return array<string,mixed>|null the body of the last call with this method */
    public function lastBody(string $method): ?array
    {
        foreach (array_reverse($this->calls) as $call) {
            if ($call['method'] === $method) {
                return $call['body'];
            }
        }
        return null;
    }
}

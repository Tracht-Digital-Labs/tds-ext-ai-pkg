<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

/**
 * Calls one of the panel's own API routes and returns its answer.
 *
 * The tools go through the routes rather than around them, so every rule a
 * panel save obeys (validation, translation, cache events) holds for a tool
 * call too.
 */
interface Forwarder
{
    /**
     * @param  array<string,string>     $query
     * @param  array<string,mixed>|null $body
     * @return array{status:int, body:mixed}
     */
    public function call(string $method, string $path, array $query = [], ?array $body = null): array;
}

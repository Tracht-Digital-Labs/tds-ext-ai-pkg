<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

/**
 * One tool, described once for both clients: MCP lists it as a tool, the
 * OpenAPI document as an operation of the same name.
 */
final class Tool
{
    /** @param array<string,mixed> $inputSchema JSON Schema of the arguments */
    public function __construct(
        public readonly string $name,
        public readonly string $title,
        public readonly string $description,
        public readonly string $scope,
        public readonly bool $readOnly,
        public readonly array $inputSchema,
    ) {
    }
}

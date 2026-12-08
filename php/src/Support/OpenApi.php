<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

/**
 * The tools as an OpenAPI 3.1 document, for a custom GPT's Actions.
 *
 * One operation per tool, named like the tool, at `POST /ai/v1/tools/{name}`.
 * The GPT imports it from its public URL, so a new tool reaches ChatGPT with
 * the next API release and nothing has to be pasted again.
 */
final class OpenApi
{
    public const TOOL_PATH = '/ai/v1/tools/';

    /** @return array<string,mixed> */
    public static function document(string $serverUrl, string $version): array
    {
        $paths = [];
        foreach (ContentTools::definitions() as $tool) {
            $paths[self::TOOL_PATH . $tool->name] = [
                'post' => [
                    'operationId' => $tool->name,
                    'summary' => $tool->title,
                    'description' => $tool->description,
                    // ChatGPT asks before a call with consequences.
                    'x-openai-isConsequential' => !$tool->readOnly,
                    'requestBody' => [
                        'required' => true,
                        'content' => ['application/json' => ['schema' => $tool->inputSchema]],
                    ],
                    'responses' => [
                        '200' => ['description' => 'Ergebnis', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'additionalProperties' => true]]]],
                        '401' => ['description' => 'Token fehlt, ist abgelaufen oder widerrufen.'],
                        '403' => ['description' => "Dem Token fehlt das Recht {$tool->scope}."],
                        '422' => self::errorResponse(),
                    ],
                ],
            ];
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Tracht Digital Inhalte',
                'version' => $version,
                'description' => McpServer::INSTRUCTIONS,
            ],
            'servers' => [['url' => $serverUrl]],
            'paths' => $paths,
            'components' => [
                'schemas' => new \stdClass(),
                'securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer']],
            ],
            'security' => [['bearer' => []]],
        ];
    }

    /** @return array<string,mixed> */
    private static function errorResponse(): array
    {
        return [
            'description' => 'Nicht möglich, wie angefragt; `error` sagt, was stattdessen zu tun ist.',
            'content' => ['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => ['error' => ['type' => 'string']],
            ]]],
        ];
    }
}

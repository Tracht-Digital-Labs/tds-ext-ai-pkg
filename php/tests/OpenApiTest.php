<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Tests;

use PHPUnit\Framework\TestCase;
use Tds\Ext\Ai\Support\ContentTools;
use Tds\Ext\Ai\Support\OpenApi;

/** ChatGPT sees the same tools as Claude: one operation per tool, named like it. */
final class OpenApiTest extends TestCase
{
    public function test_every_tool_is_one_operation_of_the_same_name(): void
    {
        $doc = OpenApi::document('https://api.example.test', '0.1.0');
        $operations = [];
        foreach ($doc['paths'] as $path => $item) {
            $operations[$item['post']['operationId']] = $path;
        }
        foreach (ContentTools::definitions() as $tool) {
            self::assertSame(OpenApi::TOOL_PATH . $tool->name, $operations[$tool->name] ?? null);
        }
        self::assertCount(count(ContentTools::definitions()), $operations);
    }

    public function test_writing_operations_ask_before_they_run_and_the_document_is_valid_json(): void
    {
        $doc = OpenApi::document('https://api.example.test', '0.1.0');
        self::assertTrue($doc['paths']['/ai/v1/tools/blog_save_draft']['post']['x-openai-isConsequential']);
        self::assertFalse($doc['paths']['/ai/v1/tools/blog_get_post']['post']['x-openai-isConsequential']);
        self::assertSame('https://api.example.test', $doc['servers'][0]['url']);
        // GPT Actions reject an operation description over 300 characters.
        foreach ($doc['paths'] as $item) {
            self::assertLessThanOrEqual(300, mb_strlen($item['post']['description']));
        }
        self::assertStringContainsString('"properties":{}', json_encode($doc, JSON_THROW_ON_ERROR));
    }
}

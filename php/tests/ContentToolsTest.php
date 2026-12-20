<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Tests;

use PHPUnit\Framework\TestCase;
use Tds\Ext\Ai\Support\ContentTools;
use Tds\Ext\Ai\Support\TokenContext;
use Tds\Ext\Ai\Support\ToolError;
use Tds\Ext\Ai\Tests\Support\FakeForwarder;

/**
 * The draft tools write drafts only and leave live content alone; live content
 * changes only through the `*_update_published` tools, which never change the
 * publication state. Every edit keeps what it does not name.
 */
final class ContentToolsTest extends TestCase
{
    private const ONE_BLOG = ['GET /blogs' => ['status' => 200, 'body' => ['blogs' => [['blog_key' => 'journal']]]]];

    public function test_a_new_article_is_saved_as_a_draft_in_the_only_blog(): void
    {
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/router-wechseln' => ['status' => 404, 'body' => ['error' => 'Post not found']],
        ]);
        $out = (new ContentTools($api))->call('blog_save_draft', ['slug' => 'router-wechseln', 'title' => 'Router wechseln', 'body' => 'Text']);

        self::assertTrue($out['created']);
        $sent = $api->lastBody('PUT');
        self::assertTrue($sent['draft']);
        self::assertSame('de', $sent['lang']);
        self::assertSame('allgemein', $sent['category']);
    }

    public function test_a_published_article_is_never_changed(): void
    {
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/live' => ['status' => 200, 'body' => ['slug' => 'live', 'draft' => 0]],
        ]);
        try {
            (new ContentTools($api))->call('blog_save_draft', ['slug' => 'live', 'title' => 'T', 'body' => 'B']);
            self::fail('A published article was written.');
        } catch (ToolError $e) {
            self::assertStringContainsString('veröffentlicht', $e->getMessage());
        }
        self::assertNull($api->lastBody('PUT'));
    }

    public function test_editing_a_draft_keeps_the_fields_it_does_not_name(): void
    {
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/entwurf' => ['status' => 200, 'body' => [
                'draft' => 1, 'excerpt' => 'Anriss', 'category' => 'sicherheit', 'tags' => 'wlan', 'author_id' => 3, 'cover_hint' => null,
            ]],
        ]);
        (new ContentTools($api))->call('blog_save_draft', ['slug' => 'entwurf', 'title' => 'Neu', 'body' => 'Neu']);

        $sent = $api->lastBody('PUT');
        self::assertSame('Anriss', $sent['excerpt']);
        self::assertSame('sicherheit', $sent['category']);
        self::assertSame(3, $sent['author_id']);
        self::assertTrue($sent['draft']);
    }

    public function test_several_blogs_need_a_name(): void
    {
        $api = new FakeForwarder(['GET /blogs' => ['status' => 200, 'body' => ['blogs' => [['blog_key' => 'a'], ['blog_key' => 'b']]]]]);
        $this->expectException(ToolError::class);
        (new ContentTools($api))->call('blog_list_posts', []);
    }

    public function test_a_new_product_is_a_draft(): void
    {
        $api = new FakeForwarder(['POST /shop/products' => ['status' => 201, 'body' => ['id' => 7]]]);
        $out = (new ContentTools($api))->call('shop_create_product', ['slug' => 'x-check', 'title' => 'X', 'category' => 'webauftritt', 'status' => 'published']);

        self::assertSame(7, $out['id']);
        self::assertSame('draft', $api->lastBody('POST')['status']);
    }

    public function test_a_released_product_is_never_changed(): void
    {
        $api = new FakeForwarder(['GET /shop/products/5' => ['status' => 200, 'body' => ['product' => ['status' => 'published']]]]);
        $this->expectException(ToolError::class);
        (new ContentTools($api))->call('shop_update_product', ['id' => 5, 'title' => 'Neu']);
    }

    public function test_a_product_edit_keeps_what_it_does_not_name_and_sends_no_status(): void
    {
        $api = new FakeForwarder(['GET /shop/products/5' => ['status' => 200, 'body' => [
            'product' => ['status' => 'draft', 'kind' => 'digital', 'category' => 'webauftritt', 'editorial_status' => 'published', 'tags' => null, 'brand' => null],
            'translations' => ['de' => ['slug' => 'check', 'title' => 'Alt', 'teaser' => 'T', 'body' => 'B', 'body_format' => 'markdown', 'facts' => '[{"label":"Dauer","value":"1 Woche"}]', 'faq' => null]],
        ]]]);
        (new ContentTools($api))->call('shop_update_product', ['id' => 5, 'title' => 'Neu']);

        $sent = $api->lastBody('PUT');
        self::assertSame('Neu', $sent['title']);
        self::assertSame('digital', $sent['kind']);
        self::assertSame('webauftritt', $sent['category']);
        self::assertSame([['label' => 'Dauer', 'value' => '1 Woche']], $sent['facts']);
        self::assertArrayNotHasKey('status', $sent);
        self::assertArrayNotHasKey('faq', $sent);
    }

    public function test_a_route_refusal_reaches_the_model_with_its_message(): void
    {
        $api = new FakeForwarder(['POST /shop/products' => ['status' => 422, 'body' => ['error' => 'Titel fehlt.']]]);
        $this->expectExceptionMessage('Titel fehlt.');
        (new ContentTools($api))->call('shop_create_product', ['slug' => 'x-check', 'category' => 'webauftritt']);
    }

    public function test_there_is_no_tool_that_publishes_unpublishes_or_deletes(): void
    {
        foreach (ContentTools::definitions() as $tool) {
            self::assertDoesNotMatchRegularExpression('/(^|_)(un)?publish(_|$)|delete|remove|offer|price/', $tool->name);
        }
    }

    public function test_editing_a_published_article_keeps_it_live_with_its_date_and_unnamed_fields(): void
    {
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/live' => ['status' => 200, 'body' => [
                'draft' => 0, 'title' => 'Alt', 'body' => 'Alter Text', 'excerpt' => 'Anriss', 'meta_description' => 'Meta',
                'category' => 'sicherheit', 'tags' => 'wlan', 'author_id' => 3, 'cover_hint' => 'router', 'published_at' => '2026-01-01 10:00:00',
            ]],
        ]);
        $out = (new ContentTools($api))->call('blog_update_published', ['slug' => 'live', 'body' => 'Neuer Text']);

        $sent = $api->lastBody('PUT');
        self::assertTrue($out['live']);
        self::assertFalse($sent['draft']);
        self::assertSame('Neuer Text', $sent['body']);
        self::assertSame('Alt', $sent['title']);
        self::assertSame('Meta', $sent['meta_description']);
        self::assertSame('sicherheit', $sent['category']);
        self::assertSame('router', $sent['cover_hint']);
        self::assertArrayNotHasKey('published_at', $sent, 'the route keeps the stored date');
    }

    public function test_editing_a_published_article_never_erases_its_answer_blocks(): void
    {
        // The route writes whole records: an answer block the tool leaves out
        // is gone from the live article.
        $faq = [['question' => 'Wie lange?', 'answer' => 'Zwei Wochen.']];
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/live' => ['status' => 200, 'body' => [
                'draft' => 0, 'title' => 'Alt', 'body' => 'Alter Text',
                'short_answer' => 'Ja, ab 490 €.', 'related_product' => 'website-check', 'faq' => $faq,
            ]],
        ]);
        (new ContentTools($api))->call('blog_update_published', ['slug' => 'live', 'body' => 'Neuer Text']);

        $sent = $api->lastBody('PUT');
        self::assertSame('Ja, ab 490 €.', $sent['short_answer']);
        self::assertSame('website-check', $sent['related_product']);
        self::assertSame($faq, $sent['faq']);
    }

    public function test_a_live_edit_can_set_and_clear_an_answer_block(): void
    {
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/live' => ['status' => 200, 'body' => [
                'draft' => 0, 'title' => 'Alt', 'body' => 'Text', 'short_answer' => 'Alt.', 'related_product' => 'website-check',
            ]],
        ]);
        (new ContentTools($api))->call('blog_update_published', ['slug' => 'live', 'short_answer' => 'Neu.', 'related_product' => null]);

        $sent = $api->lastBody('PUT');
        self::assertSame('Neu.', $sent['short_answer']);
        self::assertNull($sent['related_product']);
        self::assertSame([], $sent['faq']);
    }

    public function test_a_draft_takes_the_answer_blocks_it_names_and_keeps_the_rest(): void
    {
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/entwurf' => ['status' => 200, 'body' => [
                'draft' => 1, 'short_answer' => 'Gespeichert.', 'related_product' => 'backup-einrichten-und-testen',
            ]],
        ]);
        $faq = [['question' => 'Was kostet es?', 'answer' => 'Ab 232 €.']];
        (new ContentTools($api))->call('blog_save_draft', ['slug' => 'entwurf', 'title' => 'T', 'body' => 'B', 'faq' => $faq]);

        $sent = $api->lastBody('PUT');
        self::assertSame($faq, $sent['faq']);
        self::assertSame('Gespeichert.', $sent['short_answer']);
        self::assertSame('backup-einrichten-und-testen', $sent['related_product']);
    }

    public function test_reading_an_article_returns_its_answer_blocks(): void
    {
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/live' => ['status' => 200, 'body' => [
                'draft' => 0, 'short_answer' => 'Ja.', 'related_product' => 'website-check', 'faq' => [],
            ]],
        ]);
        $post = (new ContentTools($api))->call('blog_get_post', ['slug' => 'live']);

        self::assertSame('Ja.', $post['short_answer']);
        self::assertSame('website-check', $post['related_product']);
        self::assertSame([], $post['faq']);
    }

    public function test_both_article_tools_take_the_answer_blocks_with_the_route_limits(): void
    {
        foreach (['blog_save_draft', 'blog_update_published'] as $name) {
            $props = ContentTools::find($name)?->inputSchema['properties'] ?? [];
            self::assertSame(400, $props['short_answer']['maxLength'] ?? null, $name);
            self::assertSame('^[a-z0-9-]{1,100}
    {
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/entwurf' => ['status' => 200, 'body' => ['draft' => 1, 'title' => 'T', 'body' => 'B']],
        ]);
        $this->expectExceptionMessage('blog_save_draft');
        (new ContentTools($api))->call('blog_update_published', ['slug' => 'entwurf', 'body' => 'Neu']);
    }

    public function test_editing_a_released_product_sends_no_status(): void
    {
        $api = new FakeForwarder(['GET /shop/products/5' => ['status' => 200, 'body' => [
            'product' => ['status' => 'published', 'kind' => 'digital', 'category' => 'webauftritt'],
            'translations' => ['de' => ['slug' => 'check', 'title' => 'Alt', 'teaser' => 'T', 'body' => 'B']],
        ]]]);
        $out = (new ContentTools($api))->call('shop_update_published', ['id' => 5, 'summary' => 'Kurz gesagt.']);

        $sent = $api->lastBody('PUT');
        self::assertSame('published', $out['status']);
        self::assertSame('Kurz gesagt.', $sent['summary']);
        self::assertSame('Alt', $sent['title']);
        self::assertArrayNotHasKey('status', $sent);
    }

    public function test_the_live_product_tool_refuses_a_draft(): void
    {
        $api = new FakeForwarder(['GET /shop/products/5' => ['status' => 200, 'body' => ['product' => ['status' => 'draft']]]]);
        $this->expectExceptionMessage('shop_update_product');
        (new ContentTools($api))->call('shop_update_published', ['id' => 5, 'title' => 'Neu']);
    }

    public function test_a_draft_scope_does_not_reach_live_content(): void
    {
        $names = array_map(static fn ($t): string => $t->name, ContentTools::availableTo(new TokenContext(1, null, ['blog:read', 'blog:write', 'shop:read', 'shop:write'])));
        self::assertNotContains('blog_update_published', $names);
        self::assertNotContains('shop_update_published', $names);
    }

    public function test_a_principal_sees_only_the_tools_of_its_scopes(): void
    {
        $names = array_map(static fn ($t): string => $t->name, ContentTools::availableTo(new TokenContext(1, null, ['blog:read'])));
        self::assertSame(['blog_list_posts', 'blog_get_post'], $names);
    }
}
, $props['related_product']['pattern'] ?? null, $name);
            self::assertSame(6, $props['faq']['maxItems'] ?? null, $name);
            self::assertSame(200, $props['faq']['items']['properties']['question']['maxLength'] ?? null, $name);
            self::assertSame(1000, $props['faq']['items']['properties']['answer']['maxLength'] ?? null, $name);
        }
    }

    public function test_the_live_article_tool_refuses_a_draft(): void
    {
        $api = new FakeForwarder(self::ONE_BLOG + [
            'GET /blogs/journal/posts/entwurf' => ['status' => 200, 'body' => ['draft' => 1, 'title' => 'T', 'body' => 'B']],
        ]);
        $this->expectExceptionMessage('blog_save_draft');
        (new ContentTools($api))->call('blog_update_published', ['slug' => 'entwurf', 'body' => 'Neu']);
    }

    public function test_editing_a_released_product_sends_no_status(): void
    {
        $api = new FakeForwarder(['GET /shop/products/5' => ['status' => 200, 'body' => [
            'product' => ['status' => 'published', 'kind' => 'digital', 'category' => 'webauftritt'],
            'translations' => ['de' => ['slug' => 'check', 'title' => 'Alt', 'teaser' => 'T', 'body' => 'B']],
        ]]]);
        $out = (new ContentTools($api))->call('shop_update_published', ['id' => 5, 'summary' => 'Kurz gesagt.']);

        $sent = $api->lastBody('PUT');
        self::assertSame('published', $out['status']);
        self::assertSame('Kurz gesagt.', $sent['summary']);
        self::assertSame('Alt', $sent['title']);
        self::assertArrayNotHasKey('status', $sent);
    }

    public function test_the_live_product_tool_refuses_a_draft(): void
    {
        $api = new FakeForwarder(['GET /shop/products/5' => ['status' => 200, 'body' => ['product' => ['status' => 'draft']]]]);
        $this->expectExceptionMessage('shop_update_product');
        (new ContentTools($api))->call('shop_update_published', ['id' => 5, 'title' => 'Neu']);
    }

    public function test_a_draft_scope_does_not_reach_live_content(): void
    {
        $names = array_map(static fn ($t): string => $t->name, ContentTools::availableTo(new TokenContext(1, null, ['blog:read', 'blog:write', 'shop:read', 'shop:write'])));
        self::assertNotContains('blog_update_published', $names);
        self::assertNotContains('shop_update_published', $names);
    }

    public function test_a_principal_sees_only_the_tools_of_its_scopes(): void
    {
        $names = array_map(static fn ($t): string => $t->name, ContentTools::availableTo(new TokenContext(1, null, ['blog:read'])));
        self::assertSame(['blog_list_posts', 'blog_get_post'], $names);
    }
}

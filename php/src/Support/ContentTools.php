<?php
declare(strict_types=1);

namespace Tds\Ext\Ai\Support;

use Closure;
use Tds\Frontend\Contract\UserContext;

/**
 * The tools an AI client may call: read the journal and the shop, and create or
 * edit DRAFTS in both.
 *
 * Every tool goes through the panel's own route ({@see Forwarder}), so its
 * validation, translation and cache events apply unchanged. On top of that:
 *
 * - Nothing new goes live. A new article is always saved with `draft: true`, a
 *   product never carries a status, and there is no publish or unpublish tool.
 * - The draft tools leave live content alone. Saving a published article as a
 *   draft would take it off the journal, and a product edit is visible at
 *   once, so both refuse a published target.
 * - Live content changes only through the two `*_update_published` tools and
 *   their own scopes (`*:edit-published`), which a token carries only when its
 *   issuer ticked them. They change text and fields, never the publication
 *   state, date, prices or offers, and refuse a draft.
 * - An edit keeps what it does not name. The panel routes write whole records
 *   (a missing category becomes `allgemein`), so an edit reads the record first
 *   and lays the given fields over it.
 * - Prices and offers stay in the panel.
 */
final class ContentTools
{
    private const SLUG = '^[a-z0-9-]{2,120}$';

    /** Product fields a tool may set, as the shop route names them. */
    private const PRODUCT_FIELDS = [
        'slug', 'title', 'teaser', 'category', 'kind', 'body', 'metaTitle', 'metaDescription',
        'summary', 'facts', 'faq', 'tags', 'brand',
    ];

    /** @param Closure(int):(list<string>|null)|null $problems the shop's readiness check */
    public function __construct(
        private readonly Forwarder $api,
        private readonly ?Closure $problems = null,
    ) {
    }

    /** @return list<Tool> */
    public static function definitions(): array
    {
        $blog = ['type' => 'string', 'description' => 'Schlüssel des Blogs. Weglassen, wenn es nur einen gibt.'];
        $lang = ['type' => 'string', 'enum' => ['de', 'en'], 'default' => 'de', 'description' => 'Sprache; Deutsch zuerst.'];
        $slug = ['type' => 'string', 'pattern' => self::SLUG, 'description' => 'Adresse: Kleinbuchstaben, Ziffern, Bindestriche.'];
        $id = ['type' => 'integer', 'minimum' => 1, 'description' => 'Produkt-ID aus shop_list_products.'];
        $productFields = [
            'slug' => $slug,
            'title' => ['type' => 'string', 'description' => 'Produktname.'],
            'teaser' => ['type' => 'string', 'description' => 'Ein bis zwei Sätze unter dem Titel.'],
            'category' => ['type' => 'string', 'pattern' => '^[a-z0-9-]{2,60}$', 'description' => 'Kategorie-Slug aus shop_list_categories.'],
            'kind' => ['type' => 'string', 'enum' => ['affiliate', 'digital'], 'description' => 'affiliate = Partnerprodukt, digital = eigene Leistung.'],
            'body' => ['type' => 'string', 'description' => 'Beschreibung in Markdown. Eigene Leistungen gliedern sich in „## Das ist enthalten“, „## So läuft es ab“, „## Nicht enthalten“, „## Gut zu wissen“.'],
            'metaTitle' => ['type' => 'string', 'maxLength' => 70, 'description' => 'Seitentitel für Suchmaschinen, falls kürzer als der Name nötig.'],
            'metaDescription' => ['type' => 'string', 'maxLength' => 160, 'description' => 'Beschreibung für Suchergebnisse.'],
            'summary' => ['type' => 'string', 'maxLength' => 400, 'description' => '„Kurz gesagt“: die vollständige Antwort in zwei bis drei Sätzen.'],
            'facts' => [
                'type' => 'array',
                'description' => 'Auf einen Blick, z. B. Umfang, Dauer, Aufwand, Ergebnis.',
                'items' => ['type' => 'object', 'properties' => ['label' => ['type' => 'string'], 'value' => ['type' => 'string']], 'required' => ['label', 'value']],
            ],
            'faq' => [
                'type' => 'array',
                'description' => 'Häufige Fragen mit Antworten.',
                'items' => ['type' => 'object', 'properties' => ['q' => ['type' => 'string'], 'a' => ['type' => 'string']], 'required' => ['q', 'a']],
            ],
            'tags' => ['type' => 'string', 'description' => 'Schlagwörter, durch Komma getrennt.'],
            'brand' => ['type' => 'string', 'description' => 'Marke (Partnerprodukte).'],
        ];
        // The article's answer blocks (blog-cms 0.3.11), with the route's own limits.
        $answerFields = [
            'short_answer' => ['type' => 'string', 'maxLength' => 400, 'description' => 'Kurzantwort über dem Text: die Antwort auf den Titel in zwei bis drei Sätzen.'],
            'related_product' => ['type' => 'string', 'pattern' => '^[a-z0-9-]{1,100}$', 'description' => 'Slug der passenden Shop-Leistung in dieser Sprache, aus shop_list_products.'],
            'faq' => [
                'type' => 'array',
                'maxItems' => 6,
                'description' => 'Häufige Fragen am Artikelende; die Antwort steht im ersten Satz.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'question' => ['type' => 'string', 'maxLength' => 200],
                        'answer' => ['type' => 'string', 'maxLength' => 1000],
                    ],
                    'required' => ['question', 'answer'],
                ],
            ],
        ];
        $none = ['type' => 'object', 'properties' => new \stdClass()];

        return [
            new Tool(
                'blog_list_posts',
                'Ratgeber-Artikel auflisten',
                'Listet die Artikel des Ratgebers mit Adresse, Sprache, Titel, Kategorie und ob es ein Entwurf ist.',
                'blog:read',
                true,
                ['type' => 'object', 'properties' => ['blog' => $blog, 'lang' => $lang]],
            ),
            new Tool(
                'blog_get_post',
                'Ratgeber-Artikel lesen',
                'Liest einen Artikel vollständig: Text in Markdown, Kurzantwort, passende Leistung und FAQ.',
                'blog:read',
                true,
                ['type' => 'object', 'properties' => ['blog' => $blog, 'slug' => $slug, 'lang' => $lang], 'required' => ['slug']],
            ),
            new Tool(
                'blog_save_draft',
                'Ratgeber-Entwurf speichern',
                'Legt einen Artikel als Entwurf an oder ändert einen Entwurf. Veröffentlichte Artikel werden nicht verändert; '
                    . 'veröffentlicht wird im Panel. Nicht angegebene Felder eines bestehenden Entwurfs bleiben erhalten.',
                'blog:write',
                false,
                [
                    'type' => 'object',
                    'properties' => [
                        'blog' => $blog,
                        'slug' => $slug,
                        'lang' => $lang,
                        'title' => ['type' => 'string', 'description' => 'Überschrift; nennt den Gegenstand.'],
                        'body' => ['type' => 'string', 'description' => 'Artikeltext in Markdown, Zwischenüberschriften ab ##.'],
                        'excerpt' => ['type' => 'string', 'description' => 'Anriss für Übersichten, ein bis zwei Sätze.'],
                        'meta_description' => ['type' => 'string', 'maxLength' => 160, 'description' => 'Beschreibung für Suchergebnisse.'],
                        'category' => ['type' => 'string', 'description' => 'Kategorie, z. B. aus blog_list_posts.'],
                        'tags' => ['type' => 'string', 'description' => 'Schlagwörter, durch Komma getrennt.'],
                    ] + $answerFields,
                    'required' => ['slug', 'title', 'body'],
                ],
            ),
            new Tool(
                'shop_list_categories',
                'Shop-Kategorien auflisten',
                'Listet die Kategorien des Shops mit Slug und Namen.',
                'shop:read',
                true,
                $none,
            ),
            new Tool(
                'shop_list_products',
                'Shop-Produkte auflisten',
                'Listet alle Produkte mit ID, Status, Kategorie und Titeln.',
                'shop:read',
                true,
                $none,
            ),
            new Tool(
                'shop_get_product',
                'Shop-Produkt lesen',
                'Liest ein Produkt mit allen Sprachfassungen und Angeboten.',
                'shop:read',
                true,
                ['type' => 'object', 'properties' => ['id' => $id], 'required' => ['id']],
            ),
            new Tool(
                'shop_check_product',
                'Shop-Produkt prüfen',
                'Nennt, was einem Produkt zur Freigabe noch fehlt. Leer heißt: bereit für die Freigabe im Panel.',
                'shop:read',
                true,
                ['type' => 'object', 'properties' => ['id' => $id], 'required' => ['id']],
            ),
            new Tool(
                'shop_create_product',
                'Shop-Produkt als Entwurf anlegen',
                'Legt ein Produkt in einer Sprache als Entwurf an. Preise, Angebote und die Freigabe bleiben im Panel.',
                'shop:write',
                false,
                ['type' => 'object', 'properties' => ['lang' => $lang] + $productFields, 'required' => ['slug', 'title', 'category']],
            ),
            new Tool(
                'shop_update_product',
                'Shop-Entwurf ändern',
                'Ändert eine Sprachfassung eines nicht freigegebenen Produkts oder legt sie an. Nicht angegebene Felder bleiben erhalten; '
                    . 'freigegebene Produkte werden nicht verändert.',
                'shop:write',
                false,
                ['type' => 'object', 'properties' => ['id' => $id, 'lang' => $lang] + $productFields, 'required' => ['id']],
            ),
            new Tool(
                'blog_update_published',
                'Veröffentlichten Ratgeber-Artikel überarbeiten',
                'Ändert Text und Felder eines veröffentlichten Artikels; die Änderung ist sofort live. Er bleibt veröffentlicht, '
                    . 'Datum und Adresse bleiben. Nicht angegebene Felder bleiben erhalten. Für Entwürfe blog_save_draft nehmen.',
                'blog:edit-published',
                false,
                [
                    'type' => 'object',
                    'properties' => [
                        'blog' => $blog,
                        'slug' => $slug,
                        'lang' => $lang,
                        'title' => ['type' => 'string', 'description' => 'Überschrift; nennt den Gegenstand.'],
                        'body' => ['type' => 'string', 'description' => 'Vollständiger Artikeltext in Markdown, Zwischenüberschriften ab ##.'],
                        'excerpt' => ['type' => 'string', 'description' => 'Anriss für Übersichten, ein bis zwei Sätze.'],
                        'meta_description' => ['type' => 'string', 'maxLength' => 160, 'description' => 'Beschreibung für Suchergebnisse.'],
                        'tags' => ['type' => 'string', 'description' => 'Schlagwörter, durch Komma getrennt.'],
                    ] + $answerFields,
                    'required' => ['slug'],
                ],
            ),
            new Tool(
                'shop_update_published',
                'Freigegebenes Shop-Produkt überarbeiten',
                'Ändert eine Sprachfassung eines freigegebenen Produkts; die Änderung ist sofort live. Status, Preise und Angebote '
                    . 'bleiben. Nicht angegebene Felder bleiben erhalten. Für Entwürfe shop_update_product nehmen.',
                'shop:edit-published',
                false,
                ['type' => 'object', 'properties' => ['id' => $id, 'lang' => $lang] + $productFields, 'required' => ['id']],
            ),
        ];
    }

    /** The tools a principal may call. @return list<Tool> */
    public static function availableTo(UserContext $who): array
    {
        return array_values(array_filter(self::definitions(), static fn (Tool $t): bool => $who->has($t->scope)));
    }

    public static function find(string $name): ?Tool
    {
        foreach (self::definitions() as $tool) {
            if ($tool->name === $name) {
                return $tool;
            }
        }
        return null;
    }

    /**
     * @param  array<string,mixed> $args
     * @return array<string,mixed>
     */
    public function call(string $name, array $args): array
    {
        return match ($name) {
            'blog_list_posts' => $this->blogListPosts($args),
            'blog_get_post' => $this->blogGetPost($args),
            'blog_save_draft' => $this->blogSaveDraft($args),
            'shop_list_categories' => $this->expect('GET', '/shop/categories'),
            'shop_list_products' => $this->expect('GET', '/shop/products'),
            'shop_get_product' => $this->expect('GET', '/shop/products/' . self::id($args)),
            'shop_check_product' => $this->shopCheckProduct($args),
            'shop_create_product' => $this->shopCreateProduct($args),
            'shop_update_product' => $this->shopUpdateProduct($args, false),
            'blog_update_published' => $this->blogUpdatePublished($args),
            'shop_update_published' => $this->shopUpdateProduct($args, true),
            default => throw new ToolError("Unbekanntes Werkzeug: {$name}"),
        };
    }

    /** @param array<string,mixed> $args @return array<string,mixed> */
    private function blogListPosts(array $args): array
    {
        $blog = $this->blogKey($args);
        $lang = isset($args['lang']) ? self::lang($args) : null;
        $posts = [];
        foreach ((array) ($this->expect('GET', "/blogs/{$blog}/posts")['posts'] ?? []) as $post) {
            if (!is_array($post) || ($lang !== null && ($post['lang'] ?? null) !== $lang)) {
                continue;
            }
            $posts[] = [
                'slug' => $post['slug'] ?? null,
                'lang' => $post['lang'] ?? null,
                'title' => $post['title'] ?? null,
                'category' => $post['category'] ?? null,
                'draft' => (bool) ($post['draft'] ?? false),
                'publishedAt' => $post['published_at'] ?? null,
                'updatedAt' => $post['updated_at'] ?? null,
            ];
        }
        return ['blog' => $blog, 'posts' => $posts];
    }

    /** @param array<string,mixed> $args @return array<string,mixed> */
    private function blogGetPost(array $args): array
    {
        $blog = $this->blogKey($args);
        $post = $this->expect('GET', "/blogs/{$blog}/posts/" . self::slug($args), ['lang' => self::lang($args)]);
        $post['draft'] = (bool) ($post['draft'] ?? false);
        return $post;
    }

    /** @param array<string,mixed> $args @return array<string,mixed> */
    private function blogSaveDraft(array $args): array
    {
        $blog = $this->blogKey($args);
        $slug = self::slug($args);
        $lang = self::lang($args);
        $path = "/blogs/{$blog}/posts/{$slug}";

        $read = $this->api->call('GET', $path, ['lang' => $lang]);
        $current = null;
        if ($read['status'] === 200 && is_array($read['body'])) {
            $current = $read['body'];
        } elseif ($read['status'] !== 404) {
            throw self::failure($read);
        }
        if ($current !== null && !(bool) ($current['draft'] ?? false)) {
            throw new ToolError(
                'Dieser Artikel ist veröffentlicht. Über die KI-Schnittstelle werden nur Entwürfe angelegt und geändert; '
                . 'einen veröffentlichten Artikel bitte im Panel bearbeiten oder unter einer neuen Adresse als Entwurf schreiben.',
            );
        }

        $kept = static fn (string $field, mixed $fallback): mixed => $args[$field] ?? $current[$field] ?? $fallback;
        $this->expect('PUT', $path, [], [
            'lang' => $lang,
            'title' => self::text($args, 'title'),
            'body' => self::text($args, 'body'),
            'draft' => true,
            'excerpt' => (string) $kept('excerpt', ''),
            'meta_description' => $kept('meta_description', null),
            'category' => (string) $kept('category', 'allgemein'),
            'tags' => $kept('tags', null),
            'short_answer' => $kept('short_answer', null),
            'related_product' => $kept('related_product', null),
            'faq' => $kept('faq', []),
            'cover_hint' => $current['cover_hint'] ?? null,
            'author_id' => $current['author_id'] ?? null,
        ]);
        return ['blog' => $blog, 'slug' => $slug, 'lang' => $lang, 'draft' => true, 'created' => $current === null];
    }

    /** @param array<string,mixed> $args @return array<string,mixed> */
    private function blogUpdatePublished(array $args): array
    {
        $blog = $this->blogKey($args);
        $slug = self::slug($args);
        $lang = self::lang($args);
        $path = "/blogs/{$blog}/posts/{$slug}";

        $current = $this->expect('GET', $path, ['lang' => $lang]);
        if ((bool) ($current['draft'] ?? true)) {
            throw new ToolError('Dieser Artikel ist ein Entwurf; Entwürfe ändert blog_save_draft.');
        }

        // published_at is left out: the route keeps the stored date for a
        // non-draft save, and the article never leaves the journal.
        $kept = static fn (string $field): mixed => array_key_exists($field, $args) ? $args[$field] : ($current[$field] ?? null);
        $this->expect('PUT', $path, [], [
            'lang' => $lang,
            'title' => (string) $kept('title'),
            'body' => (string) $kept('body'),
            'draft' => false,
            'excerpt' => (string) ($kept('excerpt') ?? ''),
            'meta_description' => $kept('meta_description'),
            'category' => (string) ($current['category'] ?? 'allgemein'),
            'tags' => $kept('tags'),
            // The route writes whole records: an answer block left out here
            // would be erased on the live article.
            'short_answer' => $kept('short_answer'),
            'related_product' => $kept('related_product'),
            'faq' => $kept('faq') ?? [],
            'cover_hint' => $current['cover_hint'] ?? null,
            'author_id' => $current['author_id'] ?? null,
        ]);
        return ['blog' => $blog, 'slug' => $slug, 'lang' => $lang, 'draft' => false, 'live' => true];
    }

    /** @param array<string,mixed> $args @return array<string,mixed> */
    private function shopCheckProduct(array $args): array
    {
        $id = self::id($args);
        $problems = $this->problems === null ? null : ($this->problems)($id);
        if ($problems === null) {
            throw new ToolError("Produkt {$id} gibt es nicht.");
        }
        return ['id' => $id, 'ready' => $problems === [], 'problems' => $problems];
    }

    /** @param array<string,mixed> $args @return array<string,mixed> */
    private function shopCreateProduct(array $args): array
    {
        $lang = self::lang($args);
        $created = $this->expect('POST', '/shop/products', [], ['lang' => $lang, 'status' => 'draft'] + self::productFields($args));
        return ['id' => (int) ($created['id'] ?? 0), 'lang' => $lang, 'status' => 'draft'];
    }

    /** @param array<string,mixed> $args @return array<string,mixed> */
    private function shopUpdateProduct(array $args, bool $published): array
    {
        $id = self::id($args);
        $lang = self::lang($args);
        $current = $this->expect('GET', "/shop/products/{$id}");
        $product = (array) ($current['product'] ?? []);
        $isPublished = ($product['status'] ?? null) === 'published';
        if ($isPublished && !$published) {
            throw new ToolError(
                "Produkt {$id} ist freigegeben. shop_update_product ändert nur Entwürfe; "
                . 'ein freigegebenes Produkt ändert shop_update_published (eigenes Recht) oder das Panel.',
            );
        }
        if (!$isPublished && $published) {
            throw new ToolError("Produkt {$id} ist nicht freigegeben; Entwürfe ändert shop_update_product.");
        }

        $translation = (array) ($current['translations'][$lang] ?? []);
        $stored = [
            'kind' => $product['kind'] ?? null,
            'editorialStatus' => $product['editorial_status'] ?? null,
            'category' => $product['category'] ?? null,
            'tags' => $product['tags'] ?? null,
            'brand' => $product['brand'] ?? null,
            'slug' => $translation['slug'] ?? null,
            'title' => $translation['title'] ?? null,
            'teaser' => $translation['teaser'] ?? null,
            'body' => $translation['body'] ?? null,
            'bodyFormat' => $translation['body_format'] ?? null,
            'metaDescription' => $translation['meta_description'] ?? null,
            'metaTitle' => $translation['meta_title'] ?? null,
            'summary' => $translation['summary'] ?? null,
            'facts' => self::decodeList($translation['facts'] ?? null),
            'faq' => self::decodeList($translation['faq'] ?? null),
        ];
        $merged = self::productFields($args) + array_filter($stored, static fn (mixed $v): bool => $v !== null);

        $this->expect('PUT', "/shop/products/{$id}", [], ['lang' => $lang] + $merged);
        return ['id' => $id, 'lang' => $lang, 'status' => (string) ($product['status'] ?? 'draft')];
    }

    /** The blog to work in: the named one, or the only one there is. @param array<string,mixed> $args */
    private function blogKey(array $args): string
    {
        $named = $args['blog'] ?? null;
        if (is_string($named) && $named !== '') {
            if (preg_match('/^[a-z0-9-]+$/', $named) !== 1) {
                throw new ToolError('`blog` ist ein Schlüssel aus Kleinbuchstaben, Ziffern und Bindestrichen.');
            }
            return $named;
        }
        $keys = [];
        foreach ((array) ($this->expect('GET', '/blogs')['blogs'] ?? []) as $blog) {
            if (is_array($blog) && isset($blog['blog_key'])) {
                $keys[] = (string) $blog['blog_key'];
            }
        }
        return match (count($keys)) {
            0 => throw new ToolError('Es ist noch kein Blog angelegt.'),
            1 => $keys[0],
            default => throw new ToolError('Es gibt mehrere Blogs (' . implode(', ', $keys) . '). Bitte `blog` angeben.'),
        };
    }

    /**
     * Call a route and return its JSON object, or fail with the route's message.
     *
     * @param  array<string,string>     $query
     * @param  array<string,mixed>|null $body
     * @return array<string,mixed>
     */
    private function expect(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $answer = $this->api->call($method, $path, $query, $body);
        if ($answer['status'] >= 400) {
            throw self::failure($answer);
        }
        return is_array($answer['body']) ? $answer['body'] : [];
    }

    /** @param array{status:int, body:mixed} $answer */
    private static function failure(array $answer): ToolError
    {
        $body = is_array($answer['body']) ? $answer['body'] : [];
        $message = is_string($body['error'] ?? null) ? $body['error'] : "Die API antwortete mit HTTP {$answer['status']}.";
        if (isset($body['problems']) && is_array($body['problems'])) {
            $message .= ' ' . implode(' ', array_map('strval', $body['problems']));
        }
        return new ToolError($message);
    }

    /** @param array<string,mixed> $args @return array<string,mixed> */
    private static function productFields(array $args): array
    {
        return array_intersect_key($args, array_flip(self::PRODUCT_FIELDS));
    }

    /** @param array<string,mixed> $args */
    private static function slug(array $args): string
    {
        $slug = $args['slug'] ?? null;
        if (!is_string($slug) || preg_match('/' . self::SLUG . '/', $slug) !== 1) {
            throw new ToolError('`slug` fehlt oder ist ungültig: 2–120 Kleinbuchstaben, Ziffern und Bindestriche.');
        }
        return $slug;
    }

    /** @param array<string,mixed> $args */
    private static function lang(array $args): string
    {
        $lang = $args['lang'] ?? 'de';
        if (!in_array($lang, ['de', 'en'], true)) {
            throw new ToolError('`lang` ist `de` oder `en`.');
        }
        return $lang;
    }

    /** @param array<string,mixed> $args */
    private static function id(array $args): int
    {
        $id = $args['id'] ?? null;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            throw new ToolError('`id` fehlt; die Produkt-ID steht in shop_list_products.');
        }
        if ((int) $id < 1) {
            throw new ToolError('`id` ist eine positive Zahl.');
        }
        return (int) $id;
    }

    /** @param array<string,mixed> $args */
    private static function text(array $args, string $field): string
    {
        $value = $args[$field] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new ToolError("`{$field}` fehlt.");
        }
        return $value;
    }

    /** @return list<mixed>|null */
    private static function decodeList(mixed $stored): ?array
    {
        if (is_array($stored)) {
            return array_values($stored);
        }
        if (!is_string($stored) || $stored === '') {
            return null;
        }
        $decoded = json_decode($stored, true);
        return is_array($decoded) ? array_values($decoded) : null;
    }
}

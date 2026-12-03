<?php
namespace WackyStudio\Flatblog\Schema;

use WackyStudio\Flatblog\Factories\PostEntityFactory;
use WackyStudio\Flatblog\Images\ImageOptions;
use WackyStudio\Flatblog\Vite\ViteTags;

/**
 * JSON Schemas (draft 2020-12) for config.yml and for the settings.yml of a
 * page and of a post, built from the code that reads them, so they can't drift:
 * the required post keys are PostEntityFactory::REQUIRED, the image keys come
 * from ImageOptions and the Vite defaults from ViteTags.
 *
 * Only what the engine reads is described. Sites keep their own keys (every
 * object allows additional properties), and templates receive them as they are.
 *
 * A settings.yml is validated after its `@import(...)` lines are replaced, and
 * before `file:` and `dir:` references are resolved: a reference is a string.
 * Uses only: type, properties, required, items, enum, minimum, maximum, not,
 * anyOf, default, description (see SchemaValidator).
 */
final class SiteSchema
{
    const DIALECT = 'https://json-schema.org/draft/2020-12/schema';

    /**
     * config.yml `markdown:` values (see `markdownParser` in src/dependencies.php).
     */
    const MARKDOWN = ['commonmark', 'parsedown'];

    /**
     * @return array<string, array> config, page and post.
     */
    public function all(): array
    {
        return ['config' => $this->configFile(), 'page' => $this->page(), 'post' => $this->post()];
    }

    public function configFile(): array
    {
        $template = ['type' => 'string', 'description' => 'A Blade view name, e.g. posts.single for resources/views/posts/single.blade.php.'];

        return [
            '$schema' => self::DIALECT,
            'title' => 'flatblog config.yml',
            'type' => 'object',
            'required' => ['posts'],
            'properties' => [
                'site-domain' => ['type' => 'string', 'description' => 'Prefixed to every URL in build/sitemap.txt, e.g. https://example.com (no trailing slash).'],
                'skip-sitemap' => ['type' => 'boolean', 'default' => false, 'description' => 'true: write no build/sitemap.txt.'],
                'markdown' => ['enum' => self::MARKDOWN, 'default' => 'commonmark', 'description' => 'The Markdown parser. parsedown reproduces engines before 1.0 byte for byte.'],
                'posts' => [
                    'type' => 'object',
                    'required' => ['templates'],
                    'properties' => [
                        'prefix' => ['type' => 'string', 'description' => 'URL prefix of posts, lists and categories, e.g. blog. Lists and categories use posts when unset.'],
                        'paginate-lists-at' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Posts per list page; more posts add /<prefix>/page/2/ and so on. Unset: one list page.'],
                        'templates' => [
                            'type' => 'object',
                            'required' => ['all-posts', 'all-categories'],
                            'properties' => [
                                'single' => $template + ['description' => 'View for each post. Needed once there is a post.'],
                                'all-posts' => $template + ['description' => 'View for the list of posts (and its pagination pages).'],
                                'single-category' => $template + ['description' => 'View for each category page. Needed once there is a post.'],
                                'all-categories' => $template + ['description' => 'View for the list of categories.'],
                            ],
                        ],
                    ],
                ],
                'pages' => [
                    'type' => 'object',
                    'properties' => [
                        'frontpage' => ['type' => 'string', 'description' => 'The page folder under pages/ that becomes / (build/index.html), e.g. home. Compared ignoring ASCII case.'],
                    ],
                ],
                'images' => [
                    'description' => 'Opts into the image pipeline (docs/images.md). Any value but false opts in; every key is optional.',
                    'anyOf' => [
                        ['type' => 'boolean'],
                        ['type' => 'null'],
                        [
                            'type' => 'object',
                            'properties' => [
                                'nested' => ['type' => 'boolean', 'default' => false, 'description' => 'true: images/<entity folder>/<name> instead of images/<name>.'],
                                'widths' => ['anyOf' => [['type' => 'integer', 'minimum' => 1], ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1]]], 'default' => [], 'description' => 'Resized copies in pixels, e.g. [480, 960, 1600]. Never enlarged.'],
                                'formats' => ['anyOf' => [['enum' => ImageOptions::FORMATS], ['type' => 'array', 'items' => ['enum' => ImageOptions::FORMATS]]], 'default' => [], 'description' => 'Extra encodings.'],
                                'quality' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => ImageOptions::DEFAULT_QUALITY],
                                'driver' => ['enum' => ImageOptions::DRIVERS, 'default' => 'auto'],
                            ],
                        ],
                    ],
                ],
                'vite' => [
                    'type' => 'object',
                    'description' => 'Read only when a template uses @vite (docs/vite.md).',
                    'properties' => [
                        'manifest' => ['type' => 'string', 'default' => ViteTags::DEFAULT_MANIFEST, 'description' => "Vite's manifest, site-relative."],
                        'base' => ['type' => 'string', 'default' => ViteTags::DEFAULT_BASE, 'description' => 'URL prefix for files in the manifest.'],
                        'hot-file' => ['type' => 'string', 'default' => ViteTags::DEFAULT_HOT_FILE, 'description' => 'Where the Vite plugin writes the dev-server URL, site-relative.'],
                    ],
                ],
            ],
        ];
    }

    public function page(): array
    {
        return [
            '$schema' => self::DIALECT,
            'title' => 'flatblog page settings.yml (pages/…/settings.yml)',
            'description' => 'Every key except template is passed to the template as a variable. A string "file:<path>" is replaced by that file (Markdown is rendered), "dir:<folder>" by its files. Lines "@import(<file>)" are replaced by that file before parsing.',
            'type' => 'object',
            'required' => ['template'],
            'properties' => [
                'template' => ['type' => ['string', 'integer'], 'description' => 'The Blade view, e.g. page for resources/views/page.blade.php.'],
            ],
        ];
    }

    public function post(): array
    {
        $properties = [];

        foreach (array_keys(PostEntityFactory::REQUIRED) as $key) {
            $properties[$key] = ['not' => ['type' => 'null'], 'description' => 'Required, and must not be empty (null).'];
        }

        $properties['content']['description'] = 'Required. Usually file:content.md.';
        $properties['featured_post']['type'] = 'boolean';
        $properties['image']['description'] = $properties['thumbnail']['description'] = $properties['header_image']['description'] = 'Required. An image URL, e.g. /images/hero.jpg for images/hero.jpg in this post folder.';

        $properties['date'] = ['type' => 'string', 'description' => "Publication date, e.g. '2024-05-01' (quoted). Without it, the settings.yml modification time is used."];
        $properties['related'] = ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Folder names of related posts, e.g. [launch-day].'];

        return [
            '$schema' => self::DIALECT,
            'title' => 'flatblog post settings.yml (posts/<category>/<post>/settings.yml)',
            'description' => 'The category is the folder above the post. Templates get the post as $post with these keys; other keys are allowed but not passed on. A string "file:<path>" is replaced by that file (Markdown is rendered). Lines "@import(<file>)" are replaced by that file before parsing.',
            'type' => 'object',
            'required' => array_keys(PostEntityFactory::REQUIRED),
            'properties' => $properties,
        ];
    }
}

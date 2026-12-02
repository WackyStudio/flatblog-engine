<?php
use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Builders\PostsBuilder;
use WackyStudio\Flatblog\Entities\PostEntity;
use WackyStudio\Flatblog\Entities\RawEntity;
use WackyStudio\Flatblog\Factories\PageEntityFactory;
use WackyStudio\Flatblog\Factories\PostEntityFactory;
use WackyStudio\Flatblog\Factories\RawEntityFactory;
use WackyStudio\Flatblog\Templates\TemplateRenderer;

/**
 * Wave 6 path and case fixes. Output paths of existing pages never move.
 */
class PathFixesTest extends TestCase
{
    private function post($title)
    {
        return [
            'settings.yml' => implode(PHP_EOL, [
                "title: {$title}", 'summary: s', 'image: i', 'thumbnail: t', 'content: file:content.md', 'date: "2016-01-02"',
                'alt: a', 'featured_post: false', 'seo_title: s', 'seo_description: s', 'seo_keywords: k', 'fb_url: f', 'header_image: h',
            ]),
            'content.md' => '## Hello',
        ];
    }

    private function site($prefix)
    {
        $config = [
            'site-domain: http://flatblog.test',
            'posts:',
            '   templates:',
            '       single: single-post',
            '       all-posts: all-posts',
            '       single-category: single-category',
            '       all-categories: all-categories',
            '   paginate-lists-at: 5',
        ];

        if ($prefix !== null) {
            array_splice($config, 2, 0, ["   prefix: {$prefix}"]);
        }

        return $this->createFilesystem([
            'config.yml' => implode(PHP_EOL, $config),
            'posts' => [
                'æbler og øl' => ['høst' => $this->post('Høst')],
                'Front end' => ['sass-tricks' => $this->post('Sass')],
                'News' => ['launch' => $this->post('Launch')],
            ],
        ]);
    }

    private function postsBuilder(Filesystem $fileSystem)
    {
        $container = $this->app->getContainer();
        $container[Filesystem::class] = function () use ($fileSystem) {
            return $fileSystem;
        };
        $container[TemplateRenderer::class] = function () use ($container) {
            return new TemplateRenderer(new BladeInstance(__DIR__ . '/../helpers/views', __DIR__ . '/../temp'), $container['config']);
        };

        return new PostsBuilder(
            $container[RawEntityFactory::class]->getEntitiesForDirectory('posts'),
            $container[PostEntityFactory::class],
            $container[TemplateRenderer::class],
            $container['config']
        );
    }

    private function postEntities()
    {
        $container = $this->app->getContainer();

        return array_map(function (RawEntity $raw) use ($container) {
            return $container[PostEntityFactory::class]->make($raw);
        }, $container[RawEntityFactory::class]->getEntitiesForDirectory('posts'));
    }

    public static function prefixes()
    {
        return ['with prefix' => ['blog', 'blog'], 'without prefix' => [null, 'posts']];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('prefixes')]
    public function every_category_link_points_at_a_category_page_that_is_written($prefix, $categoryRoot)
    {
        $builder = $this->postsBuilder($this->site($prefix));
        $categoryPages = array_keys($builder->buildSingleCategories()->toArray());

        $links = array_map(function (PostEntity $post) {
            return $post->categoryLink;
        }, $this->postEntities());

        $this->assertEqualsCanonicalizing([
            "{$categoryRoot}/aebler-og-oel",
            "{$categoryRoot}/front-end",
            "{$categoryRoot}/news",
        ], $categoryPages, 'Category pages stay where they were');
        $this->assertEqualsCanonicalizing($categoryPages, $links);
    }

    #[Test]
    public function category_titles_are_capitalised_multibyte_safe_and_post_paths_do_not_move()
    {
        $this->postsBuilder($this->site('blog'));

        $posts = [];
        foreach ($this->postEntities() as $post) {
            $posts[$post->title] = [$post->category, $post->destination()];
        }

        $this->assertSame([
            'Sass' => ['Front end', 'blog/front-end/sass-tricks'],
            'Launch' => ['News', 'blog/news/launch'],
            'Høst' => ['Æbler og øl', 'blog/aebler-og-oel/hoest'],
        ], $posts);
    }

    #[Test]
    public function inner_posts_and_pages_segments_are_still_stripped_so_existing_urls_do_not_move()
    {
        $this->app->getContainer()[Filesystem::class] = function () {
            return $this->createFilesystem(['config.yml' => "posts:\n   prefix: blog"]);
        };
        $settings = [
            'title' => 't', 'summary' => 's', 'image' => 'i', 'thumbnail' => 't', 'content' => 'c', 'alt' => 'a', 'featured_post' => false,
            'seo_title' => 's', 'seo_description' => 's', 'seo_keywords' => 'k', 'fb_url' => 'f', 'header_image' => 'h', 'date' => '2016-01-02',
        ];

        $post = $this->app->getContainer()[PostEntityFactory::class]->make(new RawEntity('posts/blogposts/my-post', $settings, null));
        $page = (new PageEntityFactory())->make(new RawEntity('pages/Øl/subpages/Æble', ['template' => 't'], null));

        // Known quirks kept on purpose (see the Wave 6 report): the destinations are output paths.
        $this->assertSame('blog/blogmy-post', $post->destination());
        $this->assertSame('blog/blogposts', $post->categoryLink, 'The link follows the category page, which is slugified');
        $this->assertSame('Øl/subÆble', $page->destination());
    }
}

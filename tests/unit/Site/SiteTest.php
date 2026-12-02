<?php
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use WackyStudio\Flatblog\Entities\PostEntity;
use WackyStudio\Flatblog\Events\EntityDiscovered;
use WackyStudio\Flatblog\Factories\RawEntityFactory;
use WackyStudio\Flatblog\Parsers\ContentParserManager;
use WackyStudio\Flatblog\Settings\SettingsParser;

class SiteTest extends TestCase
{
    private function post(string $title = 'A post', array $extra = [])
    {
        return implode(PHP_EOL, array_merge([
            'title: ' . $title,
            'summary: Summary',
            'image: /a.jpg',
            'thumbnail: /a.jpg',
            'content: Content',
            'date: "2016-03-01"',
            'alt: alt',
            'featured_post: false',
            'seo_title: SEO',
            'seo_description: SEO',
            'seo_keywords: SEO',
            'fb_url: fb',
            'header_image: /h.jpg',
        ], $extra));
    }

    private function useFilesystem(Filesystem $fileSystem)
    {
        $this->app->getContainer()[Filesystem::class] = function () use ($fileSystem) {
            return $fileSystem;
        };
    }

    #[Test]
    public function each_root_directory_is_parsed_once_per_site_and_again_for_the_next_site()
    {
        $this->useFilesystem($this->createFilesystem([
            'config.yml' => implode(PHP_EOL, ['site-domain: http://flatblog.dev', 'posts:', '  prefix: blog', '  templates:', '    single: post']),
            'posts' => ['News' => ['one' => ['settings.yml' => $this->post()]]],
            'pages' => ['about' => ['settings.yml' => 'template: page']],
        ]));

        $calls = [];
        $container = $this->app->getContainer();
        $real = new RawEntityFactory($container[Filesystem::class], $container[SettingsParser::class], $container[ContentParserManager::class]);
        $container[RawEntityFactory::class] = function () use ($real, &$calls) {
            return new class($real, $calls) extends RawEntityFactory {
                private $real;
                private $calls;

                public function __construct(RawEntityFactory $real, array &$calls)
                {
                    $this->real = $real;
                    $this->calls = &$calls;
                }

                public function getEntitiesForDirectory($directory)
                {
                    $this->calls[] = $directory;

                    return $this->real->getEntitiesForDirectory($directory);
                }
            };
        };

        $site = $this->siteModel();
        $site->pages();
        $site->posts();
        $site->images();
        $site->rawPosts();
        $site->rawPages();
        $this->assertSame(['pages', 'posts'], $calls);
        $this->assertSame($site->posts(), $site->posts(), 'The same objects for every builder');

        $this->siteModel()->posts();
        $this->assertSame(['pages', 'posts', 'posts'], $calls, 'A new Site reads again');
    }

    #[Test]
    public function relations_resolve_to_the_first_post_with_that_folder_name_or_null()
    {
        $this->useFilesystem($this->createFilesystem([
            'config.yml' => 'site-domain: http://flatblog.dev',
            'posts' => [
                'A' => [
                    'shared' => ['settings.yml' => $this->post('First shared')],
                    'source' => ['settings.yml' => $this->post('Source', [
                        'related:',
                        '  first: shared',
                        '  self: source',
                        '  missing: nowhere',
                        '  number: 2024',
                        '  digits: "2024"',
                    ])],
                ],
                'B' => [
                    '2024' => ['settings.yml' => $this->post('Year')],
                    'shared' => ['settings.yml' => $this->post('Second shared')],
                ],
            ],
        ]));

        $posts = [];
        foreach ($this->siteModel()->posts() as $post) {
            $posts[$post->title] = $post;
        }

        $relations = array_map(function ($related) {
            return $related instanceof PostEntity ? $related->title : $related;
        }, $posts['Source']->getRelations());

        $this->assertSame([
            'first' => 'First shared',
            'self' => 'Source',
            'missing' => null,
            'number' => null,
            'digits' => 'Year',
        ], $relations, 'Keys kept; first in listing order wins; only an identical string matches');
        $this->assertSame([], $posts['Year']->getRelations());
    }

    #[Test]
    public function entities_are_discovered_once_per_build()
    {
        $this->useFilesystem($this->createFilesystem([
            'config.yml' => implode(PHP_EOL, ['site-domain: http://flatblog.dev', 'pages:', '  frontpage: home', 'skip-sitemap: true']),
            'pages' => [
                'home' => ['settings.yml' => 'template: page'],
                'about' => ['settings.yml' => 'template: page'],
            ],
        ]));

        $discovered = [];
        $this->app->getContainer()[EventDispatcherInterface::class] = function () use (&$discovered) {
            return new class($discovered) implements EventDispatcherInterface {
                private $discovered;

                public function __construct(array &$discovered)
                {
                    $this->discovered = &$discovered;
                }

                public function dispatch(object $event)
                {
                    if ($event instanceof EntityDiscovered) {
                        $this->discovered[] = $event->payload()['url'];
                    }

                    return $event;
                }
            };
        };

        $site = $this->siteModel();
        $site->pages();
        $site->pages();

        $this->assertSame(['/about/', '/'], $discovered);
    }
}

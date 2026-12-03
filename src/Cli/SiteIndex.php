<?php
namespace WackyStudio\Flatblog\Cli;

use Psr\Container\ContainerInterface;
use WackyStudio\Flatblog\Builders\ImageFolderBuilder;
use WackyStudio\Flatblog\Builders\MediaFolderBuilder;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Entities\PageEntity;
use WackyStudio\Flatblog\Entities\PostEntity;
use WackyStudio\Flatblog\Output\SourceFile;
use WackyStudio\Flatblog\Site\Site;

/**
 * What the site publishes, source → URL → output file, read from the same Site
 * model a build uses, without rendering anything (`flatblog list`, `explain`).
 *
 * URLs and outputs come from the entities' destinations, the rule the builders
 * and BuildOutput use: `about` is /about/ in build/about/index.html, the
 * front page is / in build/index.html. Outputs are site-relative (build/…).
 */
class SiteIndex
{
    /**
     * @var array|null
     */
    private $index;

    public function __construct(private ContainerInterface $container)
    {
    }

    /**
     * @return array `pages`, `posts`, `categories` and `lists` (post lists and the
     *               category index), each a list of arrays with at least `url`,
     *               `output` and `template`; plus `sitemap` (output or null).
     */
    public function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        /** @var Site $site */
        $site = $this->container->get(Site::class);
        $config = $site->getConfig();
        $templates = $config->get('posts.templates') ?? [];

        $pages = [];
        foreach ($site->rawPages() as $i => $raw) {
            /** @var PageEntity $page */
            $page = $site->pages()[$i];
            $front = $page->destination() == $config->get('pages.frontpage');
            $pages[] = [
                'type' => 'page',
                'source' => $raw->getPath(),
                'url' => $front ? '/' : '/' . $page->destination() . '/',
                'output' => $front ? 'build/index.html' : 'build/' . $page->destination() . '/index.html',
                'template' => (string) $page->template,
                'title' => is_scalar($page->title) ? (string) $page->title : null,
            ];
        }

        $posts = [];
        $categories = [];
        foreach ($site->rawPosts() as $i => $raw) {
            /** @var PostEntity $post */
            $post = $site->posts()[$i];
            $posts[] = [
                'type' => 'post',
                'source' => $raw->getPath(),
                'url' => '/' . $post->destination() . '/',
                'output' => 'build/' . $post->destination() . '/index.html',
                'template' => (string) ($templates['single'] ?? ''),
                'title' => is_scalar($post->title) ? (string) $post->title : null,
                'category' => $post->category,
                'date' => $post->date->toDateString(),
                'slug' => (string) $post->slugTitle,
                'related' => is_array($raw->getSettings()['related'] ?? null) ? array_values($raw->getSettings()['related']) : [],
            ];

            $categories[$post->category] = $categories[$post->category] ?? [
                'type' => 'category',
                'name' => $post->category,
                'source' => dirname($raw->getPath()),
                'url' => '/' . $post->categoryLink . '/',
                'output' => 'build/' . $post->categoryLink . '/index.html',
                'template' => (string) ($templates['single-category'] ?? ''),
                'posts' => 0,
            ];
            $categories[$post->category]['posts']++;
        }
        ksort($categories, SORT_STRING);

        $this->index = [
            'pages' => $pages,
            'posts' => $posts,
            'categories' => array_values($categories),
            'lists' => $this->lists($config, count($posts), $templates),
            'sitemap' => $config->get('skip-sitemap') === true ? null : 'build/sitemap.txt',
        ];

        return $this->index;
    }

    /**
     * Images and media files a build copies, with their sources. Images go
     * through the image builder, so with `images:` variants are made (or read
     * from the cache) as in a build.
     *
     * @return array<string, string> Output (build/…) => source, site-relative.
     */
    public function files(): array
    {
        $site = $this->container->get(Site::class);
        $files = [];

        foreach ([ImageFolderBuilder::class, MediaFolderBuilder::class] as $builder) {
            foreach ($this->container->get($builder)->build($site) as $path => $file) {
                if ($file instanceof SourceFile) {
                    $files['build/' . $path] = $file->path();
                }
            }
        }

        return $files;
    }

    /**
     * Every rendered output: pages, posts, categories and lists.
     */
    public function rendered(): array
    {
        $index = $this->index();

        return array_merge($index['pages'], $index['posts'], $index['categories'], $index['lists']);
    }

    /**
     * The post lists (`/blog/`, `/blog/page/2/`, …) and the category index, as PostsBuilder writes them.
     */
    private function lists(Config $config, int $posts, array $templates): array
    {
        $prefix = $config->get('posts.prefix') !== null ? $config->get('posts.prefix') : 'posts';
        $perPage = $config->get('posts.paginate-lists-at');
        $pages = $posts > $perPage && is_int($perPage) && $perPage > 0 ? (int) ceil($posts / $perPage) : 1;

        $lists = [];
        for ($page = 1; $page <= $pages; $page++) {
            $url = $page === 1 ? "{$prefix}" : "{$prefix}/page/{$page}";
            $lists[] = ['type' => 'list', 'url' => "/{$url}/", 'output' => "build/{$url}/index.html", 'template' => (string) ($templates['all-posts'] ?? '')];
        }

        $lists[] = ['type' => 'categories', 'url' => "/{$prefix}/categories/", 'output' => "build/{$prefix}/categories/index.html", 'template' => (string) ($templates['all-categories'] ?? '')];

        return $lists;
    }
}

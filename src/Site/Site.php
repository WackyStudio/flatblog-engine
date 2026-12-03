<?php
namespace WackyStudio\Flatblog\Site;

use League\Flysystem\Filesystem;
use Psr\EventDispatcher\EventDispatcherInterface;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Entities\PageEntity;
use WackyStudio\Flatblog\Entities\PostEntity;
use WackyStudio\Flatblog\Entities\RawEntity;
use WackyStudio\Flatblog\Events\EntityDiscovered;
use WackyStudio\Flatblog\Factories\PageEntityFactory;
use WackyStudio\Flatblog\Factories\PostEntityFactory;
use WackyStudio\Flatblog\Factories\RawEntityFactory;
use WackyStudio\Flatblog\Filesystem\Listing;
use WackyStudio\Flatblog\Images\ImageCatalog;
use WackyStudio\Flatblog\Images\ImagePipeline;

/**
 * The content of one build, read once and shared by every builder.
 *
 * A Site belongs to exactly one build: the next build gets a new one, so nothing
 * read here can go stale in a long-running process. Every part is read the first
 * time a builder asks for it and kept for the rest of the build. That keeps the
 * order in which content is read, parse-time diagnostics are raised, entities are
 * discovered and exceptions are thrown exactly as when each builder read the
 * content itself: pages before posts, both before any image or media listing.
 */
class Site
{
    /**
     * @var RawEntityFactory
     */
    private $rawEntityFactory;
    /**
     * @var PostEntityFactory
     */
    private $postEntityFactory;
    /**
     * @var PageEntityFactory
     */
    private $pageEntityFactory;
    /**
     * @var Filesystem
     */
    private $filesystem;
    /**
     * @var Config
     */
    private $config;
    /**
     * @var EventDispatcherInterface|null
     */
    private $events;

    /**
     * @var array<string, RawEntity[]> Root directory (posts, pages) => raw entities.
     */
    private $rawEntities = [];
    /**
     * @var PostEntity[]|null
     */
    private $posts;
    /**
     * @var PageEntity[]|null
     */
    private $pages;
    /**
     * @var array[]|null
     */
    private $images;
    /**
     * @var array[]|null
     */
    private $media;
    /**
     * @var ImagePipeline|null
     */
    private $imagePipeline;
    /**
     * @var ImageCatalog|null|false False until asked for.
     */
    private $imageCatalog = false;

    public function __construct(RawEntityFactory $rawEntityFactory, PostEntityFactory $postEntityFactory, PageEntityFactory $pageEntityFactory, Filesystem $filesystem, Config $config, ?EventDispatcherInterface $events = null, ?ImagePipeline $imagePipeline = null)
    {
        $this->imagePipeline = $imagePipeline;
        $this->rawEntityFactory = $rawEntityFactory;
        $this->postEntityFactory = $postEntityFactory;
        $this->pageEntityFactory = $pageEntityFactory;
        $this->filesystem = $filesystem;
        $this->config = $config;
        $this->events = $events;
    }

    public function getConfig(): Config
    {
        return $this->config;
    }

    /**
     * @return RawEntity[] Every folder under posts/ that has a settings.yml, parsed.
     */
    public function rawPosts(): array
    {
        return $this->rawEntities('posts');
    }

    /**
     * @return RawEntity[] Every folder under pages/ that has a settings.yml, parsed.
     */
    public function rawPages(): array
    {
        return $this->rawEntities('pages');
    }

    /**
     * The posts, in listing order, with their relations resolved to the related
     * posts (see resolveRelations()).
     *
     * @return PostEntity[]
     */
    public function posts(): array
    {
        if ($this->posts === null) {
            $posts = [];

            foreach ($this->rawPosts() as $rawEntity) {
                $post = $this->postEntityFactory->make($rawEntity);

                if ($this->events !== null) {
                    $this->events->dispatch(new EntityDiscovered(EntityDiscovered::POST, $rawEntity->getPath(), '/'.$post->destination().'/'));
                }

                $posts[] = $post;
            }

            $this->posts = $this->resolveRelations($posts);
        }

        return $this->posts;
    }

    /**
     * @return PageEntity[] The pages, in listing order.
     */
    public function pages(): array
    {
        if ($this->pages === null) {
            $pages = [];

            foreach ($this->rawPages() as $rawEntity) {
                $page = $this->pageEntityFactory->make($rawEntity);

                if ($this->events !== null) {
                    $url = $page->destination() == $this->config->get('pages.frontpage') ? '/' : '/'.$page->destination().'/';
                    $this->events->dispatch(new EntityDiscovered(EntityDiscovered::PAGE, $rawEntity->getPath(), $url));
                }

                $pages[] = $page;
            }

            $this->pages = $pages;
        }

        return $this->pages;
    }

    /**
     * Everything in each entity's images/ folder, posts first, then pages, each
     * folder in listing order. Folders and non-images are included; the image
     * builder decides what to copy.
     *
     * @return array[] Listing entries, see Listing::contents().
     */
    public function images(): array
    {
        if ($this->images === null) {
            $images = [];

            foreach (array_merge($this->rawPosts(), $this->rawPages()) as $rawEntity) {
                foreach (Listing::contents($this->filesystem, $rawEntity->getPath().'/images') as $entry) {
                    $images[] = $entry;
                }
            }

            $this->images = $images;
        }

        return $this->images;
    }

    /**
     * This build's images when config.yml has an `images:` key, or null
     * without one (the image builder then works as before Wave 7). Asking
     * reads nothing; images() is read when the catalog is first used.
     */
    public function imageCatalog(): ?ImageCatalog
    {
        if ($this->imageCatalog === false) {
            $this->imageCatalog = $this->imagePipeline === null ? null : $this->imagePipeline->catalog(function () {
                return $this->images();
            });
        }

        return $this->imageCatalog;
    }

    /**
     * @return array[] Everything under media/, subfolders included, in listing order.
     */
    public function media(): array
    {
        if ($this->media === null) {
            $this->media = Listing::contents($this->filesystem, 'media', true);
        }

        return $this->media;
    }

    private function rawEntities(string $directory): array
    {
        if (!isset($this->rawEntities[$directory])) {
            $this->rawEntities[$directory] = $this->rawEntityFactory->getEntitiesForDirectory($directory);
        }

        return $this->rawEntities[$directory];
    }

    /**
     * Replace each post's related slugs with the related posts, in place, as
     * PostsBuilder did before rendering: the first post (in listing order) whose
     * folder name is identical to the slug, or null when there is none. Keys of
     * the `related:` list are kept.
     *
     * Done once per Site through an index, not a scan of every post per relation.
     *
     * @param PostEntity[] $posts
     *
     * @return PostEntity[]
     */
    private function resolveRelations(array $posts): array
    {
        $bySlugTitle = [];

        foreach ($posts as $post) {
            // Folder names are strings, and only an identical string matched
            // (===). String keys that look like integers become int keys, but
            // two different strings never share a key.
            if (is_string($post->slugTitle) && !array_key_exists($post->slugTitle, $bySlugTitle)) {
                $bySlugTitle[$post->slugTitle] = $post;
            }
        }

        foreach ($posts as $post) {
            $relations = [];

            foreach ($post->relations as $key => $relation) {
                $relations[$key] = is_string($relation) && array_key_exists($relation, $bySlugTitle)
                    ? $bySlugTitle[$relation]
                    : null;
            }

            $post->setRelations($relations);
        }

        return $posts;
    }
}

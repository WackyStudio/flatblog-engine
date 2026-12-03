<?php
namespace WackyStudio\Flatblog\Builders;

use Ausi\SlugGenerator\SlugGenerator;
use Ausi\SlugGenerator\SlugOptions;
use Cocur\Slugify\Slugify;
use Illuminate\Support\Collection;
use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Entities\PostEntity;
use WackyStudio\Flatblog\Site\Site;
use WackyStudio\Flatblog\Templates\TemplateRenderer;

class PostsBuilder implements BuilderContract
{

    /**
     * @var TemplateRenderer
     */
    private $renderer;

    /**
     * @var array
     */
    private $templates;
    /**
     * @var Config
     */
    private $config;

    private $slugify;

    public function __construct(TemplateRenderer $renderer, Config $config)
    {
        $this->renderer = $renderer;
        $this->templates = $config->get('posts.templates');
        $this->config = $config;

        $this->slugify = new Slugify(['regexp' => '/([^a-z0-9\/]|-)+/']);
    }

    /**
     * @inheritdoc
     */
    public function build(Site $site)
    {
        $posts = $this->posts($site);
        $categories = $this->buildCategoryList($posts);

        $toWrite = collect([])
            ->merge($this->renderSinglePosts($posts))
            ->merge($this->renderPostsList($posts, $categories))
            ->merge($this->renderSingleCategories($posts, $categories))
            ->merge($this->renderListOfAllCategories($categories));

        return $toWrite;
    }

    public function buildSinglePosts(Site $site)
    {
        return $this->renderSinglePosts($this->posts($site));
    }

    public function buildPostsList(Site $site)
    {
        $posts = $this->posts($site);

        return $this->renderPostsList($posts, $this->buildCategoryList($posts));
    }

    public function buildSingleCategories(Site $site)
    {
        $posts = $this->posts($site);

        return $this->renderSingleCategories($posts, $this->buildCategoryList($posts));
    }

    public function buildListOfAllCategories(Site $site)
    {
        return $this->renderListOfAllCategories($this->buildCategoryList($this->posts($site)));
    }

    /**
     * Relations are already resolved by the Site.
     */
    private function renderSinglePosts(Collection $posts)
    {
        return $posts->flatMap(function (PostEntity $postEntity) {
            return [$postEntity->destination() => $this->renderer->render($this->templates['single'], ['post' => $postEntity], $postEntity->destination().'/')];
        });
    }

    private function renderPostsList(Collection $posts, array $categories)
    {
        $posts = $posts->sortByDesc(function (PostEntity $postEntity) {
            return $postEntity->date->toDateString();
        });

        if($posts->count() > $this->config->get('posts.paginate-lists-at') )
        {
            return $this->buildPostsListWithPagination($posts, $categories);
        }

        return $this->buildPostListWithoutPagination($posts, $categories);
    }

    private function renderSingleCategories(Collection $posts, array $categoryList)
    {
        $categories = $posts->groupBy(function (PostEntity $postEntity) {
            return $postEntity->category;
        })->sort()->transform(function ($item, $key) use ($categoryList) {
            // Known bug, kept: the sorted result is thrown away.
            $item->sortByDesc(function (PostEntity $postEntity) {
                return $postEntity->date->toDateString();
            });
            $page = $this->getPostPrefix().'/'.$this->slugify->slugify($key).'/';
            return $this->renderer->render($this->templates['single-category'], ['category' => $key, 'posts'=>$item, 'categories' => $this->copyOf($categoryList)], $page);
        })->flatMap(function($posts, $categoryName){
            $prefix = $this->getPostPrefix();
            return [$prefix.'/'.$this->slugify->slugify($categoryName) => $posts];
        });

        return $categories;
    }

    private function renderListOfAllCategories(array $categories)
    {
        $prefix = $this->getPostPrefix();

        return [$prefix.'/categories' => $this->renderer->render($this->templates['all-categories'], ['categories'=>$this->copyOf($categories)], $prefix.'/categories/')];
    }

    /**
     * A collection of its own for this build, holding the Site's post objects.
     */
    private function posts(Site $site)
    {
        $this->renderer->useImages($site->imageCatalog());

        return collect($site->posts());
    }

    /**
     * @param $posts
     *
     * @return array
     */
    protected function buildPostListWithoutPagination(Collection $posts, array $categories)
    {
        $prefix = $this->getPostPrefix();

        return [$prefix => $this->renderer->render($this->templates['all-posts'], ['posts' => $posts, 'categories' => $this->copyOf($categories)], $prefix.'/')];
    }

    /**
     * @param $posts
     *
     * @return array
     */
    private function buildPostsListWithPagination(Collection $posts, array $categories)
    {
        $prefix = $this->getPostPrefix();
        $postsPaginated = $posts->chunk($this->config->get('posts.paginate-lists-at'));

        $totalPages = $postsPaginated->count();

        return $postsPaginated->flatMap(function ($posts, $key) use($prefix, $totalPages, $categories){
            $pageNumber = $key + 1;

            // Known bug, kept: only page 1 gets the categories.
            if($pageNumber == 1)
            {
                return [$prefix => $this->renderer->render($this->templates['all-posts'], ['posts' => $posts, 'currentPage' => $pageNumber, 'totalPages' => $totalPages, 'categories' => $this->copyOf($categories)], $prefix.'/')];
            }

            return  [$prefix."/page/{$pageNumber}" => $this->renderer->render($this->templates['all-posts'], ['posts' => $posts, 'currentPage' => $pageNumber, 'totalPages' => $totalPages], $prefix."/page/{$pageNumber}/")];
        })->toArray();
    }

    /**
     * @return string
     */
    protected function getPostPrefix()
    {
        $prefix = ( $this->config->get('posts.prefix') !== null ) ? $this->config->get('posts.prefix') : 'posts';

        return $prefix;
    }

    /**
     * The category list templates get: slug => {title, postsCount}. Computed once
     * per build; each render gets its own copy (see copyOf()).
     *
     * @return array
     */
    protected function buildCategoryList(Collection $posts)
    {
        $categories = $posts
                           ->groupBy(function (PostEntity $postEntity) {
                               return $postEntity->category;
                           })
                           ->flatMap(function ($posts, $key) {
                               $category = new \stdClass();
                               $category->title = $key;
                               $category->postsCount = $posts->count();

                               return [$this->slugify->slugify($key) => $category];
                           })->toArray();
        return $categories;
    }

    /**
     * Fresh category objects for one render, as when the list was rebuilt for
     * every page, so a template that changes one can't affect another page.
     */
    private function copyOf(array $categories)
    {
        return array_map(function (\stdClass $category) {
            return clone $category;
        }, $categories);
    }

}

<?php
namespace WackyStudio\Flatblog\Builders;

use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Entities\PageEntity;
use WackyStudio\Flatblog\Entities\PostEntity;
use WackyStudio\Flatblog\Site\Site;

class SitemapBuilder implements BuilderContract
{

    /**
     * @var Config
     */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @return array<string, string> Path in build/ => contents
     */
    public function build(Site $site)
    {
        if($this->config->get('skip-sitemap') === true){
            return [];
        }

        $siteMap =  collect([])
            ->merge($this->getSitemapForPosts($site))
            ->merge($this->getSitemapForPages($site));

        return ['sitemap.txt' => $siteMap->implode(PHP_EOL)];
    }

    protected function getSitemapForPosts(Site $site)
    {
        // The index and category list are where PostsBuilder writes them: under `posts`
        // when posts.prefix is unset. An empty prefix stays empty, as it does there.
        $prefix = $this->config->get('posts.prefix') !== null ? $this->config->get('posts.prefix') : 'posts';

        return collect($site->posts())->map(function (PostEntity $postEntity) {
            return $this->config->get('site-domain') .'/'. $postEntity->destination();
        })->push($this->config->get('site-domain') . '/' . $prefix)
          ->push($this->config->get('site-domain') . '/' . $prefix.'/categories');
    }

    protected function getSitemapForPages(Site $site)
    {
        return collect($site->pages())->map(function (PageEntity $pageEntity) {

            if($pageEntity->isFrontpage($this->config->get('pages.frontpage')))
            {
                return $this->config->get('site-domain');
            }

            return $this->config->get('site-domain') .'/' . $pageEntity->destination();
        });
    }
}

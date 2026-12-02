<?php
namespace WackyStudio\Flatblog\Builders;

use Illuminate\Support\Collection;
use Psr\EventDispatcher\EventDispatcherInterface;
use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Entities\PageEntity;
use WackyStudio\Flatblog\Entities\RawEntity;
use WackyStudio\Flatblog\Events\EntityDiscovered;
use WackyStudio\Flatblog\Factories\PageEntityFactory;
use WackyStudio\Flatblog\Templates\TemplateRenderer;

class PagesBuilder implements BuilderContract
{

    /**
     * @var array
     */
    private $rawEntities;
    /**
     * @var PageEntityFactory
     */
    private $pageEntityFactory;
    /**
     * @var TemplateRenderer
     */
    private $renderer;
    /**
     * @var Config
     */
    private $config;

    /**
     * @var Collection
     */
    private $pages;
    /**
     * @var EventDispatcherInterface|null
     */
    private $events;

    public function __construct(array $rawEntities, PageEntityFactory $pageEntityFactory, TemplateRenderer $renderer, Config $config, ?EventDispatcherInterface $events = null)
    {
        $this->events = $events;
        $this->rawEntities = $rawEntities;
        $this->pageEntityFactory = $pageEntityFactory;
        $this->renderer = $renderer;
        $this->config = $config;
    }

    /**
     * @inheritdoc
     */
    public function build()
    {
        return $this->getPages()->flatMap(function (PageEntity $pageEntity) {
            if($pageEntity->destination() == $this->config->get('pages.frontpage'))
            {
                return ['_frontpage' => $this->renderer->render($pageEntity->template, $pageEntity->getAttributes(), '/')];
            }

            return [$pageEntity->destination() => $this->renderer->render($pageEntity->template, $pageEntity->getAttributes(), $pageEntity->destination().'/')];
        });
    }

    private function getPages()
    {
        if($this->pages === null)
        {
            $this->pages = collect($this->rawEntities)->transform(function (RawEntity $rawEntity) {
               $page = $this->pageEntityFactory->make($rawEntity);

               if ($this->events !== null) {
                   $url = $page->destination() == $this->config->get('pages.frontpage') ? '/' : '/'.$page->destination().'/';
                   $this->events->dispatch(new EntityDiscovered(EntityDiscovered::PAGE, $rawEntity->getPath(), $url));
               }

               return $page;
            });
        }

        return $this->pages;
    }
}
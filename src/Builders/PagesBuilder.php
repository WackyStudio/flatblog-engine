<?php
namespace WackyStudio\Flatblog\Builders;

use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Entities\PageEntity;
use WackyStudio\Flatblog\Site\Site;
use WackyStudio\Flatblog\Templates\TemplateRenderer;

class PagesBuilder implements BuilderContract
{

    /**
     * @var TemplateRenderer
     */
    private $renderer;
    /**
     * @var Config
     */
    private $config;

    public function __construct(TemplateRenderer $renderer, Config $config)
    {
        $this->renderer = $renderer;
        $this->config = $config;
    }

    /**
     * @inheritdoc
     */
    public function build(Site $site)
    {
        $this->renderer->useImages($site->imageCatalog());

        return collect($site->pages())->flatMap(function (PageEntity $pageEntity) {
            if($pageEntity->destination() == $this->config->get('pages.frontpage'))
            {
                return ['_frontpage' => $this->renderer->render($pageEntity->template, $pageEntity->getAttributes(), '/')];
            }

            return [$pageEntity->destination() => $this->renderer->render($pageEntity->template, $pageEntity->getAttributes(), $pageEntity->destination().'/')];
        });
    }
}

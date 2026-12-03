<?php
namespace WackyStudio\Flatblog\Templates;

use Illuminate\Contracts\View\Factory as FactoryContract;
use Psr\EventDispatcher\EventDispatcherInterface;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Events\PageRendered;
use WackyStudio\Flatblog\Images\ImageCatalog;
use WackyStudio\Flatblog\Images\TemplateImages;

class TemplateRenderer
{

    /**
     * @var FactoryContract
     */
    private $blade;
    /**
     * @var Config
     */
    private $config;
    /**
     * @var BuildDiagnostics|null
     */
    private $diagnostics;
    /**
     * @var EventDispatcherInterface|null
     */
    private $events;

    public function __construct(FactoryContract $blade, Config $config, ?BuildDiagnostics $diagnostics = null, ?EventDispatcherInterface $events = null)
    {
        $this->blade = $blade;
        $this->config = $config;
        $this->diagnostics = $diagnostics;
        $this->events = $events;
    }

    /**
     * Give templates `$flatblogImages` (see TemplateImages) for this build's
     * images. Nothing is shared without `images:` in config.yml.
     */
    public function useImages(?ImageCatalog $catalog)
    {
        if ($catalog !== null) {
            $this->blade->share(TemplateImages::VARIABLE, new TemplateImages($catalog));
        }
    }

    /**
     * @param string|null $page The page being rendered (`about/`, `/` for the front page),
     *                          for build diagnostics and the PageRendered event.
     */
    public function render($view, array $data, $page = null)
    {
        $html = $this->renderView($view, $data, $page);

        if ($this->events !== null && $page !== null) {
            $this->events->dispatch(PageRendered::forPage($page, $view));
        }

        return $html;
    }

    private function renderView($view, array $data, $page)
    {
        $data = $this->mixDataWithGlobalConfig($data);

        $render = function () use ($view, $data) {
            return $this->blade->make($view, $data)
                               ->render();
        };

        if ($this->diagnostics === null) {
            return $render();
        }

        return $this->diagnostics->during($page ?? $view, $render);
    }

    /**
     * @param array $data
     *
     * @return array
     */
    protected function mixDataWithGlobalConfig(array $data)
    {
        $data = collect($data)
            ->put('config', $this->config)
            ->toArray();
        return $data;
    }
}
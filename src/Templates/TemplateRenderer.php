<?php
namespace WackyStudio\Flatblog\Templates;

use Illuminate\Contracts\View\Factory as FactoryContract;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;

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

    public function __construct(FactoryContract $blade, Config $config, ?BuildDiagnostics $diagnostics = null)
    {
        $this->blade = $blade;
        $this->config = $config;
        $this->diagnostics = $diagnostics;
    }

    /**
     * @param string|null $page The page being rendered, for build diagnostics.
     */
    public function render($view, array $data, $page = null)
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
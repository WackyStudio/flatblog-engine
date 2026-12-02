<?php
namespace WackyStudio\Flatblog\Core;

use Silly\Application;

class ApplicationFactory
{

    /**
     * @var callable|null
     */
    private $dependencies;

    /**
     * @param callable|null $dependencies Receives the Container and registers services on it.
     */
    public function __construct(?callable $dependencies = null)
    {
        $this->dependencies = $dependencies;
    }
    
    /**
     * @return Application
     */
    public function boot()
    {
        $app = new Application();
        $container = new Container();

        $container = $this->setCurrentWorkingDirectory($container);

        $this->registerDependencies($container);

        $app->useContainer($container, true, true);

        return $app;
    }

    /**
     * @param Container $container
     *
     * @return Container
     */
    protected function setCurrentWorkingDirectory(Container $container)
    {
        $container['CWD'] = $container->factory(function () {
            return getcwd();
        });

        return $container;
    }

    /**
     * @param Container $container
     */
    protected function registerDependencies(Container $container)
    {
        if ($this->dependencies !== null) {
            ($this->dependencies)($container);
        }
    }

}

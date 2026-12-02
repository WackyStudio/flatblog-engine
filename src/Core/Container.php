<?php
namespace WackyStudio\Flatblog\Core;

use Pimple\Container as PimpleContainer;
use Psr\Container\ContainerInterface;

/**
 * Pimple container that Silly and the builders can also use through PSR-11.
 *
 * Pimple 3 shares services by default. Register a service with
 * `$container->factory()` to get a new instance on every lookup.
 */
class Container extends PimpleContainer implements ContainerInterface
{
    public function get(string $id): mixed
    {
        return $this->offsetGet($id);
    }

    public function has(string $id): bool
    {
        return $this->offsetExists($id);
    }
}

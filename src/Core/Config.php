<?php
namespace WackyStudio\Flatblog\Core;

use Illuminate\Support\Collection;
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Settings\LegacyYaml;
use WackyStudio\Flatblog\Exceptions\NoValueMatchedGivenConfigKeysException;

class Config
{
    /**
     * @var Filesystem
     */
    private $filesystem;

    /**
     * @var Collection
     */
    private $config;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
        $this->parseConfigFile();

    }

    public function all()
    {
        return $this->config->all();
    }

    public function get($keys)
    {
        $explodedKeys = explode('.', $keys);

        $current = $this->config->toArray();
        
        foreach ($explodedKeys as $key)
        {
            if(!array_key_exists($key, $current))
            {
               return null;
            }

            $current = $current[$key];
        }

        
        return $current;
    }

    private function parseConfigFile()
    {
        return $this->config = new Collection(LegacyYaml::parse($this->filesystem->read('config.yml')));
    }

}
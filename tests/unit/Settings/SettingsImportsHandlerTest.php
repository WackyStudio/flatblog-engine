<?php

use League\Flysystem\Filesystem;
use Symfony\Component\Yaml\Yaml;
use WackyStudio\Flatblog\Settings\SettingsImportsHandler;
use PHPUnit\Framework\Attributes\Test;

class SettingsImportsHandlerTest extends TestCase
{


    #[Test]
    public function it_replaces_import_statements_with_contents_of_imported_files()
    {
        $filesystem = $this->createVirtualFilesystemForPosts();

        $settingsFilePath = '/posts/Back end/we-also-support-imports-in-posts-now/settings.yml';

        $settingsImporter = new SettingsImportsHandler($filesystem);
        $settingsAfterImport = $settingsImporter->handleImports($settingsFilePath);

        $yamlAfterImport = Yaml::parse($settingsAfterImport);

        $this->assertEquals('it works perfectly', $yamlAfterImport['result']);
        $this->assertEquals('hello from partial', $yamlAfterImport['partial']);
    }


}
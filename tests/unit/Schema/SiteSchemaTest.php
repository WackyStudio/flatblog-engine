<?php

use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Factories\PostEntityFactory;
use WackyStudio\Flatblog\Images\ImageOptions;
use WackyStudio\Flatblog\Schema\SchemaValidator;
use WackyStudio\Flatblog\Schema\SiteSchema;
use WackyStudio\Flatblog\Settings\LegacyYaml;

class SiteSchemaTest extends PHPUnit\Framework\TestCase
{
    const FIXTURE = __DIR__ . '/../../fixtures/site';

    private function messages(array $schema, $data): array
    {
        return array_column((new SchemaValidator())->validate($schema, $data), 'message');
    }

    /**
     * A settings.yml as the engine parses it: @import lines replaced, references still strings.
     */
    private function settings(string $file): array
    {
        $folder = dirname($file);
        $yaml = preg_replace_callback('/@import\((.*)\)/i', fn ($m) => file_get_contents("{$folder}/{$m[1]}"), file_get_contents($file));

        return LegacyYaml::parse($yaml);
    }

    #[Test]
    public function the_fixture_site_validates()
    {
        $schema = new SiteSchema();
        $this->assertSame([], $this->messages($schema->configFile(), LegacyYaml::parse(file_get_contents(self::FIXTURE . '/config.yml'))));

        $checked = 0;
        foreach (['page' => 'pages', 'post' => 'posts'] as $type => $root) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::FIXTURE . "/{$root}", FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getFilename() === 'settings.yml') {
                    $this->assertSame([], $this->messages($schema->$type(), $this->settings($file->getPathname())), $file->getPathname());
                    $checked++;
                }
            }
        }

        $this->assertSame(13, $checked);
    }

    #[Test]
    public function the_schemas_come_from_the_code()
    {
        $schema = new SiteSchema();

        $this->assertSame(array_keys(PostEntityFactory::REQUIRED), $schema->post()['required']);
        $images = $schema->configFile()['properties']['images']['anyOf'][2]['properties'];
        $this->assertSame(ImageOptions::DRIVERS, $images['driver']['enum']);
        $this->assertSame(ImageOptions::DEFAULT_QUALITY, $images['quality']['default']);
        $this->assertSame('https://json-schema.org/draft/2020-12/schema', $schema->page()['$schema']);
        $this->assertNotFalse(json_encode($schema->all(), JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function it_reports_what_the_engine_would_reject()
    {
        $schema = new SiteSchema();
        $post = $this->settings(self::FIXTURE . '/posts/News/launch-day/settings.yml');

        unset($post['alt']);
        $post['summary'] = null;
        $post['related'] = 'first-steps';
        $this->assertSame(['alt is required', 'summary must not be empty', 'related must be array, not string'], $this->messages($schema->post(), $post));

        $this->assertSame(['template is required'], $this->messages($schema->page(), ['title' => 'x']));
        $this->assertSame([], $this->messages($schema->page(), ['template' => 404]), 'a numeric view name is fine');
        $this->assertSame(['the file must be object, not empty (null)'], $this->messages($schema->page(), null));

        $config = ['posts' => ['templates' => ['all-posts' => 'a']], 'markdown' => 'markdown-extra', 'images' => ['quality' => 101, 'formats' => ['gif']]];
        $this->assertSame([
            'markdown must be one of "commonmark", "parsedown"',
            'posts.templates.all-categories is required',
            'images has a value of a form that is not allowed',
        ], $this->messages($schema->configFile(), $config));
        $this->assertSame([], $this->messages($schema->configFile(), ['posts' => ['templates' => ['all-posts' => 'a', 'all-categories' => 'b']], 'images' => true, 'custom' => ['anything']]));
    }
}

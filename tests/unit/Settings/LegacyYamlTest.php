<?php

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Exception\ParseException;
use WackyStudio\Flatblog\Settings\LegacyYaml;

class LegacyYamlTest extends PHPUnit\Framework\TestCase
{
    #[Test]
    public function it_parses_yaml_without_duplicates_like_symfony_yaml()
    {
        $this->assertSame(['a' => 1, 'b' => ['c' => 'd']], LegacyYaml::parse("a: 1\nb:\n  c: d"));
    }

    #[Test]
    public function the_first_value_of_a_duplicated_key_wins()
    {
        $yaml = implode("\n", [
            'title: First',
            'image: file:first.jpg',
            '',
            'title: Second',
            'image: file:second.jpg',
            'content: |',
            '  multi',
            '  line',
            'content: other',
        ]);

        $this->assertSame([
            'title' => 'First',
            'image' => 'file:first.jpg',
            'content' => "multi\nline\n",
        ], LegacyYaml::parse($yaml));
    }

    #[Test]
    public function a_later_value_replaces_an_earlier_null_and_keeps_its_position()
    {
        $yaml = implode("\n", [
            'fb_url:',
            'title: Title',
            'fb_url: /later',
        ]);

        $this->assertSame(['fb_url' => '/later', 'title' => 'Title'], LegacyYaml::parse($yaml));
    }

    #[Test]
    public function duplicates_inside_nested_mappings_and_lists_are_handled()
    {
        $yaml = implode("\n", [
            'items:',
            '  -',
            '    url: /one',
            '    name: One',
            '    url: /one-again',
            '  -',
            '    url: /two',
            '    \'name\': Two',
            '    \'name\': Two again',
        ]);

        $this->assertSame(['items' => [
            ['url' => '/one', 'name' => 'One'],
            ['url' => '/two', 'name' => 'Two'],
        ]], LegacyYaml::parse($yaml));
    }

    #[Test]
    public function other_parse_errors_are_rethrown()
    {
        $this->expectException(ParseException::class);

        LegacyYaml::parse("a: [unclosed");
    }
}

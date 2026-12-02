<?php
use WackyStudio\Flatblog\Parsers\MarkdownContentParser;
use PHPUnit\Framework\Attributes\Test;

class MarkdownContentParserTest extends TestCase
{

    #[Test]
    public function it_parses_markdown_content()
    {
        $source = '## test';
        $expected = '<h2>test</h2>';
        $markdownContentParser = $this->app->getContainer()[MarkdownContentParser::class];

        $parsedContent =$markdownContentParser->parse($source);

        $this->assertEquals($expected, $parsedContent);

    }

}
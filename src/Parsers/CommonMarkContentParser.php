<?php
namespace WackyStudio\Flatblog\Parsers;

use League\CommonMark\ConverterInterface;
use WackyStudio\Flatblog\Contracts\ContentParserContract;

class CommonMarkContentParser implements ContentParserContract
{

    /**
     * @var ConverterInterface
     */
    private $converter;

    public function __construct(ConverterInterface $converter)
    {
        $this->converter = $converter;
    }

    /**
     * @param $fileContent
     *
     * @return string
     */
    public function parse($fileContent)
    {
        return rtrim($this->converter->convert((string) $fileContent)->getContent(), "\n");
    }
}

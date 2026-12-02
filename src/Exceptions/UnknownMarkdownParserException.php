<?php
namespace WackyStudio\Flatblog\Exceptions;

class UnknownMarkdownParserException extends \RuntimeException
{
    public function __construct($choice)
    {
        parent::__construct(sprintf(
            'config.yml: unknown markdown parser "%s". Use "commonmark" or "parsedown".',
            is_scalar($choice) ? $choice : gettype($choice)
        ));
    }
}

<?php
namespace WackyStudio\Flatblog\Parsers\CommonMark;

use League\CommonMark\Delimiter\DelimiterInterface;
use League\CommonMark\Delimiter\Processor\DelimiterProcessorInterface;
use League\CommonMark\Extension\Strikethrough\Strikethrough;
use League\CommonMark\Node\Inline\AbstractStringContainer;

/**
 * `~~text~~` strikethrough only, as in Parsedown. The stock
 * StrikethroughExtension also accepts single tildes, so `ca~5 min or ~10`
 * style text would turn into <del>.
 */
class DoubleTildeStrikethroughProcessor implements DelimiterProcessorInterface
{
    public function getOpeningCharacter(): string
    {
        return '~';
    }

    public function getClosingCharacter(): string
    {
        return '~';
    }

    public function getMinLength(): int
    {
        return 2;
    }

    public function getDelimiterUse(DelimiterInterface $opener, DelimiterInterface $closer): int
    {
        return $opener->getLength() === 2 && $closer->getLength() === 2 ? 2 : 0;
    }

    public function process(AbstractStringContainer $opener, AbstractStringContainer $closer, int $delimiterUse): void
    {
        $strikethrough = new Strikethrough('~~');

        $node = $opener->next();
        while ($node !== null && $node !== $closer) {
            $next = $node->next();
            $strikethrough->appendChild($node);
            $node = $next;
        }

        $opener->insertAfter($strikethrough);
    }
}

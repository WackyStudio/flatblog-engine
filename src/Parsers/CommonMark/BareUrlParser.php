<?php
namespace WackyStudio\Flatblog\Parsers\CommonMark;

use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * Links bare http:// and https:// URLs exactly where Parsedown 1.7 did
 * (`Parsedown::inlineUrl`, same pattern). Unlike the GFM autolink extension it
 * leaves `www.` hosts, e-mail addresses and ftp:// URLs as plain text.
 */
class BareUrlParser implements InlineParserInterface
{
    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex('https?:\/{2}[^\s<]+\b\/*');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $cursor = $inlineContext->getCursor();

        // Parsedown's pattern starts with \b: the scheme must not continue a word.
        $previous = $cursor->peek(-1);
        if ($previous !== null && preg_match('/\w/u', $previous) === 1) {
            return false;
        }

        $url = $inlineContext->getFullMatch();
        $cursor->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild(new Link($url, $url));

        return true;
    }
}

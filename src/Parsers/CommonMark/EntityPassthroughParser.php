<?php
namespace WackyStudio\Flatblog\Parsers\CommonMark;

use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Util\RegexHelper;

/**
 * Writes HTML entity references in text exactly as the source spells them, as
 * Parsedown did. CommonMark's own EntityParser decodes them to characters,
 * which renders the same but undoes entity-obfuscated e-mail addresses
 * (`h&#101;llo&#64;…`) that sites use against address harvesting.
 */
class EntityPassthroughParser implements InlineParserInterface
{
    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex(RegexHelper::PARTIAL_ENTITY);
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $entity = $inlineContext->getFullMatch();

        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild(new HtmlInline($entity));

        return true;
    }
}

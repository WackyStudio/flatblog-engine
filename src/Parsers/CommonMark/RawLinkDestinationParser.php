<?php
namespace WackyStudio\Flatblog\Parsers\CommonMark;

use League\CommonMark\Environment\EnvironmentAwareInterface;
use League\CommonMark\Environment\EnvironmentInterface;
use League\CommonMark\Extension\CommonMark\Node\Inline\AbstractWebResource;
use League\CommonMark\Extension\CommonMark\Parser\Inline\CloseBracketParser;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Util\UrlEncoder;

/**
 * Writes an inline link or image destination as the source spells it, as
 * Parsedown did. CommonMark percent-encodes it (`"` becomes `%22`, `æ` becomes
 * `%C3%A6`), which points at the same URL but changes the HTML.
 *
 * Wraps CommonMark's CloseBracketParser and runs ahead of it (register it at
 * priority 31), so what is a link does not change.
 * The written spelling is only used when the destination Parsedown's link
 * pattern finds encodes to exactly the URL CommonMark parsed, and it holds no
 * backslash escape or entity (Parsedown wrote those wrongly, as `\_` or
 * `&amp;amp;`).
 */
class RawLinkDestinationParser implements InlineParserInterface, EnvironmentAwareInterface
{
    /** Parsedown 1.7 `inlineLink` destination and title. */
    private const DESTINATION = '/^\]\(\s*+((?:[^ ()]++|[(][^ )]+[)])++)(?:[ ]+("[^"]*"|\'[^\']*\'))?\s*[)]/';

    /**
     * @var CloseBracketParser
     */
    private $closeBracketParser;

    public function __construct()
    {
        $this->closeBracketParser = new CloseBracketParser();
    }

    public function setEnvironment(EnvironmentInterface $environment): void
    {
        $this->closeBracketParser->setEnvironment($environment);
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return $this->closeBracketParser->getMatchDefinition();
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $opener = $inlineContext->getDelimiterStack()->getLastBracket();
        $raw = null;
        if ($opener !== null && preg_match(self::DESTINATION, $inlineContext->getCursor()->getRemainder(), $matches) === 1) {
            $raw = $matches[1];
        }
        $bracket = $opener === null ? null : $opener->getNode();
        $previous = $bracket === null ? null : $bracket->previous();
        $parent = $bracket === null ? null : $bracket->parent();

        if (!$this->closeBracketParser->parse($inlineContext)) {
            // It may have dropped the bracket from the stack already, so the
            // `]` is text here; CommonMark's own copy must not look again.
            $inlineContext->getCursor()->advanceBy(1);
            $inlineContext->getContainer()->appendChild(new Text(']'));

            return true;
        }

        $inline = $previous !== null ? $previous->next() : ($parent === null ? null : $parent->firstChild());
        if ($raw !== null && $inline instanceof AbstractWebResource && strpbrk($raw, '\\&') === false
            && $raw !== $inline->getUrl() && UrlEncoder::unescapeAndEncode($raw) === $inline->getUrl()) {
            $inline->setUrl($raw);
        }

        return true;
    }
}

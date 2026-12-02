<?php
namespace WackyStudio\Flatblog\Parsers\CommonMark;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Extension\Strikethrough\Strikethrough;
use League\CommonMark\Extension\Strikethrough\StrikethroughRenderer;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;

/**
 * Keeps CommonMark output close to what ParsedownExtra 0.7 produced, where the
 * Wave 5 corpus survey showed sites relying on it:
 *
 * - Bare http:// and https:// URLs become links, with the pattern of
 *   Parsedown's `inlineUrl` (urlsEnabled). Bare e-mail addresses, `www.` hosts
 *   and URLs that are already link text stay as they are, as in Parsedown.
 *   The stock AutolinkExtension would link e-mail addresses and `www.` too.
 * - Quote blocks separated only by blank lines are one blockquote, as in
 *   Parsedown. Plain CommonMark makes one blockquote per `>` paragraph.
 * - HTML entities in text are written as the source spells them (see
 *   EntityPassthroughParser).
 * - `~~text~~` is strikethrough, single tildes are text (use this extension
 *   instead of StrikethroughExtension, not with it).
 * - Inline link and image destinations are written as the source spells
 *   them, not percent-encoded (see RawLinkDestinationParser).
 * - Emphasis Parsedown accepted without CommonMark's flanking rules, such as
 *   `** text**` (see ParsedownEmphasisParser).
 * - An HTML block (such as a comment) on the line right after a list or a
 *   quote, with no blank line between, belongs to the last list item or to the
 *   quote, as Parsedown's lazy continuation lines did. CommonMark ends the list
 *   or quote there.
 * - Code blocks end without a newline inside `<code>`, and every run of blank
 *   (or whitespace-only) lines inside them is one empty line, as in Parsedown.
 */
class ParsedownCompatExtension implements ExtensionInterface
{
    /** Parsedown 1.7 `inlineUrl`. */
    private const BARE_URL = '/\bhttps?:[\/]{2}[^\s<]+\b\/*/ui';

    public function register(EnvironmentBuilderInterface $environment): void
    {
        // Ahead of CommonMark's EntityParser (priority 70).
        $environment->addInlineParser(new EntityPassthroughParser(), 75);
        // Ahead of CommonMark's CloseBracketParser (priority 30).
        $environment->addInlineParser(new RawLinkDestinationParser(), 31);
        // Ahead of CommonMark's DelimiterParser (lowest priority).
        $environment->addInlineParser(new ParsedownEmphasisParser(), 0);
        $environment->addDelimiterProcessor(new DoubleTildeStrikethroughProcessor());
        $environment->addRenderer(Strikethrough::class, new StrikethroughRenderer());
        $environment->addEventListener(DocumentParsedEvent::class, [$this, 'onDocumentParsed']);
    }

    /**
     * One walk over the document collects what the fixes below work on; the
     * walk is a large share of the parse time, so it is not repeated per fix.
     */
    public function onDocumentParsed(DocumentParsedEvent $event): void
    {
        $texts = $quotes = $code = $html = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Text) {
                if (stripos($node->getLiteral(), 'http') !== false && !$this->isInsideLink($node)
                    && preg_match(self::BARE_URL, $node->getLiteral()) === 1) {
                    $texts[] = $node;
                }
            } elseif ($node instanceof BlockQuote) {
                $quotes[] = $node;
            } elseif ($node instanceof FencedCode || $node instanceof IndentedCode) {
                $code[] = $node;
            } elseif ($node instanceof HtmlBlock) {
                $html[] = $node;
            }
        }

        $this->linkBareUrls($texts);
        $this->mergeAdjacentBlockQuotes($quotes);
        $this->trimCodeBlocks($code);
        $this->continueListsAndQuotesWithHtml($html);
    }

    /** @param HtmlBlock[] $blocks */
    private function continueListsAndQuotesWithHtml(array $blocks): void
    {
        foreach ($blocks as $html) {
            $target = $html->previous();
            if (!($target instanceof ListBlock || $target instanceof BlockQuote)
                || $target->getEndLine() === null || $html->getStartLine() !== $target->getEndLine() + 1) {
                continue;
            }
            // Into the innermost list item or quote that ends on that line.
            while (($last = $target->lastChild()) instanceof ListItem
                || (($last instanceof ListBlock || $last instanceof BlockQuote) && $last->getEndLine() === $target->getEndLine())) {
                $target = $last;
            }
            $target->appendChild($html);
        }
    }

    /** @param array<FencedCode|IndentedCode> $blocks */
    private function trimCodeBlocks(array $blocks): void
    {
        foreach ($blocks as $node) {
            $code = $node->getLiteral();
            $code = substr($code, -1) === "\n" ? substr($code, 0, -1) : $code;
            $node->setLiteral(preg_replace('/^[ \t]*$(?:\n[ \t]*$)*/m', '', $code));
        }
    }

    /** @param Text[] $texts text outside links that holds a bare URL */
    private function linkBareUrls(array $texts): void
    {
        foreach ($texts as $text) {
            $parts = preg_split(self::BARE_URL, $text->getLiteral(), -1, PREG_SPLIT_OFFSET_CAPTURE);
            preg_match_all(self::BARE_URL, $text->getLiteral(), $urls);
            $current = $text;
            foreach ($parts as $i => [$before]) {
                if ($before !== '') {
                    $node = new Text($before);
                    $current->insertAfter($node);
                    $current = $node;
                }
                if (isset($urls[0][$i])) {
                    $link = new Link($urls[0][$i]);
                    $link->appendChild(new Text($urls[0][$i]));
                    $current->insertAfter($link);
                    $current = $link;
                }
            }
            $text->detach();
        }
    }

    /** @param BlockQuote[] $quotes */
    private function mergeAdjacentBlockQuotes(array $quotes): void
    {
        foreach ($quotes as $quote) {
            $next = $quote->next();
            if ($quote->parent() === null || !$next instanceof BlockQuote) {
                continue;
            }
            // Merge every following sibling quote into this one; they are
            // detached, so the outer loop skips them.
            while ($next instanceof BlockQuote) {
                foreach ($next->children() as $child) {
                    $quote->appendChild($child);
                }
                $following = $next->next();
                $next->detach();
                $next = $following;
            }
        }
    }

    private function isInsideLink(Node $node): bool
    {
        for ($parent = $node->parent(); $parent !== null; $parent = $parent->parent()) {
            if ($parent instanceof Link) {
                return true;
            }
        }
        return false;
    }
}

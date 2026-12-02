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
        $environment->addEventListener(DocumentParsedEvent::class, [$this, 'linkBareUrls']);
        $environment->addEventListener(DocumentParsedEvent::class, [$this, 'mergeAdjacentBlockQuotes']);
        $environment->addEventListener(DocumentParsedEvent::class, [$this, 'trimCodeBlocks']);
        $environment->addEventListener(DocumentParsedEvent::class, [$this, 'continueListsAndQuotesWithHtml']);
    }

    public function continueListsAndQuotesWithHtml(DocumentParsedEvent $event): void
    {
        $blocks = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof HtmlBlock) {
                $blocks[] = $node;
            }
        }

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

    public function trimCodeBlocks(DocumentParsedEvent $event): void
    {
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof FencedCode || $node instanceof IndentedCode) {
                $code = $node->getLiteral();
                $code = substr($code, -1) === "\n" ? substr($code, 0, -1) : $code;
                $node->setLiteral(preg_replace('/^[ \t]*$(?:\n[ \t]*$)*/m', '', $code));
            }
        }
    }

    public function linkBareUrls(DocumentParsedEvent $event): void
    {
        $texts = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Text && !$this->isInsideLink($node) && preg_match(self::BARE_URL, $node->getLiteral()) === 1) {
                $texts[] = $node;
            }
        }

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

    public function mergeAdjacentBlockQuotes(DocumentParsedEvent $event): void
    {
        $quotes = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof BlockQuote) {
                $quotes[] = $node;
            }
        }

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

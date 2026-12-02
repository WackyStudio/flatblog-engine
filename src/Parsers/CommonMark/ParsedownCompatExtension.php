<?php
namespace WackyStudio\Flatblog\Parsers\CommonMark;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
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
 */
class ParsedownCompatExtension implements ExtensionInterface
{
    /** Parsedown 1.7 `inlineUrl`. */
    private const BARE_URL = '/\bhttps?:[\/]{2}[^\s<]+\b\/*/ui';

    public function register(EnvironmentBuilderInterface $environment): void
    {
        // Ahead of CommonMark's EntityParser (priority 70).
        $environment->addInlineParser(new EntityPassthroughParser(), 75);
        $environment->addDelimiterProcessor(new DoubleTildeStrikethroughProcessor());
        $environment->addRenderer(Strikethrough::class, new StrikethroughRenderer());
        $environment->addEventListener(DocumentParsedEvent::class, [$this, 'linkBareUrls']);
        $environment->addEventListener(DocumentParsedEvent::class, [$this, 'mergeAdjacentBlockQuotes']);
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

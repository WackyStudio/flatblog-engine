<?php
namespace WackyStudio\Flatblog\Parsers\CommonMark;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\ExtensionInterface;

/**
 * Keeps CommonMark output close to what ParsedownExtra 0.7 produced, where the
 * Wave 5 corpus survey showed sites relying on it:
 *
 * - Bare http:// and https:// URLs become links, like Parsedown's
 *   urlsEnabled (see BareUrlParser). Bare e-mail addresses and `www.` hosts
 *   stay plain text, because Parsedown never linked them (the stock
 *   AutolinkExtension would).
 * - Quote blocks separated only by blank lines are one blockquote, as in
 *   Parsedown. Plain CommonMark makes one blockquote per `>` paragraph.
 */
class ParsedownCompatExtension implements ExtensionInterface
{
    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addInlineParser(new BareUrlParser());
        $environment->addEventListener(DocumentParsedEvent::class, [$this, 'mergeAdjacentBlockQuotes']);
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
}

<?php
namespace WackyStudio\Flatblog\Parsers\CommonMark;

use League\CommonMark\Delimiter\Delimiter;
use League\CommonMark\Delimiter\DelimiterStack;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Util\RegexHelper;

/**
 * Accepts `*`/`_` emphasis that Parsedown 1.7 rendered but CommonMark's
 * flanking rules reject, such as `** text**`, `**text **` or `2 * 3 * 4`.
 *
 * Parsedown has no flanking rules: at a run of markers it matches its
 * StrongRegex/EmRegex against the text that follows. This parser runs the same
 * regexes. Where one matches, the run is pushed onto CommonMark's delimiter
 * stack as an opener, and the run where Parsedown's match ends is later pushed
 * as a closer, even where CommonMark would refuse either. Runs where Parsedown
 * finds nothing are left to CommonMark's own DelimiterParser, so input both
 * parsers already agree on renders as before.
 *
 * Only runs as long as the Parsedown element are handled (`**` for strong, `*`
 * for em). Parsedown parses the inside of an element on its own, so a match
 * found inside an element may not reach past that element's closer.
 */
class ParsedownEmphasisParser implements InlineParserInterface
{
    /** Parsedown 1.7 `StrongRegex`. */
    private const STRONG = [
        '*' => '/^[*]{2}((?:\\\\\*|[^*]|[*][^*]*[*])+?)[*]{2}(?![*])/s',
        '_' => '/^__((?:\\\\_|[^_]|_[^_]*_)+?)__(?!_)/us',
    ];

    /** Parsedown 1.7 `EmRegex`. */
    private const EM = [
        '*' => '/^[*]((?:\\\\\*|[^*]|[*][*][^*]+?[*][*])+?)[*](?![*])/s',
        '_' => '/^_((?:\\\\_|[^_]|__[^_]*__)+?)_(?!_)\b/us',
    ];

    /**
     * Per delimiter stack (one per inline parse): `closers` maps the position
     * of a run Parsedown closes at to its length, `spans` holds the closer
     * positions of the Parsedown elements the cursor is inside.
     *
     * @var \WeakMap<DelimiterStack, array{closers: array<int, int>, spans: int[]}>
     */
    private $state;

    public function __construct()
    {
        $this->state = new \WeakMap();
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::oneOf('*', '_');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $character = $inlineContext->getFullMatch();
        $cursor = $inlineContext->getCursor();
        $stack = $inlineContext->getDelimiterStack();
        $state = $this->state[$stack] ?? ['closers' => [], 'spans' => []];

        $start = $cursor->getPosition();
        $length = 0;
        while ($cursor->peek($length) === $character) {
            ++$length;
        }

        // Leave the elements whose closer the cursor has passed.
        while ($state['spans'] !== [] && end($state['spans']) < $start) {
            array_pop($state['spans']);
        }

        $before = $cursor->peek(-1) ?? "\n";
        $after = $cursor->peek($length) ?? "\n";
        [$canOpen, $canClose] = self::flanking($before, $after, $character);

        $forceClose = !$canClose && ($state['closers'][$start] ?? 0) === $length;

        // Parsedown never opens at a run it closed an element with.
        $elements = isset($state['closers'][$start]) ? [] : $this->parsedownElements($cursor->getRemainder(), $character, $length, $state['spans'], $start);
        // Only a single element as long as the run maps onto a delimiter; the
        // closers of any other match are still taken (0: never forced).
        $fits = count($elements) === 1 && $elements[0][0] === 0 && $elements[0][1] === $length;
        foreach ($elements as [, , $closer]) {
            $state['closers'][$closer] = $fits ? $length : 0;
            $state['spans'][] = $closer;
        }
        $forceOpen = $fits && !$canOpen;
        $this->state[$stack] = $state;

        if (!$forceOpen && !$forceClose) {
            return false;
        }

        $cursor->advanceBy($length);
        $node = new Text(str_repeat($character, $length), ['delim' => true]);
        $inlineContext->getContainer()->appendChild($node);
        $stack->push(new Delimiter($character, $length, $node, $canOpen || $forceOpen, $canClose || $forceClose, $cursor->getPosition()));

        return true;
    }

    /**
     * The elements Parsedown opens in this run, outermost first, each as
     * [offset into the run, marker count, position of its closing run]. Like
     * Parsedown's line(), a marker that starts no element is text and the next
     * one is tried; markers left after an element start its content, which
     * Parsedown parses on its own, up to that element's closer.
     */
    private function parsedownElements(string $remainder, string $character, int $length, array $spans, int $start): array
    {
        $elements = [];
        $offset = 0;
        while ($offset < $length) {
            $text = $spans === [] ? $remainder : mb_substr($remainder, 0, end($spans) - $start, 'UTF-8');
            $text = substr($text, $offset);
            if (($text[1] ?? null) === $character && preg_match(self::STRONG[$character], $text, $matches) === 1) {
                $size = 2;
            } elseif (preg_match(self::EM[$character], $text, $matches) === 1) {
                $size = 1;
            } else {
                $offset++;
                continue;
            }
            $closer = $start + $offset + mb_strlen($matches[0], 'UTF-8') - $size;
            $elements[] = [$offset, $size, $closer];
            $spans[] = $closer;
            $offset += $size;
        }

        return $elements;
    }

    /**
     * CommonMark's left/right-flanking rules, as in league/commonmark's
     * DelimiterParser.
     *
     * @return bool[] [canOpen, canClose]
     */
    private static function flanking(string $before, string $after, string $character): array
    {
        $afterIsWhitespace = preg_match(RegexHelper::REGEX_UNICODE_WHITESPACE_CHAR, $after) === 1;
        $afterIsPunctuation = preg_match(RegexHelper::REGEX_PUNCTUATION, $after) === 1;
        $beforeIsWhitespace = preg_match(RegexHelper::REGEX_UNICODE_WHITESPACE_CHAR, $before) === 1;
        $beforeIsPunctuation = preg_match(RegexHelper::REGEX_PUNCTUATION, $before) === 1;

        $leftFlanking = !$afterIsWhitespace && (!$afterIsPunctuation || $beforeIsWhitespace || $beforeIsPunctuation);
        $rightFlanking = !$beforeIsWhitespace && (!$beforeIsPunctuation || $afterIsWhitespace || $afterIsPunctuation);

        if ($character === '_') {
            return [
                $leftFlanking && (!$rightFlanking || $beforeIsPunctuation),
                $rightFlanking && (!$leftFlanking || $afterIsPunctuation),
            ];
        }

        return [$leftFlanking, $rightFlanking];
    }
}

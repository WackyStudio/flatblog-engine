<?php
/*
 * Prints a canonical form of an HTML file, so that two files that differ only in
 * insignificant ways compare equal. Used by `golden compare --html-normalize`.
 *
 *   php html-normalize.php <file.html>
 *
 * Needs PHP 8.4+ (Dom\HTMLDocument, an HTML5 parser). Plain PHP, no Composer.
 *
 * What it treats as equal:
 * - entity style: `&#39;`, `&apos;` and `'` are the same character once parsed
 * - attribute order and quoting style, `<br>` vs `<br />`
 * - whitespace: runs of whitespace collapse to one space; whitespace next to a
 *   block-level boundary is dropped; `<pre>`, `<textarea>`, `<script>` and
 *   `<style>` keep their text exactly
 *
 * The output puts every element on its own line, indented by depth, so a
 * unified diff of two normalized files points at the element that changed.
 */

if ($argc !== 2 || !is_file($argv[1])) {
    fwrite(STDERR, "usage: php html-normalize.php <file.html>\n");
    exit(2);
}

const BLOCK = [
    'address', 'article', 'aside', 'blockquote', 'body', 'caption', 'dd', 'details', 'dialog', 'div',
    'dl', 'dt', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5',
    'h6', 'head', 'header', 'hgroup', 'hr', 'html', 'li', 'link', 'main', 'meta', 'nav', 'noscript',
    'ol', 'option', 'p', 'pre', 'script', 'section', 'style', 'summary', 'table', 'tbody', 'td',
    'tfoot', 'th', 'thead', 'title', 'tr', 'ul', 'br', 'base', 'select', 'iframe', 'video', 'source',
];
const VERBATIM = ['pre', 'textarea', 'script', 'style'];

function isBlock(?Dom\Node $node): bool
{
    return $node instanceof Dom\Element && in_array(strtolower($node->localName), BLOCK, true);
}

function esc(string $s, bool $attr = false): string
{
    $s = str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $s);
    return $attr ? str_replace('"', '&quot;', $s) : $s;
}

function walk(Dom\Node $node, int $depth, bool $verbatim, array &$out): void
{
    $pad = str_repeat('  ', $depth);

    if ($node instanceof Dom\Text) {
        $text = $node->data;
        if (!$verbatim) {
            $text = preg_replace('/[ \t\n\r\f]+/', ' ', $text);
            $parentBlock = isBlock($node->parentNode);
            if (isBlock($node->previousSibling) || ($node->previousSibling === null && $parentBlock)) {
                $text = ltrim($text, ' ');
            }
            if (isBlock($node->nextSibling) || ($node->nextSibling === null && $parentBlock)) {
                $text = rtrim($text, ' ');
            }
            if ($text === '' || ($text === ' ' && (isBlock($node->previousSibling) || isBlock($node->nextSibling)))) {
                return;
            }
        }
        $out[] = $pad . '"' . esc($text) . '"';
        return;
    }

    if ($node instanceof Dom\Comment) {
        $out[] = $pad . '<!--' . ($verbatim ? $node->data : trim(preg_replace('/\s+/', ' ', $node->data))) . '-->';
        return;
    }

    if ($node instanceof Dom\DocumentType) {
        $out[] = '<!DOCTYPE ' . strtolower($node->name) . '>';
        return;
    }

    if ($node instanceof Dom\Element) {
        $name = strtolower($node->localName);
        $attrs = [];
        foreach ($node->attributes as $attr) {
            $value = $attr->value;
            if ($attr->localName === 'class') {
                $classes = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
                $value = implode(' ', $classes);
            }
            $attrs[strtolower($attr->name)] = $value;
        }
        ksort($attrs, SORT_STRING);
        $open = '<' . $name;
        foreach ($attrs as $k => $v) {
            $open .= ' ' . $k . '="' . esc($v, true) . '"';
        }
        $out[] = $pad . $open . '>';
        $verbatim = $verbatim || in_array($name, VERBATIM, true);
        foreach ($node->childNodes as $child) {
            walk($child, $depth + 1, $verbatim, $out);
        }
        return;
    }

    foreach ($node->childNodes as $child) {
        walk($child, $depth, $verbatim, $out);
    }
}

$doc = Dom\HTMLDocument::createFromString(file_get_contents($argv[1]), LIBXML_NOERROR | Dom\HTML_NO_DEFAULT_NS);
$out = [];
walk($doc, 0, false, $out);
echo implode("\n", $out), "\n";

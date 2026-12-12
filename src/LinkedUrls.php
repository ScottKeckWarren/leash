<?php

declare(strict_types=1);

namespace Leash;

use Leash\Markdown\CodeSpans;

/**
 * The URLs a markdown body already links to, so a URL is linked at most once
 * per file however many keywords point at it, and a link the author added
 * wins over one Leash would add.
 *
 * Counts inline links ([text](url)), reference definitions ([ref]: url, also
 * inside blockquotes and list items) whose label the body uses, autolinks
 * (<https://...>) and HTML anchors (<a href="url">). Images, footnote
 * definitions, and links inside code (spans, fenced blocks, <code> elements)
 * or HTML comments don't count, and neither do bare URLs, which plain
 * CommonMark doesn't turn into links. URLs are compared after decoding
 * entities and backslash escapes, then normalize().
 *
 * Indented code blocks aren't recognized: telling one from a list item's
 * continuation needs a block parser, and posts use fenced blocks.
 */
final class LinkedUrls
{
    /**
     * "](" plus the destination: <...>, or no spaces with balanced
     * parentheses. It may start on the next line, after any blockquote markers.
     */
    private const INLINE = '/\]\([ \t]*+(?:\r?\n[ \t]*+(?:>[ \t]*+)*+)?+(?:<(?<angle>[^<>\n]*)>|(?<bare>(?:[^\s()\\\\]|\\\\.|\((?&bare)?\))+))/';

    /**
     * A definition line: up to three spaces of indent (four would make an
     * indented code block), then any blockquote markers and one list marker,
     * which may be indented any amount since nested items are. "[^...]:" is a footnote.
     */
    private const REFERENCE = '/^[ ]{0,3}(?:>[ ]{0,3})*+(?:[ ]*+(?:[-*+]|\d{1,9}[.)])[ ]{1,4})?\[(?<label>(?!\^)[^\[\]\n]+)\]:[ \t]*+(?:<(?<angle>[^<>\n]*)>|(?<bare>\S+))/m';

    private const AUTOLINK = '/<(?<bare>[A-Za-z][A-Za-z0-9+.\-]{1,31}:[^\s<>]*)>/';

    private const ANCHOR = '/<a\s(?:[^>]*?\s)?href\s*=\s*(?:"(?<double>[^"]*)"|\'(?<single>[^\']*)\'|(?<bare>[^\s"\'>]+))/i';

    /**
     * A line that may open or close a fenced code block: up to three spaces
     * of indent and any blockquote markers, a run of three or more backticks or tildes, and
     * the rest of the line (an info string, or blank for a closer).
     */
    private const FENCE = '/^[ ]{0,3}(?:>[ ]{0,3})*+(?<run>`{3,}|~{3,})(?<rest>[^\n]*+)/m';

    /**
     * A bracketed label: [text][label], [label][] or [label], with a "!"
     * before an image and "(" after inline link text. Escapes are checked
     * by usedLabels().
     */
    private const REFERENCE_USE = '/(?<bang>!?)\[(?<text>[^\[\]\n]+)\](?:\[(?<label>[^\[\]\n]*)\])?(?<paren>\(?)/';

    /**
     * <code> elements and HTML comments. A <code> element ends at the end of
     * its paragraph if not before. A comment inside a paragraph must close
     * in it, or CommonMark renders the "<!--" as text. A comment that starts
     * a line is an HTML block, which runs on to its "-->" across blank lines.
     */
    private const CODE_OR_COMMENT = '/<code(?=[\s\/>])(?:(?!\n[ \t]*+\r?\n).)*?(?:<\/code>|(?=\n[ \t]*+\r?\n)|\z)'
        . '|(?<![^\n])[ ]{0,3}<!--.*?-->'
        . '|<!--(?:(?!\n[ \t]*+\r?\n).)*?-->/s';

    /** A backslash before ASCII punctuation, which CommonMark drops. */
    private const ESCAPE = '/\\\\([!-\/:-@\[-`{-~])/';

    /** @var array<string, true> Normalized URL => true */
    private array $urls = [];

    public static function in(string $body): self
    {
        $linked = new self();
        $masked = self::maskCode($body);
        $openers = self::pairBrackets($masked);
        $definitions = [];

        foreach ([self::INLINE, self::REFERENCE, self::AUTOLINK, self::ANCHOR] as $pattern) {
            preg_match_all($pattern, $masked, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

            foreach ($matches as $match) {
                if ($pattern === self::INLINE && !self::closesLinkText($masked, $openers, $match[0][1])) {
                    continue;
                }

                foreach (['angle', 'double', 'single', 'bare'] as $group) {
                    if (isset($match[$group][0])) {
                        $url = self::decode($match[$group][0], $pattern);
                        break;
                    }
                }

                if ($pattern === self::REFERENCE) {
                    $definitions[] = [self::label($match['label'][0]), $match['label'][1], $url];
                } else {
                    $linked->add($url);
                }
            }
        }

        $used = self::usedLabels($masked);
        $definedAt = array_column($definitions, 1);
        $defined = [];

        foreach ($definitions as [$label, , $url]) {
            // The first definition of a label wins, and no definition's own
            // "[label]" counts as a use.
            if (!isset($defined[$label]) && array_diff($used[$label] ?? [], $definedAt) !== []) {
                $linked->add($url);
            }

            $defined[$label] = true;
        }

        return $linked;
    }

    public function contains(string $url): bool
    {
        return isset($this->urls[self::normalize($url)]);
    }

    public function add(string $url): void
    {
        $this->urls[self::normalize($url)] = true;
    }

    /**
     * Lowercases the scheme and host and drops trailing slashes from the
     * path, so "https://Example.com/a/" and "https://example.com/a" match.
     * The path, query and fragment keep their case.
     */
    public static function normalize(string $url): string
    {
        $url = trim($url);

        if (preg_match('~^[A-Za-z][A-Za-z0-9+.\-]*://[^/?#]*~', $url, $match) === 1) {
            $url = strtolower($match[0]) . substr($url, strlen($match[0]));
        }

        $pathLength = strcspn($url, '?#');
        $path = rtrim(substr($url, 0, $pathLength), '/');

        return ($path === '' ? '/' : $path) . substr($url, $pathLength);
    }

    /**
     * Markdown destinations drop backslash escapes and decode entities, HTML
     * attributes decode entities, and autolinks are taken as written.
     */
    private static function decode(string $url, string $pattern): string
    {
        if ($pattern === self::AUTOLINK) {
            return $url;
        }

        if ($pattern !== self::ANCHOR) {
            $url = preg_replace(self::ESCAPE, '$1', $url);
        }

        return html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * $body with fenced code blocks, then code spans, then <code> elements
     * and HTML comments blanked out (newlines kept, so offsets and blank
     * lines stay put). Each step runs on the result of the one before, so a
     * backtick inside a fenced block can't pair with one outside it, and a
     * "<code>" or "<!--" written in a code span isn't taken for the real
     * thing. Each step is one pass over the body.
     */
    private static function maskCode(string $body): string
    {
        preg_match_all(self::FENCE, $body, $fences, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $blocks = [];
        $open = null;

        // A block closes at a fence of the same character, at least as long
        // as the opener's, with nothing after it.
        foreach ($fences as $fence) {
            $run = $fence['run'][0];

            if ($open === null) {
                // A backtick fence's info string can't hold a backtick.
                if ($run[0] === '`' && str_contains($fence['rest'][0], '`')) {
                    continue;
                }

                $open = [$fence[0][1], $run];
            } elseif ($run[0] === $open[1][0] && strlen($run) >= strlen($open[1]) && trim($fence['rest'][0]) === '') {
                $blocks[] = [$open[0], $fence[0][1] + strlen($fence[0][0])];
                $open = null;
            }
        }

        if ($open !== null) {
            $blocks[] = [$open[0], strlen($body)];
        }

        $masked = self::blank($body, $blocks);
        $masked = self::blank($masked, CodeSpans::in($masked));

        preg_match_all(self::CODE_OR_COMMENT, $masked, $elements, PREG_OFFSET_CAPTURE);

        return self::blank($masked, array_map(
            static fn (array $element): array => [$element[1], $element[1] + strlen($element[0])],
            $elements[0],
        ));
    }

    /**
     * Replaces every byte but newlines inside the given spans with a space.
     *
     * @param list<array{int, int}> $spans [start, end), in order, not overlapping
     */
    private static function blank(string $content, array $spans): string
    {
        $result = '';
        $cursor = 0;

        foreach ($spans as [$start, $end]) {
            $result .= substr($content, $cursor, $start - $cursor)
                . preg_replace('/[^\n]/', ' ', substr($content, $start, $end - $start));
            $cursor = $end;
        }

        return $result . substr($content, $cursor);
    }

    /**
     * Where each label is used by a reference link: [text][label],
     * [label][] or [label]. Inline link text ([label](url)), images
     * (![alt][label]) and escaped brackets don't use one.
     *
     * @return array<string, list<int>> Normalized label => offsets just past the label's "["
     */
    private static function usedLabels(string $masked): array
    {
        preg_match_all(self::REFERENCE_USE, $masked, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        $used = [];

        foreach ($matches as $match) {
            $open = $match['text'][1] - 1;
            $close = $match['text'][1] + strlen($match['text'][0]);

            if (self::isEscaped($masked, $open) || self::isEscaped($masked, $close)
                || ($match['bang'][0] === '!' && !self::isEscaped($masked, $open - 1)) || $match['paren'][0] === '(') {
                continue;
            }

            [$label, $position] = isset($match['label'][0]) && $match['label'][0] !== '' ? $match['label'] : $match['text'];
            $used[self::label($label)][] = $position;
        }

        return $used;
    }

    /** Labels match ignoring case and runs of whitespace, as in CommonMark. */
    private static function label(string $label): string
    {
        return strtolower((string) preg_replace('/\s+/', ' ', trim($label)));
    }

    /**
     * Pairs every unescaped "[" and "]" in one pass, a paragraph at a time
     * since link text can't span a blank line.
     *
     * @return array<int, int> Offset of each paired "]" => offset of its "["
     */
    private static function pairBrackets(string $masked): array
    {
        preg_match_all('/[\[\]]|\n[ \t]*+\r?(?=\n)/', $masked, $matches, PREG_OFFSET_CAPTURE);
        $openers = [];
        $stack = [];

        foreach ($matches[0] as [$token, $offset]) {
            if ($token[0] === "\n") {
                $stack = [];
            } elseif (self::isEscaped($masked, $offset)) {
                continue;
            } elseif ($token === '[') {
                $stack[] = $offset;
            } elseif ($stack !== []) {
                $openers[$offset] = array_pop($stack);
            }
        }

        return $openers;
    }

    /**
     * Whether the "]" at $position closes link text: it pairs with a "[" in
     * the same paragraph, and that "[" doesn't follow a "!" (image text).
     * Link text holding an image ([![logo](img)](url)) pairs with the outer
     * "[", so it counts.
     *
     * @param array<int, int> $openers From pairBrackets()
     */
    private static function closesLinkText(string $masked, array $openers, int $position): bool
    {
        if (!isset($openers[$position])) {
            return false;
        }

        $open = $openers[$position];

        return $open === 0 || $masked[$open - 1] !== '!' || self::isEscaped($masked, $open - 1);
    }

    /** Whether the byte at $index follows an odd number of backslashes. */
    private static function isEscaped(string $content, int $index): bool
    {
        $backslashes = 0;

        while ($index - $backslashes > 0 && $content[$index - $backslashes - 1] === '\\') {
            $backslashes++;
        }

        return $backslashes % 2 === 1;
    }
}

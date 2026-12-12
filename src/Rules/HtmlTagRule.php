<?php

declare(strict_types=1);

namespace Leash\Rules;

/**
 * Skips matches inside an HTML tag, from "<tagname" (or "</tagname") to its
 * closing ">": the tag name and every attribute, such as an <img> alt or an
 * <iframe> title. Markdown isn't rendered there, so a link would show up as
 * raw "[text](url)". Text between tags is still linked.
 *
 * A tag must have the shape CommonMark gives raw HTML: a name, then
 * attributes (name, optionally "=" and a value), then an optional "/" and ">".
 * A quoted value may hold ">" and span lines, and a line break may carry
 * blockquote markers ("> "). Unlike CommonMark, an unquoted value may hold an
 * apostrophe (alt=Docker's), as browsers allow. Nothing in a tag may cross a
 * blank line, and a tag can't start inside a code span, so a "<" in prose or
 * in a code sample isn't taken for a tag that runs on to some later ">". HTML
 * comments aren't tags.
 */
final class HtmlTagRule implements SkipRule
{
    /**
     * A line ending (LF or CRLF) plus the next line's indent and blockquote
     * markers. Not possessive, so a ">" alone on the next line can still
     * close the tag.
     */
    private const LINE = '\r?\n[ \t]*(?:>[ \t]*)*';

    /** A quoted value's characters: anything but the quote or a blank line. */
    private const IN_QUOTES = '(?:[^%1$s\n]|\n(?![ \t]*+\r?\n))*+';

    /** A blank line, which ends a paragraph and so any code span or tag. */
    private const BLANK_LINE = '/\n[ \t]*\r?\n/';

    private readonly string $pattern;

    private ?string $cachedContent = null;

    /** @var list<array{int, int}> */
    private array $cachedTags = [];

    public function __construct()
    {
        // Whitespace with at most one line ending; $ws needs at least one character.
        $ows = '[ \t]*(?:' . self::LINE . ')?';
        $ws = '(?:[ \t]+(?:' . self::LINE . ')?|' . self::LINE . ')';
        $name = '[A-Za-z][A-Za-z0-9-]*+';
        $value = '(?:[^\s"\'=<>`][^\s<>`]*+'
            . '|"' . sprintf(self::IN_QUOTES, '"') . '"'
            . "|'" . sprintf(self::IN_QUOTES, "'") . "')";
        $attribute = $ws . '[A-Za-z_:][A-Za-z0-9_.:-]*+(?:' . $ows . '=' . $ows . $value . ')?+';

        $this->pattern = '/<' . $name . '(?:' . $attribute . ')*+' . $ows . '\/?>'
            . '|<\/' . $name . $ows . '>/';
    }

    public function skips(string $content, int $position, int $length): bool
    {
        $tags = $this->tagsIn($content);

        // Binary search for the last tag that starts before the match ends.
        $low = 0;
        $high = count($tags) - 1;
        $found = null;

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);

            if ($tags[$middle][0] < $position + $length) {
                $found = $middle;
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        // Tags don't overlap, so only that one can reach the match.
        return $found !== null && $position < $tags[$found][1];
    }

    /**
     * The [start, end) byte spans of every tag in $content, in order. Worked
     * out once per content: linkFirst asks about each match of a keyword in
     * turn, so rescanning every time would be quadratic.
     *
     * @return list<array{int, int}>
     */
    private function tagsIn(string $content): array
    {
        if ($this->cachedContent === $content) {
            return $this->cachedTags;
        }

        $codeSpans = self::codeSpansIn($content);
        $code = 0;
        $tags = [];
        $offset = 0;

        while (preg_match($this->pattern, $content, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$tag, $start] = $match[0];

            while (isset($codeSpans[$code]) && $codeSpans[$code][1] <= $start) {
                $code++;
            }

            // A "<" inside a code span is a code sample, not a tag: look for
            // the next tag from just after it.
            if (isset($codeSpans[$code]) && $codeSpans[$code][0] <= $start) {
                $offset = $start + 1;

                continue;
            }

            $tags[] = [$start, $start + strlen($tag)];
            $offset = $start + strlen($tag);
        }

        $this->cachedContent = $content;
        $this->cachedTags = $tags;

        return $tags;
    }

    /**
     * The [start, end) byte spans of every code span in $content, in order,
     * found the way CommonMark does: a run of backticks opens a span that the
     * next run of exactly the same length closes, within the same paragraph.
     * A run with no such closer is plain text. So a stray backtick earlier in
     * the file doesn't hide later tags, as counting every backtick would.
     *
     * @return list<array{int, int}>
     */
    private static function codeSpansIn(string $content): array
    {
        $spans = [];
        $offset = 0;

        // Where each paragraph ends: every blank line, then the end of the content.
        preg_match_all(self::BLANK_LINE, $content, $blanks, PREG_OFFSET_CAPTURE);
        $paragraphEnds = [...array_column($blanks[0], 1), strlen($content)];
        $paragraph = 0;

        while (preg_match('/`+/', $content, $open, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$run, $openStart] = $open[0];
            $afterOpen = $openStart + strlen($run);
            $found = preg_match('/(?<!`)' . $run . '(?!`)/', $content, $close, PREG_OFFSET_CAPTURE, $afterOpen) === 1;

            while ($paragraphEnds[$paragraph] < $afterOpen) {
                $paragraph++;
            }

            if (!$found || $close[0][1] > $paragraphEnds[$paragraph]) {
                $offset = $afterOpen;

                continue;
            }

            $offset = $close[0][1] + strlen($run);
            $spans[] = [$openStart, $offset];
        }

        return $spans;
    }
}

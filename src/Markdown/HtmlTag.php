<?php

declare(strict_types=1);

namespace Leash\Markdown;

/**
 * The shape of one HTML tag, opening or closing.
 *
 * A tag has the shape CommonMark gives raw HTML: a name, then attributes
 * (name, optionally "=" and a value), then an optional "/" and ">". A quoted
 * value may hold ">" and span lines, and a line break may carry blockquote
 * markers ("> "). Unlike CommonMark, an unquoted value may hold an apostrophe
 * (alt=Docker's), as browsers allow. Nothing in a tag may cross a blank line.
 */
final class HtmlTag
{
    /** A regular expression without delimiters, groups it can capture or flags. */
    public const PATTERN = '(?:<' . self::NAME . '(?:' . self::ATTRIBUTE . ')*+' . self::OPTIONAL_SPACE . '\/?>'
        . '|<\/' . self::NAME . self::OPTIONAL_SPACE . '>)';

    /**
     * The same, for an HTML block, which reaches the browser as it is: also
     * takes tags that browsers read but CommonMark rejects, such as
     * <h2 @click="open">, <h2 id="a"class="b"> and </h2 id="a">.
     * A quote opens a value only right after a "=", so a stray one
     * (<img src="a"">) doesn't run on to the next quote in the block.
     */
    public const BLOCK_PATTERN = '(?:' . self::PATTERN
        . '|<\/?' . self::NAME . '(?=[\s\/])(?:[^<>=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\')?+)*+>)';

    /**
     * A line ending (LF or CRLF) plus the next line's indent and blockquote
     * markers. Not possessive, so a ">" alone on the next line can still
     * close the tag.
     */
    private const LINE = '\r?\n[ \t]*(?:>[ \t]*)*';

    /** Whitespace with at most one line ending. */
    private const OPTIONAL_SPACE = '[ \t]*(?:' . self::LINE . ')?';

    private const SPACE = '(?:[ \t]+(?:' . self::LINE . ')?|' . self::LINE . ')';

    private const NAME = '[A-Za-z][A-Za-z0-9-]*+';

    /** Unquoted, or quoted and holding anything but the quote or a blank line. */
    private const VALUE = '(?:[^\s"\'=<>`][^\s<>`]*+'
        . '|"(?:[^"\n]++|\n(?![ \t]*+\r?\n))*+"'
        . '|\'(?:[^\'\n]++|\n(?![ \t]*+\r?\n))*+\')';

    private const ATTRIBUTE = self::SPACE . '[A-Za-z_:][A-Za-z0-9_.:-]*+'
        . '(?:' . self::OPTIONAL_SPACE . '=' . self::OPTIONAL_SPACE . self::VALUE . ')?+';
}

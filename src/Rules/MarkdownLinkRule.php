<?php

declare(strict_types=1);

namespace Leash\Rules;

/**
 * Skips matches that are already part of a markdown link, either in the
 * link text ([text](url)) or anywhere inside the parentheses (the URL and
 * any title). Link text may hold balanced brackets of its own, such as a
 * PHP attribute: [#[\Override] on constants](url).
 */
final class MarkdownLinkRule implements SkipRule
{
    /** A line break followed by a line holding only spaces or tabs. */
    private const BLANK_LINE = '/\n[ \t]*+\r?\n/';

    /**
     * What follows "(": a destination, an optional title, then ")". Spaces
     * around each part may hold one line break, but not a blank line.
     */
    private const DESTINATION = <<<'REGEX'
        /\G
        (?<space> [ \t]*+ (?:\r?\n[ \t]*+)?+ )
        (?:
            < (?: [^<>\n\\] | \\. )*+ >                 # <with spaces>
          | (?<bare> (?: [^\s()\\] | \\. | \( (?&bare) \) )*+ )
        )
        (?:
            (?&space)
            (?:
                " (?: [^"\\\n] | \\. | \n(?![ \t]*\r?\n) )*+ "
              | ' (?: [^'\\\n] | \\. | \n(?![ \t]*\r?\n) )*+ '
              | \( (?: [^()\\\n] | \\. | \n(?![ \t]*\r?\n) )*+ \)
            )
        )?+
        (?&space)
        \)
        /x
        REGEX;

    /**
     * Fallback for a link CommonMark wouldn't accept ("(my docs/a.md)"):
     * everything up to the next ")" on the same line.
     */
    private const LOOSE_DESTINATION = '/\G[^)\n]*\)/';

    /** The body the cached spans below were found in. */
    private ?string $content = null;

    /** @var list<array{int, int}> "[" and "]" offsets of each balanced pair followed directly by "(" */
    private array $linkTexts = [];

    /** @var list<array{int, int}> Each link's offset just past "(" and of its closing ")", in order */
    private array $destinations = [];

    public function skips(string $content, int $position, int $length): bool
    {
        if ($content !== $this->content) {
            $this->scan($content);
        }

        return $this->isInNearestBrackets($content, $position)
            || $this->isInBalancedLinkText($position)
            || $this->isInLinkUrl($position, $length);
    }

    /**
     * Finds every link in the body once, since skips() runs for each match
     * and the body only changes when a link is inserted. Brackets pair by
     * depth, one paragraph at a time since link text can't span a blank
     * line. A link turns off the "[" before it, as links can't nest, and
     * the scan goes on after its closing ")".
     */
    private function scan(string $content): void
    {
        $brackets = self::maskEscapedBrackets($content);

        $this->content = $content;
        $this->linkTexts = [];
        $this->destinations = [];

        $paragraphStart = 0;
        $blankLines = preg_match_all(self::BLANK_LINE, $brackets, $matches, PREG_OFFSET_CAPTURE) > 0 ? $matches[0] : [];
        $blankLines[] = ['', strlen($brackets)];

        foreach ($blankLines as [$blankLine, $paragraphEnd]) {
            $opens = [];
            $i = $paragraphStart;

            while (($i += strcspn($brackets, '[]', $i, $paragraphEnd - $i)) < $paragraphEnd) {
                if ($brackets[$i] === '[') {
                    $opens[] = $i;
                } elseif ($opens !== [] && ($open = array_pop($opens)) < $i - 1 && ($brackets[$i + 1] ?? '') === '('
                    && ($end = self::destinationEnd($content, $i + 2)) !== null) {
                    $this->linkTexts[] = [$open, $i];
                    $this->destinations[] = [$i + 2, $end];

                    $opens = [];
                    $i = $end;
                }

                $i++;
            }

            $paragraphStart = $paragraphEnd + strlen($blankLine);
        }
    }

    /** Blanks out backslash-escaped brackets (\[ and \]); every other byte keeps its offset. */
    private static function maskEscapedBrackets(string $content): string
    {
        return preg_replace_callback(
            '/\\\\[\\\[\]]/',
            static fn (array $match): string => strtr($match[0], '[]', '  '),
            $content,
        );
    }

    /**
     * The last "[" before the match and the first "]" after it, followed by
     * "(" (whitespace between them allowed). Catches links whose text holds
     * an escaped or code-span bracket that the balanced check below can't
     * pair.
     */
    private function isInNearestBrackets(string $content, int $position): bool
    {
        $lastOpenBracket = strrpos(substr($content, 0, $position), '[');

        if ($lastOpenBracket === false) {
            return false;
        }

        $closeBracket = strpos($content, ']', $lastOpenBracket);

        if ($closeBracket === false || $closeBracket <= $position) {
            return false;
        }

        return str_starts_with(trim(substr($content, $closeBracket + 1)), '(');
    }

    /**
     * Whether any balanced pair followed directly by "(" surrounds the
     * match. This catches link text with brackets of its own:
     * [#[\Override] docs](url).
     */
    private function isInBalancedLinkText(int $position): bool
    {
        foreach ($this->linkTexts as [$open, $close]) {
            if ($open < $position && $position <= $close) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every link in the body is checked, so a match deep inside a long link
     * is skipped however far it sits from the opening bracket.
     */
    private function isInLinkUrl(int $position, int $length): bool
    {
        foreach ($this->destinations as [$start, $end]) {
            if ($start > $position) {
                return false;
            }

            if ($position + $length <= $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * The offset of the ")" that closes the link whose "(" ends just before
     * $start, or null when what follows isn't a link destination. Follows
     * CommonMark: a destination is either <...> or has no spaces, skips
     * backslash escapes and balanced parentheses ("/wiki/Foo_(bar)"), and may
     * be followed by a quoted or parenthesized title. Each part may sit on
     * its own line, but a blank line ends the link. Anything else runs to
     * the next ")" on the same line, so a stray "](" can't protect the rest
     * of the document.
     */
    private static function destinationEnd(string $content, int $start): ?int
    {
        if (preg_match(self::DESTINATION, $content, $match, 0, $start) !== 1
            && preg_match(self::LOOSE_DESTINATION, $content, $match, 0, $start) !== 1) {
            return null;
        }

        return $start + strlen($match[0]) - 1;
    }
}

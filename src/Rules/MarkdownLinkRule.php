<?php

declare(strict_types=1);

namespace Leash\Rules;

/**
 * Skips matches that are already part of a markdown link, either in the
 * link text ([text](url)) or anywhere inside the parentheses (the URL and
 * any title).
 */
final class MarkdownLinkRule implements SkipRule
{
    /** The start of a link: [text]( */
    private const LINK_OPENING = '/\[[^\]]+\]\(/';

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

    public function skips(string $content, int $position, int $length): bool
    {
        $lastOpenBracket = strrpos(substr($content, 0, $position), '[');

        if ($lastOpenBracket === false) {
            return false;
        }

        return $this->isInLinkText($content, $position, $lastOpenBracket)
            || $this->isInLinkUrl($content, $position, $length);
    }

    private function isInLinkText(string $content, int $position, int $lastOpenBracket): bool
    {
        $closeBracket = strpos($content, ']', $lastOpenBracket);

        if ($closeBracket === false || $closeBracket <= $position) {
            return false;
        }

        return str_starts_with(trim(substr($content, $closeBracket + 1)), '(');
    }

    /**
     * Every link in the document is checked, so a match deep inside a long
     * link is skipped however far it sits from the opening bracket.
     */
    private function isInLinkUrl(string $content, int $position, int $length): bool
    {
        $offset = 0;

        while (preg_match(self::LINK_OPENING, $content, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1] + strlen($match[0][0]);

            if ($start > $position) {
                return false;
            }

            $end = self::destinationEnd($content, $start);

            if ($end !== null && $position + $length <= $end) {
                return true;
            }

            $offset = $end ?? $start;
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

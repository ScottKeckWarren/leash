<?php

declare(strict_types=1);

namespace Leash\Rules;

/**
 * Skips matches inside a URL: an autolink such as <https://example.com>, or
 * a bare http(s) URL. That also covers the (url) part of a markdown link or
 * image.
 *
 * A bare URL ends at whitespace, an angle bracket, a quote, a table pipe,
 * non-ASCII punctuation or a closing parenthesis or bracket it didn't open,
 * and trailing punctuation is left out, so prose glued to it
 * ("[docs](https://a.com/)—Docker") still gets linked.
 */
final class UrlRule implements SkipRule
{
    private const URL = '/<[A-Za-z][A-Za-z0-9+.\-]{1,31}:[^\s<>]*>|https?:\/\/[^\s<>"|]+/i';

    /** Punctuation that ends a sentence rather than the URL. */
    private const TRAILING = '.,:;!?*_~\'';

    public function skips(string $content, int $position, int $length): bool
    {
        $offset = 0;

        // One match at a time, resuming where each URL really ends, so a URL
        // glued to the end of the previous one is still found.
        while (preg_match(self::URL, $content, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$url, $start] = $match[0];
            $end = $start + ($url[0] === '<' ? strlen($url) : self::bareUrlLength($url));

            if ($start >= $position + $length) {
                return false;
            }

            if ($position < $end) {
                return true;
            }

            $offset = max($end, $start + 1);
        }

        return false;
    }

    /**
     * Walks the candidate one character at a time: parentheses and brackets
     * must balance, and a non-ASCII character must be a letter, mark or digit
     * (checked in UTF-8 mode on that character alone, so invalid UTF-8
     * elsewhere in the file can't break the match).
     */
    private static function bareUrlLength(string $url): int
    {
        $depth = ['(' => 0, '[' => 0];
        $closers = [')' => '(', ']' => '['];
        $index = 0;
        $total = strlen($url);

        while ($index < $total) {
            $byte = $url[$index];

            if (ord($byte) < 0x80) {
                if (isset($depth[$byte])) {
                    $depth[$byte]++;
                } elseif (isset($closers[$byte])) {
                    if ($depth[$closers[$byte]] === 0) {
                        break;
                    }

                    $depth[$closers[$byte]]--;
                }

                $index++;

                continue;
            }

            $char = substr($url, $index, self::utf8Length(ord($byte)));

            if (preg_match('/^[\p{L}\p{M}\p{N}]$/u', $char) !== 1) {
                break;
            }

            $index += strlen($char);
        }

        return strlen(rtrim(substr($url, 0, $index), self::TRAILING));
    }

    private static function utf8Length(int $lead): int
    {
        return match (true) {
            $lead < 0xE0 => 2,
            $lead < 0xF0 => 3,
            default => 4,
        };
    }
}

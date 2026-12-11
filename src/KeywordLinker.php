<?php

declare(strict_types=1);

namespace Leash;

use Leash\Rules\FencedCodeBlockRule;
use Leash\Rules\HtmlCodeTagRule;
use Leash\Rules\InlineCodeRule;
use Leash\Rules\MarkdownLinkRule;
use Leash\Rules\SkipRule;

/**
 * Turns the first unprotected, whole-word, case-insensitive occurrence of a
 * keyword into a markdown link. A keyword never matches part of a hyphenated
 * compound such as "one-episode buffer".
 */
final class KeywordLinker
{
    /** Bytes of context shown on each side of a match in previews. */
    private const CONTEXT = 20;

    /**
     * @param list<SkipRule> $rules A match is skipped if any rule says so.
     */
    public function __construct(private readonly array $rules)
    {
    }

    public static function withDefaultRules(): self
    {
        return new self([
            new InlineCodeRule(),
            new FencedCodeBlockRule(),
            new MarkdownLinkRule(),
            new HtmlCodeTagRule(),
        ]);
    }

    public function linkFirst(string $content, string $keyword, string $url): ?Replacement
    {
        $pattern = '/\b' . preg_quote($keyword, '/') . '\b/i';

        if (!preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        foreach ($matches[0] as [$matchText, $position]) {
            $length = strlen($matchText);

            if ($this->isInCompound($content, $position, $length) || $this->isProtected($content, $position, $length)) {
                continue;
            }

            $link = "[{$matchText}]({$url})";
            $newContent = substr_replace($content, $link, $position, $length);

            $contextStart = max(0, $position - self::CONTEXT);
            $contextEnd = min(strlen($content), $position + $length + self::CONTEXT);
            $contextLength = $contextEnd - $contextStart;

            return new Replacement(
                $newContent,
                trim(substr($content, $contextStart, $contextLength)),
                trim(substr($newContent, $contextStart, strlen($link) + ($contextLength - $length))),
            );
        }

        return null;
    }

    /**
     * A hyphen joining the match to another word means it sits inside a
     * compound like "one-episode buffer", so it isn't a whole word. A hyphen
     * with no word beyond it ("--" dashes, "Docker- and") doesn't count.
     */
    private function isInCompound(string $content, int $position, int $length): bool
    {
        $end = $position + $length;

        return ($position >= 2 && $content[$position - 1] === '-' && self::isWordChar(self::charEndingAt($content, $position - 2)))
            || (($content[$end] ?? '') === '-' && self::isWordChar(self::charStartingAt($content, $end + 1)));
    }

    /**
     * Checked one character at a time, in UTF-8 mode, so "café-" joins a
     * compound without adding /u to the main pattern, which would change what
     * \b means and fail on files that aren't valid UTF-8.
     */
    private static function isWordChar(string $char): bool
    {
        return preg_match('/^[\p{L}\p{M}\p{N}_]$/u', $char) === 1;
    }

    /** The UTF-8 character whose last byte is at $index. */
    private static function charEndingAt(string $content, int $index): string
    {
        $start = $index;

        while ($start > 0 && $index - $start < 3 && (ord($content[$start]) & 0xC0) === 0x80) {
            $start--;
        }

        return substr($content, $start, $index - $start + 1);
    }

    /** The UTF-8 character whose first byte is at $index, or '' past the end. */
    private static function charStartingAt(string $content, int $index): string
    {
        if (!isset($content[$index])) {
            return '';
        }

        $lead = ord($content[$index]);
        $length = match (true) {
            $lead < 0xC0 => 1,
            $lead < 0xE0 => 2,
            $lead < 0xF0 => 3,
            default => 4,
        };

        return substr($content, $index, $length);
    }

    private function isProtected(string $content, int $position, int $length): bool
    {
        foreach ($this->rules as $rule) {
            if ($rule->skips($content, $position, $length)) {
                return true;
            }
        }

        return false;
    }
}

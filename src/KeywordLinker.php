<?php

declare(strict_types=1);

namespace Leash;

use Leash\Markdown\BlockSpans;
use Leash\Markdown\HtmlTokens;
use Leash\Rules\FencedCodeBlockRule;
use Leash\Rules\HeadingRule;
use Leash\Rules\HtmlCodeTagRule;
use Leash\Rules\HtmlCommentRule;
use Leash\Rules\HtmlHeadingRule;
use Leash\Rules\HtmlTagRule;
use Leash\Rules\InlineCodeRule;
use Leash\Rules\MarkdownLinkRule;
use Leash\Rules\SkipRule;
use Leash\Rules\UrlRule;

/**
 * Turns the first unprotected, whole-word, case-insensitive occurrence of a
 * keyword into a markdown link. A keyword never matches where a hyphen, dot,
 * slash or @ joins it to another word, as in "one-episode buffer",
 * "app.grammarly.com", "src/docker" or "me@grammarly.com".
 */
final class KeywordLinker
{
    /** Bytes of context shown on each side of a match in previews. */
    private const CONTEXT = 20;

    /** Characters that join a match to the word beside it. */
    private const JOINERS = ['-', '.', '/', '@'];

    /**
     * @param list<SkipRule> $rules A match is skipped if any rule says so.
     */
    public function __construct(private readonly array $rules)
    {
    }

    public static function withDefaultRules(): self
    {
        // One instance of each, so the rules that need the parsed blocks or
        // the HTML in them share the work.
        $blocks = new BlockSpans();
        $html = new HtmlTokens($blocks);

        return new self([
            new InlineCodeRule(),
            new FencedCodeBlockRule(),
            new MarkdownLinkRule(),
            new HtmlCodeTagRule(),
            new HtmlTagRule(),
            new UrlRule(),
            new HtmlCommentRule($html),
            new HtmlHeadingRule($html),
            new HeadingRule($blocks),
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

            if ($this->isJoinedToWord($content, $position, $length) || $this->isProtected($content, $position, $length)) {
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
     * A joiner between the match and another word means it sits inside a
     * compound ("one-episode buffer"), a dotted name ("app.grammarly.com"),
     * a path ("src/docker") or an email address, so it isn't a whole word.
     * A joiner with no word beyond it ("--" dashes, "Docker- and", a period
     * ending a sentence) doesn't count. Underscores right beyond a joiner
     * belong to the word past them ("source/_posts", "__init__.py"), or are
     * emphasis when no word follows ("_I use Docker._").
     */
    private function isJoinedToWord(string $content, int $position, int $length): bool
    {
        $end = $position + $length;

        if ($position >= 2 && in_array($content[$position - 1], self::JOINERS, true)) {
            $before = $position - 2;

            while ($before > 0 && $content[$before] === '_') {
                $before--;
            }

            if (self::isWordChar(self::charEndingAt($content, $before))) {
                return true;
            }
        }

        if (in_array($content[$end] ?? '', self::JOINERS, true)) {
            $after = $end + 1;

            while (($content[$after] ?? '') === '_') {
                $after++;
            }

            return self::isWordChar(self::charStartingAt($content, $after));
        }

        return false;
    }

    /**
     * Checked one character at a time, in UTF-8 mode, so "café-" joins a
     * compound without adding /u to the main pattern, which would change what
     * \b means and fail on files that aren't valid UTF-8. Superscripts and
     * other non-decimal numbers don't count, so a footnote marker
     * ("Docker.²") doesn't join. Underscores are handled by the caller.
     */
    private static function isWordChar(string $char): bool
    {
        return preg_match('/^[\p{L}\p{M}\p{Nd}]$/u', $char) === 1;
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

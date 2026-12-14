<?php

declare(strict_types=1);

namespace Leash\Rules;

use Leash\Markdown\CodeSpans;
use Leash\Markdown\HtmlTag;

/**
 * Skips matches inside an HTML tag, from "<tagname" (or "</tagname") to its
 * closing ">": the tag name and every attribute, such as an <img> alt or an
 * <iframe> title. Markdown isn't rendered there, so a link would show up as
 * raw "[text](url)". Text between tags is still linked.
 *
 * See HtmlTag for what counts as a tag. It can't start inside a code span, so a
 * "<" in prose or in a code sample isn't taken for a tag that runs on to some
 * later ">". HTML comments aren't tags: HtmlCommentRule skips those.
 */
final class HtmlTagRule implements SkipRule
{
    private ?string $cachedContent = null;

    /** @var list<array{int, int}> */
    private array $cachedTags = [];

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

        $codeSpans = CodeSpans::in($content);
        $code = 0;
        $tags = [];
        $offset = 0;

        while (preg_match('/' . HtmlTag::PATTERN . '/', $content, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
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
}

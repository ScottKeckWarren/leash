<?php

declare(strict_types=1);

namespace Leash\Rules;

use Leash\Markdown\HtmlTokens;

/**
 * Skips matches inside an HTML comment, from "<!--" to "-->". The text never
 * renders, so a link there only changes the author's notes. See HtmlTokens for
 * what counts as a comment.
 */
final class HtmlCommentRule implements SkipRule
{
    private ?string $cachedContent = null;

    /** @var list<array{int, int}> */
    private array $cachedComments = [];

    public function __construct(private readonly HtmlTokens $html = new HtmlTokens())
    {
    }

    public function skips(string $content, int $position, int $length): bool
    {
        foreach ($this->commentsIn($content) as [$start, $end]) {
            if ($start > $position) {
                return false;
            }

            if ($position < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * The [start, end) byte spans of every comment in $content, in order.
     * Worked out once per content, since linkFirst asks about each match of a
     * keyword in turn.
     *
     * @return list<array{int, int}>
     */
    private function commentsIn(string $content): array
    {
        if ($this->cachedContent !== $content) {
            $this->cachedComments = [];
            $this->cachedContent = $content;

            // Most files have no comments, so don't parse those.
            foreach (str_contains($content, '<!--') ? $this->html->in($content) : [] as [$token, $start, $end]) {
                if ($token === '<!--') {
                    $this->cachedComments[] = [$start, $end];
                }
            }
        }

        return $this->cachedComments;
    }
}

<?php

declare(strict_types=1);

namespace Leash\Rules;

use Leash\Markdown\HtmlTokens;

/**
 * Skips matches inside an HTML heading, from <h1>-<h6> to the closing tag, as
 * HeadingRule does for markdown headings. A line that starts with one opens an
 * HTML block, where a link would show up as raw "[text](url)".
 *
 * Like a browser, it lets any heading's closing tag close the heading, and
 * lets a heading run across blank lines. One that isn't closed before the next
 * heading tag, or before the end of its table cell, doesn't count, or it could
 * hide the rest of the file. See HtmlTokens for what counts as a tag.
 *
 * Known limit: a heading left open in a blockquote, list item or markdown
 * heading ends there in a browser, but here it runs on to a later closing tag
 * if no other heading tag opens in between.
 */
final class HtmlHeadingRule implements SkipRule
{
    private ?string $cachedContent = null;

    /** @var list<array{int, int}> */
    private array $cachedHeadings = [];

    public function __construct(private readonly HtmlTokens $html = new HtmlTokens())
    {
    }

    public function skips(string $content, int $position, int $length): bool
    {
        foreach ($this->headingsIn($content) as [$start, $end]) {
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
     * The [start, end) byte spans of every closed HTML heading in $content, in
     * order. Worked out once per content, since linkFirst asks about each match
     * of a keyword in turn.
     *
     * @return list<array{int, int}>
     */
    private function headingsIn(string $content): array
    {
        if ($this->cachedContent !== $content) {
            // Most files have no HTML headings, so don't parse those.
            $this->cachedHeadings = preg_match('/<h[1-6]/i', $content) === 1 ? $this->findHeadings($content) : [];
            $this->cachedContent = $content;
        }

        return $this->cachedHeadings;
    }

    /**
     * @return list<array{int, int}>
     */
    private function findHeadings(string $content): array
    {
        $headings = [];
        $open = null;

        foreach ($this->html->in($content) as [$token, $start, $end]) {
            if ($token === HtmlTokens::CELL) {
                // A heading opened in this cell ends with it.
                $open = $open >= $start ? null : $open;
            } elseif (preg_match('/^<h[1-6](?=[\s\/>])/i', $token) === 1) {
                $open = $start;
            } elseif ($open !== null && preg_match('/^<\/h[1-6](?=[\s\/>])/i', $token) === 1) {
                $headings[] = [$open, $end];
                $open = null;
            }
        }

        return $headings;
    }
}

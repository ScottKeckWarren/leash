<?php

declare(strict_types=1);

namespace Leash\Rules;

use Leash\Markdown\BlockSpans;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;

/**
 * Skips matches inside headings, both ATX ("## Title") and setext (text
 * underlined with "===" or "---"), also in blockquotes and list items.
 *
 * Headings come from a CommonMark parser rather than a pattern, because a
 * "---" line may also be a thematic break or part of a table, and a "#" line
 * may be a comment in a code block.
 */
final class HeadingRule implements SkipRule
{
    private ?string $cachedContent = null;

    /** @var list<array{int, int}> */
    private array $cachedHeadings = [];

    public function __construct(private readonly BlockSpans $blocks = new BlockSpans())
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
     * The [start, end) byte spans of every heading's lines in $content, in
     * order. Worked out once per content, since linkFirst asks about each
     * match of a keyword in turn.
     *
     * @return list<array{int, int}>
     */
    private function headingsIn(string $content): array
    {
        if ($this->cachedContent !== $content) {
            $this->cachedHeadings = array_map(
                static fn (array $block): array => [$block[1], $block[2]],
                $this->blocks->in($content, Heading::class),
            );
            $this->cachedContent = $content;
        }

        return $this->cachedHeadings;
    }
}

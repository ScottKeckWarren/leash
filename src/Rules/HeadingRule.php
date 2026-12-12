<?php

declare(strict_types=1);

namespace Leash\Rules;

use Leash\Markdown\BlockExtension;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Parser\MarkdownParser;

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
    private readonly MarkdownParser $parser;

    private ?string $cachedContent = null;

    /** @var list<array{int, int}> */
    private array $cachedHeadings = [];

    public function __construct()
    {
        $environment = new Environment();
        $environment->addExtension(new BlockExtension());

        $this->parser = new MarkdownParser($environment);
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
        if ($this->cachedContent === $content) {
            return $this->cachedHeadings;
        }

        // The parser rejects invalid UTF-8. Only line numbers are needed, and
        // markdown's block syntax is all ASCII, so any other byte can be a
        // letter. A byte order mark goes, or it would hide a "#" after it.
        $ascii = preg_replace(['/^\xEF\xBB\xBF/', '/[\x80-\xFF]/'], ['', 'x'], $content);

        // Split the way the parser does, so its line numbers fit.
        preg_match_all('/\r\n|\n|\r/', $content, $breaks, PREG_OFFSET_CAPTURE);
        $lineEnds = [...array_column($breaks[0], 1), strlen($content)];
        $headings = [];

        foreach ($this->parser->parse($ascii)->iterator() as $node) {
            if ($node instanceof Heading) {
                $firstLine = $node->getStartLine();
                $headings[] = [
                    $firstLine === 1 ? 0 : $lineEnds[$firstLine - 2] + 1,
                    $lineEnds[$node->getEndLine() - 1],
                ];
            }
        }

        $this->cachedContent = $content;
        $this->cachedHeadings = $headings;

        return $headings;
    }
}

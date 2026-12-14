<?php

declare(strict_types=1);

namespace Leash\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Finds where the blocks of a markdown body (headings, paragraphs, HTML
 * blocks and so on) start and end, using a CommonMark parser. Remembers the
 * last body it parsed, so rules that share an instance share the parse.
 */
final class BlockSpans
{
    private readonly MarkdownParser $parser;

    private ?string $cachedContent = null;

    /** @var list<array{class-string<AbstractBlock>, int, int}> */
    private array $cachedBlocks = [];

    public function __construct()
    {
        $environment = new Environment();
        $environment->addExtension(new BlockExtension());

        $this->parser = new MarkdownParser($environment);
    }

    /**
     * The type of every block of the given types in $content, in order, with
     * the [start, end) byte span of its lines.
     *
     * @param class-string<AbstractBlock> ...$types
     *
     * @return list<array{class-string<AbstractBlock>, int, int}>
     */
    public function in(string $content, string ...$types): array
    {
        return array_values(array_filter(
            $this->blocksIn($content),
            static fn (array $block): bool => in_array($block[0], $types, true),
        ));
    }

    /**
     * @return list<array{class-string<AbstractBlock>, int, int}>
     */
    private function blocksIn(string $content): array
    {
        if ($this->cachedContent === $content) {
            return $this->cachedBlocks;
        }

        // The parser rejects invalid UTF-8. Only line numbers are needed, and
        // markdown's block syntax is all ASCII, so any other byte can be a
        // letter. A byte order mark goes, or it would hide a "#" after it.
        $ascii = preg_replace(['/^\xEF\xBB\xBF/', '/[\x80-\xFF]/'], ['', 'x'], $content);

        // Split the way the parser does, so its line numbers fit.
        preg_match_all('/\r\n|\n|\r/', $content, $breaks, PREG_OFFSET_CAPTURE);
        $lineEnds = [...array_column($breaks[0], 1), strlen($content)];
        $blocks = [];

        foreach ($this->parser->parse($ascii)->iterator() as $node) {
            // Table rows and cells are blocks without line numbers.
            if (!$node instanceof AbstractBlock || $node->getStartLine() === null || $node->getEndLine() === null) {
                continue;
            }

            $first = $node->getStartLine();
            $last = $node->getEndLine();
            $next = $node->next();

            // With text right above a table, the parser starts the table at
            // the text's first line and ends the text before it starts.
            if ($node instanceof Table) {
                $first = self::headerLine($node);
            } elseif ($last < $first && $next instanceof Table) {
                $last = self::headerLine($next) - 1;
            }

            if ($last >= $first) {
                $blocks[] = [$node::class, $first === 1 ? 0 : $lineEnds[$first - 2] + 1, $lineEnds[$last - 1]];
            }
        }

        $this->cachedContent = $content;
        $this->cachedBlocks = $blocks;

        return $blocks;
    }

    /** The line of a table's header row: one line per row plus the delimiter row, counted from the end. */
    private static function headerLine(Table $table): int
    {
        $rows = 0;

        foreach ($table->children() as $section) {
            $rows += count($section->children());
        }

        return $table->getEndLine() - $rows;
    }
}

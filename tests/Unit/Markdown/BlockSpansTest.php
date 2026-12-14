<?php

use Leash\Markdown\BlockSpans;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Node\Block\Paragraph;

/**
 * @return list<string> The text of each block of the given types
 */
function blockTexts(string $content, string ...$types): array
{
    return array_map(
        fn (array $block) => substr($content, $block[1], $block[2] - $block[1]),
        (new BlockSpans())->in($content, ...$types),
    );
}

it('returns the lines of the requested blocks in order', function () {
    expect(blockTexts("# One\n\nText\nmore\n\n## Two\n", Heading::class))->toBe(['# One', '## Two'])
        ->and(blockTexts("# One\n\nText\nmore\n\n## Two\n", Paragraph::class))->toBe(["Text\nmore"]);
});

it('separates a table from text right above it', function (string $before) {
    $content = $before . "Text\nmore\n| A |\n| --- |\n| b |\n| c |\n\nEnd";

    expect(blockTexts($content, Paragraph::class))->toContain("Text\nmore")
        ->and(blockTexts($content, Table::class))->toBe(["| A |\n| --- |\n| b |\n| c |"]);
})->with(['at the top' => [''], 'further down' => ["Intro\n\n"]]);

it('finds a table without body rows', function () {
    expect(blockTexts("Text\n| A |\n| --- |\n\nEnd", Table::class))->toBe(["| A |\n| --- |"]);
});

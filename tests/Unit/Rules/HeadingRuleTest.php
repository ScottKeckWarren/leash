<?php

use Leash\DocumentLinker;
use Leash\Keyword;
use Leash\KeywordLinker;
use Leash\Rules\HeadingRule;

function headingSkips(string $content, string $needle): bool
{
    return (new HeadingRule())->skips($content, strpos($content, $needle), strlen($needle));
}

it('skips ATX headings of every level', function (string $marker) {
    expect(headingSkips("Intro\n{$marker} What Docker is\nText", 'Docker'))->toBeTrue();
})->with(['#', '##', '###', '####', '#####', '######', '   ##']);

it('skips ATX headings with a closing run or tab', function () {
    expect(headingSkips('## Docker ##', 'Docker'))->toBeTrue()
        ->and(headingSkips("#\tDocker", 'Docker'))->toBeTrue();
});

it('skips setext headings', function (string $content) {
    expect(headingSkips($content, 'Docker'))->toBeTrue();
})->with([
    'equals' => ["About Docker\n===\n\nText"],
    'dashes' => ["About Docker\n---\n\nText"],
    'one character' => ["About Docker\n=\n"],
    'more than one line' => ["About Docker\nand more\n---\n"],
    'CRLF' => ["Text\r\n\r\nAbout Docker\r\n---\r\n"],
]);

it('skips headings inside blockquotes and list items', function (string $content) {
    expect(headingSkips($content, 'Docker'))->toBeTrue();
})->with([
    ["> ## Docker\n> text"],
    ["> Docker\n> ---\n"],
    ["- # Docker\n"],
    ["1. Docker\n   ===\n"],
]);

it('allows text around headings', function (string $content) {
    expect(headingSkips($content, 'Docker'))->toBeFalse();
})->with([
    'below ATX' => ["## Heading\nDocker"],
    'above ATX' => ["Docker\n## Heading"],
    'below setext' => ["Heading\n---\nDocker"],
    'CRLF, below ATX' => ["# One\r\n\r\n## Two\r\nDocker\r\n"],
    'lone CR line endings' => ["# One\rDocker"],
    'after a non-ASCII heading' => ["# Café – ½\nDocker"],
]);

it('allows lines that only look like headings', function (string $content) {
    expect(headingSkips($content, 'Docker'))->toBeFalse();
})->with([
    'no space after #' => ['#Docker'],
    'seven #' => ['####### Docker'],
    'escaped #' => ['\\# Docker'],
    'thematic break after a blank line' => ["Docker\n\n---\n"],
    'thematic break after a list item' => ["- Docker\n---\n"],
    'table' => ["| Docker |\n| --- |\n| a |\n"],
    'table before a thematic break' => ["| Tool | Use |\n| --- | --- |\n| Docker | builds |\n---\n\nText\n"],
    'shell comment in a fence' => ["```\n# Docker\n```\n"],
]);

it('works on files that are not valid UTF-8', function () {
    expect(headingSkips("caf\xE9\n\n## Docker\n", 'Docker'))->toBeTrue()
        ->and(headingSkips("# caf\xE9\n\nDocker\n", 'Docker'))->toBeFalse();
});

it('skips a heading after a byte order mark', function () {
    expect(headingSkips("\xEF\xBB\xBF# Docker\n", 'Docker'))->toBeTrue()
        ->and(headingSkips("\xEF\xBB\xBF# One\nDocker\n", 'Docker'))->toBeFalse();
});

it('looks again when the content changes', function () {
    $rule = new HeadingRule();

    expect($rule->skips('# Docker', 2, 6))->toBeTrue()
        ->and($rule->skips('a Docker', 2, 6))->toBeFalse();
});

it('stays fast when a keyword appears in many headings', function () {
    $content = str_repeat("## Docker\n\n", 2000) . 'Docker';
    $start = hrtime(true);

    expect(KeywordLinker::withDefaultRules()->linkFirst($content, 'Docker', 'u')->content)->toEndWith("\n\n[Docker](u)")
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('stays fast when many keywords get linked in one file', function () {
    $content = '';
    $keywords = [];

    for ($i = 0; $i < 100; $i++) {
        $content .= "## About word{$i}\n\nSome word{$i} text with **bold**, `code` and [a link](/b{$i}) to fill the line.\n\n";
        $keywords[] = new Keyword("word{$i}", "https://x.test/{$i}");
    }

    $linker = new DocumentLinker(KeywordLinker::withDefaultRules());
    $start = hrtime(true);

    expect($linker->link($content, $keywords)->links)->toHaveCount(100)
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

<?php

use Leash\DocumentLinker;
use Leash\Keyword;
use Leash\KeywordLinker;
use Leash\Rules\HtmlHeadingRule;

function htmlHeadingSkips(string $content, string $needle = 'Docker'): bool
{
    return (new HtmlHeadingRule())->skips($content, strpos($content, $needle), strlen($needle));
}

it('skips HTML headings of every level', function (string $tag) {
    expect(htmlHeadingSkips("Intro\n\n<{$tag}>Why Docker matters</{$tag}>\n\nText\n"))->toBeTrue();
})->with(['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'H2']);

it('skips text inside an HTML heading', function (string $content) {
    expect(htmlHeadingSkips($content))->toBeTrue();
})->with([
    'with attributes' => ['<h2 class="a > b" id=x>Docker</h2>'],
    'with a tag over two lines' => ["<h2\n  id=\"x\">Docker</h2>"],
    'with a space in the closing tag' => ['<h2>Docker</h2 >'],
    'in nested tags' => ['<h2><span>About <em>Docker</em></span></h2>'],
    'after a nested tag' => ['<h2><em>About</em> Docker</h2>'],
    'over several lines' => ["<h2>\n  Docker\n</h2>\n"],
    'across a blank line' => ["<h2>\n\nDocker\n\n</h2>\n"],
    'CRLF' => ["Text\r\n\r\n<h2>\r\nDocker\r\n</h2>\r\n"],
    'in the middle of a line' => ['Text <h3>Docker</h3> text'],
    'second heading on a line' => ['Text <h3>a</h3> and <h3>Docker</h3> text'],
    'in another HTML block' => ["<div>\n<h2>Docker</h2>\n</div>\n"],
    'in a blockquote' => ["> <h2>About\n> Docker</h2>\n"],
    'in a list item' => ["- <h2>Docker</h2>\n"],
    'in a table cell' => ["| A |\n| --- |\n| <h4>Docker</h4> |\n"],
    'closed by another level' => ['<h2>Docker</h3>'],
    'after an unclosed heading' => ["<h2>One\n\n<h2>Docker</h2>\n"],
    'after a closing tag in a comment' => ['<h2>About <!-- </h2> --> Docker</h2>'],
    'after a closing tag in a code span' => ['Text <h2>About `</h2>` Docker</h2>'],
    'after a closing tag in an attribute' => ['<h2>About <img alt="</h2>"> Docker</h2>'],
    'after an unclosed comment' => ['Text <!-- note <h2>Docker</h2>'],
    'after an unclosed comment in an HTML block' => ["<div>\n<!-- note\n<h2>Docker</h2>\n</div>\n"],
    'with an attribute CommonMark rejects' => ['<h2 @click="open = a > b">Docker</h2>'],
    'with no space between attributes' => ['<h2 class="a"id="b">Docker</h2>'],
    'with a doubled quote' => ['<h2 class="x"">Docker</h2>'],
    'with a doubled quote in a tag inside it' => ["<h2><a href=\"/x\"\">Docker</a></h2>\n<p><a href=\"/y\"\">b</a></p>\n"],
    'with a quoted value after a space' => ['<h2 @click = "a > b">Docker</h2>'],
    'with template code in the tag' => ['<h2 {{ $attributes }}>Docker</h2>'],
    'with an apostrophe in an unquoted value' => ["<h2 title=Docker's>About Docker</h2>\n"],
    'with attributes on the closing tag' => ["<h2>Docker</h2 id=\"x\">\n"],
    'with a slash in the closing tag' => ['<h2>Docker</h2/>'],
    'after a table' => ["<h2>\n\n| a |\n| - |\n| b |\n\nDocker\n\n</h2>\n"],
    'after an attribute longer than the backtrack limit' => ['<h2><img src="' . str_repeat('x', 1100000) . '"> Docker</h2>'],
    'longer than the backtrack limit' => ['<h2>' . str_repeat('x', 1100000) . ' Docker</h2>'],
    'after invalid UTF-8' => ["caf\xE9 <h2>Docker</h2>\n"],
]);

it('allows text outside HTML headings', function (string $content) {
    expect(htmlHeadingSkips($content))->toBeFalse();
})->with([
    'no heading' => ['Docker'],
    'before' => ["Docker\n\n<h2>Title</h2>\n"],
    'after' => ["<h2>Title</h2>\n\nDocker\n"],
    'after, on the same line' => ['Text <h2>Title</h2> Docker'],
    'between two' => ["<h2>One</h2>\n\nDocker\n\n<h2>Two</h2>\n"],
    'after an unclosed heading' => ["<h2>One\n\nDocker\n"],
    'between an unclosed heading and the next one' => ["<h2>One\n\nDocker\n\n<h2>Two</h2>\n"],
    'before a stray closing tag' => ["Docker\n\n</h2>\n"],
    'other tags that start with h' => ["<header>Docker</header>\n\n<hr>\n"],
    'a seventh level' => ['<h7>Docker</h7>'],
    'custom element' => ['<h2-title>Docker</h2-title>'],
    'opener in a code span' => ['Write `<h2>` then Docker and `</h2>`'],
    'opener in a code span, real closer' => ['Write `<h2>` then Docker</h2>'],
    'escaped opener' => ['Write \\<h2> then Docker</h2>'],
    'opener in a fenced block' => ["```html\n<h2>\n```\n\nDocker\n\n</h2>\n"],
    'opener in an indented block' => ["Text\n\n    <h2>\n\nDocker\n\n</h2>\n"],
    'opener in a comment' => ["<!-- <h2> -->\n\nDocker\n\n</h2>\n"],
    'opener in an attribute CommonMark rejects' => ["<div @click=\"a = '<h2>'\">\nDocker</h2>\n</div>\n"],
    'inline tag CommonMark rejects' => ['Text <h2 @click="a">Docker</h2>'],
    'opener in an attribute' => ['Text <img alt="<h2>"> Docker</h2>'],
    'opener in a script' => ["<script>\nvar a = '<h2>';\n</script>\n\nDocker\n\n</h2>\n"],
    'opener in another table cell' => ["| A | B |\n| --- | --- |\n| <h2> | Docker </h2> |\n"],
    'opener in the last table cell' => ["| A |\n| --- |\n| <h2> |\n\nDocker </h2>\n"],
]);

it('looks again when the content changes', function () {
    $rule = new HtmlHeadingRule();

    expect($rule->skips('<h2>Docker</h2>', 4, 6))->toBeTrue()
        ->and($rule->skips('The Docker text', 4, 6))->toBeFalse();
});

it('links the first mention below an HTML heading', function () {
    $result = KeywordLinker::withDefaultRules()
        ->linkFirst("<h2>Why Docker matters</h2>\n\nNow Docker gets mentioned in the text.\n", 'Docker', 'u');

    expect($result->content)->toBe("<h2>Why Docker matters</h2>\n\nNow [Docker](u) gets mentioned in the text.\n");
});

it('stays fast when a keyword appears in many HTML headings', function () {
    $content = str_repeat("<h2>Docker</h2>\n\n", 1500) . 'Docker';
    $start = hrtime(true);

    expect(KeywordLinker::withDefaultRules()->linkFirst($content, 'Docker', 'u')->content)->toEndWith("\n\n[Docker](u)")
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('stays fast on a long paragraph of unclosed headings', function () {
    $content = 'Text ' . str_repeat('<h2> a <!-- ', 20000) . 'Docker';
    $rule = new HtmlHeadingRule();
    $start = hrtime(true);

    expect($rule->skips($content, strlen($content) - 6, 6))->toBeFalse()
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('stays fast on a long HTML block of unfinished tags', function () {
    $content = "<div>\n<h2>a</h2>\n" . str_repeat('<a b="c" \' ', 20000) . "\n\nDocker";
    $rule = new HtmlHeadingRule();
    $start = hrtime(true);

    expect($rule->skips($content, strlen($content) - 6, 6))->toBeFalse()
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('stays fast when many keywords get linked in one file with HTML headings', function () {
    $content = '';
    $keywords = [];

    for ($i = 0; $i < 60; $i++) {
        $content .= "<h2>About word{$i}</h2>\n\nSome word{$i} text with **bold**, `code` and [a link](/b{$i}) to fill the line.\n\n";
        $keywords[] = new Keyword("word{$i}", "https://x.test/{$i}");
    }

    $linker = new DocumentLinker(KeywordLinker::withDefaultRules());
    $start = hrtime(true);

    expect($linker->link($content, $keywords)->links)->toHaveCount(60)
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

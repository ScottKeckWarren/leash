<?php

use Leash\DocumentLinker;
use Leash\Keyword;
use Leash\KeywordLinker;
use Leash\Rules\HtmlCommentRule;

function htmlCommentSkips(string $content, string $needle = 'Docker'): bool
{
    return (new HtmlCommentRule())->skips($content, strpos($content, $needle), strlen($needle));
}

it('skips text inside a comment', function (string $content) {
    expect(htmlCommentSkips($content))->toBeTrue();
})->with([
    'own line' => ["<!-- Docker -->\n"],
    'several lines' => ["Text\n\n<!--\nSEO keyword checklist:\n- \"Docker\" / \"containers\"\n-->\n"],
    'across blank lines' => ["<!--\nNotes\n\nDocker\n\nMore\n-->\n"],
    'CRLF' => ["Text\r\n\r\n<!--\r\nNotes\r\n\r\nDocker\r\n-->\r\n"],
    'right below a paragraph' => ["Text\n<!-- Notes\n\nDocker -->\n"],
    'in the middle of a line' => ['Text <!-- Docker --> text'],
    'in a paragraph, over two lines' => ["Text <!-- note\nDocker --> text"],
    'second comment on a line' => ['Text <!-- a --> and <!-- Docker --> text'],
    'in a blockquote' => ["> <!--\n> Notes\n>\n> Docker\n> -->\n"],
    'in a list item' => ["- Text\n\n  <!-- Notes\n\n  Docker -->\n"],
    'in a heading' => ["## Title <!-- Docker -->\n"],
    'in a setext heading' => ["Title <!-- Docker -->\n---\n"],
    'in a table cell' => ["| A |\n| --- |\n| <!-- Docker --> |\n"],
    'in another HTML block' => ["<div>\n<!-- Docker -->\n</div>\n"],
    'holding a backtick' => ["<!-- a ` b Docker -->\n\nMore ` text"],
    'holding a fence' => ["<!--\n```\nDocker\n-->\n"],
    'holding a tag and dashes' => ['Text <!-- a -- <b> > Docker --> text'],
    'after a code span' => ['Run `x` <!-- Docker -->'],
    'after a double-backtick span' => ['Run `` a ` b `` <!-- Docker -->'],
    'after a stray backtick' => ['A stray ` here <!-- Docker -->'],
    'after an escaped backtick' => ['An \\` escaped <!-- Docker --> ` one'],
    'after an escaped backslash' => ['Path \\\\<!-- Docker -->'],
    'after non-ASCII text' => ["Café – ½\n\n<!-- Docker -->\n"],
    'across a blank line inside another HTML block' => ["<div>\n<!-- notes\n\nDocker -->\n</div>\n"],
    'opened in an HTML block, in a later heading' => ["<div>\n<!-- notes\n\n## Docker\n\nMore\n-->\n</div>\n"],
    'in an HTML block after a script' => ["<div>\n<script>a</script>\n<!-- Docker -->\n</div>\n"],
    'after a comment that ends in a later paragraph' => ["<div>\n<!-- notes\n\nend --> text <!-- Docker --> text\n"],
    'in text right above a table' => ["See <!-- x\nDocker -->\nHead:\n| A |\n| --- |\n| b |\n"],
    'in text right above a table, further down' => ["Intro\n\nSee <!-- x\nDocker -->\nHead:\n| A |\n| --- |\n| b |\n"],
    'after a table with a stray backtick in the text above it' => ["Intro\n\nA ` b\n| A |\n| --- |\n| b |\n\nText <!-- Docker --> ` text\n"],
    'in a table cell with an escaped pipe' => ["| A |\n| --- |\n| <!-- a \\| Docker --> |\n"],
    'after a tag' => ['Text <img alt="a -- b"> <!-- Docker -->'],
    'after a tag with a doubled quote' => ["<div>\n<img src=\"a\"\">\n<!-- Docker -->\n<img src=\"b\"\">\n</div>\n"],
    'longer than the backtrack limit' => ['Text <!-- ' . str_repeat('x', 1100000) . ' Docker -->'],
    'after a code span longer than the backtrack limit' => ['Text `' . str_repeat('x', 1100000) . '` <!-- Docker -->'],
    'after an attribute longer than the backtrack limit' => ['Text <img src="' . str_repeat('x', 1100000) . '"> <!-- Docker -->'],
    'after invalid UTF-8' => ["caf\xE9 <!-- Docker -->\n"],
]);

it('allows text outside comments', function (string $content) {
    expect(htmlCommentSkips($content))->toBeFalse();
})->with([
    'no comment' => ['Docker'],
    'before' => ['Docker <!-- note -->'],
    'after' => ['Text <!-- note --> Docker'],
    'between two' => ['Text <!-- a --> Docker <!-- b -->'],
    'below' => ["<!--\nnote\n-->\n\nDocker\n"],
    'after an empty comment' => ['Text <!--> Docker -->'],
    'after an empty comment with a dash' => ['Text <!---> Docker -->'],
    'after an unclosed comment' => ["<!-- note\n\nDocker\n"],
    'after an unclosed inline comment' => ["Text <!-- note\n\nDocker\n\nend --> text\n"],
    'after an escaped opener' => ['Write \\<!-- Docker --> here'],
    'after an opener in a code span' => ["Write `<!--` then Docker and `-->`"],
    'after an opener in a double-backtick span' => ["Write `` ` <!-- `` then Docker and -->"],
    'after an opener in a fenced block' => ["```html\n<!--\n```\n\nDocker\n\n-->\n"],
    'after an opener in an indented block' => ["Text\n\n    <!--\n\nDocker\n\n-->\n"],
    'after an opener in an attribute' => ['Text <img alt="<!-- x"> Docker and --> b'],
    'after an opener in an attribute in an HTML block' => ["<div title=\"<!-- x\">\nDocker and -->\n</div>\n"],
    'after an opener in an indented block below a table' => ["Intro\n\nText:\n| A |\n| --- |\n| b |\n\nx\n\n    <!--\n\nDocker\n\nend --> x"],
    'after an opener in another table cell' => ["| A | B |\n| --- | --- |\n| <!-- x | Docker --> |\n"],
    'after an opener in a script' => ["<script>\nvar a = '<!--';\n</script>\n\nDocker\n\n<!-- x -->\n"],
    'after an opener in a style with attributes' => ["<STYLE media=\"all\">\na::after { content: '<!--' }\n</STYLE>\n\nDocker\n\n<!-- x -->\n"],
    'after an opener in a textarea' => ["<div><textarea><!--</textarea></div>\n\nDocker\n\n<!-- x -->\n"],
    'after an opener in PHP' => ["<?php echo '<!--'; ?>\n\nDocker\n\n<!-- x -->\n"],
    'after an opener in inline PHP' => ["Text <?php echo '<!--'; ?> Docker and <!-- x --> more"],
    'after a closed comment, then an unclosed one' => ["<!-- x -->\n\n<div>\n<!-- notes\n\nDocker\n"],
    'after an unclosed comment in another HTML block' => ["<div>\n<!-- notes\n\nDocker\n</div>\n"],
    'table row after a stray backtick' => ["| A |\n| --- |\n| ` <!-- |\n| Docker --> |\n"],
]);

it('looks again when the content changes', function () {
    $rule = new HtmlCommentRule();

    expect($rule->skips('<!-- Docker -->', 5, 6))->toBeTrue()
        ->and($rule->skips('Some Docker txt', 5, 6))->toBeFalse();
});

it('stays fast when a keyword appears in many comments', function () {
    $content = str_repeat("<!-- Docker -->\n\n", 2000) . 'Docker';
    $start = hrtime(true);

    expect(KeywordLinker::withDefaultRules()->linkFirst($content, 'Docker', 'u')->content)->toEndWith("\n\n[Docker](u)")
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('stays fast on a long paragraph of unclosed comments', function () {
    $content = 'Text ' . str_repeat('<!-- a ', 20000) . 'Docker';
    $start = hrtime(true);

    expect(htmlCommentSkips($content))->toBeFalse()
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('stays fast with many unclosed comments in HTML blocks', function () {
    $content = "<!-- x -->\n\n" . str_repeat("<div>\n<!-- a -- b\n\n", 5000) . 'Docker';
    $rule = new HtmlCommentRule();
    $start = hrtime(true);

    expect($rule->skips($content, strlen($content) - 6, 6))->toBeFalse()
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('stays fast when many keywords get linked in one file', function () {
    $content = '';
    $keywords = [];

    for ($i = 0; $i < 60; $i++) {
        $content .= "<!-- word{$i} -->\n\nSome word{$i} text with **bold**, `code` and <!-- a note --> to fill the line.\n\n";
        $keywords[] = new Keyword("word{$i}", "https://x.test/{$i}");
    }

    $linker = new DocumentLinker(KeywordLinker::withDefaultRules());
    $start = hrtime(true);

    expect($linker->link($content, $keywords)->links)->toHaveCount(60)
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

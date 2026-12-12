<?php

use Leash\Rules\MarkdownLinkRule;
use Leash\Rules\SkipRule;

function linkSkips(string $content, string $needle, ?int $position = null): bool
{
    $position ??= strpos($content, $needle);

    return (new MarkdownLinkRule())->skips($content, $position, strlen($needle));
}

it('is a skip rule', function () {
    expect(new MarkdownLinkRule())->toBeInstanceOf(SkipRule::class);
});

it('allows text when there is no opening bracket before it', function () {
    expect(linkSkips('plain phpunit [later](x)', 'phpunit'))->toBeFalse();
});

it('skips text inside link text', function () {
    expect(linkSkips('See [phpunit docs](https://x.test) now', 'phpunit'))->toBeTrue();
});

it('skips link text even with whitespace before the parenthesis', function () {
    expect(linkSkips("See [phpunit]\n (https://x.test)", 'phpunit'))->toBeTrue();
});

it('allows bracketed text that is not a link', function () {
    expect(linkSkips('A [phpunit] note', 'phpunit'))->toBeFalse();
});

it('allows text after a closed bracket pair', function () {
    expect(linkSkips('A [note] about phpunit', 'phpunit'))->toBeFalse();
});

it('allows text after a completed link', function () {
    expect(linkSkips('[docs](https://x.test) phpunit', 'phpunit'))->toBeFalse();
});

it('skips text inside a link URL', function () {
    expect(linkSkips('[docs](https://x.test/phpunit/)', 'phpunit'))->toBeTrue();
});

it('skips text inside a link URL however long the link text is', function () {
    $content = '[' . str_repeat('Long episode title ', 8) . '](/podcast/episode/?q=phpunit)';

    expect(linkSkips($content, 'phpunit'))->toBeTrue();
});

it('skips text deep inside a long link URL', function () {
    $content = '[docs](/' . str_repeat('segment/', 40) . '?q=phpunit)';

    expect(linkSkips($content, 'phpunit'))->toBeTrue();
});

it('skips text in a link title', function () {
    expect(linkSkips('[docs](/x "About phpunit")', 'phpunit'))->toBeTrue();
});

it('allows text after a link whose URL contains the same text', function () {
    $content = '[docs](https://x.test/phpunit) and phpunit';

    expect(linkSkips($content, 'phpunit', strrpos($content, 'phpunit')))->toBeFalse();
});

it('allows text before a link whose URL contains the same text', function () {
    $content = '[note] phpunit and [docs](https://x.test/phpunit)';

    expect(linkSkips($content, 'phpunit'))->toBeFalse();
});

it('skips text after balanced parentheses in a link URL', function () {
    expect(linkSkips('[docs](/wiki/Foo_(bar)/phpunit)', 'phpunit'))->toBeTrue();
});

it('allows text after a link whose URL has balanced parentheses', function () {
    $content = '[docs](/wiki/Foo_(phpunit)) and phpunit';

    expect(linkSkips($content, 'phpunit', strrpos($content, 'phpunit')))->toBeFalse();
});

it('allows text after an opening parenthesis that never closes', function () {
    expect(linkSkips('[docs](/a (b phpunit', 'phpunit'))->toBeFalse();
});

it('allows text after a "](" that does not start a link', function () {
    $content = "Use `arr[0](` here.\n\nphpunit is great.\n\n1) first";

    expect(linkSkips($content, 'phpunit'))->toBeFalse();
});

it('allows text after a link URL that hits a space before closing', function () {
    expect(linkSkips('[smile](https://x.test/:-() then phpunit.)', 'phpunit'))->toBeFalse();
});

it('ends a link at its closing parenthesis even with a parenthesis in its title', function () {
    expect(linkSkips('[docs](/x "Note (old") and phpunit) end', 'phpunit'))->toBeFalse();
});

it('skips text in an angle-bracket link URL with spaces', function () {
    expect(linkSkips('[docs](</my docs/phpunit> "Title")', 'phpunit'))->toBeTrue();
});

it('skips text after an escaped parenthesis in a link URL', function () {
    expect(linkSkips('[docs](/a\)b?q=phpunit)', 'phpunit'))->toBeTrue();
});

it('skips text in a link title on the next line', function () {
    expect(linkSkips("[docs](/x\n  \"About phpunit\")", 'phpunit'))->toBeTrue();
});

it('skips text in a link title on the next line with CRLF line endings', function () {
    expect(linkSkips("[docs](/x\r\n\"About phpunit\")", 'phpunit'))->toBeTrue();
});

it('skips text in a loose link URL up to the next parenthesis on its line', function (string $content) {
    expect(linkSkips($content, 'phpunit'))->toBeTrue();
})->with([
    'space in the URL' => '[docs](my docs/phpunit.md)',
    'unbalanced parenthesis' => '[docs](/a(b/phpunit)',
    'title CommonMark rejects' => "[docs](/x 'it''s phpunit')",
]);

it('allows text on the line after a loose link opening', function () {
    expect(linkSkips("[docs](my docs\nphpunit)", 'phpunit'))->toBeFalse();
});

it('skips text in link text that holds its own brackets', function (string $content) {
    expect(linkSkips($content, 'phpunit'))->toBeTrue();
})->with([
    'before the inner brackets' => '[Run phpunit with #[\Override] on constants](/x)',
    'inside the inner brackets' => '[Use #[phpunit] attributes](/x)',
    'after the inner brackets' => '[Use #[\Override] with phpunit](/x)',
    'between two inner pairs' => '[a [b] phpunit [c] d](/x)',
    'nested inner brackets' => '[a [b [c] d] phpunit](/x)',
]);

it('skips text in the URL of a link whose text holds its own brackets', function () {
    expect(linkSkips('[Use #[\Override] here](/blog/phpunit)', 'phpunit'))->toBeTrue();
});

it('allows text in bracketed text that is not a link and holds its own brackets', function () {
    expect(linkSkips('A [phpunit and #[\Override]] note', 'phpunit'))->toBeFalse();
});

it('skips text in a link inside brackets that are not a link', function () {
    expect(linkSkips('[see [phpunit docs](/x) here]', 'phpunit'))->toBeTrue();
});

it('allows text after a link that sits inside brackets', function () {
    expect(linkSkips('[see [docs](/x) and phpunit]', 'phpunit'))->toBeFalse();
});

it('skips text in link text whose other brackets do not count toward balance', function (string $content) {
    expect(linkSkips($content, 'phpunit'))->toBeTrue();
})->with([
    'escaped opening bracket after' => '[phpunit \[draft](/x)',
    'escaped closing bracket before' => '[draft\] phpunit](/x)',
    'opening bracket in code after' => '[phpunit `[`](/x)',
]);

it('skips text in the URL of a link whose text holds an escaped closing bracket', function () {
    expect(linkSkips('[a \] b](/blog/phpunit)', 'phpunit'))->toBeTrue();
});

it('pairs a bracket after an escaped backslash', function () {
    expect(linkSkips('[phpunit \\\\[draft]](/x)', 'phpunit'))->toBeTrue();
});

it('skips text in a link URL after many unclosed brackets', function () {
    expect(linkSkips(str_repeat('[', 20000) . ' See [a](/blog/phpunit)', 'phpunit'))->toBeTrue();
});

it('allows text in parentheses after brackets with no text', function () {
    expect(linkSkips('[](/blog/phpunit)', 'phpunit'))->toBeFalse();
});

it('allows text in parentheses whose only opening bracket sits in an earlier link URL', function () {
    $content = '[a](/x[) b](/y/phpunit)';

    expect(linkSkips($content, 'phpunit'))->toBeFalse();
});

it('skips text in a link after a lone backtick', function () {
    $content = 'Press ` to open it, then read [the console` and phpunit guide](/blog/guide).';

    expect(linkSkips($content, 'phpunit'))->toBeTrue();
});

it('skips text in the URL of a link after a lone backtick', function () {
    expect(linkSkips('Press ` then [the console` guide](/blog/phpunit).', 'phpunit'))->toBeTrue();
});

it('allows text in nested brackets whose outer pair is followed by a space and a parenthesis', function (string $content) {
    expect(linkSkips($content, 'phpunit'))->toBeFalse();
})->with([
    'space' => '[see [phpunit] docs] (aside)',
    'blank line' => "[see [phpunit] docs]\n\n(Paragraph in parens)",
]);

it('stays fast with many unmatched "](" sequences', function () {
    $started = microtime(true);

    expect(linkSkips(str_repeat('a](', 20000) . ' phpunit', 'phpunit'))->toBeFalse()
        ->and(microtime(true) - $started)->toBeLessThan(1.0);
});

it('allows text whose surrounding brackets sit in other paragraphs', function (string $content) {
    expect(linkSkips($content, 'phpunit'))->toBeFalse();
})->with([
    'LF' => "Use \$a[0 then\n\nphpunit here.\n\nSee [docs] and the end](/x)",
    'CRLF with spaces' => "Use \$a[0 then\r\n  \r\nphpunit here.\r\n\r\nSee [docs] and the end](/x)",
]);

it('skips text in balanced link text that spans lines within a paragraph', function () {
    expect(linkSkips("Intro.\n\n[Use #[\\Override]\nwith phpunit](/x)\n\nMore.", 'phpunit'))->toBeTrue();
});

it('rescans when the same rule sees a different body', function () {
    $rule = new MarkdownLinkRule();
    $skips = fn (string $content): bool => $rule->skips($content, strpos($content, 'phpunit'), 7);

    expect($skips('[a](/blog/phpunit)'))->toBeTrue()
        ->and($skips('[a] (/blog/phpunit)'))->toBeFalse()
        ->and($skips('[phpunit [b]](/x)'))->toBeTrue()
        ->and($skips('[phpunit [b]] x'))->toBeFalse();
});

it('allows text in parentheses whose only opening bracket sits in an earlier paragraph', function (string $content) {
    expect(linkSkips($content, 'phpunit'))->toBeFalse();
})->with([
    'prose' => "The array \$a[0 is first.\n\nSee [docs] and the rest](then phpunit runs)",
    'URL' => "The array \$a[0 is first.\n\nSee [docs] and the rest](/blog/phpunit)",
]);

it('allows text after a link inside brackets that a parenthesis follows', function () {
    expect(linkSkips('[see [docs](/x) and phpunit](/y)', 'phpunit'))->toBeFalse();
});

it('allows text in parentheses after a link inside brackets', function () {
    expect(linkSkips('[see [docs](/x) and more](/y/phpunit)', 'phpunit'))->toBeFalse();
});

it('allows text in balanced brackets whose parenthesis never closes', function (string $content) {
    expect(linkSkips($content, 'phpunit'))->toBeFalse();
})->with([
    'end of body' => '[a [b] phpunit](unclosed',
    'end of line' => "[a](/x)\n\n[phpunit [b]](\nmore",
]);

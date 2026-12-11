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

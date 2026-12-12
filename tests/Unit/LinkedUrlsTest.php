<?php

use Leash\LinkedUrls;

it('normalizes the scheme and host to lowercase and drops trailing slashes', function (string $url, string $normalized) {
    expect(LinkedUrls::normalize($url))->toBe($normalized);
})->with([
    'host case' => ['HTTPS://Example.COM/Blog/Podfade', 'https://example.com/Blog/Podfade'],
    'trailing slash' => ['https://example.com/blog/podfade/', 'https://example.com/blog/podfade'],
    'root' => ['https://example.com/', 'https://example.com'],
    'slash before a query' => ['https://example.com/a/?ref=b/', 'https://example.com/a?ref=b/'],
    'slash before a fragment' => ['https://example.com/a/#top', 'https://example.com/a#top'],
    'surrounding spaces' => [' https://example.com/a ', 'https://example.com/a'],
    'relative path' => ['/blog/podfade/', '/blog/podfade'],
    'bare slash' => ['/', '/'],
]);

it('finds the URL of an inline link, with or without a title or angle brackets', function (string $body) {
    expect(LinkedUrls::in($body)->contains('https://example.com/a'))->toBeTrue();
})->with([
    'plain' => ['See [a](https://example.com/a) here.'],
    'title' => ['See [a](https://example.com/a "A title") here.'],
    'angle brackets' => ['See [a](<https://example.com/a>) here.'],
    'space after (' => ["See [a]( https://example.com/a ) here."],
    'link around an image' => ['[![logo](https://example.com/logo.png)](https://example.com/a)'],
    'link text over two lines' => ["[a\r\nb](https://example.com/a)"],
    'parentheses in the URL' => ['[a](https://example.com/a) and [b](https://example.com/wiki/Foo_(bar))'],
]);

it('finds reference definitions, autolinks and HTML anchors', function (string $body) {
    expect(LinkedUrls::in($body)->contains('https://example.com/a/'))->toBeTrue();
})->with([
    'reference definition' => ["See [a][ref].\n\n[ref]: https://example.com/a\n"],
    'indented reference with angle brackets' => ["See [a][ref].\n\n   [ref]: <https://example.com/a> \"Title\"\n"],
    'reference in a blockquote' => ["> See [a][ref].\n>\n> [ref]: https://example.com/a\n"],
    'reference in a list item' => ["- [ref]: https://example.com/a\n\nSee [a][ref].\n"],
    'reference in a numbered item in a blockquote' => ["> 1. [Ref]: https://example.com/a\n\nSee [ref].\n"],
    'collapsed reference' => ["See [My  Ref][].\n\n[my ref]: https://example.com/a\n"],
    'anchor after a data-href' => ['<a data-href="z" href="https://example.com/a">a</a>'],
    'anchor with an entity' => ['<a href="https://example.com/&#97;">a</a>'],
    'autolink' => ['Go to <https://example.com/a>.'],
    'anchor, double quotes' => ['Meet <a class="x" href="https://example.com/a">Daisy</a>.'],
    'anchor, single quotes' => ["Meet <A HREF='https://example.com/a'>Daisy</A>."],
    'anchor, unquoted' => ['Meet <a href=https://example.com/a>Daisy</a>.'],
]);

it('ignores images, footnotes and links inside code or comments', function (string $body) {
    expect(LinkedUrls::in($body)->contains('https://example.com/a'))->toBeFalse();
})->with([
    'image' => ['![a](https://example.com/a)'],
    'inline code' => ['Write `[a](https://example.com/a)` for a link.'],
    'fenced code' => ["```\n[a](https://example.com/a)\n```\n"],
    '<code> tag' => ['<code><a href="https://example.com/a">a</a></code>'],
    'reference definition in fenced code' => ["~~~\n[ref]: https://example.com/a\n~~~\n"],
    'bare URL' => ['Go to https://example.com/a today.'],
    'image with brackets in its alt text' => ['![a [b] c](https://example.com/a)'],
    'HTML comment' => ["<!-- TODO [a](https://example.com/a) -->\n\nMore text."],
    'code span inside an HTML comment' => ['<!-- `x` [a](https://example.com/a) `y` -->'],
    'image alt text over two lines' => ["![a\nlogo](https://example.com/a)"],
    'no [ before the ] in its paragraph' => ["![a\n\nb](https://example.com/a)"],
    'no [ at all' => ['Note [x] and b](https://example.com/a)'],
    'unused reference definition' => ["Text.\n\n[unused]: https://example.com/a\n"],
    'reference used only in code' => ["Write `[a][ref]`.\n\n[ref]: https://example.com/a\n"],
    'reference indented four spaces' => ["See [ref].\n\n    [ref]: https://example.com/a\n"],
    'link after <code> in a code span' => ["Use `<code>` tags.\n\nSee <!-- [a](https://example.com/a) -->\n"],
    'label used only as inline link text' => ["[ref](https://example.com/b) here\n\n[ref]: https://example.com/a\n"],
    'label used only by an image' => ["![logo][ref]\n\n[ref]: https://example.com/a\n"],
    'escaped [ before link text' => ['\\[a](https://example.com/a) text'],
    'escaped ] before (' => ['[a\\](https://example.com/a) text'],
    'escaped label use' => ["\\[ref\\]\n\n[ref]: https://example.com/a\n"],
    'indented fence in a list' => ["- step\n\n  ```md\n  [a](https://example.com/a)\n\n  more\n  ```\n"],
    'unclosed fence' => ["Text\n\n```\n[a](https://example.com/a)\n"],
    'longer fence holding a shorter one' => ["````\n```\n[a](https://example.com/a)\n````\n"],
    'tilde fence holding backticks' => ["~~~\n```\n~~~\n[b](https://example.com/b)\n```\n[a](https://example.com/a)\n```\n"],
    'URL ending in empty parentheses' => ['[x](https://example.com/a())'],
    'label used only by definitions' => ["[r]: https://example.com/a\n[r]: https://example.com/b\n"],
    'second definition of a label' => ["See [r].\n\n[r]: https://example.com/b\n[R]: https://example.com/a\n"],
    'footnote definition' => ["Text[^a].\n\n[^a]: https://example.com/a\n"],
]);

it('decodes entities and backslash escapes before comparing', function () {
    expect(LinkedUrls::in('<a href="https://example.com/a?x=1&amp;y=2">a</a>')->contains('https://example.com/a?x=1&y=2'))->toBeTrue()
        ->and(LinkedUrls::in('[a](https://example.com/a\\_b)')->contains('https://example.com/a_b'))->toBeTrue()
        ->and(LinkedUrls::in("[r]: https://example.com/a\\_b\n\n[r]\n")->contains('https://example.com/a_b'))->toBeTrue();
});

it('does not pair backticks inside a fenced block with ones outside it', function (string $body) {
    expect(LinkedUrls::in($body)->contains('https://example.com/a'))->toBeTrue();
})->with([
    'fences of two blocks' => ["```\ncode\n\nmore\n```\nSee [a](https://example.com/a).\n```\nother\n```\n"],
    'stray backtick in a block' => ["```\necho `date\n```\nSee [a](https://example.com/a) and `code`.\n"],
]);

it('finds the links of a large body in linear time', function () {
    $body = str_repeat("[a](https://example.com/a) `x` <code>y</code> <!-- z -->\n", 20000) . "```\n[b](https://example.com/b)\n```\n";
    $start = hrtime(true);

    $urls = LinkedUrls::in($body);

    expect($urls->contains('https://example.com/a'))->toBeTrue()
        ->and($urls->contains('https://example.com/b'))->toBeFalse()
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('handles many unpaired brackets in one paragraph in linear time', function () {
    $start = hrtime(true);

    $urls = LinkedUrls::in(str_repeat('a](b ', 20000) . '[c](https://example.com/a)');

    expect($urls->contains('https://example.com/a'))->toBeTrue()
        ->and($urls->contains('b'))->toBeFalse()
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

it('finds a link after a stray backtick or a code span holding one', function (string $body) {
    expect(LinkedUrls::in($body)->contains('https://example.com/a'))->toBeTrue();
})->with([
    'link after an unclosed <code>' => ["Use <code>x here.\n\nSee [a](https://example.com/a).\n"],
    'link after an unclosed comment' => ["Use <!-- x here.\n\nSee [a](https://example.com/a).\n"],
    'link after an indented code fence' => ["    ```\n\nSee [a](https://example.com/a).\n"],
    'link after a fence with a backtick in its info string' => ["``` a`b\n\nSee [a](https://example.com/a).\n"],
    'reference in a nested list item' => ["See [a].\n\n- one\n    - [a]: https://example.com/a\n"],
    'comment over a blank line, then a link' => ["<!--\n\n[b](https://example.com/b)\n-->\n\n[a](https://example.com/a)\n"],
    'reference after an escaped backslash' => ["\\\\[ref]\n\n[ref]: https://example.com/a\n"],
    'link after an escaped bang' => ['\\![a](https://example.com/a)'],
    'destination on a blockquote continuation line' => ["> [a](\n> https://example.com/a)\n"],
    'link after an inline comment that closes paragraphs later' => ["Use <!-- here. [a](https://example.com/a)\n\nMore\n\nend -->\n"],
    'tag named code-block' => ["<code-block>x</code-block>\n\n[a](https://example.com/a)\n"],
    'link after a nested fence closes' => ["````\n```\n````\n\n[a](https://example.com/a)\n"],
    'fence closed by a longer one' => ["```\nx\n`````\n\n[a](https://example.com/a)\n"],
    'escaped bracket inside link text' => ['[a \\] b](https://example.com/a)'],
    'full reference' => ["[text][ref]\n\n[ref]: https://example.com/a\n"],
    '<code> inside a code span' => ["Use `<code>` tags.\n\nSee [a](https://example.com/a).\n"],
    'comment opener inside a fenced block' => ["```\n<!--\n```\n\nSee [a](https://example.com/a).\n"],
    'double-backtick span' => ['Use ``a ` b`` here. See [a](https://example.com/a).'],
    'unclosed backtick' => ['A stray ` here. See [a](https://example.com/a).'],
]);

it('matches different spellings of the same URL', function () {
    $urls = LinkedUrls::in('[a](https://Example.com/a/)');

    expect($urls->contains('https://example.com/a'))->toBeTrue()
        ->and($urls->contains('https://example.com/b'))->toBeFalse();
});

it('remembers URLs added after the scan', function () {
    $urls = LinkedUrls::in('No links here.');
    $urls->add('https://example.com/a/');

    expect($urls->contains('HTTPS://EXAMPLE.COM/a'))->toBeTrue();
});

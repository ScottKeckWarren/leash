<?php

use Leash\Markdown\CodeSpans;

it('pairs backtick runs of the same length within a paragraph', function () {
    expect(CodeSpans::in('a `b` c ``d ` e`` f'))->toBe([[2, 5], [8, 17]])
        ->and(CodeSpans::in("a `b\n\nc` d"))->toBe([])
        ->and(CodeSpans::in('a ` b'))->toBe([]);
});

it('tells whether a position falls inside a span', function (int $position, bool $inside) {
    expect(CodeSpans::contain(CodeSpans::in('ab `cd` ef `gh`'), $position))->toBe($inside);
})->with([
    'before every span' => [0, false],
    'inside the first' => [4, true],
    'between spans' => [8, false],
    'inside the second' => [12, true],
    'after every span' => [20, false],
]);

<?php

use Leash\Rules\HtmlTagRule;
use Leash\Rules\SkipRule;

function htmlTagSkips(string $content, string $needle): bool
{
    return (new HtmlTagRule())->skips($content, strrpos($content, $needle), strlen($needle));
}

it('is a skip rule', function () {
    expect(new HtmlTagRule())->toBeInstanceOf(SkipRule::class);
});

it('skips text inside an img alt attribute', function () {
    expect(htmlTagSkips('<img src="/a.jpeg" alt="Measure what you control: downloads">', 'Measure'))->toBeTrue();
});

it('skips text inside an iframe title attribute', function () {
    $content = '<iframe src="https://open.spotify.com/x" title="Listen to Podcast Hiatus vs Podfade on Spotify"></iframe>';

    expect(htmlTagSkips($content, 'Podcast Hiatus'))->toBeTrue()
        ->and(htmlTagSkips($content, 'Podfade'))->toBeTrue();
});

it('skips text in single-quoted and unquoted attributes and in the tag name', function () {
    expect(htmlTagSkips("<img alt='Docker logo'>", 'Docker'))->toBeTrue()
        ->and(htmlTagSkips('<img alt=Docker>', 'Docker'))->toBeTrue()
        ->and(htmlTagSkips('<docker-card id="x">', 'docker'))->toBeTrue();
});

it('skips text in a self-closing or closing tag', function () {
    expect(htmlTagSkips('<img alt="Docker" />', 'Docker'))->toBeTrue()
        ->and(htmlTagSkips('<b>x</docker-card>', 'docker'))->toBeTrue();
});

it('skips text in a tag whose attributes span several lines', function () {
    expect(htmlTagSkips("<img\n  src=\"/a.png\"\n  alt=\"Docker logo\"\n>", 'Docker'))->toBeTrue();
});

it('handles CRLF line endings inside a tag', function () {
    expect(htmlTagSkips("<img\r\n  alt=\"Docker logo\"\r\n>", 'Docker'))->toBeTrue()
        ->and(htmlTagSkips("Say <b title=\"x\r\n\r\nLater Docker here\r\n\r\nend\"> ok", 'Docker'))->toBeFalse()
        ->and(htmlTagSkips("<img\r\n\r\nalt=\"Docker\">", 'Docker'))->toBeFalse();
});

it('keeps going past a greater-than sign inside a quoted attribute', function () {
    expect(htmlTagSkips('<img alt="a > b, Docker">', 'Docker'))->toBeTrue();
});

it('allows text between tags', function () {
    expect(htmlTagSkips('<p>Docker</p>', 'Docker'))->toBeFalse()
        ->and(htmlTagSkips('<em class="x">Use Docker</em>', 'Docker'))->toBeFalse();
});

it('allows text after a tag closes', function () {
    expect(htmlTagSkips('<img alt="logo"> Docker', 'Docker'))->toBeFalse();
});

it('allows text with no tags', function () {
    expect(htmlTagSkips('plain Docker', 'Docker'))->toBeFalse();
});

it('does not treat a less-than sign in prose as a tag', function () {
    expect(htmlTagSkips('if a < b and Docker > 2', 'Docker'))->toBeFalse()
        ->and(htmlTagSkips('x <b and Docker', 'Docker'))->toBeFalse();
});

it('does not treat an unclosed quote as running to a later greater-than sign', function () {
    expect(htmlTagSkips("<b it's Docker, and > later", 'Docker'))->toBeFalse();
});

it('skips text in an unquoted attribute value that holds an apostrophe', function () {
    expect(htmlTagSkips("<img alt=Docker's logo>", 'Docker'))->toBeTrue()
        ->and(htmlTagSkips("<img alt=Docker's logo> text. Later it's Docker > here", 'Docker'))->toBeFalse();
});

it('does not stretch a tag across a blank line', function () {
    expect(htmlTagSkips("Keep count <limit for now.\n\nLater paragraph about Docker.\n\nThen > works.", 'Docker'))->toBeFalse()
        ->and(htmlTagSkips("<img alt=\"a\n\nDocker\">", 'Docker'))->toBeFalse()
        ->and(htmlTagSkips("<img\n\nalt=\"Docker\">", 'Docker'))->toBeFalse();
});

it('does not stretch a tag across inline code', function () {
    expect(htmlTagSkips('Keep count <limit for now and Docker. Then `$a->b` works.', 'Docker'))->toBeFalse();
});

it('does not start a tag inside inline code', function () {
    expect(htmlTagSkips('Write `<div class="` then Docker and "> later', 'Docker'))->toBeFalse()
        ->and(htmlTagSkips('Write `<b` then <img alt="Docker">', 'Docker'))->toBeTrue();
});

it('finds tags after a stray backtick or a double-backtick span earlier in the file', function () {
    expect(htmlTagSkips("Use `` a ` b `` here.\n\n<img alt=\"Docker logo\">", 'Docker'))->toBeTrue()
        ->and(htmlTagSkips("A stray ` backtick.\n\n<img alt=\"Docker logo\">", 'Docker'))->toBeTrue()
        ->and(htmlTagSkips("A stray ` backtick, <img alt=\"Docker logo\">", 'Docker'))->toBeTrue();
});

it('does not close a code span in the next paragraph', function () {
    expect(htmlTagSkips("A stray ` then <img alt=\"Docker\">\n\nnext ` paragraph", 'Docker'))->toBeTrue();
});

it('does not start a tag inside a double-backtick code span', function () {
    expect(htmlTagSkips('Write `` <b ` `` then Docker and > later', 'Docker'))->toBeFalse();
});

it('skips text in a multi-line tag inside a blockquote', function () {
    expect(htmlTagSkips("> <img\n>   alt=\"Docker logo\">", 'Docker'))->toBeTrue()
        ->and(htmlTagSkips("> <img\n> > alt=\"Docker logo\"\n> >", 'Docker'))->toBeTrue()
        ->and(htmlTagSkips("<img\n>\nDocker", 'Docker'))->toBeFalse();
});

it('does not take prose punctuation for attributes', function () {
    expect(htmlTagSkips('if count <limit, Docker > 2', 'Docker'))->toBeFalse();
});

it('does not stretch a tag across another less-than sign', function () {
    expect(htmlTagSkips('x <y Docker <b>', 'Docker'))->toBeFalse();
});

it('allows text inside an HTML comment, which is not a tag', function () {
    expect(htmlTagSkips('<!-- Docker -->', 'Docker'))->toBeFalse();
});

it('stays fast when a keyword appears in many tags', function () {
    $content = str_repeat("<img alt=\"Docker\">\n", 2000) . 'Docker';
    $start = hrtime(true);

    expect(Leash\KeywordLinker::withDefaultRules()->linkFirst($content, 'Docker', 'u')->content)->toEndWith('[Docker](u)')
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});

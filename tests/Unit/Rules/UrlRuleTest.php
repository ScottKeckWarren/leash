<?php

use Leash\Rules\SkipRule;
use Leash\Rules\UrlRule;

function urlSkips(string $content, string $needle): bool
{
    return (new UrlRule())->skips($content, stripos($content, $needle), strlen($needle));
}

it('is a skip rule', function () {
    expect(new UrlRule())->toBeInstanceOf(SkipRule::class);
});

it('skips text inside an autolink', function () {
    expect(urlSkips('Join at <https://unleashedpodcasts.com>.', 'unleashedpodcasts.com'))->toBeTrue()
        ->and(urlSkips('Run it through <https://app.grammarly.com/> now', 'grammarly'))->toBeTrue()
        ->and(urlSkips('Mail <mailto:docker@example.com> us', 'docker'))->toBeTrue();
});

it('skips text inside a bare URL up to the next whitespace', function () {
    expect(urlSkips('Go to https://app.grammarly.com/docs today', 'grammarly'))->toBeTrue()
        ->and(urlSkips('Go to HTTP://example.com/docker/x today', 'docker'))->toBeTrue()
        ->and(urlSkips('See https://example.com/?q=docker', 'docker'))->toBeTrue();
});

it('skips text inside the url of a markdown link or image', function () {
    expect(urlSkips('[Docs](https://example.com/docker/)', 'docker'))->toBeTrue()
        ->and(urlSkips('![Logo](https://example.com/docker.png)', 'docker'))->toBeTrue();
});

it('allows text after a URL ends', function () {
    expect(urlSkips('<https://example.com> docker', 'docker'))->toBeFalse()
        ->and(urlSkips('https://example.com docker', 'docker'))->toBeFalse()
        ->and(urlSkips("https://example.com\ndocker", 'docker'))->toBeFalse()
        ->and(urlSkips('https://example.com<b>docker</b>', 'docker'))->toBeFalse();
});

it('allows text before a URL starts', function () {
    expect(urlSkips('docker at https://example.com', 'docker'))->toBeFalse();
});

it('allows text in angle brackets that is not an autolink', function () {
    expect(urlSkips('a <docker> tag', 'docker'))->toBeFalse()
        ->and(urlSkips('a < docker: x > b', 'docker'))->toBeFalse()
        ->and(urlSkips('<x:docker and more>', 'docker'))->toBeFalse();
});

it('allows a scheme with no address after it', function () {
    expect(urlSkips('https:// docker', 'docker'))->toBeFalse();
});

it('ends a bare URL at a closing parenthesis it did not open', function () {
    expect(urlSkips('See [docs](https://a.com/)Docker rocks', 'docker'))->toBeFalse()
        ->and(urlSkips('(https://a.com),Docker', 'docker'))->toBeFalse()
        ->and(urlSkips('https://en.wikipedia.org/wiki/Docker_(software)', 'docker_(software'))->toBeTrue();
});

it('ends a bare URL at non-ASCII text glued to it', function () {
    expect(urlSkips('See [docs](https://a.com/)—Docker rocks', 'docker'))->toBeFalse()
        ->and(urlSkips('链接https://a.com/，Docker很好', 'docker'))->toBeFalse();
});

it('leaves trailing punctuation out of a bare URL', function () {
    expect(urlSkips('Go to https://a.com/x.Docker', 'docker'))->toBeTrue()
        ->and((new UrlRule())->skips('Go to https://a.com/docker.', 26, 1))->toBeFalse();
});

it('keeps non-ASCII letters and digits inside a bare URL', function () {
    expect(urlSkips('See https://de.wikipedia.org/wiki/Müller?tool=docker today', 'docker'))->toBeTrue()
        ->and(urlSkips('See https://ja.example.com/日本/docker today', 'docker'))->toBeTrue()
        ->and(urlSkips("See https://a.com/x\u{00A0}docker", 'docker'))->toBeFalse();
});

it('keeps nested parentheses inside a bare URL', function () {
    expect(urlSkips('Read https://a.com/((docker)) now', 'docker'))->toBeTrue()
        ->and(urlSkips('Read (https://a.com/(x)) docker', 'docker'))->toBeFalse()
        ->and(urlSkips('Read https://a.com/(x))docker', 'docker'))->toBeFalse();
});

it('ends a bare URL at bytes that are not valid UTF-8', function () {
    expect(urlSkips("See https://a.com/\xFFdocker", 'docker'))->toBeFalse()
        ->and(urlSkips("See https://a.com/docker \xFF", 'docker'))->toBeTrue();
});

it('finds a URL that starts right where the previous one ended', function () {
    expect(urlSkips('(https://a.com)https://b.com/?q=docker', 'docker'))->toBeTrue()
        ->and(urlSkips('链接https://a.com/，https://b.com/?q=docker', 'docker'))->toBeTrue()
        ->and(urlSkips('https://a.com/.https://b.com/?q=docker', 'docker'))->toBeTrue();
});

it('ends a bare URL at a table pipe or a closing bracket it did not open', function () {
    expect(urlSkips('|https://a.com|Docker|', 'docker'))->toBeFalse()
        ->and(urlSkips('[https://a.com](https://b.com)Docker', 'docker'))->toBeFalse()
        ->and(urlSkips('(see https://a.com/a]Docker', 'docker'))->toBeFalse()
        ->and(urlSkips('https://a.com/?f[docker]=1', 'docker'))->toBeTrue();
});

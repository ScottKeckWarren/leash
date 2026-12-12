<?php

use Leash\KeywordLinker;
use Leash\Replacement;
use Leash\Rules\SkipRule;

function linker(): KeywordLinker
{
    return KeywordLinker::withDefaultRules();
}

it('returns null when the keyword does not appear', function () {
    expect(linker()->linkFirst('Nothing here', 'phpunit', 'https://x.test'))->toBeNull();
});

it('links the first occurrence and keeps its original casing', function () {
    $result = linker()->linkFirst('PHPUnit and phpunit', 'phpunit', 'https://x.test');

    expect($result)->toBeInstanceOf(Replacement::class)
        ->and($result->content)->toBe('[PHPUnit](https://x.test) and phpunit');
});

it('matches whole words only', function () {
    expect(linker()->linkFirst('phpunits and xphpunit', 'phpunit', 'u'))->toBeNull();
});

it('does not match inside a hyphenated compound', function () {
    expect(linker()->linkFirst('A one-episode buffer helps', 'episode buffer', 'u'))->toBeNull()
        ->and(linker()->linkFirst('Grow the guest-pipeline', 'pipeline', 'u'))->toBeNull()
        ->and(linker()->linkFirst('A pipeline-driven show', 'pipeline', 'u'))->toBeNull();
});

it('skips a hyphenated occurrence and links the next standalone one', function () {
    $result = linker()->linkFirst('A one-episode buffer, then an episode buffer', 'episode buffer', 'u');

    expect($result->content)->toBe('A one-episode buffer, then an [episode buffer](u)');
});

it('does not match inside a compound joined to a non-ASCII word', function () {
    expect(linker()->linkFirst('a café-episode buffer', 'episode buffer', 'u'))->toBeNull()
        ->and(linker()->linkFirst('pipeline-élan', 'pipeline', 'u'))->toBeNull();
});

it('still matches next to a hyphen that does not join two words', function () {
    expect(linker()->linkFirst('the buffer--Docker--is great', 'docker', 'u')->content)
        ->toBe('the buffer--[Docker](u)--is great')
        ->and(linker()->linkFirst('Docker- and Kubernetes-based builds', 'docker', 'u')->content)
        ->toBe('[Docker](u)- and Kubernetes-based builds')
        ->and(linker()->linkFirst('pre- and -Docker', 'docker', 'u')->content)
        ->toBe('pre- and -[Docker](u)');
});

it('still matches next to a hyphen followed by non-ASCII punctuation or space', function () {
    expect(linker()->linkFirst("Docker-\u{00A0}and Kubernetes", 'docker', 'u')->content)
        ->toBe("[Docker](u)-\u{00A0}and Kubernetes")
        ->and(linker()->linkFirst('Docker-“based”', 'docker', 'u')->content)->toBe('[Docker](u)-“based”')
        ->and(linker()->linkFirst('wait…-Docker', 'docker', 'u')->content)->toBe('wait…-[Docker](u)');
});

it('treats non-ASCII letters, digits and combining marks as joining a compound', function () {
    expect(linker()->linkFirst("cafe\u{0301}-Docker", 'docker', 'u'))->toBeNull()
        ->and(linker()->linkFirst('Docker-日本', 'docker', 'u'))->toBeNull()
        ->and(linker()->linkFirst('Docker-𝟙', 'docker', 'u'))->toBeNull();
});

it('treats a hyphen at the very start or end of the text as not joining', function () {
    expect(linker()->linkFirst('-Docker-', 'docker', 'u')->content)->toBe('-[Docker](u)-');
});

it('does not match a keyword joined to another word by a dot, slash or @', function () {
    expect(linker()->linkFirst('running it through app.grammarly.com now', 'grammarly', 'u'))->toBeNull()
        ->and(linker()->linkFirst('grammarly.com', 'grammarly', 'u'))->toBeNull()
        ->and(linker()->linkFirst('see src/docker/compose', 'docker', 'u'))->toBeNull()
        ->and(linker()->linkFirst('PHP/Laravel', 'laravel', 'u'))->toBeNull()
        ->and(linker()->linkFirst('PHP/Laravel', 'php', 'u'))->toBeNull()
        ->and(linker()->linkFirst('mail me@grammarly.com', 'grammarly', 'u'))->toBeNull()
        ->and(linker()->linkFirst('mail grammarly@example.com', 'grammarly', 'u'))->toBeNull()
        ->and(linker()->linkFirst('Use Node.js', 'node', 'u'))->toBeNull();
});

it('still matches next to a dot, slash or @ that does not join two words', function () {
    expect(linker()->linkFirst('I use Docker.', 'docker', 'u')->content)->toBe('I use [Docker](u).')
        ->and(linker()->linkFirst('Docker. Then more', 'docker', 'u')->content)->toBe('[Docker](u). Then more')
        ->and(linker()->linkFirst('wait...Docker', 'docker', 'u')->content)->toBe('wait...[Docker](u)')
        ->and(linker()->linkFirst('and/ Docker /or', 'docker', 'u')->content)->toBe('and/ [Docker](u) /or')
        ->and(linker()->linkFirst('ping @Docker', 'docker', 'u')->content)->toBe('ping @[Docker](u)')
        ->and(linker()->linkFirst('/Docker/', 'docker', 'u')->content)->toBe('/[Docker](u)/');
});

it('treats an underscore beyond a joiner as emphasis, not a word', function () {
    expect(linker()->linkFirst('_I use Docker._', 'docker', 'u')->content)->toBe('_I use [Docker](u)._')
        ->and(linker()->linkFirst('__I use Docker.__', 'docker', 'u')->content)->toBe('__I use [Docker](u).__');
});

it('treats underscores beyond a joiner as part of a word when a word follows them', function () {
    expect(linker()->linkFirst('Files live in source/_posts here', 'source', 'u'))->toBeNull()
        ->and(linker()->linkFirst('Edit __init__.py now', 'py', 'u'))->toBeNull()
        ->and(linker()->linkFirst('see snake_case-Docker', 'docker', 'u'))->toBeNull()
        ->and(linker()->linkFirst('_.Docker', 'docker', 'u')->content)->toBe('_.[Docker](u)')
        ->and(linker()->linkFirst('_I use Docker.__ ok', 'docker', 'u')->content)->toBe('_I use [Docker](u).__ ok');
});

it('treats a superscript footnote marker beyond a joiner as not a word', function () {
    expect(linker()->linkFirst('I use Docker.² Then', 'docker', 'u')->content)->toBe('I use [Docker](u).² Then');
});

it('matches a keyword that itself contains a dot or slash', function () {
    expect(linker()->linkFirst('Visit UnleashedPodcasts.com today.', 'unleashedpodcasts.com', 'u')->content)
        ->toBe('Visit [UnleashedPodcasts.com](u) today.')
        ->and(linker()->linkFirst('Visit www.UnleashedPodcasts.com today.', 'unleashedpodcasts.com', 'u'))->toBeNull();
});

it('does not match inside autolinks, bare URLs or link URLs', function () {
    $content = "Join at <https://unleashedpodcasts.com>.
"
        . "Use <https://app.grammarly.com/> or https://app.grammarly.com/x.
"
        . "[docs](https://example.com/grammarly/) ![logo](https://example.com/unleashedpodcasts.com.png)";

    expect(linker()->linkFirst($content, 'unleashedpodcasts.com', 'u'))->toBeNull()
        ->and(linker()->linkFirst($content, 'grammarly', 'u'))->toBeNull();
});

it('does not match inside HTML tag attributes but links text between tags', function () {
    $content = '<img src="/a.jpeg" alt="Measure what you control: downloads">'
        . "\n<p>Measure what you control.</p>";

    expect(linker()->linkFirst($content, 'measure what you control', 'u')->content)
        ->toBe('<img src="/a.jpeg" alt="Measure what you control: downloads">'
            . "\n<p>[Measure what you control](u).</p>");
});

it('links a keyword after a URL on the same line', function () {
    expect(linker()->linkFirst('<https://app.grammarly.com/> and grammarly', 'grammarly', 'u')->content)
        ->toBe('<https://app.grammarly.com/> and [grammarly](u)');
});

it('matches keywords that contain a hyphen', function () {
    expect(linker()->linkFirst('Use test-driven design', 'test-driven', 'u')->content)
        ->toBe('Use [test-driven](u) design');
});

it('matches multi-word keywords', function () {
    $result = linker()->linkFirst('We use Code Review daily', 'code review', 'u');

    expect($result->content)->toBe('We use [Code Review](u) daily');
});

it('treats regex characters in keywords literally', function () {
    expect(linker()->linkFirst('nodexjs', 'node.js', 'u'))->toBeNull()
        ->and(linker()->linkFirst('Try CI/CD now', 'CI/CD', 'u')->content)->toBe('Try [CI/CD](u) now');
});

it('cannot match keywords that end in a non-word character before a space (parity)', function () {
    expect(linker()->linkFirst('C++ rocks', 'C++', 'u'))->toBeNull();
});

it('skips protected occurrences and links the next valid one', function () {
    $result = linker()->linkFirst('Run `phpunit` with phpunit', 'phpunit', 'u');

    expect($result->content)->toBe('Run `phpunit` with [phpunit](u)');
});

it('returns null when every occurrence is protected', function () {
    expect(linker()->linkFirst("```\nphpunit\n```\n<code>phpunit</code> [phpunit](x)", 'phpunit', 'u'))->toBeNull();
});

it('consults the injected rules', function () {
    $alwaysSkip = new class implements SkipRule {
        public function skips(string $content, int $position, int $length): bool
        {
            return true;
        }
    };

    expect((new KeywordLinker([$alwaysSkip]))->linkFirst('phpunit', 'phpunit', 'u'))->toBeNull()
        ->and((new KeywordLinker([]))->linkFirst('`phpunit`', 'phpunit', 'u')->content)->toBe('`[phpunit](u)`');
});

it('reports trimmed short context around the change', function () {
    $result = linker()->linkFirst('I love phpunit a lot', 'phpunit', 'u');

    expect($result->original)->toBe('I love phpunit a lot')
        ->and($result->replacement)->toBe('I love [phpunit](u) a lot');
});

it('limits context to 20 bytes either side of the match', function () {
    $content = str_repeat('a', 25) . ' phpunit ' . str_repeat('b', 25);

    $result = linker()->linkFirst($content, 'phpunit', 'u');

    expect($result->original)->toBe(str_repeat('a', 19) . ' phpunit ' . str_repeat('b', 19))
        ->and($result->replacement)->toBe(str_repeat('a', 19) . ' [phpunit](u) ' . str_repeat('b', 19));
});

<?php

use Leash\AppliedLink;
use Leash\DocumentLinker;
use Leash\Keyword;
use Leash\KeywordLinker;

function documentLinker(): DocumentLinker
{
    return new DocumentLinker(KeywordLinker::withDefaultRules());
}

it('reports no changes when no keyword matches', function () {
    $result = documentLinker()->link("Hello\n", [new Keyword('phpunit', 'u')]);

    expect($result->changed())->toBeFalse()
        ->and($result->links)->toBe([])
        ->and($result->content)->toBe("Hello\n");
});

it('links each keyword once, in keyword order', function () {
    $result = documentLinker()->link(
        "Pest and PHPUnit. Pest again, PHPUnit again.\n",
        [new Keyword('PHPUnit', 'https://x.test/p'), new Keyword('pest', 'https://x.test/pest')],
    );

    expect($result->changed())->toBeTrue()
        ->and($result->content)->toBe("[Pest](https://x.test/pest) and [PHPUnit](https://x.test/p). Pest again, PHPUnit again.\n")
        ->and(array_map(fn (AppliedLink $l) => $l->keyword, $result->links))->toBe(['PHPUnit', 'pest']);
});

it('records the URL and preview context for each link', function () {
    $link = documentLinker()->link('Use phpunit', [new Keyword('phpunit', 'u')])->links[0];

    expect($link->url)->toBe('u')
        ->and($link->original)->toBe('Use phpunit')
        ->and($link->replacement)->toBe('Use [phpunit](u)');
});

it('never links inside frontmatter', function () {
    $result = documentLinker()->link(
        "---\ntitle: phpunit tips\n---\nAll about phpunit\n",
        [new Keyword('phpunit', 'u')],
    );

    expect($result->content)->toBe("---\ntitle: phpunit tips\n---\nAll about [phpunit](u)\n");
});

it('does not let a later keyword match inside a link added by an earlier one', function () {
    $result = documentLinker()->link(
        'Read about testing',
        [new Keyword('testing', 'https://x.test/blog/'), new Keyword('blog', 'https://x.test/')],
    );

    expect($result->content)->toBe('Read about [testing](https://x.test/blog/)')
        ->and($result->links)->toHaveCount(1);
});

it('does not link a URL the author already linked earlier in the file', function () {
    $content = "That's a path to [podfade](https://x.test/blog/podfade), and podfade is guaranteed.\n";

    $result = documentLinker()->link($content, [new Keyword('podfade', 'https://x.test/blog/podfade')]);

    expect($result->changed())->toBeFalse()
        ->and($result->content)->toBe($content);
});

it('does not link a URL the author linked later in the file', function () {
    $content = "I built Daisy, an AI coach.\n\nLater: [meet Daisy](https://X.test/meet-daisy/).\n";

    $result = documentLinker()->link($content, [new Keyword('Daisy', 'https://x.test/meet-daisy')]);

    expect($result->changed())->toBeFalse();
});

it('links a URL shared by several keywords only once, for the first keyword', function () {
    $result = documentLinker()->link(
        "Getting Things Done, or GTD, needs a weekly review. Use kanban too.\n",
        [
            new Keyword('GTD', 'https://x.test/gtd/'),
            new Keyword('Getting Things Done', 'https://x.test/gtd'),
            new Keyword('weekly review', 'https://x.test/gtd/'),
            new Keyword('kanban', 'https://x.test/kanban'),
        ],
    );

    expect($result->content)->toBe("Getting Things Done, or [GTD](https://x.test/gtd/), needs a weekly review. Use [kanban](https://x.test/kanban) too.\n")
        ->and(array_map(fn (AppliedLink $l) => $l->keyword, $result->links))->toBe(['GTD', 'kanban']);
});

it('still links a URL that only appears inside code', function () {
    $result = documentLinker()->link(
        "Write `[podfade](u)` for a link. podfade\n",
        [new Keyword('podfade', 'u')],
    );

    expect($result->content)->toBe("Write `[podfade](u)` for a link. [podfade](u)\n");
});

it('links case variants of a duplicated keyword once when they share a URL', function () {
    $result = documentLinker()->link(
        'phpunit and PHPUnit',
        [new Keyword('phpunit', 'a'), new Keyword('PHPUnit', 'a')],
    );

    expect($result->content)->toBe('[phpunit](a) and PHPUnit');
});

it('links both case variants of a duplicated keyword with different URLs (known issue)', function () {
    $result = documentLinker()->link(
        'phpunit and PHPUnit',
        [new Keyword('phpunit', 'a'), new Keyword('PHPUnit', 'b')],
    );

    expect($result->content)->toBe('[phpunit](a) and [PHPUnit](b)');
});

it('changes nothing but the inserted link when the body starts with a blank line', function () {
    $content = "---\ntitle: x\n---\n\nWe talk about podfade here.\n";

    $result = documentLinker()->link($content, [new Keyword('podfade', 'https://x.test/podfade')]);

    expect($result->content)->toBe("---\ntitle: x\n---\n\nWe talk about [podfade](https://x.test/podfade) here.\n")
        ->and(str_replace(['[podfade](https://x.test/podfade)'], ['podfade'], $result->content))->toBe($content);
});

it('links the first mention outside a heading', function () {
    $result = documentLinker()->link(
        "### Perfectionism at the worst possible moment\nPerfectionism shows up at the worst possible moment.\n",
        [new Keyword('perfectionism', 'https://x.test/trap')],
    );

    expect($result->content)->toBe(
        "### Perfectionism at the worst possible moment\n[Perfectionism](https://x.test/trap) shows up at the worst possible moment.\n"
    );
});

it('leaves a keyword alone when only headings mention it', function () {
    $content = "## The Week I Almost Became Another Podfade Statistic\n\nWhat decision fatigue is\n---\n\nText.\n";
    $result = documentLinker()->link($content, [new Keyword('podfade', 'u'), new Keyword('decision fatigue', 'v')]);

    expect($result->changed())->toBeFalse()
        ->and($result->content)->toBe($content);
});

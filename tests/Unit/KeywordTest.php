<?php

use Leash\Keyword;

it('points at the file its URL\'s last path segment names', function (string $url, string $file) {
    expect((new Keyword('k', $url))->pointsAt($file))->toBeTrue();
})->with([
    'no trailing slash' => ['https://x.test/blog/2026-05-24-gtd', 'source/_posts/2026-05-24-gtd.md'],
    'trailing slash' => ['https://x.test/blog/gtd/', 'source/gtd.md'],
    'several trailing slashes' => ['https://x.test/blog/gtd//', 'gtd.md'],
    'query' => ['https://x.test/blog/gtd?ref=a/b', 'gtd.md'],
    'slash, query and fragment' => ['https://x.test/blog/gtd/?ref=a#top', 'gtd.md'],
    'fragment with a slash' => ['https://x.test/gtd#/top', 'gtd.md'],
    'port' => ['https://x.test:8443/gtd/', '/abs/path/gtd.md'],
    'root-relative URL' => ['/blog/gtd/', 'gtd.md'],
    'bare slug' => ['gtd', 'gtd.md'],
    'protocol-relative URL' => ['//x.test/gtd', 'gtd.md'],
    'different case (Hugo lowercases permalinks)' => ['https://x.test/my-post/', 'My-Post.md'],
    'percent-encoded' => ['https://x.test/caf%C3%A9/', 'café.md'],
    'dots in the name' => ['https://x.test/node.js/', 'node.js.md'],
    'a name of 0' => ['https://x.test/0/', '0.md'],
]);

it('does not point at other files', function (string $url, string $file) {
    expect((new Keyword('k', $url))->pointsAt($file))->toBeFalse();
})->with([
    'different slug' => ['https://x.test/blog/kanban', 'gtd.md'],
    'slug ends with the name' => ['https://x.test/blog/why-gtd', 'gtd.md'],
    'slug starts with the name' => ['https://x.test/blog/gtd-tips', 'gtd.md'],
    'name in an earlier segment' => ['https://x.test/gtd/kanban/', 'gtd.md'],
    'name of the directory' => ['https://x.test/posts/', 'posts/gtd.md'],
    'name only in the query' => ['https://x.test/?p=/gtd', 'gtd.md'],
    'name only in the fragment' => ['https://x.test/blog/#/gtd', 'gtd.md'],
    'host without a path' => ['https://x.test', 'x.test.md'],
    'host with a slash' => ['https://x.test/', 'x.test.md'],
    'host with a query' => ['https://x.test?a=b', 'x.test.md'],
    'no path and no name' => ['https://x.test/', '.md'],
]);

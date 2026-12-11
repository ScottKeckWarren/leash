<?php

use Leash\Markdown\Frontmatter;

it('splits YAML frontmatter from the body', function () {
    $document = Frontmatter::split("---\ntitle: Hello\n---\nBody text\n");

    expect($document->frontmatter)->toBe("---\ntitle: Hello\n---\n")
        ->and($document->body)->toBe("Body text\n");
});

it('returns the whole content as body when there is no frontmatter', function () {
    $document = Frontmatter::split("Just a body\n");

    expect($document->frontmatter)->toBe('')
        ->and($document->body)->toBe("Just a body\n");
});

it('ignores a frontmatter block that does not start the file', function () {
    $content = "Intro\n---\ntitle: x\n---\nBody\n";

    $document = Frontmatter::split($content);

    expect($document->frontmatter)->toBe('')
        ->and($document->body)->toBe($content);
});

it('keeps the blank line between the closing delimiter and the body', function () {
    $document = Frontmatter::split("---\ntitle: x\n---\n\nBody\n");

    expect($document->frontmatter)->toBe("---\ntitle: x\n---\n")
        ->and($document->body)->toBe("\nBody\n");
});

it('keeps blank lines after the opening delimiter inside the frontmatter', function () {
    $document = Frontmatter::split("---\n\ntitle: x\n---\nBody\n");

    expect($document->frontmatter)->toBe("---\n\ntitle: x\n---\n")
        ->and($document->body)->toBe("Body\n");
});

it('keeps the delimiter lines byte for byte', function (string $content, string $frontmatter, string $body) {
    $document = Frontmatter::split($content);

    expect($document->frontmatter)->toBe($frontmatter)
        ->and($document->body)->toBe($body)
        ->and($document->join())->toBe($content);
})->with([
    'trailing whitespace' => ["---  \ntitle: x\n---\t\nBody", "---  \ntitle: x\n---\t\n", 'Body'],
    'CRLF line endings' => ["---\r\ntitle: x\r\n---\r\n\r\nBody\r\n", "---\r\ntitle: x\r\n---\r\n", "\r\nBody\r\n"],
]);

it('stops at the first closing delimiter', function () {
    $document = Frontmatter::split("---\na: 1\n---\nBody\n---\nMore\n");

    expect($document->frontmatter)->toBe("---\na: 1\n---\n")
        ->and($document->body)->toBe("Body\n---\nMore\n");
});

it('requires a newline after the closing delimiter', function () {
    $content = "---\na: 1\n---";

    expect(Frontmatter::split($content)->frontmatter)->toBe('');
});

it('joins frontmatter and body back together', function () {
    $document = Frontmatter::split("---\na: 1\n---\nBody\n");

    expect($document->join())->toBe("---\na: 1\n---\nBody\n")
        ->and($document->withBody('New')->join())->toBe("---\na: 1\n---\nNew");
});

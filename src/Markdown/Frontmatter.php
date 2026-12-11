<?php

declare(strict_types=1);

namespace Leash\Markdown;

/**
 * A markdown document split into its YAML frontmatter and body.
 *
 * Only the body is ever searched for keywords; the frontmatter, delimiter
 * lines included, is re-attached byte for byte on write. Delimiter lines may
 * carry trailing spaces or tabs and a CRLF ending, but never swallow the
 * blank lines around them.
 */
final class Frontmatter
{
    private const PATTERN = '/^(---[ \t]*\r?\n.*?\n---[ \t]*\r?\n)(.*)/s';

    private function __construct(
        public readonly string $frontmatter,
        public readonly string $body,
    ) {
    }

    public static function split(string $content): self
    {
        if (preg_match(self::PATTERN, $content, $matches)) {
            return new self($matches[1], $matches[2]);
        }

        return new self('', $content);
    }

    public function withBody(string $body): self
    {
        return new self($this->frontmatter, $body);
    }

    public function join(): string
    {
        return $this->frontmatter . $this->body;
    }
}

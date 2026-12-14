<?php

declare(strict_types=1);

namespace Leash\Rules;

use Leash\Markdown\BlockSpans;
use Leash\Markdown\HtmlTag;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Node\Block\Paragraph;

/**
 * Skips matches inside an HTML comment, from "<!--" to "-->". The text never
 * renders, so a link there only changes the author's notes.
 *
 * Blocks come from a CommonMark parser, because what "<!--" means depends on
 * where it is. In a paragraph, heading or table cell the comment must close in
 * that block, or the "<!--" is plain text. In an HTML block it reaches the page
 * as it is, so the comment runs on to the next "-->", even past the end of the
 * block (CommonMark ends most HTML blocks at a blank line). In a code block it
 * means nothing. A comment that is never closed doesn't count, or it would
 * hide the rest of the file.
 *
 * Known limits: "<!--" in a link's URL or title, or in a reference
 * definition's title, is taken for a comment when a "-->" follows. A comment
 * that is all a footnote or reference definition holds isn't found.
 */
final class HtmlCommentRule implements SkipRule
{
    /** A processing instruction, such as "<?php ... ?>". */
    private const INSTRUCTION = '<\?(?:[^?]++|\?(?!>))*+\?>';

    /**
     * A "<!--" in a tag's attribute, in an element that holds plain text or in
     * a processing instruction isn't a comment, so those are stepped over.
     */
    private const IN_HTML = '/<!--'
        . '|<(script|style|textarea)(?=[\s>])(?:[^<]++|<(?!\/\1))*+<\/\1'
        . '|' . self::INSTRUCTION
        . '|' . HtmlTag::PATTERN . '/i';

    /** Outside HTML blocks, so are backslash escapes and code spans. */
    private const IN_TEXT = '/<!--|`++|\\\\.|' . self::INSTRUCTION . '|' . HtmlTag::PATTERN . '/s';

    private ?string $cachedContent = null;

    /** @var list<array{int, int}> */
    private array $cachedComments = [];

    public function __construct(private readonly BlockSpans $blocks = new BlockSpans())
    {
    }

    public function skips(string $content, int $position, int $length): bool
    {
        foreach ($this->commentsIn($content) as [$start, $end]) {
            if ($start > $position) {
                return false;
            }

            if ($position < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * The [start, end) byte spans of every comment in $content, in order.
     * Worked out once per content, since linkFirst asks about each match of a
     * keyword in turn.
     *
     * @return list<array{int, int}>
     */
    private function commentsIn(string $content): array
    {
        if ($this->cachedContent !== $content) {
            // Most files have no comments, so don't parse those.
            $this->cachedComments = str_contains($content, '<!--') ? $this->findComments($content) : [];
            $this->cachedContent = $content;
        }

        return $this->cachedComments;
    }

    /**
     * @return list<array{int, int}>
     */
    private function findComments(string $content): array
    {
        $comments = [];
        $cursor = 0;
        $lastClose = strrpos($content, '-->');

        if ($lastClose === false) {
            return [];
        }

        foreach ($this->blocks->in($content, Paragraph::class, Heading::class, Table::class, HtmlBlock::class) as [$type, $start, $end]) {
            // A comment from an earlier HTML block may reach into this one.
            $start = max($start, $cursor);

            if ($start >= $end) {
                continue;
            }

            $text = substr($content, $start, $end - $start);

            if ($type === HtmlBlock::class) {
                $found = self::commentsInHtml($content, $text, $start, $lastClose);
            } elseif ($type === Table::class) {
                // Nothing crosses from one table cell to the next.
                $found = [];

                foreach (preg_split('/[\r\n]|(?<!\\\\)\|/', $text, -1, PREG_SPLIT_OFFSET_CAPTURE) as [$cell, $offset]) {
                    array_push($found, ...self::commentsInText($cell, $start + $offset));
                }
            } else {
                $found = self::commentsInText($text, $start);
            }

            if ($found !== []) {
                array_push($comments, ...$found);
                $cursor = end($found)[1];
            }
        }

        return $comments;
    }

    /**
     * @param int $start     Where $html starts in $content
     * @param int $lastClose Where the last "-->" in $content is, so blocks after
     *                       it don't each search the rest of the body for one
     *
     * @return list<array{int, int}>
     */
    private static function commentsInHtml(string $content, string $html, int $start, int $lastClose): array
    {
        $comments = [];
        $offset = 0;

        while ($offset < strlen($html) && preg_match(self::IN_HTML, $html, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$token, $position] = $match[0];
            $offset = $position + strlen($token);

            if ($token === '<!--') {
                if ($start + $position + 2 > $lastClose) {
                    break;
                }

                $end = self::commentEnd($content, $start + $position);
                $comments[] = [$start + $position, $end];
                $offset = $end - $start;
            }
        }

        return $comments;
    }

    /**
     * @param int $start Where $text starts in the content
     *
     * @return list<array{int, int}>
     */
    private static function commentsInText(string $text, int $start): array
    {
        $comments = [];
        $offset = 0;

        while (preg_match(self::IN_TEXT, $text, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$token, $position] = $match[0];
            $offset = $position + strlen($token);

            if ($token === '<!--') {
                $end = self::commentEnd($text, $position);

                // With no "-->" left, no later comment can close either.
                if ($end === null) {
                    break;
                }

                $comments[] = [$start + $position, $start + $end];
                $offset = $end;
            } elseif ($token[0] === '`' && preg_match('/(?<!`)' . $token . '(?!`)/', $text, $close, PREG_OFFSET_CAPTURE, $offset) === 1) {
                $offset = $close[0][1] + strlen($token);
            }
        }

        return $comments;
    }

    /**
     * Where the comment opened at $position ends, or null if it never does.
     * The "--" of the opener can be part of the "-->": "<!-->" and "<!--->"
     * are whole comments.
     */
    private static function commentEnd(string $text, int $position): ?int
    {
        $close = strpos($text, '-->', $position + 2);

        return $close === false ? null : $close + 3;
    }
}

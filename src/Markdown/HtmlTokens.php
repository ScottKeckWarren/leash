<?php

declare(strict_types=1);

namespace Leash\Markdown;

use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Node\Block\Paragraph;

/**
 * Finds the HTML comments and tags of a markdown body that reach the page as
 * HTML. Remembers the last body it read, so rules that share an instance share
 * the work.
 *
 * Blocks come from a CommonMark parser, because what "<" means depends on
 * where it is. In a paragraph, heading or table cell a comment must close in
 * that block, or the "<!--" is plain text. In an HTML block it reaches the page
 * as it is, so the comment runs on to the next "-->", even past the end of the
 * block (CommonMark ends most HTML blocks at a blank line). In a code block it
 * means nothing. A comment that is never closed doesn't count, or it would
 * hide the rest of the file.
 *
 * Known limits: "<!--" or a tag in a link's URL or title, or in a reference
 * definition's title, is taken for a real one. A comment that is all a footnote
 * or reference definition holds isn't found. A <script>, <style> or <textarea>
 * is stepped over only when it closes in the HTML block it opens in.
 */
final class HtmlTokens
{
    /** The text of the token that spans a table cell. */
    public const CELL = '|';

    /** A processing instruction, such as "<?php ... ?>". */
    private const INSTRUCTION = '<\?(?:[^?]++|\?(?!>))*+\?>';

    /**
     * Nothing in an element that holds plain text or in a processing
     * instruction is a comment or tag, so those are stepped over.
     */
    private const IN_HTML = '/<!--'
        . '|<(script|style|textarea)(?=[\s>])(?:[^<]++|<(?!\/\1))*+<\/\1'
        . '|' . self::INSTRUCTION
        . '|' . HtmlTag::BLOCK_PATTERN . '/i';

    /** Outside HTML blocks, so are backslash escapes and code spans. */
    private const IN_TEXT = '/<!--|`++|\\\\.|' . self::INSTRUCTION . '|' . HtmlTag::PATTERN . '/s';

    private ?string $cachedContent = null;

    /** @var list<array{string, int, int}> */
    private array $cachedTokens = [];

    public function __construct(private readonly BlockSpans $blocks = new BlockSpans())
    {
    }

    /**
     * The text and [start, end) byte span of every comment and tag in
     * $content, in order, and a CELL after those in each table cell. A comment's
     * text is only its "<!--". A <script>, <style> or <textarea> in an HTML
     * block is one token, contents included.
     *
     * @return list<array{string, int, int}>
     */
    public function in(string $content): array
    {
        if ($this->cachedContent !== $content) {
            $this->cachedTokens = $this->find($content);
            $this->cachedContent = $content;
        }

        return $this->cachedTokens;
    }

    /**
     * @return list<array{string, int, int}>
     */
    private function find(string $content): array
    {
        $tokens = [];
        $cursor = 0;
        $lastClose = strrpos($content, '-->');

        foreach ($this->blocks->in($content, Paragraph::class, Heading::class, Table::class, HtmlBlock::class) as [$type, $start, $end]) {
            // A comment from an earlier HTML block may reach into this one.
            $start = max($start, $cursor);

            if ($start >= $end) {
                continue;
            }

            $text = substr($content, $start, $end - $start);

            if ($type === HtmlBlock::class) {
                $found = self::inHtml($content, $text, $start, $lastClose);
            } elseif ($type === Table::class) {
                // Nothing crosses from one table cell to the next.
                $found = [];

                foreach (preg_split('/[\r\n]|(?<!\\\\)\|/', $text, -1, PREG_SPLIT_OFFSET_CAPTURE) as [$cell, $offset]) {
                    $cellStart = $start + $offset;
                    array_push($found, ...self::inText($cell, $cellStart));
                    $found[] = [self::CELL, $cellStart, $cellStart + strlen($cell)];
                }
            } else {
                $found = self::inText($text, $start);
            }

            if ($found !== []) {
                array_push($tokens, ...$found);
                $cursor = end($found)[2];
            }
        }

        return $tokens;
    }

    /**
     * @param int       $start     Where $html starts in $content
     * @param int|false $lastClose Where the last "-->" in $content is, so blocks
     *                             after it don't each search the rest of the
     *                             body for one
     *
     * @return list<array{string, int, int}>
     */
    private static function inHtml(string $content, string $html, int $start, int|false $lastClose): array
    {
        $tokens = [];
        $offset = 0;

        while ($offset < strlen($html) && preg_match(self::IN_HTML, $html, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$token, $position] = $match[0];
            $offset = $position + strlen($token);

            if ($token === '<!--') {
                $end = self::commentEnd($content, $start + $position, $lastClose);

                if ($end === null) {
                    continue;
                }

                $offset = $end - $start;
            }

            if (!str_starts_with($token, '<?')) {
                $tokens[] = [$token, $start + $position, $start + $offset];
            }
        }

        return $tokens;
    }

    /**
     * @param int $start Where $text starts in the content
     *
     * @return list<array{string, int, int}>
     */
    private static function inText(string $text, int $start): array
    {
        $tokens = [];
        $offset = 0;
        $lastClose = strrpos($text, '-->');

        while (preg_match(self::IN_TEXT, $text, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$token, $position] = $match[0];
            $offset = $position + strlen($token);

            if ($token[0] === '`') {
                if (preg_match('/(?<!`)' . $token . '(?!`)/', $text, $close, PREG_OFFSET_CAPTURE, $offset) === 1) {
                    $offset = $close[0][1] + strlen($token);
                }

                continue;
            }

            if ($token === '<!--') {
                $end = self::commentEnd($text, $position, $lastClose);

                if ($end === null) {
                    continue;
                }

                $offset = $end;
            }

            if ($token[0] === '<' && $token[1] !== '?') {
                $tokens[] = [$token, $start + $position, $start + $offset];
            }
        }

        return $tokens;
    }

    /**
     * Where the comment opened at $position ends, or null if it never does.
     * The "--" of the opener can be part of the "-->": "<!-->" and "<!--->"
     * are whole comments.
     *
     * @param int|false $lastClose Where the last "-->" in $text is
     */
    private static function commentEnd(string $text, int $position, int|false $lastClose): ?int
    {
        if ($lastClose === false || $position + 2 > $lastClose) {
            return null;
        }

        return strpos($text, '-->', $position + 2) + 3;
    }
}

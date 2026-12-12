<?php

declare(strict_types=1);

namespace Leash\Markdown;

/**
 * Finds inline code spans the way CommonMark does: a run of backticks opens a
 * span that the next run of exactly the same length closes, within the same
 * paragraph. A run with no such closer is plain text, so a stray backtick
 * earlier in the file doesn't turn everything after it into code, as counting
 * every backtick would.
 */
final class CodeSpans
{
    /** A blank line, which ends a paragraph and so any code span. */
    private const BLANK_LINE = '/\n[ \t]*\r?\n/';

    /**
     * The [start, end) byte spans of every code span in $content, in order.
     *
     * @return list<array{int, int}>
     */
    public static function in(string $content): array
    {
        $spans = [];
        $offset = 0;

        // Where each paragraph ends: every blank line, then the end of the content.
        preg_match_all(self::BLANK_LINE, $content, $blanks, PREG_OFFSET_CAPTURE);
        $paragraphEnds = [...array_column($blanks[0], 1), strlen($content)];
        $paragraph = 0;

        while (preg_match('/`+/', $content, $open, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$run, $openStart] = $open[0];
            $afterOpen = $openStart + strlen($run);
            $found = preg_match('/(?<!`)' . $run . '(?!`)/', $content, $close, PREG_OFFSET_CAPTURE, $afterOpen) === 1;

            while ($paragraphEnds[$paragraph] < $afterOpen) {
                $paragraph++;
            }

            if (!$found || $close[0][1] > $paragraphEnds[$paragraph]) {
                $offset = $afterOpen;

                continue;
            }

            $offset = $close[0][1] + strlen($run);
            $spans[] = [$openStart, $offset];
        }

        return $spans;
    }

    /**
     * Whether $position falls inside one of $spans (as returned by in()).
     *
     * @param list<array{int, int}> $spans
     */
    public static function contain(array $spans, int $position): bool
    {
        foreach ($spans as [$start, $end]) {
            if ($start > $position) {
                return false;
            }

            if ($position < $end) {
                return true;
            }
        }

        return false;
    }
}

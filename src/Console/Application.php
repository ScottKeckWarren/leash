<?php

declare(strict_types=1);

namespace Leash\Console;

use Exception;
use Leash\DocumentLinker;
use Leash\KeywordLinker;
use Leash\KeywordLoader;
use Leash\LinkCreator;
use Leash\MarkdownFinder;
use Leash\Output\Output;
use Leash\Reporter;

/**
 * The command line entry point: parses arguments and wires everything up.
 */
final class Application
{
    /** Read from the current working directory. */
    public const KEYWORDS_FILE = 'keywords.txt';

    /** Used when no paths are given (the original blog's directories). */
    public const DEFAULT_PATHS = [
        'source/_scripts',
        'source/_postsbyyear',
    ];

    /** Exit code for a command line leash doesn't understand. */
    private const EXIT_USAGE = 2;

    private const DRY_RUN_FLAG = '--dry-run';
    private const HELP_FLAGS = ['--help', '-h'];

    /** Every argument after this one is a path, even if it starts with a dash. */
    private const END_OF_OPTIONS = '--';

    public function __construct(private readonly Output $output)
    {
    }

    /**
     * @param list<string> $args Arguments without the script name.
     * @return int Process exit code.
     */
    public function run(array $args): int
    {
        [$options, $paths] = self::splitArguments($args);

        if (array_intersect(self::HELP_FLAGS, $options) !== []) {
            $this->output->write(self::usage());

            return 0;
        }

        // Stop at anything unknown: a mistyped --dry-run must not become a run that writes.
        foreach ($options as $option) {
            if ($option !== self::DRY_RUN_FLAG) {
                $this->output->write("Error: Unknown option: {$option}\n\n" . self::usage());

                return self::EXIT_USAGE;
            }
        }

        $dryRun = $options !== [];

        $this->output->write("Link Creator Script\n");
        $this->output->write(str_repeat('=', 80) . "\n");

        if ($dryRun) {
            $this->output->write("** DRY RUN MODE ** - No files will be modified\n\n");
        }

        try {
            $keywords = (new KeywordLoader($this->output))->load(self::KEYWORDS_FILE);
            $this->output->write('Loaded ' . count($keywords) . ' keywords from ' . self::KEYWORDS_FILE . "\n\n");

            $creator = new LinkCreator(
                new DocumentLinker(KeywordLinker::withDefaultRules()),
                new MarkdownFinder($this->output),
                new Reporter($this->output, (string) getcwd()),
                $dryRun,
            );

            $creator->run($keywords, $paths === [] ? self::DEFAULT_PATHS : $paths);
        } catch (Exception $e) {
            $this->output->write("Error: {$e->getMessage()}\n");

            return 1;
        }

        return 0;
    }

    /**
     * @param list<string> $args
     * @return array{list<string>, list<string>} Options (anything starting with a dash) and paths.
     */
    private static function splitArguments(array $args): array
    {
        $options = [];
        $paths = [];

        foreach ($args as $i => $arg) {
            if ($arg === self::END_OF_OPTIONS) {
                return [$options, [...$paths, ...array_slice($args, $i + 1)]];
            }

            if (str_starts_with($arg, '-')) {
                $options[] = $arg;
            } else {
                $paths[] = $arg;
            }
        }

        return [$options, $paths];
    }

    private static function usage(): string
    {
        $keywordsFile = self::KEYWORDS_FILE;
        $defaultPaths = implode(' and ', self::DEFAULT_PATHS);

        return <<<USAGE
            Usage:
              leash [--dry-run] [--] [<path>...]

            Links the first mention of each keyword in markdown files. Keywords come from
            {$keywordsFile} in the current directory.

            Arguments:
              <path>      Markdown file or directory to process. With no paths, leash uses
                          {$defaultPaths}.

            Options:
              --dry-run   Preview the changes without writing any file.
              -h, --help  Show this help.
              --          Treat everything after this as a path.

            USAGE;
    }
}

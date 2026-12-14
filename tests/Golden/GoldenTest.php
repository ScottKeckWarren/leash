<?php

/*
 * Golden-file tests: run bin/leash as a subprocess on a copy of a fixture and
 * compare its exit code, stdout, stderr and resulting files with the expected
 * output stored under tests/Golden/expected/<fixture>/<case>/. Only files that
 * differ from the fixture are stored, under files/.
 *
 * The stored output started as the v0.1 behavior (identical to the original
 * create-links.php). When a change is meant to alter output, regenerate it with
 * `composer test:update-golden` and review the diff in the pull request.
 */

use Tests\Support\Cli;

const GOLDEN_LEASH = __DIR__ . '/../../bin/leash';
const GOLDEN_EXPECTED = __DIR__ . '/expected';

function copyTree(string $from, string $to): void
{
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($from, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($items as $item) {
        $target = $to . substr($item->getPathname(), strlen($from));
        $item->isDir() ? mkdir($target, 0777, true) : copy($item->getPathname(), $target);
    }
}

/**
 * @return array<string, string> relative path => contents
 */
function snapshotTree(string $dir): array
{
    $files = [];

    if (!is_dir($dir)) {
        return $files;
    }

    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));

    foreach ($items as $item) {
        $files[substr($item->getPathname(), strlen($dir) + 1)] = (string) file_get_contents($item->getPathname());
    }

    ksort($files);

    return $files;
}

/**
 * @return array{exit: int, stdout: string, stderr: string, files: array<string, string>}
 */
function runLeash(string $fixtureDir, array $args): array
{
    $dir = makeTempDir();
    copyTree($fixtureDir, $dir);

    $result = Cli::run(GOLDEN_LEASH, $args, $dir);
    $original = snapshotTree($fixtureDir);
    $result['files'] = array_filter(
        snapshotTree($dir),
        fn (string $contents, string $path) => ($original[$path] ?? null) !== $contents,
        ARRAY_FILTER_USE_BOTH,
    );

    removeDir($dir);

    return $result;
}

function writeGolden(string $dir, array $result): void
{
    removeDir($dir);
    mkdir($dir . '/files', 0777, true);

    file_put_contents($dir . '/exit', $result['exit'] . "\n");
    file_put_contents($dir . '/stdout.txt', $result['stdout']);
    file_put_contents($dir . '/stderr.txt', $result['stderr']);

    foreach ($result['files'] as $path => $contents) {
        if (!is_dir(dirname($dir . '/files/' . $path))) {
            mkdir(dirname($dir . '/files/' . $path), 0777, true);
        }

        file_put_contents($dir . '/files/' . $path, $contents);
    }
}

function expectGolden(string $case, array $result): void
{
    $dir = GOLDEN_EXPECTED . '/' . $case;

    if (getenv('LEASH_UPDATE_GOLDEN')) {
        writeGolden($dir, $result);
    }

    expect(is_dir($dir))->toBeTrue("Missing golden output for {$case}: run composer test:update-golden");

    expect($result['stderr'])->toBe(file_get_contents($dir . '/stderr.txt'))
        ->and($result['stdout'])->toBe(file_get_contents($dir . '/stdout.txt'))
        ->and($result['exit'])->toBe((int) file_get_contents($dir . '/exit'))
        ->and($result['files'])->toBe(snapshotTree($dir . '/files'));
}

dataset('blog arguments', [
    'default-paths' => ['default-paths', []],
    'default-paths-dry-run' => ['default-paths-dry-run', ['--dry-run']],
    'one-directory' => ['one-directory', ['source/_scripts']],
    'one-file-dry-run' => ['one-file-dry-run', ['--dry-run', 'source/_postsbyyear/2024/heuristics.md']],
    'flag-after-path' => ['flag-after-path', ['source/_postsbyyear', '--dry-run']],
    'mixed-and-invalid-paths' => ['mixed-and-invalid-paths', ['source/_scripts/notes.txt', 'missing', 'source/_scripts/links.md']],
    'same-file-twice' => ['same-file-twice', ['source/_scripts/intro.md', 'source/_scripts/intro.md']],
]);

it('matches the golden output on the blog fixture', function (string $case, array $args) {
    $result = runLeash(__DIR__ . '/fixtures/blog', $args);

    // Guard against a vacuous pass: the fixture must actually exercise linking.
    expect($result['stdout'])->toContain('Summary:');

    expectGolden('blog/' . $case, $result);
})->with('blog arguments');

it('matches the golden output when keywords.txt is missing', function (string $case, array $args) {
    expectGolden('missing-keywords/' . $case, runLeash(__DIR__ . '/fixtures/missing-keywords', $args));
})->with([
    'default-paths' => ['default-paths', []],
    'dry-run-one-directory' => ['dry-run-one-directory', ['--dry-run', 'source/_scripts']],
]);

it('matches the golden output and changes no file when it only prints usage', function (string $case, array $args) {
    $result = runLeash(__DIR__ . '/fixtures/blog', $args);

    expect($result['files'])->toBe([]);

    expectGolden('blog/' . $case, $result);
})->with([
    'help' => ['help', ['--help']],
    'help-short' => ['help-short', ['-h']],
    'unknown-flag' => ['unknown-flag', ['--verbose']],
    'dry-run-typo' => ['dry-run-typo', ['--dryrun', 'source/_scripts']],
]);

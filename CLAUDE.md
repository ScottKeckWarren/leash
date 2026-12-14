# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Leash is a PHP 8.2+ CLI (`bin/leash`) that turns the first mention of each keyword in markdown files into a link, using a `keywords.txt` list of `keyword: url` pairs. It was extracted from `scripts/create-links.php` in the scott.keck-warren.com Jigsaw blog.

**Parity with the original script ended at v0.1.0.** From v0.2 on, behavior changes on purpose, issue by issue (the open GitHub milestone lists the current work). PRs go into `main`, so `Closes #<n>` closes the issue on merge, and a release is a tag on `main`. Packagist (`scottkeckwarren/leash`) publishes each pushed version tag on its own. The original script is still at the `v0.1.0` tag (`tests/Parity/create-links.php`) if you need to check what it did.

Tests and comments marked "(parity)" pin quirks that v0.1 kept from the original script, for example: warning line numbers ignore blank lines, a keyword or URL of `0` counts as empty, `C++` can never match, double-backtick spans aren't treated as code, and relative-path stripping doesn't check for a separator. They're no longer sacred, but don't change one as a side effect: change it only when an issue asks for it, and update or drop its test on purpose.

The Roadmap in `readme.md` lists longer-term ideas. The file name is lowercase: `README.md` opens on macOS but fails in git commands (`git show origin/main:README.md`) and on Linux.

## Commands

```bash
composer test                                   # all suites
composer test:coverage                          # enforces --min=90 (needs pcov or Xdebug)
./vendor/bin/pest --testsuite=Golden            # Unit | Feature | Golden
composer test:update-golden                     # rewrite tests/Golden/expected after an intended output change
./vendor/bin/pest tests/Unit/KeywordLinkerTest.php
./vendor/bin/pest --filter="splits on the first colon"
```

When you filter test output, run `./vendor/bin/pest --coverage --min=90` instead of the composer script: an older global Composer on PHP 8.4 prints dozens of deprecation notices that bury the result.

Work test-first (red, then green) with Pest. Line coverage is currently 100%.

CI (`.github/workflows/tests.yml`) runs on PHP 8.2 to 8.5 and enforces coverage on 8.4. `composer.lock` pins packages that need PHP 8.4.1+, so the 8.2 and 8.3 jobs run `composer update` instead of installing from the lock. The "lowest league/commonmark" job runs the tests on the oldest version `composer.json` allows. If it fails, raise the constraint. Extend it when you add a runtime dependency.

## Architecture

The flow is `bin/leash` → `Console\Application` → `LinkCreator`, which pulls files from `MarkdownFinder`, links them with `DocumentLinker`, and prints through `Reporter`.

- `Console\Application` parses args (`--dry-run`; `--help`/`-h` prints usage and exits 0; any other argument starting with `-` is an error with exit code 2, before anything is read or written; everything after `--`, and every other argument, is a path), prints the header, and loads `keywords.txt` **relative to the CWD**. With no paths it falls back to `source/_scripts` and `source/_postsbyyear`. On any `Exception` it prints `Error: ...` and exits 1.
- `KeywordLoader` returns `list<Keyword>` in file order. A duplicate keyword keeps its first position and takes the last URL. Numeric keywords are cast back to strings because PHP turns them into integer array keys.
- `LinkCreator` drops the keywords whose URL points at the file being processed (`Keyword::pointsAt`, last URL path segment against the file name) before linking it. A test or fixture file whose name matches a keyword's URL slug therefore never gets that keyword linked.
- `DocumentLinker` splits off frontmatter (`Markdown\Frontmatter`) and applies keywords **one after another to the body**. Each keyword sees the links the earlier ones inserted, so the link rule is what stops a later keyword from matching inside an earlier link's URL.
- `KeywordLinker::linkFirst` runs a `\b...\b` case-insensitive match, keeps the original casing, and links the first occurrence that no `Rules\SkipRule` rejects. It also builds the ±20-byte preview context (`Replacement`).
- `Rules\*` are six heuristics computed over the whole body: inline code, fenced code, markdown links, `<code>` tags, HTML tags (name and attributes) and URLs (autolinks and bare `http(s)` URLs). Three more, `HtmlCommentRule`, `HtmlHeadingRule` (`<h1>` to `<h6>`) and `HeadingRule`, get block positions from `Markdown\BlockSpans`, which parses the body with `league/commonmark` (the only runtime dependency). The two HTML ones go through `Markdown\HtmlTokens`, which finds the comments and tags that reach the page as HTML. All three share one `BlockSpans` instance, so the body is parsed once per content string, and they run last because that parse is the slowest check. A rule that needs block structure should use `BlockSpans` too, not a pattern. To add a rule, implement `SkipRule` and register it in `KeywordLinker::withDefaultRules()`.
- Markdown scanning checklist, for skip rules and anything else that reads markdown structure, such as `LinkedUrls` (each item cost a review round on `HtmlTagRule` or `LinkedUrls`):
  - `skips()` runs once per candidate match, so a whole-body scan per call is quadratic. Work out the spans once per content string, cache them, and add a timing test (see `MarkdownLinkRuleTest` and `HtmlTagRuleTest`). That cache is lost after every inserted link, because `DocumentLinker` changes the body, so also time many keywords through `DocumentLinker` (see `HeadingRuleTest`). Keep each timing test under 0.3s locally with `composer test:coverage`: the PHP 8.4 job runs about 3 times slower, and 0.37s locally broke a 1.0s limit there.
  - Accept CRLF (`\r?\n`), don't let a span cross a blank line, and allow blockquote markers (`> `) at the start of a continuation line.
  - Ignore a span that starts inside a code span. Find code spans the CommonMark way (a backtick run closed by a run of the same length in the same paragraph), not by backtick parity.
  - Fences: up to 3 spaces of indent (after any `>` markers), closed only by a run of the same character at least as long as the opener, and a backtick fence's info string can't hold a backtick. Blank out fenced blocks before pairing code spans, so a backtick inside a block can't pair with one outside it.
  - Escapes: a `[`, `]` or `!` after an odd number of backslashes is literal. Match tag names with a boundary (`<code(?=[\s/>])`, not `<code\b`, which also matches `<code-block>`).
  - An unclosed construct (`<code>`, an inline `<!--`) ends at the end of its paragraph or doesn't count, never at `\z`, or it hides the rest of the file. Only a comment that starts a line or sits in an HTML block (such as a `<div>`) runs across blank lines, and it can run past the end of that block.
  - Pair brackets in one forward pass (a stack per paragraph), not a backward walk from each match, which is quadratic on a long paragraph.
  - Check edge cases against the CommonMark spec before writing the test. For example, `<limit and x >` is a valid raw HTML tag, and a line starting with `<p>` opens an HTML block where markdown isn't rendered, so don't use one in a fixture meant to show a link.
  - Step over whatever CommonMark reads first, left to right, before looking for a construct: backslash escapes, code spans, whole tags with their attributes (`Markdown\HtmlTag`), `<?...?>`, and in HTML blocks the contents of `<script>`, `<style>` and `<textarea>`. Table cells are separate: nothing pairs across an unescaped `|`.
  - CommonMark's tag shape counts only outside HTML blocks. An HTML block reaches the browser as it is, and browsers also read `<h2 @click="open">`, `<h2 id="a"class="b">` and `</h2 id="a">`, so match tags there with `HtmlTag::BLOCK_PATTERN`. Let a quote open a value only right after a `=`: a doubled quote (`<img src="a"">`) otherwise runs on to the next quote in the block and hides the comments and tags in between.
  - Take block positions from `Markdown\BlockSpans`, not from `league/commonmark` nodes. For text right above a table, the parser starts the table at the text's first line and ends the text one line before it starts. `BlockSpans` corrects both.
  - A lazy `.*?` over more than about a million characters (an inline base64 image, say) hits `pcre.backtrack_limit`, and `preg_match()` returns false without a warning. Find the closer with `strpos()`, or use possessive chunks such as `(?:[^<]++|<(?!\/x))*+`, and test with a 1.1 MB input.
  - Fuzz a new rule against the real parser before the code review: join random markdown tokens and marker words, render with `GithubFlavoredMarkdownConverter`, and compare which markers the page shows with what `skips()` says. For HTML rules, read the rendered page with a browser-grade parser (`Dom\HTMLDocument`, PHP 8.4+) and do a second run on HTML blocks full of malformed tags (`@click`, doubled quotes, attributes on a closing tag): well-formed tokens alone missed two bugs in issue #29. The GFM converter escapes `<script>`, `<style>` and `<textarea>`, so differences there can come from the converter. Explain or fix every difference. A throwaway script in the scratchpad is enough.
- `MarkdownFinder` is a generator, so path warnings appear in the output at the point each path is reached. Changing this changes output ordering (and the golden files).
- All output goes through `Output\Output`. Tests use `BufferedOutput`; the binary uses `StreamOutput(STDOUT)`. Output changes show up in the golden files (see Tests).

## Tests

- `tests/Unit`, `tests/Feature`: in-process. `Feature/ApplicationTest` uses `chdir()` into a temp dir. Helpers `makeTempDir()` and `removeDir()` are in `tests/Pest.php`.
- `tests/Golden`: runs `bin/leash` as a subprocess (`Tests\Support\Cli`) on copies of `tests/Golden/fixtures/*` and compares exit code, stdout, stderr and resulting files with `tests/Golden/expected/<fixture>/<case>/` (only files that differ from the fixture are stored). The expected output started as v0.1 (identical to the original script). When a change is meant to alter output, run `composer test:update-golden` and commit the regenerated files, so the PR diff shows the behavior change. Never regenerate to make an unexpected failure go away. Subprocess runs don't count toward coverage. For any behavior change, add a fixture or argument case here as well as a unit test. If the change makes an older fixture stop exercising the issue it was written for (for example, a new rule now skips the keyword it showed being linked), change that fixture's input so it still does, and say so in the PR.
- Golden files are generated on macOS but CI checks them on Linux. Output must not depend on directory order (`MarkdownFinder` sorts what it walks for this reason), and fixture or test file names must not differ only by case, since APFS is case-insensitive and treats `M.md` and `m.md` as one file.
- Avoid naming a global test constant `BINARY`: it's a reserved cast keyword in PHP.

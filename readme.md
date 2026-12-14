# Leash

Keep your keywords on a leash.

Leash scans markdown files and turns the first mention of each keyword into a link. You keep a single list of keywords and URLs, and Leash links your posts, scripts and docs to your existing content so you don't have to add those links by hand.

## Status

Early extraction. Leash started as `scripts/create-links.php` in [scott.keck-warren.com](https://scott.keck-warren.com/), a Jigsaw blog. Scott is pulling it into its own project so he can share it across his sites.

The script has been rebuilt as namespaced classes under `src/` with a `bin/leash` entry point. Version 0.1 matches the original script exactly, quirks and blog-specific defaults included. Version 0.2 (in progress) drops that requirement and fixes the bugs tracked in the [v0.2 milestone](https://github.com/ScottKeckWarren/leash/milestone/1).

## What It Does

- Reads a `keywords.txt` file of `keyword: url` pairs
- Walks markdown files in the directories you choose, or processes the single files you pass in
- Replaces the **first** occurrence of each keyword per file with `[keyword](url)`, keeping the original casing
- Links each URL at most once per file: a keyword is skipped when the file already links its URL (an inline link, a reference definition, an autolink or an `<a href>`, anywhere in the file) or an earlier keyword with the same URL was linked. URLs match ignoring the case of the scheme and host and any trailing slash
- Never links a file to itself: a keyword is skipped when the last part of its URL's path is the file's name without `.md`, so `https://example.com/blog/my-post/` is never linked in `my-post.md`. Case, a trailing slash, the query and the fragment are ignored, and so is the host, so a page on another site with the same last part is skipped too
- Matches whole words only, ignoring case, and never where a hyphen, dot, slash or `@` joins the keyword to another word: `episode buffer` doesn't match inside `one-episode buffer`, `grammarly` doesn't match inside `app.grammarly.com`, and `docker` doesn't match inside `src/docker`
- Leaves YAML frontmatter alone
- Never links inside a heading (`## Title`, text underlined with `===` or `---`, or HTML `<h1>` to `<h6>`): the first mention in the text gets the link instead
- Skips inline code, fenced code blocks, `<code>` tags, text inside HTML tags (attributes such as `alt` and `title`), HTML comments (`<!-- ... -->`), existing markdown links, autolinks (`<https://...>`) and bare URLs (`https://...` up to the next space)
- Shows a before/after preview of every change, with a `--dry-run` mode that writes nothing

## Keywords File

```text
# Lines starting with # are comments
Code Review: https://example.com/blog/code-review-habits/
continuous integration: https://example.com/ci-cd/
PHPUnit: https://example.com/tdd-with-phpunit/
```

Leash splits on the first colon, so URLs with colons work fine.

## Current Usage

```bash
# Preview changes across the default directories
bin/leash --dry-run

# Apply changes to a single file
bin/leash path/to/post.md

# Preview changes for a directory
bin/leash --dry-run content/posts

# Show the usage
bin/leash --help
```

`--dry-run` and `--help` (`-h`) are the only options. Anything else that starts with a dash, such as a mistyped `--dryrun`, prints an error and the usage, exits with code 2 and changes no files. To process a file whose name starts with a dash, put `--` before it: `bin/leash -- -draft.md`.

The script reads `keywords.txt` from the current working directory. With no paths given, it falls back to `source/_scripts` and `source/_postsbyyear`, the directories the blog uses.

See [`examples/`](examples/) for a ready-made `keywords.txt` and sample posts to try it on.

## Development

```bash
composer install
composer test             # Pest: unit, feature and golden-file suites
composer test:update-golden  # rewrite the golden files after an intended output change
composer test:coverage    # fails under 90% line coverage (needs pcov or Xdebug)
```

## Roadmap

To turn the script into a reusable package:

1. **Composer package**: publish to Packagist and ship a `vendor/bin/leash` binary.
2. **Configuration**: add a `--keywords` option for the keywords file path and a config file (such as `leash.json`) for default paths, so the blog-specific directories can go.
3. ~~**Project layout**: split the single script into `src/` classes under a namespace, with a thin CLI entry point.~~ Done.
4. ~~**Tests**: cover the skip rules (code blocks, inline code, existing links, frontmatter) with PHPUnit or Pest.~~ Done (Pest).
5. **Known issues**:
   - Duplicate keywords that differ only in case (`phpunit` and `PHPUnit`) both get linked when they have different URLs, because matching ignores case.
   - Detection of inline code and existing links uses heuristics and can misfire on unusual markdown.
6. **Nice to have**: exit codes for CI (fail when unlinked keywords exist), and a per-keyword limit instead of the fixed "first occurrence only" rule.

## License

MIT. See [LICENSE](LICENSE).

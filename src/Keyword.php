<?php

declare(strict_types=1);

namespace Leash;

final class Keyword
{
    public function __construct(
        public readonly string $keyword,
        public readonly string $url,
    ) {
    }

    /**
     * Whether the URL is the page built from $filePath: its last path segment
     * is the file's name without ".md", as in the permalinks Jigsaw and Hugo
     * build by default. The host isn't checked, since Leash doesn't know the
     * site's own. Case is ignored because Hugo lowercases permalinks.
     */
    public function pointsAt(string $filePath): bool
    {
        // Drop the query and fragment, then the scheme and host.
        $path = substr($this->url, 0, strcspn($this->url, '?#'));
        $path = preg_replace('~^(?:[a-z][a-z0-9+.\-]*:)?//[^/]*~i', '', $path);
        $segments = explode('/', rtrim($path, '/'));

        return strcasecmp(rawurldecode(end($segments)), basename($filePath, '.md')) === 0;
    }
}

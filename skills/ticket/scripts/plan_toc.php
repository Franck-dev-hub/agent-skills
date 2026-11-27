<?php

declare(strict_types=1);

// Writes a plan.md's table of contents in PhpStorm's layout, so either tool can refresh it.

const MARKER = '<!-- TOC -->';

function slug(string $title): string
{
    $title = mb_strtolower(preg_replace('/^\s+|\s+$/u', '', $title));

    return str_replace(' ', '-', preg_replace('/[^\w\- ]/u', '', $title));
}

/**
 * @param list<string> $lines
 *
 * @return list<string>
 */
function build(array $lines): array
{
    $toc = [];
    $seen = [];
    $fenced = false;

    foreach ($lines as $line) {
        if (str_starts_with($line, '```')) {
            $fenced = !$fenced;
        }

        if ($fenced || !preg_match('/^(#{1,6}) (.+?)\s*$/u', $line, $match)) {
            continue;
        }

        $level = strlen($match[1]);
        $title = $match[2];
        $anchor = slug($title);
        $count = $seen[$anchor] ?? 0;
        $seen[$anchor] = $count + 1;

        if ($count) {
            $anchor .= '-' . $count;
        }

        $label = str_replace(['[', ']'], ['\\[', '\\]'], $title);
        $toc[] = str_repeat('    ', $level - 1) . '* [' . $label . '](#' . $anchor . ')';
    }

    return [MARKER, ...$toc, MARKER];
}

function main(string $path): void
{
    $text = file_get_contents($path);

    if (false === $text) {
        throw new RuntimeException('cannot read ' . $path);
    }

    $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    $start = array_search(MARKER, $lines, true);

    if (false !== $start) {
        $end = array_search(MARKER, array_slice($lines, $start + 1, null, true), true);

        if (false === $end) {
            throw new RuntimeException('second ' . MARKER . ' marker not found');
        }

        $toc = build([...array_slice($lines, 0, $start), ...array_slice($lines, $end + 1)]);
        array_splice($lines, $start, $end - $start + 1, $toc);
    } else {
        $first = null;

        foreach ($lines as $i => $line) {
            if (str_starts_with($line, '## ')) {
                $first = $i;

                break;
            }
        }

        if (null === $first) {
            throw new RuntimeException('no ## heading to place the table before');
        }

        array_splice($lines, $first, 0, [...build($lines), '']);
    }

    file_put_contents($path, implode("\n", $lines));
}

if (2 !== $argc) {
    fwrite(STDERR, "Usage: php plan_toc.php <plan.md>\n");

    exit(1);
}

try {
    main($argv[1]);
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");

    exit(1);
}

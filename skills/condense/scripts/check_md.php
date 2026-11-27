<?php

declare(strict_types=1);

const USAGE = <<<'TXT'
    Compare a Markdown file before and after condensing.

    Usage: check_md.php [--essential] <before.md> <after.md>

    Lossless: exit 1 when a hard invariant is lost: frontmatter, headings, URLs,
    link targets, numbers or the number of fenced blocks.
    Removed inline code, HTML comments and changed fence lines are printed for
    review only.

    Essential: exit 1 when the frontmatter changed, a URL or a number was added,
    or a relative link or anchor of <after.md> leads nowhere.
    Added inline code is printed for review only.
    TXT;

const FENCE = '/^ {0,3}(`{3,}|~{3,})/u';
const HEADING = '/^ {0,3}#{1,6}\s+(.*?)\s*#*\s*$/u';
const LIST_MARKER = '/^\s*\d+[.)]\s/u';
const URL = '/https?:\/\/[^\s)>\]"\'`]+/u';
const LINK_TARGET = '/\]\(([^)\s]+)/u';
const WIKI_LINK = '/\[\[([^\]]+)\]\]/u';
const INLINE_CODE = '/`([^`\n]+)`/u';
const NUMBER = '/(?<![\w.])\d+(?:[.,:]\d+)*(?!\w)/u';
const HTML_COMMENT = '/<!--.*?-->/su';

/** @return array{string, list<string>, list<list<string>>} frontmatter, prose lines and fenced blocks */
function split(string $text): array
{
    $frontmatter = '';

    if (str_starts_with($text, "---\n")) {
        $end = strpos($text, "\n---", 4);

        if (false !== $end) {
            $frontmatter = substr($text, 0, $end + 4);
            $text = substr($text, $end + 4);
        }
    }

    $prose = [];
    $fences = [];
    $current = null;
    $marker = '';

    foreach (splitLines($text) as $line) {
        if (null === $current && preg_match(FENCE, $line, $match)) {
            $marker = $match[1];
            $current = [$line];
        } elseif (null !== $current) {
            $current[] = $line;
            $stripped = strip($line);

            if (str_starts_with($stripped, $marker) && '' === trim($stripped, $marker[0])) {
                $fences[] = $current;
                $current = null;
            }
        } else {
            $prose[] = $line;
        }
    }

    if (null !== $current) {
        $fences[] = $current;
    }

    return [$frontmatter, $prose, $fences];
}

/**
 * @param list<string> $prose
 *
 * @return array<string, list<string>>
 */
function invariants(array $prose): array
{
    $joined = implode("\n", $prose);
    // Inline code is matched first so its content does not count as prose numbers.
    $withoutCode = preg_replace(INLINE_CODE, ' ', $joined);
    $withoutMarkers = implode("\n", array_map(
        static fn (string $line): string => preg_replace(LIST_MARKER, '', $line),
        splitLines($withoutCode),
    ));
    $headings = [];

    foreach ($prose as $line) {
        if (preg_match(HEADING, $line, $match)) {
            $headings[] = $match[1];
        }
    }

    return [
        'headings' => unique($headings),
        'URLs' => unique(findAll(URL, $joined)),
        'link targets' => unique([...findAll(LINK_TARGET, $joined, 1), ...findAll(WIKI_LINK, $joined, 1)]),
        'numbers' => unique(findAll(NUMBER, preg_replace(URL, ' ', $withoutMarkers))),
    ];
}

/**
 * Anchors of a Markdown file, as GitHub and GitLab build them.
 *
 * @return list<string>
 */
function slugs(string $path): array
{
    [, $prose] = split(readText($path));
    $found = [];
    $slugs = [];

    foreach ($prose as $line) {
        if (!preg_match(HEADING, $line, $match)) {
            continue;
        }

        $slug = str_replace(' ', '-', preg_replace('/[^\w\- ]/u', '', mb_strtolower($match[1])));
        $count = $found[$slug] ?? 0;
        $found[$slug] = $count + 1;
        $slugs[] = $count ? $slug . '-' . $count : $slug;
    }

    return $slugs;
}

/**
 * @param list<string> $prose
 *
 * @return list<string>
 */
function deadLinks(array $prose, string $path): array
{
    $dead = [];

    foreach (findAll(LINK_TARGET, implode("\n", $prose), 1) as $target) {
        if (preg_match('/^[a-z]+:/', $target)) {
            continue;
        }

        [$name, $anchor] = explode('#', $target, 2) + [1 => ''];
        $file = '' !== $name ? joinPath(dirname(absolutePath($path)), $name) : $path;

        if (!file_exists($file)) {
            $dead[] = $target;
        } elseif ('' !== $anchor && (str_ends_with($file, '.md') || str_ends_with($file, '.markdown')) && !in_array($anchor, slugs($file), true)) {
            $dead[] = $target;
        }
    }

    return $dead;
}

function essential(string $before, string $after, string $afterPath): bool
{
    [$fmBefore, $proseBefore, $fencesBefore] = split($before);
    [$fmAfter, $proseAfter] = split($after);
    $failed = false;

    if ($fmBefore !== $fmAfter) {
        echo "FAIL frontmatter changed\n";
        $failed = true;
    }

    // A fenced block of the original may have become prose: its facts are not new.
    $known = invariants([...$proseBefore, ...array_merge([], ...$fencesBefore)]);
    $code = implode(' ', findAll(INLINE_CODE, implode("\n", $proseBefore), 1));
    $known['numbers'] = unique([...$known['numbers'], ...findAll(NUMBER, $code)]);
    $now = invariants($proseAfter);

    foreach (['URLs', 'numbers'] as $name) {
        $added = sorted(array_diff($now[$name], $known[$name]));

        if ($added) {
            echo 'FAIL ' . $name . ' added: ' . reprList($added) . "\n";
            $failed = true;
        }
    }

    $dead = sorted(unique(deadLinks($proseAfter, $afterPath)));

    if ($dead) {
        echo 'FAIL links that lead nowhere: ' . reprList($dead) . "\n";
        $failed = true;
    }

    $added = array_diff(unique(findAll(INLINE_CODE, implode("\n", $proseAfter), 1)), findAll(INLINE_CODE, $before, 1));

    foreach (sorted($added) as $code) {
        echo 'REVIEW inline code added: `' . $code . "`\n";
    }

    return $failed;
}

function main(string $beforePath, string $afterPath, bool $onlyEssential): int
{
    $before = readText($beforePath);
    $after = readText($afterPath);
    $counts = sprintf(
        "lines %d -> %d, chars %d -> %d\n",
        substr_count($before, "\n"),
        substr_count($after, "\n"),
        mb_strlen($before),
        mb_strlen($after),
    );

    if ($onlyEssential) {
        $failed = essential($before, $after, $afterPath);
        echo $counts;

        return $failed ? 1 : 0;
    }

    [$fmBefore, $proseBefore, $fencesBefore] = split($before);
    [$fmAfter, $proseAfter, $fencesAfter] = split($after);
    $failed = false;

    if ($fmBefore !== $fmAfter) {
        echo "FAIL frontmatter changed\n";
        $failed = true;
    }

    $invAfter = invariants($proseAfter);

    foreach (invariants($proseBefore) as $name => $values) {
        $missing = sorted(array_diff($values, $invAfter[$name]));

        if ($missing) {
            echo 'FAIL ' . $name . ' missing: ' . reprList($missing) . "\n";
            $failed = true;
        }
    }

    if (count($fencesBefore) !== count($fencesAfter)) {
        printf("FAIL fenced blocks: %d before, %d after\n", count($fencesBefore), count($fencesAfter));
        $failed = true;
    } else {
        foreach ($fencesBefore as $index => $old) {
            $new = $fencesAfter[$index];

            if ($old === $new) {
                continue;
            }

            printf("REVIEW fence %d (%s), every changed line must be a comment:\n", $index + 1, strip($old[0]));

            foreach (diffLines($old, $new) as $line) {
                // Kept from the difflib version, whose header filter also hid a removed "--" or added "++" line.
                if (!str_starts_with($line, '---') && !str_starts_with($line, '+++')) {
                    echo '  ' . $line . "\n";
                }
            }
        }
    }

    $removed = array_diff(unique(findAll(INLINE_CODE, implode("\n", $proseBefore), 1)), findAll(INLINE_CODE, implode("\n", $proseAfter), 1));

    foreach (sorted($removed) as $code) {
        echo 'REVIEW inline code removed: `' . $code . "`\n";
    }

    $removed = array_diff(unique(findAll(HTML_COMMENT, implode("\n", $proseBefore))), findAll(HTML_COMMENT, implode("\n", $proseAfter)));

    foreach (sorted($removed) as $comment) {
        echo 'REVIEW HTML comment removed: ' . $comment . "\n";
    }

    echo $counts;

    return $failed ? 1 : 0;
}

/**
 * Removed and added lines, in the order of Python's difflib.SequenceMatcher opcodes.
 *
 * @param list<string> $a
 * @param list<string> $b
 *
 * @return list<string>
 */
function diffLines(array $a, array $b): array
{
    $lines = [];
    $i = 0;
    $j = 0;

    foreach (matchingBlocks($a, $b) as [$ai, $bj, $size]) {
        foreach (array_slice($a, $i, $ai - $i) as $line) {
            $lines[] = '-' . $line;
        }

        foreach (array_slice($b, $j, $bj - $j) as $line) {
            $lines[] = '+' . $line;
        }

        $i = $ai + $size;
        $j = $bj + $size;
    }

    return $lines;
}

/**
 * @param list<string> $a
 * @param list<string> $b
 *
 * @return list<array{int, int, int}>
 */
function matchingBlocks(array $a, array $b): array
{
    $b2j = [];

    foreach ($b as $j => $line) {
        $b2j[$line][] = $j;
    }

    // difflib's autojunk: on 200 lines or more, a line found in over 1% of them is not a match anchor.
    if (count($b) >= 200) {
        $limit = intdiv(count($b), 100) + 1;
        $b2j = array_filter($b2j, static fn (array $indices): bool => count($indices) <= $limit);
    }

    $queue = [[0, count($a), 0, count($b)]];
    $blocks = [];

    while ($queue) {
        [$alo, $ahi, $blo, $bhi] = array_pop($queue);
        [$i, $j, $k] = $block = longestMatch($a, $b, $b2j, $alo, $ahi, $blo, $bhi);

        if ($k) {
            $blocks[] = $block;

            if ($alo < $i && $blo < $j) {
                $queue[] = [$alo, $i, $blo, $j];
            }

            if ($i + $k < $ahi && $j + $k < $bhi) {
                $queue[] = [$i + $k, $ahi, $j + $k, $bhi];
            }
        }
    }

    sort($blocks);
    $merged = [];
    [$i1, $j1, $k1] = [0, 0, 0];

    foreach ($blocks as [$i2, $j2, $k2]) {
        if ($i1 + $k1 === $i2 && $j1 + $k1 === $j2) {
            $k1 += $k2;

            continue;
        }

        if ($k1) {
            $merged[] = [$i1, $j1, $k1];
        }

        [$i1, $j1, $k1] = [$i2, $j2, $k2];
    }

    if ($k1) {
        $merged[] = [$i1, $j1, $k1];
    }

    $merged[] = [count($a), count($b), 0];

    return $merged;
}

/**
 * @param list<string>                   $a
 * @param list<string>                   $b
 * @param array<array-key, list<int>>    $b2j
 *
 * @return array{int, int, int}
 */
function longestMatch(array $a, array $b, array $b2j, int $alo, int $ahi, int $blo, int $bhi): array
{
    [$besti, $bestj, $bestSize] = [$alo, $blo, 0];
    $j2len = [];

    for ($i = $alo; $i < $ahi; ++$i) {
        $newJ2len = [];

        foreach ($b2j[$a[$i]] ?? [] as $j) {
            if ($j < $blo) {
                continue;
            }

            if ($j >= $bhi) {
                break;
            }

            $k = $newJ2len[$j] = ($j2len[$j - 1] ?? 0) + 1;

            if ($k > $bestSize) {
                [$besti, $bestj, $bestSize] = [$i - $k + 1, $j - $k + 1, $k];
            }
        }

        $j2len = $newJ2len;
    }

    // Lines dropped by autojunk can still extend a match.
    while ($besti > $alo && $bestj > $blo && $a[$besti - 1] === $b[$bestj - 1]) {
        [$besti, $bestj, $bestSize] = [$besti - 1, $bestj - 1, $bestSize + 1];
    }

    while ($besti + $bestSize < $ahi && $bestj + $bestSize < $bhi && $a[$besti + $bestSize] === $b[$bestj + $bestSize]) {
        ++$bestSize;
    }

    return [$besti, $bestj, $bestSize];
}

// A CRLF counts as one line break, and a file that is not UTF-8 is refused.
function readText(string $path): string
{
    $text = @file_get_contents($path);

    if (false === $text || is_dir($path)) {
        throw new RuntimeException('cannot read ' . $path);
    }

    if (!mb_check_encoding($text, 'UTF-8')) {
        throw new RuntimeException($path . ' is not valid UTF-8');
    }

    return str_replace(["\r\n", "\r"], "\n", $text);
}

/** @return list<string> */
function splitLines(string $text): array
{
    // The line breaks of Python's str.splitlines().
    $lines = preg_split('/\r\n|[\n\r\v\f\x1c-\x1e\x{85}\x{2028}\x{2029}]/u', $text);

    if ('' === end($lines)) {
        array_pop($lines);
    }

    return $lines;
}

function strip(string $text): string
{
    return preg_replace('/^[\s\x1c-\x1f]+|[\s\x1c-\x1f]+$/u', '', $text);
}

/** @return list<string> */
function findAll(string $pattern, string $text, int $group = 0): array
{
    preg_match_all($pattern, $text, $matches);

    return $matches[$group];
}

/**
 * @param array<string> $values
 *
 * @return list<string>
 */
function unique(array $values): array
{
    return array_values(array_unique(array_map('strval', $values)));
}

/**
 * @param array<string> $values
 *
 * @return list<string>
 */
function sorted(array $values): array
{
    $values = array_map('strval', array_values($values));
    sort($values, SORT_STRING);

    return $values;
}

/** @param list<string> $values */
function reprList(array $values): string
{
    return '[' . implode(', ', array_map('repr', $values)) . ']';
}

// Quotes and escapes as Python's repr(), so the output stays the same.
function repr(string $text): string
{
    $quote = str_contains($text, "'") && !str_contains($text, '"') ? '"' : "'";
    $escaped = preg_replace_callback(
        '/[\\\\' . $quote . ']|(?! )[\p{C}\p{Z}]/u',
        static function (array $match) use ($quote): string {
            $char = $match[0];

            if ('\\' === $char || $quote === $char) {
                return '\\' . $char;
            }

            $named = ["\n" => '\n', "\r" => '\r', "\t" => '\t'];

            if (isset($named[$char])) {
                return $named[$char];
            }

            $code = mb_ord($char);

            return match (true) {
                $code < 0x100 => sprintf('\x%02x', $code),
                $code < 0x10000 => sprintf('\u%04x', $code),
                default => sprintf('\U%08x', $code),
            };
        },
        $text,
    );

    return $quote . $escaped . $quote;
}

function absolutePath(string $path): string
{
    if (!str_starts_with($path, '/')) {
        $path = getcwd() . '/' . $path;
    }

    $parts = [];

    foreach (explode('/', $path) as $part) {
        if ('..' === $part) {
            array_pop($parts);
        } elseif ('' !== $part && '.' !== $part) {
            $parts[] = $part;
        }
    }

    return '/' . implode('/', $parts);
}

function joinPath(string $directory, string $name): string
{
    if (str_starts_with($name, '/')) {
        return $name;
    }

    return str_ends_with($directory, '/') ? $directory . $name : $directory . '/' . $name;
}

$arguments = array_values(array_filter(array_slice($argv, 1), static fn (string $a): bool => '--essential' !== $a));

if (2 !== count($arguments)) {
    fwrite(STDERR, USAGE . "\n");

    exit(1);
}

try {
    exit(main($arguments[0], $arguments[1], count($arguments) < count($argv) - 1));
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");

    exit(1);
}

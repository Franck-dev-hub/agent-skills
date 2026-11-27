<?php

declare(strict_types=1);

// Stop hook: adds the turn's time and tokens per step to the ticket's metrics/summary.md, silently.

const PRUNED = ['node_modules', 'vendor', '.git', 'var'];
const STEP_NAMES = ['Start', 'Grill', 'Code', 'Recette', 'Docs', 'Commit', 'PR', 'Merge'];
const TOKENS = ['input', 'output', 'cache_creation', 'cache_read'];
const USAGE_KEYS = [
    'input' => 'input_tokens',
    'output' => 'output_tokens',
    'cache_creation' => 'cache_creation_input_tokens',
    'cache_read' => 'cache_read_input_tokens',
];
const MODEL_TOKENS = ['input', 'output', 'cache_write_5m', 'cache_write_1h', 'cache_read'];

function epoch(string $value): float
{
    return (float) (new DateTimeImmutable($value))->format('U.u');
}

function findPlan(string $root, string $ticketId, string $branch): ?string
{
    $pattern = '/\/' . preg_quote($ticketId, '/') . '-[^\/]*\/plan\.md$/';
    $depth = substr_count($root, '/');
    $found = [];
    $seen = [];
    $walk = static function (string $base) use (&$walk, $pattern, $depth, &$found, &$seen): void {
        $handle = @opendir($base);

        if (false === $handle) {
            return;
        }

        $dirs = [];
        $files = [];

        while (false !== ($name = readdir($handle))) {
            if ('.' !== $name && '..' !== $name) {
                is_dir($base . '/' . $name) ? $dirs[] = $name : $files[] = $name;
            }
        }

        closedir($handle);
        // A symlink to the repo root would list each plan twice, the copy read as another ticket.
        $real = realpath($base) ?: $base;

        if (isset($seen[$real])) {
            return;
        }

        $seen[$real] = true;
        $dirs = array_diff($dirs, PRUNED);

        if (substr_count($base, '/') - $depth >= 10) {
            $dirs = [];
        }

        $path = $base . '/plan.md';

        if (in_array('plan.md', $files, true) && preg_match($pattern, $path)) {
            $found[] = $path;
        }

        foreach ($dirs as $dir) {
            $walk($base . '/' . $dir);
        }
    };
    $walk($root);

    if (count($found) > 1) {
        // Two trackers can share an id: the plan whose Branch row names this branch wins.
        $found = array_values(array_filter($found, static fn (string $p): bool => str_contains(readText($p), '`' . $branch . '`')));
    }

    // Several plans name the branch: counting on a guess would charge the wrong ticket.
    return 1 === count($found) ? $found[0] : null;
}

function currentStep(string $plan): ?string
{
    foreach (explode("\n", readText($plan)) as $line) {
        if (preg_match('/^[-*| ]*\**Current step\**[ |:]+(\d+)/u', $line, $m)) {
            return $m[1];
        }
    }

    return null;
}

function planLevel(string $plan): ?string
{
    foreach (explode("\n", readText($plan)) as $line) {
        if (preg_match('/^[-*| ]*\**Level\**[ |:]+`?(light|standard|full|complex)\b/u', $line, $m)) {
            return $m[1];
        }
    }

    return null;
}

/** @return array{list<array<string, mixed>>, int} */
function readNew(string $path, int $offset, ?float $since = null): array
{
    $entries = [];
    $lines = entries($path, $offset);

    foreach ($lines as $entry) {
        if (null === $since || (array_key_exists('timestamp', $entry) && epoch($entry['timestamp']) >= $since)) {
            $entries[] = $entry;
        }
    }

    return [$entries, $lines->getReturn()];
}

/** @return Generator<int, array<string, mixed>, mixed, int> the offset after the last complete line */
function entries(string $path, int $offset): Generator
{
    $handle = fopen($path, 'rb');
    fseek($handle, $offset);

    while (false !== ($raw = fgets($handle))) {
        // A line without its newline is still being written.
        if (!str_ends_with($raw, "\n")) {
            break;
        }

        $offset += strlen($raw);

        try {
            $entry = decodeObject($raw);
        } catch (JsonException) {
            continue;
        }

        yield slim($entry);
    }

    fclose($handle);

    return $offset;
}

/**
 * @param array<string, mixed> $entry
 *
 * @return array<string, mixed>
 */
function slim(array $entry): array
{
    // A long turn kept with its message bodies exceeds PHP's default memory_limit of 128M.
    $message = $entry['message'] ?? null;

    if (is_array($message)) {
        $kept = array_intersect_key($message, array_flip(['id', 'model', 'usage']));
        $entry['message'] = is_string($message['content'] ?? null) ? $kept + ['content' => ''] : $kept;
    }

    return array_intersect_key($entry, array_flip(['type', 'timestamp', 'isMeta', 'isSidechain', 'message']));
}

function lastPrompt(string $path): ?float
{
    $last = null;

    foreach (entries($path, 0) as $entry) {
        if (isPrompt($entry) && array_key_exists('timestamp', $entry)) {
            $last = max($last ?? -INF, epoch($entry['timestamp']));
        }
    }

    return $last;
}

/** @param array<string, mixed> $entry */
function isPrompt(array $entry): bool
{
    $message = $entry['message'] ?? null;

    return 'user' === ($entry['type'] ?? null)
        && !($entry['isMeta'] ?? false)
        && !($entry['isSidechain'] ?? false)
        && is_array($message)
        && is_string($message['content'] ?? null);
}

/**
 * @param list<array<string, mixed>> $entries
 *
 * @return array<string, array<string, mixed>>
 */
function messagesById(array $entries): array
{
    // One message spans several lines with the same usage: keep one per id.
    $messages = [];

    foreach ($entries as $e) {
        $m = $e['message'] ?? null;

        if ('assistant' === ($e['type'] ?? null) && is_array($m) && ($m['id'] ?? null) && ($m['usage'] ?? null)) {
            $messages[$m['id']] = $m;
        }
    }

    return $messages;
}

/**
 * @param array<string, array<string, mixed>> $messages
 *
 * @return array<string, int>
 */
function countTokens(array $messages): array
{
    $total = array_fill_keys(TOKENS, 0);

    foreach ($messages as $m) {
        foreach (USAGE_KEYS as $key => $field) {
            $total[$key] += ($m['usage'][$field] ?? null) ?: 0;
        }
    }

    return $total;
}

/**
 * Largest context one call read: the cost driver, since each call rereads it.
 *
 * @param array<string, array<string, mixed>> $messages
 */
function peakContext(array $messages): int
{
    $peak = 0;

    foreach ($messages as $m) {
        $read = 0;

        foreach (['input', 'cache_creation', 'cache_read'] as $key) {
            $read += ($m['usage'][USAGE_KEYS[$key]] ?? null) ?: 0;
        }

        $peak = max($peak, $read);
    }

    return $peak;
}

/** @param array<string, mixed> $message */
function modelKey(array $message): string
{
    // Fast mode bills the same model at another rate: its own row keeps one price per row.
    $model = ($message['model'] ?? null) ?: 'unknown';

    return 'fast' === ($message['usage']['speed'] ?? null) ? $model . ' fast' : $model;
}

/**
 * @param array<string, mixed> $usage
 *
 * @return array<string, int>
 */
function splitTokens(array $usage): array
{
    // No TTL split in the usage means the API default, 5 min.
    $ttl = ($usage['cache_creation'] ?? null) ?: ['ephemeral_5m_input_tokens' => $usage['cache_creation_input_tokens'] ?? null];

    return [
        'input' => ($usage['input_tokens'] ?? null) ?: 0,
        'output' => ($usage['output_tokens'] ?? null) ?: 0,
        'cache_write_5m' => ($ttl['ephemeral_5m_input_tokens'] ?? null) ?: 0,
        'cache_write_1h' => ($ttl['ephemeral_1h_input_tokens'] ?? null) ?: 0,
        'cache_read' => ($usage['cache_read_input_tokens'] ?? null) ?: 0,
    ];
}

/**
 * @param array<string, array<string, mixed>> $messages
 *
 * @return array<string, array<string, int>>
 */
function countByModel(array $messages): array
{
    $models = [];

    foreach ($messages as $m) {
        $key = modelKey($m);
        $models[$key] ??= array_fill_keys(['calls', ...MODEL_TOKENS], 0);
        ++$models[$key]['calls'];

        foreach (splitTokens($m['usage']) as $token => $n) {
            $models[$key][$token] += $n;
        }
    }

    return $models;
}

/**
 * Time the model ran: from each prompt to the last message before the next one.
 *
 * @param list<array<string, mixed>> $entries
 *
 * @return array{float, ?float}
 */
function modelSeconds(array $entries, ?float $start): array
{
    $seconds = 0.0;
    $begin = $start;
    $last = null;

    foreach ($entries as $e) {
        if (!in_array($e['type'] ?? null, ['user', 'assistant'], true) || !array_key_exists('timestamp', $e)) {
            continue;
        }

        $t = epoch($e['timestamp']);

        if (isPrompt($e)) {
            if (null !== $begin && null !== $last) {
                $seconds += $last - $begin;
            }

            $begin = $t;
            $last = $t;

            continue;
        }

        $begin ??= $t;
        $last = $t;
    }

    if (null !== $begin && null !== $last) {
        $seconds += $last - $begin;
    }

    return [$seconds, $last];
}

/** @param list<array<string, mixed>> $entries */
function firstPrompt(array $entries): ?float
{
    foreach ($entries as $e) {
        if (isPrompt($e) && array_key_exists('timestamp', $e)) {
            return epoch($e['timestamp']);
        }
    }

    return null;
}

/** @return array<string, mixed> */
function load(string $path): array
{
    $text = @file_get_contents($path);

    try {
        return false === $text ? ['steps' => [], 'cursor' => []] : decodeObject($text);
    } catch (JsonException) {
        return ['steps' => [], 'cursor' => []];
    }
}

function write(string $path, string $text): void
{
    $tmp = $path . '.tmp';
    file_put_contents($tmp, $text);
    rename($tmp, $path);
}

function fmtTime(int|float $seconds): string
{
    $seconds = (int) pyRound($seconds, 0);
    $hours = (int) floor($seconds / 3600);
    $minutes = intdiv($seconds - $hours * 3600, 60);

    if ($hours) {
        return sprintf('%d h %02d', $hours, $minutes);
    }

    return $minutes ? $minutes . ' min' : $seconds . ' s';
}

function fmtCount(int|float $n): string
{
    if ($n >= 1_000_000) {
        return sprintf('%.1f M', $n / 1_000_000);
    }

    if ($n >= 10_000) {
        return sprintf('%.0f k', $n / 1000);
    }

    return number_format($n, 0, '', ' ');
}

/** @param array<array-key, array<string, mixed>> $steps */
function render(array $steps, ?string $level = null): string
{
    $head = $level ? 'Level: ' . $level . "\n\n" : '';

    return $head . renderSteps($steps) . "\n" . renderModels($steps);
}

/** @param array<array-key, array<string, mixed>> $steps */
function renderSteps(array $steps): string
{
    $columns = ['model_s', 'session_s', 'calls', 'peak', ...TOKENS, 'total'];
    $header = ['Step', 'Model', 'Session', 'Calls', 'Peak context', 'Input', 'Output', 'Cache write', 'Cache read', 'Total'];
    $rows = [];
    $keys = array_keys($steps);
    usort($keys, static fn (int|string $a, int|string $b): int => (int) $a <=> (int) $b);

    foreach ($keys as $key) {
        $number = (int) $key;
        $name = $number >= 1 && $number <= count(STEP_NAMES) ? STEP_NAMES[$number - 1] : '';
        $rows[] = [trim($key . ' ' . $name), ...cells($steps[$key], $columns)];
    }

    $sums = [];

    foreach ($columns as $c) {
        $known = array_column($steps, $c);
        $sums[$c] = $known ? ('peak' === $c ? max($known) : pySum($known)) : null;
    }

    $rows[] = ['**Total**', ...cells($sums, $columns)];

    return table($header, $rows);
}

/** @param array<array-key, array<string, mixed>> $steps */
function renderModels(array $steps): string
{
    $columns = ['calls', ...MODEL_TOKENS, 'total'];
    $header = ['Model ID', 'Calls', 'Input', 'Output', 'Cache write 5 min', 'Cache write 1 h', 'Cache read', 'Total'];
    $models = [];

    foreach ($steps as $step) {
        foreach ($step['models'] ?? [] as $name => $counts) {
            $models[$name] ??= array_fill_keys(array_keys($counts), 0);

            foreach ($counts as $key => $n) {
                $models[$name][$key] += $n;
            }
        }
    }

    foreach ($models as $name => $row) {
        $models[$name]['total'] = array_sum(array_map(static fn (string $k): int|float => $row[$k], MODEL_TOKENS));
    }

    // Steps recorded before the model split: the rest keeps both tables at the same total.
    $total = [];

    foreach ($columns as $k) {
        $total[$k] = array_sum(array_column($models, $k));
    }

    $rest = [];

    foreach (['calls', 'input', 'output', 'cache_read', 'total'] as $k) {
        $rest[$k] = array_sum(array_map(static fn (array $s): int|float => $s[$k] ?? 0, $steps)) - $total[$k];
    }

    $names = array_keys($models);
    usort($names, static fn (int|string $a, int|string $b): int => $models[$b]['total'] <=> $models[$a]['total']);
    $rows = array_map(static fn (int|string $name): array => [(string) $name, ...cells($models[$name], $columns)], $names);

    if ($rest['total']) {
        $rows[] = ['Unsplit', ...cells($rest, $columns)];
        $sum = [];

        foreach ($rest as $k => $n) {
            $sum[$k] = $total[$k] + $n;
        }

        $total = $sum;
    }

    $rows[] = ['**Total**', ...cells($total, $columns)];

    return table($header, $rows);
}

/**
 * @param list<string>       $header
 * @param list<list<string>> $rows
 */
function table(array $header, array $rows): string
{
    $widths = [];

    foreach ($header as $i => $_) {
        $widths[] = max(array_map(static fn (array $row): int => mb_strlen($row[$i]), [$header, ...$rows]));
    }

    $line = static fn (array $row): string => '| ' . implode(' | ', array_map(
        static fn (string $c, int $w): string => $c . str_repeat(' ', max(0, $w - mb_strlen($c))),
        $row,
        $widths,
    )) . ' |';
    $divider = '|' . implode('|', array_map(static fn (int $w): string => str_repeat('-', $w + 2), $widths)) . '|';

    return implode("\n", [$line($header), $divider, ...array_map($line, $rows)]) . "\n";
}

/**
 * @param array<string, mixed> $values
 * @param list<string>         $columns
 *
 * @return list<string>
 */
function cells(array $values, array $columns): array
{
    // `-` marks a metric the step was recorded without, such as calls before they were tracked.
    return array_map(
        static fn (string $c): string => match (true) {
            null === ($values[$c] ?? null) => '-',
            str_ends_with($c, '_s') => fmtTime($values[$c]),
            default => fmtCount($values[$c]),
        },
        $columns,
    );
}

// Half to even on the exact binary value, as Python's round(): PHP's round() differs on ties.
function pyRound(int|float $value, int $digits): float
{
    return (float) sprintf('%.' . $digits . 'f', $value);
}

// Neumaier-compensated as Python's sum(), so a total on an x.5 s edge rounds the same way.
function pySum(array $values): int|float
{
    $sum = 0;
    $low = 0.0;

    foreach ($values as $x) {
        if (is_int($sum)) {
            $sum += $x;

            continue;
        }

        $t = $sum + $x;
        $low += abs($sum) >= abs($x) ? ($sum - $t) + $x : ($x - $t) + $sum;
        $sum = $t;
    }

    return is_float($sum) && $low && is_finite($low) ? $sum + $low : $sum;
}

function readText(string $path): string
{
    $text = file_get_contents($path);

    if (!mb_check_encoding($text, 'UTF-8')) {
        throw new UnexpectedValueException($path . ' is not valid UTF-8');
    }

    return str_replace(["\r\n", "\r"], "\n", $text);
}

/** @return array<string, mixed> */
function decodeObject(string $json): array
{
    $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

    if (!is_array($value) || !str_starts_with(ltrim($json), '{')) {
        throw new UnexpectedValueException('not a JSON object');
    }

    return $value;
}

// Layout of Python's json.dumps(indent=2), so a state.json it wrote keeps its format.
function encode(mixed $value, string $indent = ''): string
{
    if (!is_array($value)) {
        // Python also escapes DEL.
        return str_replace("\x7f", '\u007f', json_encode($value, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
    }

    if ([] === $value) {
        return '{}';
    }

    $items = [];

    foreach ($value as $key => $item) {
        $items[] = $indent . '  ' . encode((string) $key) . ': ' . encode($item, $indent . '  ');
    }

    return "{\n" . implode(",\n", $items) . "\n" . $indent . '}';
}

/** @param list<string> $command */
function git(array $command): string
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);

    if (false === $process) {
        throw new RuntimeException('git did not start');
    }

    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($process);

    return trim($output);
}

function main(): void
{
    $event = decodeObject(stream_get_contents(STDIN));
    $transcript = $event['transcript_path'] ?? null;
    $session = $event['session_id'] ?? null;
    $cwd = ($event['cwd'] ?? null) ?: getcwd();

    if (!$transcript || !$session || !is_file($transcript)) {
        return;
    }

    $branch = git(['git', '-C', $cwd, '--no-optional-locks', 'branch', '--show-current']);
    $root = git(['git', '-C', $cwd, 'rev-parse', '--show-toplevel']);

    if (!preg_match('/^[^\/]+\/((?:[A-Za-z][A-Za-z0-9_]*-?)?[0-9]+)-/', $branch, $m) || '' === $root) {
        return;
    }

    $plan = findPlan($root, $m[1], $branch);
    $step = null !== $plan ? currentStep($plan) : null;

    if (null === $step) {
        return;
    }

    $folder = dirname($plan) . '/metrics';

    if (!is_dir($folder)) {
        mkdir($folder, 0777, true);
    }

    $state = $folder . '/state.json';
    $data = load($state);
    $data['cursor'] ??= [];
    // A session's first pass counts only the current turn: earlier steps were not measured.
    $fresh = !array_key_exists($session, $data['cursor']);
    $cursor = $data['cursor'][$session] ?? ['files' => [], 'last_stop' => null];
    $since = $fresh ? lastPrompt($transcript) : null;
    [$mainEntries, $cursor['files'][$transcript]] = readNew($transcript, $cursor['files'][$transcript] ?? 0, $since);
    $subEntries = [];
    $subs = glob(substr($transcript, 0, -strlen('.jsonl')) . '/subagents/agent-*.jsonl') ?: [];
    sort($subs, SORT_STRING);

    foreach ($subs as $sub) {
        [$new, $cursor['files'][$sub]] = readNew($sub, $cursor['files'][$sub] ?? 0, $since);
        $subEntries = [...$subEntries, ...$new];
    }

    if (!$mainEntries && !$subEntries) {
        return;
    }

    [$modelS, $end] = modelSeconds($mainEntries, $cursor['last_stop']);

    if (null === $end) {
        return;
    }

    // A session's first stop counts from its first prompt, so the pauses between sessions stay out.
    $start = $cursor['last_stop'] ?? firstPrompt($mainEntries);
    $sessionS = null !== $start ? $end - $start : 0.0;
    $cursor['last_stop'] = $end;
    $data['cursor'][$session] = $cursor;

    $data['steps'] ??= [];
    $entry = $data['steps'][$step] ?? array_fill_keys(['model_s', 'session_s', ...TOKENS, 'total'], 0);
    $mainMessages = messagesById($mainEntries);
    $messages = array_replace(messagesById($subEntries), $mainMessages);
    $tokens = countTokens($messages);
    $entry['calls'] = ($entry['calls'] ?? 0) + count($messages);
    $entry['peak'] = max($entry['peak'] ?? 0, peakContext($mainMessages));

    foreach (countByModel($messages) as $name => $counts) {
        $entry['models'][$name] ??= array_fill_keys(array_keys($counts), 0);

        foreach ($counts as $key => $n) {
            $entry['models'][$name][$key] += $n;
        }
    }

    $entry['model_s'] = pyRound($entry['model_s'] + $modelS, 1);
    $entry['session_s'] = pyRound($entry['session_s'] + $sessionS, 1);

    foreach (TOKENS as $key) {
        $entry[$key] += $tokens[$key];
    }

    $entry['total'] = array_sum(array_map(static fn (string $key): int|float => $entry[$key], TOKENS));
    $level = planLevel($plan);
    $data['steps'][$step] = $entry;

    if (null !== $level) {
        // A level can change mid-ticket: each step keeps the one it ran at.
        $data['level'] = $level;
        $data['steps'][$step]['level'] = $level;
    }

    write($state, encode($data) . "\n");
    write($folder . '/summary.md', render($data['steps'], $data['level'] ?? null));
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    // A deprecation must not stop the hook on a newer PHP, and @ marks an expected failure.
    if ($severity & (E_DEPRECATED | E_USER_DEPRECATED) || !(error_reporting() & $severity)) {
        return true;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    main();
} catch (Throwable) {
}

exit(0);

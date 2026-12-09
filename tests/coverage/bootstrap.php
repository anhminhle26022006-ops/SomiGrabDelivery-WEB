<?php
declare(strict_types=1);

if (!function_exists('xdebug_start_code_coverage')) {
    return;
}

$coverageDirectory = getenv('SOMI_COVERAGE_DIR');
$repositoryRoot = realpath(dirname(__DIR__, 2));
if (!is_string($coverageDirectory) || $coverageDirectory === '' || $repositoryRoot === false || !is_dir($coverageDirectory)) {
    return;
}

xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
register_shutdown_function(static function () use ($coverageDirectory, $repositoryRoot): void {
    $coverage = xdebug_get_code_coverage();
    $files = [];
    foreach ($coverage as $path => $lines) {
        if (!is_string($path) || !is_array($lines)) {
            continue;
        }
        $absolute = realpath($path);
        if ($absolute === false || !str_ends_with(strtolower($absolute), '.php')) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($absolute, strlen($repositoryRoot) + 1));
        if (!str_starts_with($relative, 'app/') && !str_starts_with($relative, 'public/') && !str_starts_with($relative, 'bin/')) {
            continue;
        }
        $executableLines = [];
        foreach ($lines as $line => $hits) {
            if (is_numeric($line) && (int) $line > 0 && is_int($hits) && $hits !== -2) {
                $executableLines[(string) (int) $line] = max(0, $hits);
            }
        }
        if ($executableLines !== []) {
            $files[$relative] = $executableLines;
        }
    }
    if ($files === []) {
        return;
    }
    $record = json_encode($files, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $name = sprintf('%d-%s.json', getmypid(), bin2hex(random_bytes(6)));
    $target = $coverageDirectory . DIRECTORY_SEPARATOR . $name;
    $temporary = $target . '.tmp-' . bin2hex(random_bytes(4));
    $written = file_put_contents($temporary, $record, LOCK_EX);
    if ($written !== strlen($record) || !rename($temporary, $target)) {
        @unlink($temporary);
        error_log('[SOMI Coverage] Could not persist an atomic coverage record.');
    }
});

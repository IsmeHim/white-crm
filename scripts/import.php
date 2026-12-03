<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

use CRM\Store;
use CRM\Importer;

$args = array_slice($argv, 1);
$mode = 'upsert';
$tag  = '';
$paths = [];

foreach ($args as $arg) {
    if (str_starts_with($arg, '--mode=')) {
        $mode = substr($arg, 7);
    } elseif (str_starts_with($arg, '--tag=')) {
        $tag = substr($arg, 6);
    } else {
        $paths[] = $arg;
    }
}

if (!$paths) {
    fwrite(STDERR, "Usage: php scripts/import.php <file1.json|folder> [file2.json ...] [--mode=upsert|skip_existing] [--tag=ระบบเก่า]\n");
    exit(1);
}

$files = [];
foreach ($paths as $p) {
    if (is_dir($p)) {
        foreach (new FilesystemIterator($p, FilesystemIterator::SKIP_DOTS) as $f) {
            if ($f->isFile() && preg_match('/\.(zip|json|jsonl|ndjson|txt|csv|tsv)$/i', $f->getFilename())) {
                $files[] = $f->getPathname();
            }
        }
    } elseif (is_file($p)) {
        $files[] = $p;
    } else {
        foreach (glob($p) ?: [] as $matched) {
            if (is_file($matched)) $files[] = $matched;
        }
    }
}

if (!$files) {
    fwrite(STDERR, "No valid files found to import.\n");
    exit(1);
}

@ini_set('memory_limit', '1024M');
@set_time_limit(300);

$store = new Store();
$totCreated = 0;
$totUpdated = 0;
$totSkippedDup = 0;
$totSkippedEmpty = 0;

foreach ($files as $file) {
    $raw = file_get_contents($file);
    if ($raw === false) continue;
    $items = Importer::parseRaw($raw);
    if (!$items) continue;
    $st = Importer::importContacts($store, $items, 'cli_import', $mode, 'donor', $tag);
    $totCreated += $st['created'];
    $totUpdated += $st['updated'];
    $totSkippedDup += $st['skipped_duplicate'];
    $totSkippedEmpty += $st['skipped_empty'];
    echo sprintf(" - %s: +%d new, %d updated, %d dup\n", basename($file), $st['created'], $st['updated'], $st['skipped_duplicate']);
}

echo sprintf(
    "Done (%d files)! Created: %d | Updated: %d | Skipped Duplicate: %d | Skipped Empty: %d\n",
    count($files),
    $totCreated,
    $totUpdated,
    $totSkippedDup,
    $totSkippedEmpty
);

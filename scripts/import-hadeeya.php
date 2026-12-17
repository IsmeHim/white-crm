<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

use CRM\Store;
use CRM\Importer;

$args = array_slice($argv, 1);
$skipDeleted = true;
$importStock = true;
$resetStock  = true;
$paths = [];

foreach ($args as $arg) {
    if ($arg === '--include-deleted') {
        $skipDeleted = false;
    } elseif ($arg === '--no-stock') {
        $importStock = false;
    } elseif ($arg === '--keep-stock') {
        $resetStock = false;
    } else {
        $paths[] = $arg;
    }
}

if (!$paths) {
    fwrite(STDERR, "Usage: php scripts/import-hadeeya.php <folder-or-json-files...> [--include-deleted] [--no-stock] [--keep-stock]\n");
    exit(1);
}

$files = [];
foreach ($paths as $p) {
    if (is_dir($p)) {
        foreach (new FilesystemIterator($p, FilesystemIterator::SKIP_DOTS) as $f) {
            if ($f->isFile() && preg_match('/\.json$/i', $f->getFilename())) {
                $files[] = $f->getPathname();
            }
        }
    } elseif (is_file($p)) {
        $files[] = $p;
    } else {
        foreach (glob($p) ?: [] as $matched) {
            if (is_file($matched)) {
                $files[] = $matched;
            }
        }
    }
}

if (!$files) {
    fwrite(STDERR, "No JSON files found at the specified path(s).\n");
    exit(1);
}

echo sprintf("Importing Hadeeya V2 data from %d JSON file(s)...\n", count($files));
$t0 = microtime(true);

$store = new Store();
$stats = Importer::importHadeeyaFiles($store, $files, 'cli_hadeeya_import', [
    'skip_deleted' => $skipDeleted,
    'import_stock' => $importStock,
    'reset_stock'  => $resetStock,
]);

$elapsed = microtime(true) - $t0;
echo sprintf("Completed in %.2f seconds!\n", $elapsed);
echo sprintf(" - Categories upserted : %s\n", number_format($stats['categories_upserted']));
echo sprintf(" - Campaigns           : +%s created, %s updated\n", number_format($stats['campaigns_created']), number_format($stats['campaigns_updated']));
echo sprintf(" - Hadeeya items       : +%s created, %s updated (skipped deleted: %s)\n", number_format($stats['hadeeya_created']), number_format($stats['hadeeya_updated']), number_format($stats['hadeeya_skipped_deleted']));
echo sprintf(" - Stock lots          : +%s created, %s updated (%s positive lots = %s pcs, %s negative clamped to 0)\n",
    number_format($stats['stock_lots_created']),
    number_format($stats['stock_lots_updated']),
    number_format($stats['stock_positive_lots']),
    number_format($stats['stock_total_pieces']),
    number_format($stats['stock_clamped_negative'])
);
echo sprintf(" - Inventory moves     : %s upserted\n", number_format($stats['inventory_moves_upserted'] ?? 0));
echo sprintf(" - Receivers upserted  : %s\n", number_format($stats['receivers_upserted']));
echo sprintf(" - New contacts linked : +%s\n", number_format($stats['contacts_created']));
echo sprintf(" - Donations           : +%s created, %s updated\n", number_format($stats['donations_created']), number_format($stats['donations_updated']));

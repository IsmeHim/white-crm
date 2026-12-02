<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

use CRM\Store;
use CRM\Importer;

$isDaemon = in_array('--daemon', $argv, true) || in_array('-d', $argv, true);
$interval = 10;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--interval=')) {
        $interval = max(2, min(3600, (int)substr($arg, 11)));
    }
}

$store = new Store();
$st0 = Importer::getWatchStatus($store);
echo "Auto-Watch Folder: {$st0['inbox_path']}\n";
echo "Processed Archive: {$st0['done_path']}\n";

do {
    $res = Importer::scanWatchFolder($store, 'cli_watcher', !$isDaemon);
    if (!empty($res['results'])) {
        foreach ($res['results'] as $r) {
            if ($r['status'] === 'success') {
                echo sprintf(
                    "[%s] OK %s -> +%d new, %d updated, %d dup (moved to done/%s)\n",
                    date('H:i:s'),
                    $r['filename'],
                    $r['created'],
                    $r['updated'],
                    $r['skipped_duplicate'],
                    $r['archived_as']
                );
            } else {
                echo sprintf(
                    "[%s] FAILED %s -> %s\n",
                    date('H:i:s'),
                    $r['filename'],
                    $r['error']
                );
            }
        }
    } elseif (!$isDaemon) {
        echo "No pending files in inbox.\n";
    }

    if ($isDaemon) {
        sleep($interval);
    }
} while ($isDaemon);

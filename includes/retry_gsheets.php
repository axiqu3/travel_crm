<?php
/**
 * CLI / Cron retry runner for unsynced Google Sheets sales.
 * Usage: php C:\xampp\htdocs\travel_crm\includes\retry_gsheets.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/db.php';

$config = gsheets_get_config($db);
if (!$config['enabled']) {
    echo "Google Sheets sync is disabled.\n";
    exit(0);
}

$summary = gsheets_retry_unsynced($db, 100);
echo "Attempted: {$summary['attempted']}, Synced: {$summary['synced']}, Failed: {$summary['failed']}\n";
foreach ($summary['errors'] as $err) {
    echo " - $err\n";
}

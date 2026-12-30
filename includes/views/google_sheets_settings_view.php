<?php
/**
 * Shared Google Sheets Settings & Sync Retry view.
 * Expects $db and $td_is_admin (bool) to be defined by the caller.
 */

$td_is_admin = !empty($td_is_admin);
if (!$td_is_admin || ($_SESSION['user_role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}
$current_user_name = $_SESSION['user_name'] ?? '';
$scope_user = null;

$flash_message = '';
$flash_type = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (isset($_POST['save_gsheets_settings'])) {
        $enabled = isset($_POST['gsheets_enabled']);
        $spreadsheet_input = trim((string) ($_POST['gsheets_spreadsheet_id'] ?? ''));
        $sheet_name = trim((string) ($_POST['gsheets_sheet_name'] ?? 'Sheet1'));

        $json_content = trim((string) ($_POST['service_account_json'] ?? ''));
        if (isset($_FILES['service_account_file']) && $_FILES['service_account_file']['error'] === UPLOAD_ERR_OK) {
            $uploaded = file_get_contents($_FILES['service_account_file']['tmp_name']);
            if ($uploaded !== false && trim($uploaded) !== '') {
                $json_content = trim($uploaded);
            }
        }

        $res = gsheets_save_config($db, $enabled, $spreadsheet_input, $sheet_name, $json_content);
        if (!empty($res['ok']) && isset($_POST['client_sheets']) && is_array($_POST['client_sheets'])) {
            $cres = gsheets_save_client_configs($db, $_POST['client_sheets']);
            if (empty($cres['ok'])) {
                $res = $cres;
            }
        }
        if (!empty($res['ok'])) {
            $flash_message = 'Google Sheets settings saved.';
            $flash_type = 'success';
        } else {
            $flash_message = $res['error'] ?? 'Failed to save Google Sheets settings.';
            $flash_type = 'error';
        }
    } elseif (isset($_POST['test_client_sheet'])) {
        $test_cid = (int) $_POST['test_client_sheet'];
        $posted_client = $_POST['client_sheets'][$test_cid] ?? null;
        if (is_array($posted_client)) {
            $save_one = gsheets_save_client_configs($db, [$test_cid => $posted_client]);
            if (empty($save_one['ok'])) {
                $flash_message = $save_one['error'] ?? 'Invalid client Spreadsheet ID.';
                $flash_type = 'error';
            }
        }
        if ($flash_type !== 'error') {
            $client_rows = gsheets_get_client_configs($db);
            $target_client = null;
            foreach ($client_rows as $cr) {
                if ((int) $cr['client_id'] === $test_cid) {
                    $target_client = $cr;
                    break;
                }
            }
            if (!$target_client || $target_client['spreadsheet_id'] === '') {
                $flash_message = 'Please enter a Spreadsheet ID or URL for this client first.';
                $flash_type = 'error';
            } else {
                $test = gsheets_test_connection($db, $target_client['spreadsheet_id'], $target_client['sheet_name']);
                if (!empty($test['ok'])) {
                    $flash_message = 'Connected "' . $target_client['name'] . '" to "' . $test['title'] . '" (tab: ' . $test['sheet_name'] . '). Header row verified.';
                    $flash_type = 'success';
                } else {
                    $flash_message = 'Connection failed for ' . $target_client['name'] . ': ' . ($test['error'] ?? 'Unknown error');
                    $flash_type = 'error';
                }
            }
        }
    } elseif (isset($_POST['test_gsheets_connection'])) {
        $test = gsheets_test_connection($db);
        if (!empty($test['ok'])) {
            $flash_message = 'Connected to "' . $test['title'] . '" (tab: ' . $test['sheet_name'] . '). Header row verified.';
            $flash_type = 'success';
        } else {
            $flash_message = 'Connection failed: ' . ($test['error'] ?? 'Unknown error');
            $flash_type = 'error';
        }
    } elseif (isset($_POST['retry_unsynced'])) {
        $summary = gsheets_retry_unsynced($db, 100, $scope_user);
        $flash_message = "Retry complete: {$summary['attempted']} attempted, {$summary['synced']} synced, {$summary['failed']} failed.";
        $flash_type = ($summary['failed'] > 0 && $summary['synced'] === 0) ? 'error' : 'success';
    } elseif (isset($_POST['retry_single'])) {
        $bid = (int) $_POST['retry_single'];
        $res = gsheets_sync_booking($db, $bid);
        if (!empty($res['ok'])) {
            $flash_message = "Booking #$bid synced to Google Sheets.";
            $flash_type = 'success';
        } else {
            $flash_message = "Booking #$bid retry failed: " . ($res['error'] ?? 'Unknown error');
            $flash_type = 'error';
        }
    }
}

$config = gsheets_get_config($db);
$client_sheet_configs = gsheets_get_client_configs($db);
$unsynced_where = ["gsheets_sync_status IN ('pending', 'failed')", "(gsheets_row_range IS NULL OR gsheets_row_range = '')"];
if ($scope_user !== null && $scope_user !== '') {
    $safe_user = mysqli_real_escape_string($db, $scope_user);
    $unsynced_where[] = "(assigned_user = '$safe_user' OR created_by = '$safe_user')";
}
$unsynced_res = mysqli_query($db, "SELECT * FROM bookings WHERE " . implode(' AND ', $unsynced_where) . " ORDER BY id DESC LIMIT 50");
$unsynced_count = gsheets_count_unsynced($db, $scope_user);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Google Sheets Sync | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=td3">
    <script src="../../assets/js/sidebar.js" defer></script>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<div class="main">
    <div class="td-page-header">
        <h1 class="td-page-title">Google Sheets Sync</h1>
        <div class="d-flex gap-2">
            <a href="../bookings/list.php" class="td-btn-outline">Back to Entries</a>
        </div>
    </div>

    <?php if ($flash_message !== ''): ?>
        <div class="td-alert <?= htmlspecialchars($flash_type) ?>"><?= htmlspecialchars($flash_message) ?></div>
    <?php endif; ?>

    <?php if (!$config['credentials_configured']): ?>
        <div class="td-card" style="border-color:#fde68a;background:#fffbeb;">
            <h2 class="td-card-title" style="color:#92400e;margin-bottom:8px;">Setup Required: Upload Google Service Account JSON Key</h2>
            <ol style="margin:0 0 0 18px;color:#78350f;font-size:13px;line-height:1.65;">
                <li>Open <a href="https://console.cloud.google.com/apis/library/sheets.googleapis.com" target="_blank" rel="noopener" style="color:#1d4ed8;font-weight:600;">Google Cloud Console &rarr; Google Sheets API</a> and click <strong>Enable</strong>.</li>
                <li>Go to <strong>Credentials &rarr; Create Credentials &rarr; Service Account</strong>, then open the service account &rarr; <strong>Keys &rarr; Add Key &rarr; Create new key &rarr; JSON</strong> to download the <code>.json</code> file.</li>
                <li>Upload (or paste) that <code>.json</code> file below and click <strong>Save settings</strong>.</li>
                <li>In your Google Sheet, click <strong>Share</strong> (top right), paste the <code>client_email</code> shown under Service Account Status, set role to <strong>Editor</strong>, and send. Then click <strong>Test connection</strong> and <strong>Retry unsynced</strong>.</li>
            </ol>
        </div>
    <?php endif; ?>

    <div class="td-card">
        <h2 class="td-card-title">Connection Settings</h2>
        <form method="POST" action="" enctype="multipart/form-data">
            <div style="margin-bottom: 16px;">
                <label style="display: inline-flex; align-items: center; gap: 10px; font-size: 14px; font-weight: 600; color: #0d283f; cursor: pointer;">
                    <input type="checkbox" name="gsheets_enabled" value="1" <?= $config['enabled'] ? 'checked' : '' ?> style="width: 18px; height: 18px;">
                    Enable automatic Google Sheets synchronization for new sales
                </label>
            </div>

            <div class="td-filter-row">
                <div class="td-field" style="flex: 2 1 320px;">
                    <label for="gsheetsSpreadsheetId">Default / Fallback Spreadsheet ID or URL (used when a client has no separate sheet)</label>
                    <input type="text" id="gsheetsSpreadsheetId" name="gsheets_spreadsheet_id" value="<?= htmlspecialchars($config['spreadsheet_id']) ?>" placeholder="Paste Spreadsheet ID or https://docs.google.com/spreadsheets/d/...">
                </div>
                <div class="td-field" style="flex: 1 1 180px;">
                    <label for="gsheetsSheetName">Default Sheet / Tab Name</label>
                    <input type="text" id="gsheetsSheetName" name="gsheets_sheet_name" value="<?= htmlspecialchars($config['sheet_name']) ?>" placeholder="Sheet1">
                </div>
            </div>

            <div style="margin: 18px 0; border-top: 1px solid #e5eeec; padding-top: 16px;">
                <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:10px;">
                    <h3 style="margin:0;font-size:15px;font-weight:700;color:#0d283f;">Client-wise Separate Google Sheets</h3>
                    <span style="font-size:12.5px;color:#5e7275;">Set a separate Google Sheet URL/ID for each client (e.g. AZIZIYA, ADNAN). Share each sheet with the Service Account email as Editor.</span>
                </div>
                <div class="td-table-wrap">
                    <table class="td-table">
                        <thead>
                            <tr>
                                <th style="width:200px;">Client</th>
                                <th>Google Sheet URL or Spreadsheet ID</th>
                                <th style="width:170px;">Tab Name</th>
                                <th style="width:90px;">Test</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($client_sheet_configs)): ?>
                                <?php foreach ($client_sheet_configs as $cc): ?>
                                    <?php $cid = (int) $cc['client_id']; ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($cc['name']) ?></strong>
                                            <?php if ($cc['status'] !== 'Active'): ?>
                                                <span style="font-size:11px;color:#94a3b8;">(<?= htmlspecialchars($cc['status']) ?>)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <input type="text"
                                                   name="client_sheets[<?= $cid ?>][spreadsheet_id]"
                                                   value="<?= htmlspecialchars($cc['spreadsheet_id']) ?>"
                                                   placeholder="Paste <?= htmlspecialchars($cc['name']) ?>'s Google Sheet URL or ID"
                                                   style="width:100%;">
                                        </td>
                                        <td>
                                            <input type="text"
                                                   name="client_sheets[<?= $cid ?>][sheet_name]"
                                                   value="<?= htmlspecialchars($cc['sheet_name']) ?>"
                                                   placeholder="Sheet1"
                                                   style="width:100%;">
                                        </td>
                                        <td>
                                            <button type="submit" name="test_client_sheet" value="<?= $cid ?>" class="td-btn-outline" style="padding:6px 12px;font-size:12.5px;">Test</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="4" style="text-align:center;color:#64748b;">No clients found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="td-filter-row">
                <div class="td-field">
                    <label>Service Account Status</label>
                    <div style="display:flex;align-items:center;gap:10px;min-height:42px;padding:0 14px;border:1px solid #d5e0dd;border-radius:10px;background:#f8fbfa;">
                        <span class="td-status-pill <?= $config['credentials_configured'] ? 'invoiced' : 'pending' ?>">
                            <?= $config['credentials_configured'] ? 'Configured' : 'Not configured' ?>
                        </span>
                        <span style="font-size:13px;color:#3e5457;word-break:break-all;">
                            <?= $config['service_account_email'] !== '' ? htmlspecialchars($config['service_account_email']) : 'Upload or paste Service Account JSON below' ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="td-filter-row">
                <div class="td-field">
                    <label for="serviceAccountFile">Upload Service Account JSON Key File (stored securely server-side)</label>
                    <input type="file" id="serviceAccountFile" name="service_account_file" accept=".json,application/json" style="padding-top: 9px;">
                </div>
            </div>

            <div class="td-field" style="margin-bottom: 18px;">
                <label for="serviceAccountJson">Or Paste Service Account JSON Key (leave blank to keep existing credentials)</label>
                <textarea id="serviceAccountJson" name="service_account_json" rows="4" placeholder='{"type": "service_account", "client_email": "...", "private_key": "..."}' style="width:100%;padding:12px 14px;border:1px solid #d5e0dd;border-radius:10px;font-family:monospace;font-size:12.5px;"></textarea>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button type="submit" name="save_gsheets_settings" value="1" class="td-btn-primary">Save settings</button>
                <button type="submit" name="test_gsheets_connection" value="1" class="td-btn-outline">Test connection</button>
                <?php if ($unsynced_count > 0): ?>
                    <button type="submit" name="retry_unsynced" value="1" class="td-btn-outline">Retry unsynced (<?= (int) $unsynced_count ?>)</button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="td-card">
        <div class="td-actions-bar">
            <h2 class="td-card-title" style="margin:0;">Unsynced / Failed Sales Queue (<?= (int) $unsynced_count ?>)</h2>
            <span style="font-size:12.5px;color:#5e7275;">Each client syncs to its configured separate Google Sheet (or falls back to the default spreadsheet tab if not set).</span>
        </div>
        <div class="td-table-wrap">
            <table class="td-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Sale Date</th>
                        <th>Service</th>
                        <th>Passenger</th>
                        <th>Reference</th>
                        <th class="num">Price</th>
                        <th>Sync Status</th>
                        <th>Retries</th>
                        <th>Last Error</th>
                        <th style="width: 90px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($unsynced_res && mysqli_num_rows($unsynced_res) > 0): ?>
                        <?php while ($row = mysqli_fetch_assoc($unsynced_res)): ?>
                            <?php $st = $row['gsheets_sync_status'] ?? 'pending'; ?>
                            <tr>
                                <td>#<?= (int) $row['id'] ?></td>
                                <td><?= td_format_date($row['booking_date']) ?></td>
                                <td><?= htmlspecialchars(td_booking_service_label($row['service_type'] ?? '')) ?></td>
                                <td><?= htmlspecialchars($row['passenger_name'] ?: '-') ?></td>
                                <td><?= htmlspecialchars(td_booking_reference($row)) ?></td>
                                <td class="num"><?= td_format_money($row['selling_cost'] ?? 0, 2, false) ?></td>
                                <td>
                                    <span class="td-status-pill <?= $st === 'failed' ? 'cancelled' : 'pending' ?>">
                                        <?= htmlspecialchars(ucfirst($st)) ?>
                                    </span>
                                </td>
                                <td><?= (int) ($row['gsheets_retry_count'] ?? 0) ?></td>
                                <td style="font-size:12px;color:#991b1b;max-width:260px;word-break:break-word;">
                                    <?= htmlspecialchars($row['gsheets_last_error'] ?: '-') ?>
                                </td>
                                <td>
                                    <form method="POST" action="" style="display:inline;">
                                        <button type="submit" name="retry_single" value="<?= (int) $row['id'] ?>" class="td-btn-outline" style="height:30px;padding:0 10px;font-size:12px;">Retry</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="10" style="text-align:center;color:#5e7275;padding:28px 12px;">
                                All sales are synced to Google Sheets.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>

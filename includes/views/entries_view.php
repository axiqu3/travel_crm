<?php
/**
 * Shared Entries (Bookings list) view for both admin and staff portals.
 * Expects $db and $td_is_admin (bool) to be defined by the caller.
 */

$td_is_admin = !empty($td_is_admin);
$td_is_aziziya = function_exists('td_is_aziziya_user') && td_is_aziziya_user();
$current_user_name = $_SESSION['user_name'] ?? '';
$scope_user = td_get_scope_context($db, $td_is_admin);
$can_filter_staff = ($td_is_admin || ($scope_user['mode'] ?? '') === 'client');

$flash_message = '';
$flash_type = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (isset($_POST['mark_invoiced'])) {
        $selected_ids = $_POST['selected_ids'] ?? [];
        $updated = td_mark_bookings_invoiced($db, $selected_ids, $current_user_name, $scope_user);

        $qs = $_GET;
        if ($updated > 0) {
            $qs['invoiced'] = $updated;
        } else {
            $qs['no_selection'] = 1;
        }
        header('Location: list.php?' . http_build_query($qs));
        exit;
    }

    if ($td_is_admin && isset($_POST['retry_one_gsheets'])) {
        $retry_id = (int) $_POST['retry_one_gsheets'];
        $res = gsheets_sync_booking($db, $retry_id);
        $qs = $_GET;
        $qs['gs_retry'] = !empty($res['ok']) ? '1' : '0';
        if (empty($res['ok']) && !empty($res['error'])) {
            $qs['gs_err'] = $res['error'];
        }
        header('Location: list.php?' . http_build_query($qs));
        exit;
    }

    if (isset($_POST['delete_selected'])) {
        if (!$td_is_admin) {
            http_response_code(403);
            $flash_message = 'Only administrators can delete entries.';
            $flash_type = 'error';
        } else {
            $selected_ids = $_POST['selected_ids'] ?? [];
            $deleted = td_delete_bookings($db, $selected_ids, $current_user_name);
            $qs = $_GET;
            if ($deleted > 0) {
                $qs['deleted'] = $deleted;
            } else {
                $qs['no_selection_del'] = 1;
            }
            header('Location: list.php?' . http_build_query($qs));
            exit;
        }
    }

    if ($td_is_admin && isset($_POST['retry_one_gsheets'])) {
        $summary = gsheets_retry_unsynced($db, 50, $scope_user);
        $qs = $_GET;
        $qs['gs_batch_synced'] = $summary['synced'];
        $qs['gs_batch_failed'] = $summary['failed'];
        header('Location: list.php?' . http_build_query($qs));
        exit;
    }
}

if (isset($_GET['success']) && $_GET['success'] == 1) {
    $gs = $td_is_admin ? ($_GET['gsheets'] ?? '') : '';
    if ($gs === 'synced') {
        $flash_message = 'Sale saved and synced to Google Sheets.';
    } elseif ($gs === 'failed') {
        $flash_message = 'Sale saved in MySQL, but Google Sheets sync failed and was queued for retry.';
    } else {
        $flash_message = 'Sale saved successfully.';
    }
    $flash_type = 'success';
} elseif (isset($_GET['invoiced']) && (int) $_GET['invoiced'] > 0) {
    $count = (int) $_GET['invoiced'];
    $flash_message = $count . ' entr' . ($count === 1 ? 'y' : 'ies') . ' marked as Invoiced.';
    $flash_type = 'success';
} elseif (isset($_GET['no_selection'])) {
    $flash_message = 'Select at least one entry to mark as invoiced.';
    $flash_type = 'error';
} elseif (isset($_GET['deleted']) && (int) $_GET['deleted'] > 0) {
    $d_cnt = (int) $_GET['deleted'];
    $flash_message = $d_cnt . ' entr' . ($d_cnt === 1 ? 'y' : 'ies') . ' deleted.';
    $flash_type = 'success';
} elseif (isset($_GET['no_selection_del'])) {
    $flash_message = 'Select at least one entry to delete.';
    $flash_type = 'error';
} elseif ($td_is_admin && isset($_GET['gs_retry'])) {
    if ($_GET['gs_retry'] === '1') {
        $flash_message = 'Sale synced to Google Sheets.';
        $flash_type = 'success';
    } else {
        $flash_message = 'Google Sheets retry failed: ' . ($_GET['gs_err'] ?? 'Check Google Sheets settings.');
        $flash_type = 'error';
    }
} elseif ($td_is_admin && (isset($_GET['gs_batch_synced']) || isset($_GET['gs_batch_failed']))) {
    $s_cnt = (int) ($_GET['gs_batch_synced'] ?? 0);
    $f_cnt = (int) ($_GET['gs_batch_failed'] ?? 0);
    $flash_message = "Google Sheets sync retry finished: {$s_cnt} synced, {$f_cnt} failed.";
    $flash_type = $f_cnt > 0 && $s_cnt === 0 ? 'error' : 'success';
}

$from_date = trim((string) ($_GET['from_date'] ?? ($_GET['start_date'] ?? '')));
$to_date = trim((string) ($_GET['to_date'] ?? ($_GET['end_date'] ?? '')));
$service_filter = trim((string) ($_GET['service'] ?? 'All'));
$client_filter = $td_is_admin ? (int) ($_GET['client'] ?? 0) : 0;
$staff_filter = trim((string) ($_GET['staff'] ?? ($_GET['agent'] ?? ($can_filter_staff ? 'All' : $current_user_name))));
$status_filter = trim((string) ($_GET['status'] ?? 'All'));

$where = [];
$scope_cond = td_scope_sql($db, $scope_user, 'bookings', 'bookings');
if ($scope_cond !== '') {
    $where[] = ltrim(preg_replace('/^\s*AND\s+/i', '', $scope_cond));
}
if ($td_is_admin && $client_filter > 0) {
    $client_scope = [
        'mode' => 'client',
        'client_id' => $client_filter,
        'allowed_names' => td_get_client_scope_names($db, $client_filter),
    ];
    $client_cond = td_scope_sql($db, $client_scope, 'bookings', 'bookings');
    if ($client_cond !== '') {
        $where[] = ltrim(preg_replace('/^\s*AND\s+/i', '', $client_cond));
    }
}
if ($can_filter_staff && $staff_filter !== '' && $staff_filter !== 'All') {
    $safe_staff = mysqli_real_escape_string($db, $staff_filter);
    $where[] = "(bookings.assigned_user = '$safe_staff' OR bookings.created_by = '$safe_staff')";
}

if ($from_date !== '') {
    $safe_from = mysqli_real_escape_string($db, $from_date);
    $where[] = "bookings.booking_date >= '$safe_from'";
}
if ($to_date !== '') {
    $safe_to = mysqli_real_escape_string($db, $to_date);
    $where[] = "bookings.booking_date <= '$safe_to'";
}
$service_sql = td_entries_service_filter_sql($service_filter, 'bookings');
if ($service_sql !== '') {
    $where[] = $service_sql;
}
if ($status_filter !== '' && $status_filter !== 'All') {
    $safe_status = mysqli_real_escape_string($db, $status_filter);
    $where[] = "bookings.status = '$safe_status'";
}

$where_sql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';
$query = "SELECT bookings.*, cu.name AS client_user_name, pu.name AS staff_parent_name
          FROM bookings
          LEFT JOIN users cu ON cu.id = bookings.client_id
          LEFT JOIN users su ON su.id = bookings.created_by_user_id
          LEFT JOIN users pu ON pu.id = su.parent_user_id
          $where_sql
          ORDER BY bookings.booking_date DESC, bookings.id DESC";
$data = mysqli_query($db, $query);

$client_options = [];
$staff_options = [];
$staff_name_to_client = [];
if ($td_is_admin) {
    $clients_res = mysqli_query($db, "SELECT id, name FROM users WHERE role = 'agent' ORDER BY name ASC");
    if ($clients_res) {
        while ($c = mysqli_fetch_assoc($clients_res)) {
            $client_options[] = $c;
        }
    }
    $map_res = mysqli_query($db, "SELECT u.name AS staff_name, p.name AS client_name FROM users u INNER JOIN users p ON p.id = u.parent_user_id WHERE u.role = 'staff'");
    if ($map_res) {
        while ($mr = mysqli_fetch_assoc($map_res)) {
            $sn = strtolower(trim((string) ($mr['staff_name'] ?? '')));
            if ($sn !== '') {
                $staff_name_to_client[$sn] = trim((string) ($mr['client_name'] ?? ''));
            }
        }
    }
    if ($client_filter > 0) {
        $staff_options = td_get_client_scope_names($db, $client_filter);
    } else {
        $users_res = mysqli_query($db, "SELECT name FROM users ORDER BY name ASC");
        if ($users_res) {
            while ($u = mysqli_fetch_assoc($users_res)) {
                $staff_options[] = $u['name'];
            }
        }
    }
} elseif ($can_filter_staff) {
    $staff_options = $scope_user['allowed_names'] ?? [];
}

$gs_ready = false;
$unsynced_count = 0;
if ($td_is_admin) {
    $gs_config = gsheets_get_config($db);
    $gs_ready = $gs_config['enabled'] && $gs_config['spreadsheet_id'] !== '' && $gs_config['credentials_configured'];
    $unsynced_count = gsheets_count_unsynced($db, $scope_user);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entries | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=td21">
    <script src="../../assets/js/sidebar.js" defer></script>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<div class="main">
    <div class="td-page-header">
        <h1 class="td-page-title">Entries</h1>
        <?php if ($td_is_admin): ?>
            <div class="d-flex gap-2" style="flex-wrap: wrap;">
                <a href="../settings/google_sheets.php" class="td-btn-outline">
                    <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:<?= $gs_ready ? '#10b981' : '#94a3b8' ?>;"></span>
                    Google Sheets
                </a>
                <?php if ($gs_ready && $unsynced_count > 0): ?>
                    <form method="POST" action="" style="display:inline;">
                        <button type="submit" name="retry_all_gsheets" value="1" class="td-btn-outline">Retry unsynced (<?= (int) $unsynced_count ?>)</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($flash_message !== ''): ?>
        <div class="td-alert <?= htmlspecialchars($flash_type) ?>"><?= htmlspecialchars($flash_message) ?></div>
    <?php endif; ?>

    <div class="td-card">
        <form method="GET" action="" id="entriesFilterForm" class="td-filter-row">
            <div class="td-field">
                <label for="from_date">From</label>
                <input type="date" id="from_date" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
            </div>
            <div class="td-field">
                <label for="to_date">To</label>
                <input type="date" id="to_date" name="to_date" value="<?= htmlspecialchars($to_date) ?>">
            </div>
            <div class="td-field">
                <label for="service">Service</label>
                <select id="service" name="service">
                    <option value="All" <?= ($service_filter === '' || $service_filter === 'All') ? 'selected' : '' ?>>All</option>
                    <?php foreach (td_entries_service_options() as $svc_opt): ?>
                        <option value="<?= htmlspecialchars($svc_opt) ?>" <?= strcasecmp($service_filter, $svc_opt) === 0 ? 'selected' : '' ?>><?= htmlspecialchars($svc_opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($td_is_admin): ?>
            <div class="td-field">
                <label for="client">Client</label>
                <select id="client" name="client">
                    <option value="0" <?= $client_filter <= 0 ? 'selected' : '' ?>>All</option>
                    <?php foreach ($client_options as $copt): ?>
                        <option value="<?= (int) $copt['id'] ?>" <?= $client_filter === (int) $copt['id'] ? 'selected' : '' ?>><?= htmlspecialchars($copt['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="td-field">
                <label for="staff">Staff</label>
                <?php if ($can_filter_staff): ?>
                    <select id="staff" name="staff">
                        <option value="All" <?= ($staff_filter === '' || $staff_filter === 'All') ? 'selected' : '' ?>>All</option>
                        <?php foreach ($staff_options as $opt): ?>
                            <option value="<?= htmlspecialchars($opt) ?>" <?= $staff_filter === $opt ? 'selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="text" id="staff" value="<?= htmlspecialchars($current_user_name) ?>" readonly style="background: #f8fbfa;">
                <?php endif; ?>
            </div>
            <div class="td-field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="All" <?= ($status_filter === '' || $status_filter === 'All') ? 'selected' : '' ?>>All</option>
                    <option value="Pending" <?= $status_filter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Booked" <?= $status_filter === 'Booked' ? 'selected' : '' ?>>Booked</option>
                    <option value="Invoiced" <?= $status_filter === 'Invoiced' ? 'selected' : '' ?>>Invoiced</option>
                    <option value="Refund" <?= $status_filter === 'Refund' ? 'selected' : '' ?>>Refund</option>
                    <option value="Cancelled" <?= $status_filter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
            </div>
            <div style="display: flex; gap: 8px; align-items: flex-end;">
                <a href="list.php" class="td-btn-outline">Clear</a>
                <button type="button" class="td-btn-outline td-export-icon-btn td-export-excel" data-export-format="xlsx" title="Export Excel (.xlsx)" aria-label="Export Excel">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" aria-hidden="true">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" fill="#ecfdf5" stroke="#16a34a" stroke-width="1.75" stroke-linejoin="round"/>
                        <path d="M14 2v6h6" stroke="#16a34a" stroke-width="1.75" stroke-linejoin="round"/>
                        <path d="M9.2 12.2l5.6 5.6M14.8 12.2l-5.6 5.6" stroke="#15803d" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </button>
                <button type="button" class="td-btn-outline td-export-icon-btn td-export-csv" data-export-format="csv" title="Export CSV (.csv)" aria-label="Export CSV">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" aria-hidden="true">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" fill="#eff6ff" stroke="#0284c7" stroke-width="1.75" stroke-linejoin="round"/>
                        <path d="M14 2v6h6" stroke="#0284c7" stroke-width="1.75" stroke-linejoin="round"/>
                        <text x="12" y="17.2" text-anchor="middle" font-size="6.4" font-weight="800" font-family="system-ui, -apple-system, sans-serif" fill="#0369a1">CSV</text>
                    </svg>
                </button>
            </div>
        </form>

        <form method="POST" action="" id="entriesActionForm">
            <div class="td-actions-bar">
                <div style="min-width: 240px; flex: 0 1 300px;">
                    <input type="text" class="td-input search" placeholder="Search passenger, reference, customer...">
                </div>
                <div style="display: flex; gap: 10px; align-items: center;">
                    <button type="submit" name="mark_invoiced" value="1" class="td-btn-primary">Mark invoiced</button>
                    <?php if ($td_is_admin): ?>
                        <button type="submit" name="delete_selected" value="1" id="deleteSelectedBtn" class="td-btn-danger-outline" onclick="return window.confirmDeleteSelected();">Delete</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="td-table-wrap">
                <table class="td-table">
                    <thead>
                        <tr>
                            <th style="width: 36px;"><input type="checkbox" id="selectAllEntries" aria-label="Select all entries"></th>
                            <th>Service</th>
                            <th>Passenger</th>
                            <th>Reference</th>
                            <?php if ($td_is_aziziya): ?>
                                <th>LPO/TO No.</th>
                            <?php endif; ?>
                            <th>Customer</th>
                            <th>Supplier</th>
                            <th>Staff</th>
                            <th class="num">Price</th>
                            <th>Status</th>
                            <?php if ($td_is_admin): ?>
                                <th>Sheet Sync</th>
                            <?php endif; ?>
                            <th style="width: <?= $td_is_admin ? '120px' : '72px' ?>;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($data && mysqli_num_rows($data) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($data)): ?>
                                <?php
                                $status_text = $row['status'] ?: 'Pending';
                                $status_cls = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $status_text));
                                $staff_display = $row['assigned_user'] ?: ($row['created_by'] ?: '-');
                                $row_client_name = '';
                                if ($td_is_admin) {
                                    $row_client_name = trim((string) ($row['client_user_name'] ?? ''));
                                    if ($row_client_name === '') {
                                        $row_client_name = trim((string) ($row['staff_parent_name'] ?? ''));
                                    }
                                    if ($row_client_name === '' && $staff_display !== '-') {
                                        $row_client_name = $staff_name_to_client[strtolower(trim($staff_display))] ?? '';
                                    }
                                }
                                $ref_display = td_booking_reference($row);
                                $sync_status = $row['gsheets_sync_status'] ?? 'pending';
                                $sync_cls = $sync_status === 'synced' ? 'invoiced' : ($sync_status === 'failed' ? 'cancelled' : 'pending');
                                $sync_title = $row['gsheets_last_error'] ?: ($row['gsheets_row_range'] ?: '');
                                ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" class="entry-checkbox" name="selected_ids[]" value="<?= (int) $row['id'] ?>" aria-label="Select entry <?= (int) $row['id'] ?>">
                                    </td>
                                    <td>
                                        <?= htmlspecialchars(td_booking_service_label($row['service_type'] ?? '')) ?>
                                        <?php if (strcasecmp((string) ($row['transaction_type'] ?? 'Sale'), 'Refund') === 0): ?>
                                            <span class="td-status-pill refund" style="margin-left: 4px;">Refund</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($row['passenger_name'] ?: '-') ?></td>
                                    <td style="font-variant-numeric: tabular-nums;"><?= htmlspecialchars($ref_display) ?></td>
                                    <?php if ($td_is_aziziya): ?>
                                        <td><?= htmlspecialchars($row['lpo_to_no'] ?: '-') ?></td>
                                    <?php endif; ?>
                                    <td><?= htmlspecialchars($row['customer_name'] ?: '-') ?></td>
                                    <td><?= htmlspecialchars($row['supplier_name'] ?: '-') ?></td>
                                    <td>
                                        <?php if ($td_is_admin && $row_client_name !== '' && strcasecmp($row_client_name, $staff_display) !== 0): ?>
                                            <span style="font-weight:600;color:#0d283f;"><?= htmlspecialchars($row_client_name) ?></span>
                                            <span style="color:#64748b;"> - </span>
                                            <span><?= htmlspecialchars($staff_display) ?></span>
                                        <?php else: ?>
                                            <?= htmlspecialchars($staff_display) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num"><?= td_format_money($row['selling_cost'] ?? 0, 2, false) ?></td>
                                    <td>
                                        <span class="td-status-pill <?= htmlspecialchars($status_cls) ?>">
                                            <?= htmlspecialchars($status_text) ?>
                                        </span>
                                    </td>
                                    <?php if ($td_is_admin): ?>
                                        <td>
                                            <span class="td-status-pill <?= htmlspecialchars($sync_cls) ?>" title="<?= htmlspecialchars($sync_title) ?>">
                                                <?= htmlspecialchars(ucfirst($sync_status)) ?>
                                            </span>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <div style="display:flex;gap:6px;align-items:center;">
                                            <a href="view.php?id=<?= (int) $row['id'] ?>" class="td-btn-outline" style="height: 30px; padding: 0 10px; font-size: 12px;">View</a>
                                            <?php if ($td_is_admin && $sync_status !== 'synced' && $gs_ready): ?>
                                                <button type="submit" name="retry_one_gsheets" value="<?= (int) $row['id'] ?>" class="td-btn-outline" style="height: 30px; padding: 0 10px; font-size: 12px;">Retry</button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?= ($td_is_admin ? 11 : 10) + ($td_is_aziziya ? 1 : 0) ?>" style="text-align: center; color: #5e7275; padding: 36px 12px;">
                                    No entries found for the selected filters.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectAll = document.getElementById('selectAllEntries');
    const rowBoxes = Array.from(document.querySelectorAll('.entry-checkbox'));
    const exportBtns = Array.from(document.querySelectorAll('[data-export-format]'));
    const filterForm = document.getElementById('entriesFilterForm');

    <?php if ($td_is_admin): ?>
    window.confirmDeleteSelected = function () {
        const checkedCount = rowBoxes.filter(cb => cb.checked).length;
        if (checkedCount === 0) {
            alert('Please select at least one entry to delete.');
            return false;
        }
        return confirm('Delete ' + checkedCount + ' selected entr' + (checkedCount === 1 ? 'y' : 'ies') + ' permanently?');
    };
    <?php endif; ?>

    if (filterForm) {
        const clientSel = document.getElementById('client');
        const staffSel = document.getElementById('staff');
        filterForm.querySelectorAll('input, select').forEach(function (ctrl) {
            ctrl.addEventListener('change', function () {
                if (ctrl === clientSel && staffSel && staffSel.tagName === 'SELECT') {
                    staffSel.value = 'All';
                }
                filterForm.submit();
            });
        });
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            rowBoxes.forEach(cb => {
                if (cb.closest('tr').style.display !== 'none') {
                    cb.checked = selectAll.checked;
                }
            });
        });
    }

    exportBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const format = btn.getAttribute('data-export-format') || 'xlsx';
            const checkedIds = rowBoxes.filter(cb => cb.checked).map(cb => cb.value);
            const params = new URLSearchParams(window.location.search);
            if (checkedIds.length > 0) {
                params.set('ids', checkedIds.join(','));
            } else {
                params.delete('ids');
            }
            params.set('format', format);
            const probeParams = new URLSearchParams(params.toString());
            probeParams.set('list_groups', '1');
            fetch('export_excel.php?' + probeParams.toString())
                .then(r => r.json())
                .then(info => {
                    const groups = Array.isArray(info.groups) ? info.groups : [];
                    if (groups.length <= 1) {
                        window.location.href = 'export_excel.php?' + params.toString();
                        return;
                    }
                    groups.forEach(function (grp, idx) {
                        setTimeout(function () {
                            const gParams = new URLSearchParams(params.toString());
                            gParams.set('group', grp);
                            const iframe = document.createElement('iframe');
                            iframe.style.display = 'none';
                            iframe.src = 'export_excel.php?' + gParams.toString();
                            document.body.appendChild(iframe);
                            setTimeout(function () { iframe.remove(); }, 15000);
                        }, idx * 400);
                    });
                })
                .catch(function () {
                    window.location.href = 'export_excel.php?' + params.toString();
                });
        });
    });
});
</script>
</body>
</html>

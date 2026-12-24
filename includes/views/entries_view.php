<?php
/**
 * Shared Entries (Bookings list) view for both admin and staff portals.
 * Expects $db and $td_is_admin (bool) to be defined by the caller.
 */

$td_is_admin = !empty($td_is_admin);
$current_user_name = $_SESSION['user_name'] ?? '';

$flash_message = '';
$flash_type = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['mark_invoiced'])) {
    $selected_ids = $_POST['selected_ids'] ?? [];
    $scope_user = $td_is_admin ? null : $current_user_name;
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

if (isset($_GET['success']) && $_GET['success'] == 1) {
    $flash_message = 'Sale saved successfully.';
    $flash_type = 'success';
} elseif (isset($_GET['invoiced']) && (int) $_GET['invoiced'] > 0) {
    $count = (int) $_GET['invoiced'];
    $flash_message = $count . ' entr' . ($count === 1 ? 'y' : 'ies') . ' marked as Invoiced.';
    $flash_type = 'success';
} elseif (isset($_GET['no_selection'])) {
    $flash_message = 'Select at least one entry to mark as invoiced.';
    $flash_type = 'error';
}

$from_date = trim((string) ($_GET['from_date'] ?? ($_GET['start_date'] ?? '')));
$to_date = trim((string) ($_GET['to_date'] ?? ($_GET['end_date'] ?? '')));
$staff_filter = trim((string) ($_GET['staff'] ?? ($_GET['agent'] ?? ($td_is_admin ? 'All' : $current_user_name))));
$status_filter = trim((string) ($_GET['status'] ?? 'All'));

$where = [];
if (!$td_is_admin) {
    $safe_user = mysqli_real_escape_string($db, $current_user_name);
    $where[] = "(bookings.assigned_user = '$safe_user' OR bookings.created_by = '$safe_user')";
} elseif ($staff_filter !== '' && $staff_filter !== 'All') {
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
if ($status_filter !== '' && $status_filter !== 'All') {
    $safe_status = mysqli_real_escape_string($db, $status_filter);
    $where[] = "bookings.status = '$safe_status'";
}

$where_sql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';
$query = "SELECT bookings.* FROM bookings $where_sql ORDER BY bookings.booking_date DESC, bookings.id DESC";
$data = mysqli_query($db, $query);

$staff_options = [];
if ($td_is_admin) {
    $users_res = mysqli_query($db, "SELECT name FROM users ORDER BY name ASC");
    if ($users_res) {
        while ($u = mysqli_fetch_assoc($users_res)) {
            $staff_options[] = $u['name'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entries | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script src="../../assets/js/sidebar.js" defer></script>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<div class="main">
    <div class="td-page-header">
        <h1 class="td-page-title">Entries</h1>
        <div class="d-flex gap-2">
            <a href="add.php" class="td-btn-primary">+ New sale</a>
        </div>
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
                <label for="staff">Staff</label>
                <?php if ($td_is_admin): ?>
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
                    <option value="Cancelled" <?= $status_filter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
            </div>
            <div style="display: flex; gap: 8px; align-items: flex-end;">
                <button type="submit" class="td-btn-outline">Filter</button>
                <button type="button" id="exportSelectedBtn" class="td-btn-outline">Export selected</button>
            </div>
        </form>

        <form method="POST" action="" id="entriesActionForm">
            <div class="td-actions-bar">
                <div style="display: flex; gap: 10px; align-items: center;">
                    <button type="submit" name="mark_invoiced" value="1" class="td-btn-primary">Mark invoiced</button>
                    <?php if ($from_date !== '' || $to_date !== '' || ($td_is_admin && $staff_filter !== 'All' && $staff_filter !== '') || ($status_filter !== 'All' && $status_filter !== '')): ?>
                        <a href="list.php" class="td-btn-outline">Reset</a>
                    <?php endif; ?>
                </div>
                <div style="min-width: 240px; flex: 0 1 280px;">
                    <input type="text" class="td-input search" placeholder="Search passenger, reference, customer...">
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
                            <th>Customer</th>
                            <th>Supplier</th>
                            <th>Staff</th>
                            <th class="num">Price</th>
                            <th>Status</th>
                            <th style="width: 72px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($data && mysqli_num_rows($data) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($data)): ?>
                                <?php
                                $status_text = $row['status'] ?: 'Pending';
                                $status_cls = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $status_text));
                                $staff_display = $row['assigned_user'] ?: ($row['created_by'] ?: '-');
                                $ref_display = td_booking_reference($row);
                                ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" class="entry-checkbox" name="selected_ids[]" value="<?= (int) $row['id'] ?>" aria-label="Select entry <?= (int) $row['id'] ?>">
                                    </td>
                                    <td><?= htmlspecialchars(td_booking_service_label($row['service_type'] ?? '')) ?></td>
                                    <td><?= htmlspecialchars($row['passenger_name'] ?: '-') ?></td>
                                    <td style="font-variant-numeric: tabular-nums;"><?= htmlspecialchars($ref_display) ?></td>
                                    <td><?= htmlspecialchars($row['customer_name'] ?: 'Walk-in') ?></td>
                                    <td><?= htmlspecialchars($row['supplier_name'] ?: '-') ?></td>
                                    <td><?= htmlspecialchars($staff_display) ?></td>
                                    <td class="num"><?= td_format_money($row['selling_cost'] ?? 0, 2, false) ?></td>
                                    <td>
                                        <span class="td-status-pill <?= htmlspecialchars($status_cls) ?>">
                                            <?= htmlspecialchars($status_text) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="view.php?id=<?= (int) $row['id'] ?>" class="td-btn-outline" style="height: 30px; padding: 0 10px; font-size: 12px;">View</a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" style="text-align: center; color: #5e7275; padding: 36px 12px;">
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
    const exportBtn = document.getElementById('exportSelectedBtn');

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            rowBoxes.forEach(cb => {
                if (cb.closest('tr').style.display !== 'none') {
                    cb.checked = selectAll.checked;
                }
            });
        });
    }

    if (exportBtn) {
        exportBtn.addEventListener('click', function () {
            const checkedIds = rowBoxes.filter(cb => cb.checked).map(cb => cb.value);
            const params = new URLSearchParams(window.location.search);
            if (checkedIds.length > 0) {
                params.set('ids', checkedIds.join(','));
            }
            window.location.href = 'export_excel.php?' + params.toString();
        });
    }
});
</script>
</body>
</html>

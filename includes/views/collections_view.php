<?php
/**
 * Shared Collections view for both admin and staff portals.
 * Expects $db and $td_is_admin (bool) to be defined by the caller.
 */

$td_is_admin = !empty($td_is_admin);
$current_user_name = $_SESSION['user_name'] ?? '';
$scope_user = $td_is_admin ? null : $current_user_name;

$flash_message = '';
$flash_type = '';

$payment_values = ['customer_payment_type' => 'Cash'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['delete_selected_collections'])) {
    if (!$td_is_admin) {
        http_response_code(403);
        $flash_message = 'Only administrators can delete collections.';
        $flash_type = 'error';
    } else {
        $selected_ids = $_POST['selected_collection_ids'] ?? [];
        if (empty($selected_ids)) {
            header('Location: index.php?no_selection_del=1');
            exit;
        }
        $deleted_count = td_delete_collections($db, $selected_ids, $current_user_name);
        header('Location: index.php?deleted=' . $deleted_count);
        exit;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['save_collection'])) {
    $customer_name = trim((string) ($_POST['customer_name'] ?? ''));
    $collection_date = trim((string) ($_POST['collection_date'] ?? date('Y-m-d')));
    $amount_received = (float) ($_POST['amount_received'] ?? 0);
    $receipt_no = trim((string) ($_POST['receipt_no'] ?? ''));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $payment_details = td_extract_customer_payment_post($_POST);
    $payment_details['notes'] = $notes;
    $cpt = $payment_details['customer_payment_type'];
    if ($cpt !== '') {
        $payment_values = $payment_details;
    }
    if ($cpt === 'POS') {
        $payment_type = 'POS / card';
    } elseif ($cpt === 'Bank') {
        $payment_type = $payment_details['bank_payment_mode'] === 'Cheque' ? 'Cheque' : 'Bank transfer';
    } elseif ($cpt === 'Cash') {
        $payment_type = 'Cash';
    } elseif ($cpt === 'Credit') {
        $payment_type = 'Credit';
    } else {
        $payment_type = trim((string) ($_POST['payment_type'] ?? ''));
    }

    $selected_bookings = $_POST['alloc_selected'] ?? [];
    $alloc_amounts = $_POST['alloc_amount'] ?? [];
    $allocations = [];
    foreach ($selected_bookings as $bid) {
        $bid_int = (int) $bid;
        if ($bid_int > 0 && isset($alloc_amounts[$bid_int])) {
            $allocations[$bid_int] = (float) $alloc_amounts[$bid_int];
        }
    }

    if (!in_array($cpt, ['Cash', 'POS', 'Bank', 'Credit'], true)) {
        $res = ['ok' => false, 'error' => 'Please choose a payment type (Cash, POS, Bank, or Credit).'];
    } else {
        $res = td_save_collection(
            $db,
            $customer_name,
            $collection_date,
            $amount_received,
            $receipt_no,
            $payment_type,
            $allocations,
            $current_user_name,
            $current_user_name,
            $scope_user,
            $payment_details
        );
    }

    if (!empty($res['ok'])) {
        header('Location: index.php?saved=1&receipt=' . urlencode($res['receipt_no']));
        exit;
    } else {
        $flash_message = $res['error'] ?? 'Failed to save collection.';
        $flash_type = 'error';
    }
}

if (isset($_GET['saved']) && $_GET['saved'] == 1) {
    $rec_label = htmlspecialchars((string) ($_GET['receipt'] ?? ''));
    $flash_message = 'Collection ' . ($rec_label ? $rec_label . ' ' : '') . 'saved successfully.';
    $flash_type = 'success';
} elseif (isset($_GET['deleted'])) {
    $del_count = (int) $_GET['deleted'];
    $flash_message = "Deleted $del_count collection(s).";
    $flash_type = 'success';
} elseif (isset($_GET['no_selection_del'])) {
    $flash_message = 'Please select at least one collection to delete.';
    $flash_type = 'error';
}

$pending_customers = td_get_pending_customers($db, $scope_user);
$total_pending_due = 0.0;
foreach ($pending_customers as $pc) {
    $total_pending_due += (float) ($pc['total_due'] ?? 0);
}

$customers = td_get_collection_customers($db, $scope_user);
$selected_customer = trim((string) ($_GET['customer'] ?? $_POST['customer_name'] ?? ''));
if ($selected_customer === '' && !empty($customers)) {
    foreach ($customers as $cname => $due_val) {
        if ($due_val > 0) {
            $selected_customer = $cname;
            break;
        }
    }
    if ($selected_customer === '') {
        $selected_customer = (string) array_key_first($customers);
    }
}

$due_bookings = $selected_customer !== '' ? td_get_due_bookings($db, $selected_customer, $scope_user) : [];
$next_receipt_no = td_next_doc_no($db, 'RV', 'collections', 'receipt_no');
$collection_date = trim((string) ($_POST['collection_date'] ?? date('Y-m-d')));
$default_amount = 0.0;
foreach ($due_bookings as $b) {
    $default_amount += (float) $b['due_amount'];
}

$pending_customer_options = [];
$other_customer_options = [];
foreach ($customers as $cname => $due_val) {
    if ($due_val > 0) {
        $pending_customer_options[$cname] = $due_val;
    } else {
        $other_customer_options[$cname] = $due_val;
    }
}

$today_safe = mysqli_real_escape_string($db, date('Y-m-d'));
$recent_where = $scope_user !== null
    ? "WHERE staff_name = '" . mysqli_real_escape_string($db, $scope_user) . "' OR created_by = '" . mysqli_real_escape_string($db, $scope_user) . "'"
    : '';
$today_sql_where = ($recent_where !== '' ? $recent_where . ' AND ' : 'WHERE ') . "collection_date = '$today_safe'";
$today_q = mysqli_query($db, "SELECT COALESCE(SUM(amount_received), 0) AS today_total FROM collections $today_sql_where");
$today_collected = $today_q ? (float) (mysqli_fetch_assoc($today_q)['today_total'] ?? 0) : 0.0;

$show_collection_form = (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    || isset($_GET['customer'])
    || (isset($_GET['add']) && $_GET['add'] == 1)
);

$recent_collections = mysqli_query($db, "SELECT * FROM collections $recent_where ORDER BY id DESC LIMIT 15");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Collections | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=td22">
    <script>if(localStorage.getItem("sidebar-locked")==="true")document.documentElement.classList.add("sidebar-pref-locked");</script>
    <script src="../../assets/js/sidebar.js" defer></script>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<div class="main">
    <div class="td-page-header td-collections-topbar">
        <div>
            <h1 class="td-page-title">Collections</h1>
            <p class="td-page-subtitle">Manage pending customer dues and record Cash, POS, Bank, or Credit collections.</p>
        </div>
        <div class="td-page-header-actions">
            <button type="button" id="openAddCollectionBtn" class="td-btn-primary">+ Add collection</button>
        </div>
    </div>

    <?php if ($flash_message !== ''): ?>
        <div class="td-alert <?= htmlspecialchars($flash_type) ?>"><?= htmlspecialchars($flash_message) ?></div>
    <?php endif; ?>

    <!-- Collections KPI Summary -->
    <div class="td-kpi-strip">
        <div class="td-kpi-card">
            <span class="td-kpi-label">Pending customers</span>
            <strong class="td-kpi-value"><?= count($pending_customers) ?></strong>
        </div>
        <div class="td-kpi-card">
            <span class="td-kpi-label">Total pending due</span>
            <strong class="td-kpi-value <?= $total_pending_due > 0 ? 'is-due' : 'is-clear' ?>"><?= td_format_money($total_pending_due, 2, true) ?></strong>
        </div>
        <div class="td-kpi-card">
            <span class="td-kpi-label">Collected today</span>
            <strong class="td-kpi-value"><?= td_format_money($today_collected, 2, true) ?></strong>
        </div>
    </div>

    <!-- Pending Customers List -->
    <div class="td-card" id="pending-customers-card">
        <div class="td-section-head">
            <div>
                <h2 class="td-card-title" style="margin-bottom: 2px;">Pending customers</h2>
                <p class="td-muted-sub">Customers with unpaid or partial Credit sales.</p>
            </div>
            <?php if (!empty($pending_customers)): ?>
                <div style="min-width: 220px;">
                    <input type="text" id="pendingCustomerSearch" class="td-input" placeholder="Search pending customer..." style="height: 36px;">
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($pending_customers)): ?>
            <div class="td-table-wrap" style="margin-top: 12px;">
                <table class="td-table" id="pendingCustomersTable">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th class="num">Pending bills</th>
                            <th>Oldest bill</th>
                            <th class="num">Total sales</th>
                            <th class="num">Paid</th>
                            <th class="num">Pending due</th>
                            <th class="num" style="width: 110px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_customers as $pc):
                            $pc_name = (string) $pc['customer_name'];
                            $is_curr = ($selected_customer === $pc_name);
                            ?>
                            <tr class="td-pending-row<?= $is_curr ? ' is-selected-customer' : '' ?>" data-search="<?= htmlspecialchars(strtolower($pc_name)) ?>">
                                <td style="font-weight: 600;"><?= htmlspecialchars($pc_name) ?></td>
                                <td class="num"><?= (int) $pc['pending_count'] ?></td>
                                <td><?= td_format_date($pc['oldest_date']) ?></td>
                                <td class="num"><?= td_format_money($pc['total_sales'], 2, false) ?></td>
                                <td class="num"><?= td_format_money($pc['total_paid'], 2, false) ?></td>
                                <td class="num" style="font-weight: 700; color: #b91c1c;"><?= td_format_money($pc['total_due'], 2, true) ?></td>
                                <td class="num">
                                    <a href="index.php?add=1&customer=<?= urlencode($pc_name) ?>#record-collection-card" class="td-btn-outline<?= ($show_collection_form && $is_curr) ? ' is-active' : '' ?>" style="height: 32px; padding: 0 12px; font-size: 12px;">
                                        <?= ($show_collection_form && $is_curr) ? 'Selected' : 'Collect' ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="td-empty-banner" style="margin-top: 12px;">
                All customer sales are settled &mdash; no pending credit dues right now. Click <strong>+ Add collection</strong> above to record a collection.
            </div>
        <?php endif; ?>
    </div>

    <!-- Add / Record Collection Card (hidden until + Add collection or Collect is tapped) -->
    <div class="td-card" id="record-collection-card" style="<?= $show_collection_form ? '' : 'display: none;' ?>">
        <div class="td-section-head" style="margin-bottom: 16px;">
            <div>
                <h2 class="td-card-title" style="margin-bottom: 2px;">Add collection</h2>
                <p class="td-muted-sub">Select a pending customer or record an advance receipt.</p>
            </div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <?php if ($selected_customer !== ''): ?>
                    <span class="td-customer-pill">
                        Customer: <strong><?= htmlspecialchars($selected_customer) ?></strong>
                        <?php if ($default_amount > 0): ?>
                            &middot; Due: <strong style="color: #b91c1c;"><?= td_format_money($default_amount, 2, true) ?></strong>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
                <button type="button" id="closeAddCollectionBtn" class="td-btn-outline" style="height: 32px; padding: 0 12px; font-size: 12px;">Close</button>
            </div>
        </div>

        <form method="POST" action="" id="collectionForm">
            <div class="td-filter-row" style="margin-bottom: 18px;">
                <div class="td-field" style="flex: 1.4 1 220px;">
                    <label for="customerSelect">Customer <span class="required-asterisk">*</span></label>
                    <select id="customerSelect" name="customer_name" required>
                        <option value="">Select customer</option>
                        <?php if (!empty($pending_customer_options)): ?>
                            <optgroup label="Pending dues">
                                <?php foreach ($pending_customer_options as $cname => $due_val): ?>
                                    <option value="<?= htmlspecialchars($cname) ?>" <?= $selected_customer === $cname ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cname) ?> (Due: <?= td_format_money($due_val, 2, true) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if (!empty($other_customer_options)): ?>
                            <optgroup label="All other customers">
                                <?php foreach ($other_customer_options as $cname => $due_val): ?>
                                    <option value="<?= htmlspecialchars($cname) ?>" <?= $selected_customer === $cname ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cname) ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="td-field">
                    <label for="collectionDate">Date <span class="required-asterisk">*</span></label>
                    <input type="date" id="collectionDate" name="collection_date" value="<?= htmlspecialchars($collection_date) ?>" required>
                </div>
                <div class="td-field">
                    <label for="amountReceived">Amount received (QAR) <span class="required-asterisk">*</span></label>
                    <input type="number" step="0.01" min="0.01" id="amountReceived" name="amount_received" value="<?= $default_amount > 0 ? number_format($default_amount, 2, '.', '') : '' ?>" placeholder="0.00" required>
                </div>
                <div class="td-field">
                    <label for="receiptNo">Receipt no. <span class="required-asterisk">*</span></label>
                    <input type="text" id="receiptNo" name="receipt_no" value="<?= htmlspecialchars($next_receipt_no) ?>" required>
                </div>
                <div class="td-field" style="flex: 1.3 1 200px;">
                    <label for="collectionNotes">Remarks / Notes</label>
                    <input type="text" id="collectionNotes" name="notes" placeholder="Optional note (e.g. Advance / Invoice ref)" value="<?= htmlspecialchars((string) ($_POST['notes'] ?? '')) ?>">
                </div>
            </div>

            <?php if (!empty($due_bookings)): ?>
                <div class="td-table-wrap" style="margin-bottom: 18px;">
                    <table class="td-table" id="dueTable">
                        <thead>
                            <tr>
                                <th style="width: 36px;"><input type="checkbox" id="selectAllDue" checked aria-label="Select all due sales"></th>
                                <th>Sale date</th>
                                <th>Reference</th>
                                <th>Service / Passenger</th>
                                <th class="num">Sale amount</th>
                                <th class="num">Due (QAR)</th>
                                <th class="num" style="width: 160px;">Receiving now</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($due_bookings as $b): ?>
                                <?php $bid = (int) $b['id']; $due = (float) $b['due_amount']; ?>
                                <tr data-due="<?= number_format($due, 2, '.', '') ?>">
                                    <td>
                                        <input type="checkbox" class="due-check" name="alloc_selected[]" value="<?= $bid ?>" checked aria-label="Select sale <?= $bid ?>">
                                    </td>
                                    <td><?= td_format_date($b['booking_date']) ?></td>
                                    <td style="font-variant-numeric: tabular-nums; font-weight: 600;"><?= htmlspecialchars($b['reference']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($b['service_type'] ?: 'Sale') ?>
                                        <?php if (!empty($b['passenger_name'])): ?>
                                            <span style="color: #64748b;">&middot; <?= htmlspecialchars($b['passenger_name']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num"><?= td_format_money($b['selling_cost'], 2, false) ?></td>
                                    <td class="num" style="font-weight: 600; color: #b91c1c;"><?= td_format_money($due, 2, false) ?></td>
                                    <td class="num">
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            max="<?= number_format($due, 2, '.', '') ?>"
                                            name="alloc_amount[<?= $bid ?>]"
                                            class="td-input alloc-input"
                                            value="<?= number_format($due, 2, '.', '') ?>"
                                            style="height: 34px; text-align: right;"
                                        >
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif ($selected_customer !== ''): ?>
                <div class="td-advance-notice">
                    No pending bills for <strong><?= htmlspecialchars($selected_customer) ?></strong>. Enter the amount above to record an advance / general collection.
                </div>
            <?php endif; ?>

            <?php td_render_customer_payment_selector('collection', $payment_values, ['label' => 'Payment type', 'options' => ['Cash', 'POS', 'Bank', 'Credit'], 'class' => 'td-collection-payment-box']); ?>

            <div style="display: flex; align-items: center; gap: 10px; margin-top: 6px;">
                <button type="submit" name="save_collection" value="1" class="td-btn-primary">Save</button>
                <a href="index.php?add=1" class="td-btn-outline">Reset</a>
            </div>
        </form>
    </div>

    <!-- Recent Collections -->
    <div class="td-card">
        <form method="POST" action="" id="recentCollectionsForm">
            <div class="td-section-head" style="margin-bottom: 12px; display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                <h2 class="td-card-title" style="margin: 0;">Recent collections</h2>
                <?php if ($td_is_admin): ?>
                    <button type="submit" name="delete_selected_collections" value="1" id="deleteCollectionsBtn" class="td-btn-danger-outline" style="height: 34px; padding: 0 14px; font-size: 13px;" onclick="return window.confirmDeleteSelectedCollections();">Delete</button>
                <?php endif; ?>
            </div>
            <div class="td-table-wrap">
                <table class="td-table">
                    <thead>
                        <tr>
                            <?php if ($td_is_admin): ?>
                                <th style="width: 36px;"><input type="checkbox" id="selectAllCollections" aria-label="Select all collections"></th>
                            <?php endif; ?>
                            <th>Receipt no.</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Payment type</th>
                            <th>Remarks</th>
                            <th>Staff</th>
                            <th class="num">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recent_collections && mysqli_num_rows($recent_collections) > 0): ?>
                            <?php while ($col = mysqli_fetch_assoc($recent_collections)): ?>
                                <tr>
                                    <?php if ($td_is_admin): ?>
                                        <td><input type="checkbox" name="selected_collection_ids[]" value="<?= (int) $col['id'] ?>" class="collection-checkbox"></td>
                                    <?php endif; ?>
                                    <td style="font-weight: 600;"><?= htmlspecialchars($col['receipt_no']) ?></td>
                                <td><?= td_format_date($col['collection_date']) ?></td>
                                <td style="font-weight: 500;"><?= htmlspecialchars($col['customer_name']) ?></td>
                                <td>
                                    <?= htmlspecialchars($col['payment_type']) ?>
                                    <?php
                                    $pay_meta = [];
                                    if (!empty($col['bank_type'])) {
                                        $pay_meta[] = $col['bank_type'];
                                    }
                                    if (!empty($col['pos_type'])) {
                                        $pay_meta[] = $col['pos_type'];
                                    }
                                    if (!empty($col['pos_approval_code'])) {
                                        $pay_meta[] = 'Auth: ' . $col['pos_approval_code'];
                                    }
                                    if (!empty($col['pos_cc_number'])) {
                                        $pay_meta[] = 'CC: ' . $col['pos_cc_number'];
                                    }
                                    if (!empty($col['pos_card_type'])) {
                                        $pay_meta[] = $col['pos_card_type'];
                                    }
                                    if (!empty($col['pos_reference_no'])) {
                                        $pay_meta[] = 'Ref: ' . $col['pos_reference_no'];
                                    }
                                    if (!empty($col['bank_reference_no'])) {
                                        $pay_meta[] = 'Ref: ' . $col['bank_reference_no'];
                                    }
                                    if (!empty($pay_meta)): ?>
                                        <div style="font-size: 11.5px; color: #64748b; margin-top: 2px;"><?= htmlspecialchars(implode(' · ', $pay_meta)) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="color: #475569;"><?= htmlspecialchars($col['notes'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($col['staff_name'] ?: '-') ?></td>
                                <td class="num" style="font-weight: 600;"><?= td_format_money($col['amount_received'], 2, true) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?= $td_is_admin ? 8 : 7 ?>" style="text-align: center; color: #5e7275; padding: 24px 12px;">No collections recorded yet.</td>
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
    const customerSelect = document.getElementById('customerSelect');
    const amountInput = document.getElementById('amountReceived');
    const selectAllDue = document.getElementById('selectAllDue');
    const dueRows = Array.from(document.querySelectorAll('#dueTable tbody tr[data-due]'));
    const pendingSearch = document.getElementById('pendingCustomerSearch');
    const recordCollectionCard = document.getElementById('record-collection-card');
    const openAddCollectionBtn = document.getElementById('openAddCollectionBtn');
    const closeAddCollectionBtn = document.getElementById('closeAddCollectionBtn');

    <?php if ($td_is_admin): ?>
    const selectAllCollections = document.getElementById('selectAllCollections');
    const collectionBoxes = Array.from(document.querySelectorAll('.collection-checkbox'));

    if (selectAllCollections) {
        selectAllCollections.addEventListener('change', function () {
            collectionBoxes.forEach(function (cb) {
                cb.checked = selectAllCollections.checked;
            });
        });
    }

    window.confirmDeleteSelectedCollections = function () {
        const checkedCount = collectionBoxes.filter(function (cb) { return cb.checked; }).length;
        if (checkedCount === 0) {
            alert('Please select at least one collection to delete.');
            return false;
        }
        return confirm('Delete ' + checkedCount + ' selected collection' + (checkedCount === 1 ? '' : 's') + ' permanently?');
    };
    <?php endif; ?>

    if (openAddCollectionBtn && recordCollectionCard) {
        openAddCollectionBtn.addEventListener('click', function () {
            const willOpen = recordCollectionCard.style.display === 'none';
            recordCollectionCard.style.display = willOpen ? '' : 'none';
            if (willOpen) {
                recordCollectionCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                if (amountInput && (parseFloat(amountInput.value || '0') || 0) <= 0) {
                    window.setTimeout(function () { amountInput.focus(); }, 120);
                } else if (customerSelect) {
                    window.setTimeout(function () { customerSelect.focus(); }, 120);
                }
            }
        });
    }

    if (closeAddCollectionBtn && recordCollectionCard) {
        closeAddCollectionBtn.addEventListener('click', function () {
            recordCollectionCard.style.display = 'none';
        });
    }

    if (pendingSearch) {
        pendingSearch.addEventListener('input', function () {
            const q = pendingSearch.value.trim().toLowerCase();
            document.querySelectorAll('#pendingCustomersTable tbody tr.td-pending-row').forEach(function (tr) {
                const hay = tr.getAttribute('data-search') || '';
                tr.style.display = (!q || hay.includes(q)) ? '' : 'none';
            });
        });
    }

    if (customerSelect) {
        customerSelect.addEventListener('change', function () {
            const val = customerSelect.value;
            window.location.href = val ? ('index.php?add=1&customer=' + encodeURIComponent(val) + '#record-collection-card') : 'index.php?add=1#record-collection-card';
        });
    }

    function allocateTopDown() {
        if (!dueRows.length) return;
        let remaining = parseFloat(amountInput.value || '0') || 0;
        dueRows.forEach(row => {
            const cb = row.querySelector('.due-check');
            const inp = row.querySelector('.alloc-input');
            const due = parseFloat(row.getAttribute('data-due') || '0') || 0;
            if (cb && cb.checked && remaining > 0) {
                const alloc = Math.min(due, remaining);
                inp.value = alloc.toFixed(2);
                remaining = Math.max(0, remaining - alloc);
            } else if (inp) {
                inp.value = '0.00';
            }
        });
    }

    function syncAmountFromRows() {
        if (!dueRows.length) return;
        let total = 0;
        dueRows.forEach(row => {
            const cb = row.querySelector('.due-check');
            const inp = row.querySelector('.alloc-input');
            if (cb && cb.checked && inp) {
                total += parseFloat(inp.value || '0') || 0;
            }
        });
        amountInput.value = total.toFixed(2);
    }

    if (amountInput) {
        amountInput.addEventListener('input', allocateTopDown);
    }

    if (selectAllDue) {
        selectAllDue.addEventListener('change', function () {
            dueRows.forEach(row => {
                const cb = row.querySelector('.due-check');
                const inp = row.querySelector('.alloc-input');
                const due = parseFloat(row.getAttribute('data-due') || '0') || 0;
                if (cb) cb.checked = selectAllDue.checked;
                if (inp) inp.value = selectAllDue.checked ? due.toFixed(2) : '0.00';
            });
            syncAmountFromRows();
        });
    }

    dueRows.forEach(row => {
        const cb = row.querySelector('.due-check');
        const inp = row.querySelector('.alloc-input');
        const due = parseFloat(row.getAttribute('data-due') || '0') || 0;

        if (cb) {
            cb.addEventListener('change', function () {
                if (!cb.checked) {
                    inp.value = '0.00';
                } else if ((parseFloat(inp.value || '0') || 0) === 0) {
                    inp.value = due.toFixed(2);
                }
                syncAmountFromRows();
            });
        }
        if (inp) {
            inp.addEventListener('input', function () {
                const val = parseFloat(inp.value || '0') || 0;
                if (cb) cb.checked = val > 0;
                syncAmountFromRows();
            });
        }
    });
});
</script>
<?php td_render_customer_payment_script(); ?>
</body>
</html>

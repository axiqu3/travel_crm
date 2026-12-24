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

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['save_collection'])) {
    $customer_name = trim((string) ($_POST['customer_name'] ?? ''));
    $collection_date = trim((string) ($_POST['collection_date'] ?? date('Y-m-d')));
    $amount_received = (float) ($_POST['amount_received'] ?? 0);
    $receipt_no = trim((string) ($_POST['receipt_no'] ?? ''));
    $payment_type = trim((string) ($_POST['payment_type'] ?? 'Cash'));

    $selected_bookings = $_POST['alloc_selected'] ?? [];
    $alloc_amounts = $_POST['alloc_amount'] ?? [];
    $allocations = [];
    foreach ($selected_bookings as $bid) {
        $bid_int = (int) $bid;
        if ($bid_int > 0 && isset($alloc_amounts[$bid_int])) {
            $allocations[$bid_int] = (float) $alloc_amounts[$bid_int];
        }
    }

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
        $scope_user
    );

    if (!empty($res['ok'])) {
        header('Location: index.php?saved=1&receipt=' . urlencode($res['receipt_no']) . '&customer=' . urlencode($customer_name));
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
}

$customers = td_get_collection_customers($db, $scope_user);
$selected_customer = trim((string) ($_GET['customer'] ?? ''));
if ($selected_customer === '' && !empty($customers)) {
    // Pick first customer with due balance if available, otherwise first customer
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
$collection_date = date('Y-m-d');
$default_amount = 0.0;
foreach ($due_bookings as $b) {
    $default_amount += (float) $b['due_amount'];
}

$recent_where = $scope_user !== null
    ? "WHERE staff_name = '" . mysqli_real_escape_string($db, $scope_user) . "' OR created_by = '" . mysqli_real_escape_string($db, $scope_user) . "'"
    : '';
$recent_collections = mysqli_query($db, "SELECT * FROM collections $recent_where ORDER BY id DESC LIMIT 10");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Collections | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script src="../../assets/js/sidebar.js" defer></script>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<div class="main">
    <div class="td-page-header">
        <h1 class="td-page-title">Collections</h1>
    </div>

    <?php if ($flash_message !== ''): ?>
        <div class="td-alert <?= htmlspecialchars($flash_type) ?>"><?= htmlspecialchars($flash_message) ?></div>
    <?php endif; ?>

    <div class="td-card">
        <form method="POST" action="" id="collectionForm">
            <div class="td-filter-row" style="margin-bottom: 20px;">
                <div class="td-field">
                    <label for="customerSelect">Customer</label>
                    <select id="customerSelect" name="customer_name" required>
                        <option value="">Select customer</option>
                        <?php foreach ($customers as $cname => $due_val): ?>
                            <option value="<?= htmlspecialchars($cname) ?>" <?= $selected_customer === $cname ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cname) ?><?= $due_val > 0 ? ' (Due: ' . number_format($due_val, 2) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="td-field">
                    <label for="collectionDate">Date</label>
                    <input type="date" id="collectionDate" name="collection_date" value="<?= htmlspecialchars($collection_date) ?>" required>
                </div>
                <div class="td-field">
                    <label for="amountReceived">Amount received</label>
                    <input type="number" step="0.01" min="0" id="amountReceived" name="amount_received" value="<?= number_format($default_amount, 2, '.', '') ?>" required>
                </div>
                <div class="td-field">
                    <label for="receiptNo">Receipt no.</label>
                    <input type="text" id="receiptNo" name="receipt_no" value="<?= htmlspecialchars($next_receipt_no) ?>" required>
                </div>
            </div>

            <div class="td-table-wrap">
                <table class="td-table" id="dueTable">
                    <thead>
                        <tr>
                            <th style="width: 36px;"><input type="checkbox" id="selectAllDue" checked aria-label="Select all due sales"></th>
                            <th>Sale date</th>
                            <th>Reference</th>
                            <th class="num">Sale amount</th>
                            <th class="num">Due</th>
                            <th class="num" style="width: 150px;">Receiving now</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($due_bookings)): ?>
                            <?php foreach ($due_bookings as $b): ?>
                                <?php $bid = (int) $b['id']; $due = (float) $b['due_amount']; ?>
                                <tr data-due="<?= number_format($due, 2, '.', '') ?>">
                                    <td>
                                        <input type="checkbox" class="due-check" name="alloc_selected[]" value="<?= $bid ?>" checked aria-label="Select booking <?= $bid ?>">
                                    </td>
                                    <td><?= td_format_date($b['booking_date']) ?></td>
                                    <td style="font-variant-numeric: tabular-nums;"><?= htmlspecialchars($b['reference']) ?></td>
                                    <td class="num"><?= td_format_money($b['selling_cost'], 2, false) ?></td>
                                    <td class="num"><?= td_format_money($due, 2, false) ?></td>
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
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: #5e7275; padding: 28px 12px;">
                                    <?= $selected_customer !== '' ? 'No pending dues for this customer. You can still record an advance collection above.' : 'Select a customer to view pending sales.' ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <span class="td-payment-label">Payment type</span>
            <input type="hidden" name="payment_type" id="paymentTypeInput" value="Cash">
            <div class="td-payment-pills" id="paymentPills">
                <?php foreach (['Cash', 'POS / card', 'Bank transfer', 'Cheque'] as $idx => $ptype): ?>
                    <button type="button" class="td-btn-outline payment-pill<?= $idx === 0 ? ' is-active' : '' ?>" data-type="<?= htmlspecialchars($ptype) ?>">
                        <?= htmlspecialchars($ptype) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <button type="submit" name="save_collection" value="1" class="td-btn-primary">Save collection</button>
        </form>
    </div>

    <div class="td-card">
        <h2 class="td-card-title">Recent collections</h2>
        <div class="td-table-wrap">
            <table class="td-table">
                <thead>
                    <tr>
                        <th>Receipt no.</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Payment type</th>
                        <th>Staff</th>
                        <th class="num">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recent_collections && mysqli_num_rows($recent_collections) > 0): ?>
                        <?php while ($col = mysqli_fetch_assoc($recent_collections)): ?>
                            <tr>
                                <td style="font-weight: 600;"><?= htmlspecialchars($col['receipt_no']) ?></td>
                                <td><?= td_format_date($col['collection_date']) ?></td>
                                <td><?= htmlspecialchars($col['customer_name']) ?></td>
                                <td><?= htmlspecialchars($col['payment_type']) ?></td>
                                <td><?= htmlspecialchars($col['staff_name'] ?: '-') ?></td>
                                <td class="num"><?= td_format_money($col['amount_received'], 2, true) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center; color: #5e7275; padding: 24px 12px;">No collections recorded yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const customerSelect = document.getElementById('customerSelect');
    const amountInput = document.getElementById('amountReceived');
    const selectAllDue = document.getElementById('selectAllDue');
    const dueRows = Array.from(document.querySelectorAll('#dueTable tbody tr[data-due]'));
    const paymentTypeInput = document.getElementById('paymentTypeInput');
    const paymentPills = Array.from(document.querySelectorAll('.payment-pill'));

    if (customerSelect) {
        customerSelect.addEventListener('change', function () {
            const val = customerSelect.value;
            window.location.href = val ? 'index.php?customer=' + encodeURIComponent(val) : 'index.php';
        });
    }

    paymentPills.forEach(pill => {
        pill.addEventListener('click', function () {
            paymentPills.forEach(p => p.classList.remove('is-active'));
            pill.classList.add('is-active');
            paymentTypeInput.value = pill.getAttribute('data-type');
        });
    });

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
</body>
</html>

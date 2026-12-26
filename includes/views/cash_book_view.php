<?php
/**
 * Shared Cash book view for both admin and staff portals.
 * Expects $db and $td_is_admin (bool) to be defined by the caller.
 */

$td_is_admin = !empty($td_is_admin);
$current_user_name = $_SESSION['user_name'] ?? '';
$scope_user = td_get_scope_context($db, $td_is_admin);
$can_filter_staff = ($td_is_admin || ($scope_user['mode'] ?? '') === 'client');

$entry_date = trim((string) ($_GET['date'] ?? date('Y-m-d')));
$staff_filter = trim((string) ($_GET['staff'] ?? ($can_filter_staff ? 'All' : $current_user_name)));
if (!$can_filter_staff) {
    $staff_filter = $current_user_name;
}

$flash_message = '';
$flash_type = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['delete_selected_cash_entries'])) {
    if (!$td_is_admin) {
        http_response_code(403);
        $flash_message = 'Only administrators can delete cash book entries.';
        $flash_type = 'error';
    } else {
        $post_date = trim((string) ($_POST['return_date'] ?? $entry_date));
        $post_staff = trim((string) ($_POST['return_staff'] ?? $staff_filter));
        $selected_ids = $_POST['selected_cash_ids'] ?? [];
        if (empty($selected_ids)) {
            header('Location: index.php?date=' . urlencode($post_date) . '&staff=' . urlencode($post_staff) . '&no_selection_del=1');
            exit;
        }
        $deleted_count = td_delete_cash_book_entries($db, $selected_ids, $current_user_name);
        header('Location: index.php?date=' . urlencode($post_date) . '&staff=' . urlencode($post_staff) . '&deleted=' . $deleted_count);
        exit;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['add_cash_entry'])) {
    $post_date = trim((string) ($_POST['entry_date'] ?? $entry_date));
    $entry_type = trim((string) ($_POST['entry_type'] ?? 'payment'));
    $narration = trim((string) ($_POST['party_narration'] ?? ''));
    $amount = round((float) ($_POST['amount'] ?? 0), 2);
    $entry_staff = trim((string) ($_POST['staff_name'] ?? ($staff_filter === 'All' ? $current_user_name : $staff_filter)));

    if ($narration === '' || $amount <= 0) {
        $flash_message = 'Please enter narration and a valid amount.';
        $flash_type = 'error';
    } else {
        $received = $entry_type === 'receipt' ? $amount : 0.0;
        $paid = $entry_type === 'receipt' ? 0.0 : $amount;
        $res = td_add_cash_book_entry($db, $post_date, $entry_type, $narration, $received, $paid, $entry_staff, $current_user_name);
        if (!empty($res['ok'])) {
            header('Location: index.php?date=' . urlencode($post_date) . '&staff=' . urlencode($staff_filter) . '&added=' . urlencode($res['doc_no']));
            exit;
        } else {
            $flash_message = $res['error'] ?? 'Could not save cash book entry.';
            $flash_type = 'error';
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['close_day'])) {
    $close_date = trim((string) ($_POST['close_date'] ?? $entry_date));
    $close_staff = $can_filter_staff ? trim((string) ($_POST['close_staff'] ?? $staff_filter)) : $current_user_name;
    $cash_counted = (float) ($_POST['cash_counted'] ?? 0);

    $res = td_close_cash_day($db, $close_date, $close_staff, $cash_counted, $current_user_name, $scope_user);
    if (!empty($res['ok'])) {
        header('Location: index.php?date=' . urlencode($close_date) . '&staff=' . urlencode($close_staff) . '&closed=1');
        exit;
    } else {
        $flash_message = $res['error'] ?? 'Could not close cash day.';
        $flash_type = 'error';
    }
}

if (isset($_GET['added'])) {
    $flash_message = 'Cash book entry ' . htmlspecialchars((string) $_GET['added']) . ' recorded.';
    $flash_type = 'success';
} elseif (isset($_GET['closed'])) {
    $flash_message = 'Cash book day closed successfully.';
    $flash_type = 'success';
} elseif (isset($_GET['deleted'])) {
    $del_count = (int) $_GET['deleted'];
    $flash_message = "Deleted $del_count cash book entry(s).";
    $flash_type = 'success';
} elseif (isset($_GET['no_selection_del'])) {
    $flash_message = 'Please select at least one cash book entry to delete.';
    $flash_type = 'error';
}

$cash_data = td_get_cash_book_data($db, $entry_date, $staff_filter, $scope_user);
$closing_balance = (float) $cash_data['closing_balance'];
$saved_closure = $cash_data['closure'];
$initial_counted = $saved_closure ? (float) $saved_closure['cash_counted'] : $closing_balance;
$initial_diff = round($initial_counted - $closing_balance, 2);

$staff_options = [];
if ($td_is_admin) {
    $u_res = mysqli_query($db, "SELECT name FROM users ORDER BY name ASC");
    if ($u_res) {
        while ($u = mysqli_fetch_assoc($u_res)) {
            $staff_options[] = $u['name'];
        }
    }
} elseif ($can_filter_staff) {
    $staff_options = $scope_user['allowed_names'] ?? [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cash book | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=td22">
    <script src="../../assets/js/sidebar.js" defer></script>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<div class="main">
    <div class="td-page-header">
        <h1 class="td-page-title">Cash book</h1>
        <?php if ($saved_closure): ?>
            <span class="td-status-pill invoiced">Day closed (Counted: &#8377;<?= td_format_money($saved_closure['cash_counted'], 2, false) ?>)</span>
        <?php endif; ?>
    </div>

    <?php if ($flash_message !== ''): ?>
        <div class="td-alert <?= htmlspecialchars($flash_type) ?>"><?= htmlspecialchars($flash_message) ?></div>
    <?php endif; ?>

    <div class="td-card">
        <form method="GET" action="" class="td-filter-row" style="margin-bottom: 20px;">
            <div class="td-field" style="max-width: 210px;">
                <label for="cashDate">Date</label>
                <input type="date" id="cashDate" name="date" value="<?= htmlspecialchars($entry_date) ?>" onchange="this.form.submit()">
            </div>
            <div class="td-field" style="max-width: 240px;">
                <label for="cashStaff">Cash held by</label>
                <?php if ($can_filter_staff): ?>
                    <select id="cashStaff" name="staff" onchange="this.form.submit()">
                        <option value="All" <?= $staff_filter === 'All' ? 'selected' : '' ?>>All</option>
                        <?php foreach ($staff_options as $opt): ?>
                            <option value="<?= htmlspecialchars($opt) ?>" <?= $staff_filter === $opt ? 'selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="text" id="cashStaff" value="<?= htmlspecialchars($current_user_name) ?>" readonly style="background: #f8fbfa;">
                <?php endif; ?>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end;<?= $td_is_admin ? ' flex: 1 1 auto;' : '' ?>">
                <button type="button" class="td-btn-outline open-cash-modal" data-type="handover" data-title="Head office handover" data-default-narration="Head office handover">Head office handover</button>
                <button type="button" class="td-btn-outline open-cash-modal" data-type="bank_deposit" data-title="Bank deposit" data-default-narration="Bank deposit">Bank deposit</button>
                <button type="button" class="td-btn-outline open-cash-modal" data-type="payment" data-title="Cash payment voucher" data-default-narration="Supplier paid in cash">+ Cash voucher</button>
                <?php if ($td_is_admin): ?>
                    <button type="submit" form="cashEntriesDeleteForm" name="delete_selected_cash_entries" value="1" id="deleteCashEntriesBtn" class="td-btn-danger-outline" style="margin-left: auto;" onclick="return window.confirmDeleteSelectedCashEntries();">Delete</button>
                <?php endif; ?>
            </div>
        </form>

        <form method="POST" action="" id="cashEntriesDeleteForm">
            <input type="hidden" name="return_date" value="<?= htmlspecialchars($entry_date) ?>">
            <input type="hidden" name="return_staff" value="<?= htmlspecialchars($staff_filter) ?>">
            <div class="td-table-wrap">
                <table class="td-table">
                    <thead>
                        <tr>
                            <?php if ($td_is_admin): ?>
                                <th style="width: 36px;"><input type="checkbox" id="selectAllCashEntries" aria-label="Select all cash book entries"></th>
                            <?php endif; ?>
                            <th style="width: 120px;">Doc. no.</th>
                            <th>Party / narration</th>
                            <th class="num" style="width: 140px;">Received</th>
                            <th class="num" style="width: 140px;">Paid</th>
                            <th class="num" style="width: 150px;">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <?php if ($td_is_admin): ?><td></td><?php endif; ?>
                            <td></td>
                            <td>Balance brought forward</td>
                            <td class="num"></td>
                            <td class="num"></td>
                            <td class="num"><?= td_format_money($cash_data['opening_balance'], 2, false) ?></td>
                        </tr>
                        <?php foreach ($cash_data['entries'] as $entry): ?>
                            <tr>
                                <?php if ($td_is_admin): ?>
                                    <td><input type="checkbox" name="selected_cash_ids[]" value="<?= (int) $entry['id'] ?>" class="cash-entry-checkbox"></td>
                                <?php endif; ?>
                                <td><?= htmlspecialchars($entry['doc_no']) ?></td>
                                <td><?= htmlspecialchars($entry['party_narration']) ?></td>
                                <td class="num"><?= (float) $entry['received_amount'] > 0 ? td_format_money($entry['received_amount'], 2, false) : '' ?></td>
                                <td class="num"><?= (float) $entry['paid_amount'] > 0 ? td_format_money($entry['paid_amount'], 2, false) : '' ?></td>
                                <td class="num"><?= td_format_money($entry['running_balance'], 2, false) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <?php if ($td_is_admin): ?><td></td><?php endif; ?>
                            <td></td>
                            <td style="font-weight: 600;">Balance carried forward</td>
                            <td class="num"></td>
                            <td class="num"></td>
                            <td class="num" style="font-weight: 600;"><?= td_format_money($closing_balance, 2, false) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </form>

        <form method="POST" action="" class="td-cash-footer">
            <input type="hidden" name="close_date" value="<?= htmlspecialchars($entry_date) ?>">
            <input type="hidden" name="close_staff" value="<?= htmlspecialchars($staff_filter) ?>">
            <div class="td-field" style="max-width: 220px; flex: 0 1 220px;">
                <label for="cashCounted">Cash counted</label>
                <input type="number" step="0.01" id="cashCounted" name="cash_counted" value="<?= number_format($initial_counted, 2, '.', '') ?>" required>
            </div>
            <div class="td-cash-diff" id="cashDifferenceLabel">
                Difference <?= number_format($initial_diff, 2) ?>
            </div>
            <button type="submit" name="close_day" value="1" class="td-btn-primary">Close day</button>
        </form>
    </div>
</div>

<!-- Modal for Head office handover / Bank deposit / Cash voucher -->
<div class="td-modal-overlay" id="cashEntryModal" aria-hidden="true">
    <div class="td-modal">
        <div class="td-modal-header">
            <h3 id="cashModalTitle">Cash entry</h3>
            <button type="button" class="td-modal-close" id="closeCashModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="entry_date" value="<?= htmlspecialchars($entry_date) ?>">
            <input type="hidden" name="entry_type" id="modalEntryType" value="handover">
            <div class="td-field" style="margin-bottom: 14px;">
                <label for="modalDirection">Voucher type</label>
                <select id="modalDirection">
                    <option value="handover">Head office handover (Paid)</option>
                    <option value="bank_deposit">Bank deposit (Paid)</option>
                    <option value="payment">Cash payment voucher (Paid)</option>
                    <option value="receipt">Cash receipt (Received)</option>
                </select>
            </div>
            <div class="td-field" style="margin-bottom: 14px;">
                <label for="modalNarration">Party / narration</label>
                <input type="text" id="modalNarration" name="party_narration" required>
            </div>
            <div class="td-field" style="margin-bottom: 14px;">
                <label for="modalAmount">Amount</label>
                <input type="number" step="0.01" min="0.01" id="modalAmount" name="amount" placeholder="0.00" required>
            </div>
            <?php if ($td_is_admin): ?>
                <div class="td-field" style="margin-bottom: 18px;">
                    <label for="modalStaff">Cash held by</label>
                    <select id="modalStaff" name="staff_name">
                        <?php foreach ($staff_options as $opt): ?>
                            <option value="<?= htmlspecialchars($opt) ?>" <?= ($staff_filter === $opt || ($staff_filter === 'All' && $opt === $current_user_name)) ? 'selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <input type="hidden" name="staff_name" value="<?= htmlspecialchars($current_user_name) ?>">
            <?php endif; ?>
            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="td-btn-outline" id="cancelCashModal">Cancel</button>
                <button type="submit" name="add_cash_entry" value="1" class="td-btn-primary">Save entry</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const expectedBalance = <?= json_encode($closing_balance) ?>;
    const countedInput = document.getElementById('cashCounted');
    const diffLabel = document.getElementById('cashDifferenceLabel');

    <?php if ($td_is_admin): ?>
    const selectAllCashEntries = document.getElementById('selectAllCashEntries');
    const cashEntryBoxes = Array.from(document.querySelectorAll('.cash-entry-checkbox'));

    if (selectAllCashEntries) {
        selectAllCashEntries.addEventListener('change', function () {
            cashEntryBoxes.forEach(function (cb) {
                cb.checked = selectAllCashEntries.checked;
            });
        });
    }

    window.confirmDeleteSelectedCashEntries = function () {
        const checkedCount = cashEntryBoxes.filter(function (cb) { return cb.checked; }).length;
        if (checkedCount === 0) {
            alert('Please select at least one cash book entry to delete.');
            return false;
        }
        return confirm('Delete ' + checkedCount + ' selected cash book entr' + (checkedCount === 1 ? 'y' : 'ies') + ' permanently?');
    };
    <?php endif; ?>

    if (countedInput && diffLabel) {
        countedInput.addEventListener('input', function () {
            const counted = parseFloat(countedInput.value || '0') || 0;
            const diff = counted - expectedBalance;
            diffLabel.textContent = 'Difference ' + diff.toFixed(2);
            diffLabel.style.color = Math.abs(diff) > 0.009 ? '#b91c1c' : '#1a2f32';
        });
    }

    const modal = document.getElementById('cashEntryModal');
    const modalTitle = document.getElementById('cashModalTitle');
    const modalTypeInput = document.getElementById('modalEntryType');
    const modalDirection = document.getElementById('modalDirection');
    const modalNarration = document.getElementById('modalNarration');
    const modalAmount = document.getElementById('modalAmount');

    const closeModal = () => {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
    };

    document.querySelectorAll('.open-cash-modal').forEach(btn => {
        btn.addEventListener('click', function () {
            const type = btn.getAttribute('data-type');
            modalTitle.textContent = btn.getAttribute('data-title');
            modalTypeInput.value = type;
            modalDirection.value = type;
            modalNarration.value = btn.getAttribute('data-default-narration') || '';
            modalAmount.value = '';
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            setTimeout(() => modalAmount.focus(), 50);
        });
    });

    if (modalDirection) {
        modalDirection.addEventListener('change', function () {
            modalTypeInput.value = modalDirection.value;
        });
    }

    document.getElementById('closeCashModal').addEventListener('click', closeModal);
    document.getElementById('cancelCashModal').addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) {
        if (e.target === modal) closeModal();
    });
});
</script>
</body>
</html>

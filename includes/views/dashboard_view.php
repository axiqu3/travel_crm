<?php
/**
 * Shared Travel Desk Dashboard view for both admin and staff portals.
 * Expects $db and $td_is_admin (bool) to be defined by the caller.
 */

$td_is_admin = !empty($td_is_admin);
$current_user_name = $_SESSION['user_name'] ?? '';
$scope_user = $td_is_admin ? null : $current_user_name;

$from_date = trim((string) ($_GET['from'] ?? ''));
$to_date = trim((string) ($_GET['to'] ?? ''));

if (!isset($_GET['from']) && !isset($_GET['to'])) {
    $month_start = date('Y-m-01');
    $today = date('Y-m-d');
    $scope_sql = $scope_user !== null
        ? " AND (assigned_user = '" . mysqli_real_escape_string($db, $scope_user) . "' OR created_by = '" . mysqli_real_escape_string($db, $scope_user) . "')"
        : '';
    $cur_q = mysqli_query($db, "SELECT COUNT(*) AS cnt FROM bookings WHERE booking_date >= '$month_start' AND booking_date <= '$today' $scope_sql");
    $cur_cnt = $cur_q ? (int) (mysqli_fetch_assoc($cur_q)['cnt'] ?? 0) : 0;

    if ($cur_cnt > 0) {
        $from_date = $month_start;
        $to_date = $today;
    } else {
        $range_q = mysqli_query($db, "SELECT MIN(booking_date) AS min_d, MAX(booking_date) AS max_d FROM bookings WHERE booking_date IS NOT NULL $scope_sql");
        $range_row = $range_q ? mysqli_fetch_assoc($range_q) : null;
        if (!empty($range_row['min_d'])) {
            $from_date = $range_row['min_d'];
            $to_date = $range_row['max_d'] ?: $today;
        } else {
            $from_date = $month_start;
            $to_date = $today;
        }
    }
}

$stats = td_get_dashboard_stats($db, $from_date, $to_date, $scope_user);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css?v=td3">
    <script src="../assets/js/sidebar.js" defer></script>
</head>
<body>

<?php include(__DIR__ . "/../sidebar.php"); ?>

<main class="main">
    <div class="td-page-header">
        <h1 class="td-page-title">Dashboard</h1>
    </div>

    <form method="GET" action="" class="td-filter-row" style="max-width: 560px; margin-bottom: 22px;">
        <div class="td-field">
            <label for="from">From</label>
            <input type="date" id="from" name="from" value="<?= htmlspecialchars($from_date) ?>" onchange="this.form.submit()">
        </div>
        <div class="td-field">
            <label for="to">To</label>
            <input type="date" id="to" name="to" value="<?= htmlspecialchars($to_date) ?>" onchange="this.form.submit()">
        </div>
        <div style="display: flex; gap: 8px; align-items: flex-end;">
            <button type="submit" class="td-btn-outline">Apply</button>
            <?php if ($from_date !== '' || $to_date !== ''): ?>
                <a href="dashboard.php?from=&to=" class="td-btn-outline">All time</a>
            <?php endif; ?>
        </div>
    </form>

    <section class="td-kpi-grid" aria-label="Travel Desk summary">
        <article class="td-kpi-card">
            <div class="td-kpi-label">Sales (INR)</div>
            <div class="td-kpi-value">&#8377;<?= number_format($stats['sales'], 0) ?></div>
        </article>

        <article class="td-kpi-card">
            <div class="td-kpi-label">Service fee</div>
            <div class="td-kpi-value">&#8377;<?= number_format($stats['service_fee'], 0) ?></div>
        </article>

        <article class="td-kpi-card">
            <div class="td-kpi-label">Collected</div>
            <div class="td-kpi-value">&#8377;<?= number_format($stats['collected'], 0) ?></div>
        </article>

        <article class="td-kpi-card">
            <div class="td-kpi-label">Still due</div>
            <div class="td-kpi-value">&#8377;<?= number_format($stats['still_due'], 0) ?></div>
        </article>
    </section>

    <section class="td-card">
        <h2 class="td-card-title">Staff productivity</h2>
        <div class="td-table-wrap">
            <table class="td-table">
                <thead>
                    <tr>
                        <th>Staff</th>
                        <th class="num">Entries</th>
                        <th class="num">Sales</th>
                        <th class="num">Service fee</th>
                        <th class="num">Collected</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($stats['staff_rows'])): ?>
                        <?php foreach ($stats['staff_rows'] as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['staff_name']) ?></td>
                                <td class="num"><?= number_format((int) $row['entries_count']) ?></td>
                                <td class="num">&#8377;<?= number_format((float) $row['total_sales'], 0) ?></td>
                                <td class="num">&#8377;<?= number_format((float) $row['service_fee'], 0) ?></td>
                                <td class="num">&#8377;<?= number_format((float) $row['collected'], 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: #5e7275; padding: 32px 12px;">
                                No sales entries recorded for this date range.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

</body>
</html>

<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
require_once(__DIR__ . "/../../includes/travel_desk_helper.php");
check_auth('admin');

// Handle CSV Exports BEFORE outputting any HTML
if (isset($_POST["export_daily_report"])) {
    $date = mysqli_real_escape_string($db, $_POST["date"]);
    if (empty($date)) $date = date('Y-m-d');

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=daily_report_' . $date . '.csv');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Daily Booking Report']);
    fputcsv($output, ['Date:', td_format_export_date($date)]);
    fputcsv($output, []);

    fputcsv($output, [
        'Serial No', 'Booking Date', 'Passenger Name', 'Customer Name', 
        'PNR', 'Ticket Number', 'Service Type', 'Supplier Name', 
        'Buying Cost', 'Selling Cost', 'Profit', 'Assigned User', 'Status'
    ]);

    $sql = "SELECT * FROM bookings WHERE DATE(booking_date) = '$date' ORDER BY id DESC";
    $result = mysqli_query($db, $sql);
    $total_buy = 0; $total_sell = 0; $total_profit = 0;

    while ($row = mysqli_fetch_assoc($result)) {
        fputcsv($output, [
            $row['serial_no'], td_format_export_date($row['booking_date'] ?? ''), $row['passenger_name'], $row['customer_name'],
            $row['pnr'], $row['ticket_number'], $row['service_type'], $row['supplier_name'],
            $row['buying_cost'], $row['selling_cost'], $row['profit'],
            $row['assigned_user'], $row['status']
        ]);
        $total_buy += floatval($row['buying_cost']);
        $total_sell += floatval($row['selling_cost']);
        $total_profit += floatval($row['profit']);
    }

    fputcsv($output, []);
    fputcsv($output, [
        'Total Summary', '', '', '', '', '', '', 'Total:',
        $total_buy, $total_sell, $total_profit, '', ''
    ]);

    fclose($output);
    exit;
}

if (isset($_POST["export_monthly_report"])) {
    $selected_month = trim((string) ($_POST["month"] ?? ''));
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $selected_month)) {
        $selected_month = date('Y-m');
    }

    $month_start = $selected_month . '-01';
    $month_end = date('Y-m-d', strtotime($month_start . ' +1 month'));
    $month_label = date('F Y', strtotime($month_start));

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=monthly_summary_report_' . str_replace('-', '_', $selected_month) . '.csv');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Monthly Summary Report']);
    fputcsv($output, ['Month:', $month_label]);
    fputcsv($output, []);

    fputcsv($output, [
        'Month', 'Booking Count', 'Total Buying Cost (₹)', 'Total Selling Cost (₹)', 'Total Profit (₹)'
    ]);

    $sql = "SELECT 
                MONTHNAME(booking_date) as month_name, 
                COUNT(*) as count, 
                SUM(buying_cost) as total_buy, 
                SUM(selling_cost) as total_sell, 
                SUM(profit) as total_profit 
            FROM bookings 
            WHERE booking_date >= '$month_start'
              AND booking_date < '$month_end'
            GROUP BY MONTH(booking_date)
            ORDER BY MONTH(booking_date) ASC";
            
    $result = mysqli_query($db, $sql);
    $grand_count = 0; $grand_buy = 0; $grand_sell = 0; $grand_profit = 0;

    while ($row = mysqli_fetch_assoc($result)) {
        fputcsv($output, [
            $row['month_name'], $row['count'], $row['total_buy'], $row['total_sell'], $row['total_profit']
        ]);
        $grand_count += intval($row['count']);
        $grand_buy += floatval($row['total_buy']);
        $grand_sell += floatval($row['total_sell']);
        $grand_profit += floatval($row['total_profit']);
    }

    fputcsv($output, []);
    fputcsv($output, [
        'Grand Total', $grand_count, $grand_buy, $grand_sell, $grand_profit
    ]);

    fclose($output);
    exit;
}

if (isset($_POST["export_user_report"])) {
    $agent = mysqli_real_escape_string($db, $_POST["agent"]);
    $start_date = mysqli_real_escape_string($db, $_POST["start_date"]);
    $end_date = mysqli_real_escape_string($db, $_POST["end_date"]);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=user_report_' . ($agent == 'all' ? 'all' : strtolower(str_replace(' ', '_', $agent))) . '_' . date('Y-m-d') . '.csv');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM

    $output = fopen('php://output', 'w');
    fputcsv($output, ['User Wise Booking Report']);
    fputcsv($output, ['Agent:', $agent == 'all' ? 'All Agents' : $agent]);
    fputcsv($output, ['Date Range:', ($start_date ? td_format_date_dmy($start_date) : 'Any') . ' to ' . ($end_date ? td_format_date_dmy($end_date) : 'Any')]);
    fputcsv($output, []);

    fputcsv($output, [
        'Serial No', 'Booking Date', 'Passenger Name', 'Customer Name', 
        'PNR', 'Ticket Number', 'Service Type', 'Supplier Name', 
        'Buying Cost', 'Selling Cost', 'Profit', 'Payment Method', 
        'Assigned User', 'Status'
    ]);

    $where = [];
    if ($agent !== 'all') {
        $where[] = "assigned_user = '$agent'";
    }
    if (!empty($start_date)) {
        $where[] = "booking_date >= '$start_date'";
    }
    if (!empty($end_date)) {
        $where[] = "booking_date <= '$end_date'";
    }

    $sql = "SELECT * FROM bookings";
    if (count($where) > 0) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY id DESC";

    $result = mysqli_query($db, $sql);
    $total_buy = 0; $total_sell = 0; $total_profit = 0;

    while ($row = mysqli_fetch_assoc($result)) {
        fputcsv($output, [
            $row['serial_no'], td_format_export_date($row['booking_date'] ?? ''), $row['passenger_name'], $row['customer_name'],
            $row['pnr'], $row['ticket_number'], $row['service_type'], $row['supplier_name'],
            $row['buying_cost'], $row['selling_cost'], $row['profit'], $row['payment_method'],
            $row['assigned_user'], $row['status']
        ]);
        $total_buy += floatval($row['buying_cost']);
        $total_sell += floatval($row['selling_cost']);
        $total_profit += floatval($row['profit']);
    }

    fputcsv($output, []);
    fputcsv($output, [
        'Total Summary', '', '', '', '', '', '', 'Total:',
        $total_buy, $total_sell, $total_profit, '', '', ''
    ]);

    fclose($output);
    exit;
}

if (isset($_POST["export_profit_report"])) {
    $start_date = mysqli_real_escape_string($db, $_POST["start_date"]);
    $end_date = mysqli_real_escape_string($db, $_POST["end_date"]);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=profit_report_' . date('Y-m-d') . '.csv');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Profit Report']);
    fputcsv($output, ['Date Range:', ($start_date ? td_format_date_dmy($start_date) : 'Any') . ' to ' . ($end_date ? td_format_date_dmy($end_date) : 'Any')]);
    fputcsv($output, []);

    fputcsv($output, [
        'Serial No', 'Booking Date', 'Passenger Name', 'Customer Name', 
        'PNR', 'Service Type', 'Supplier Name', 'Buying Cost', 
        'Selling Cost', 'Profit', 'Assigned User', 'Status'
    ]);

    $where = [];
    if (!empty($start_date)) {
        $where[] = "booking_date >= '$start_date'";
    }
    if (!empty($end_date)) {
        $where[] = "booking_date <= '$end_date'";
    }

    $sql = "SELECT * FROM bookings";
    if (count($where) > 0) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY id DESC";

    $result = mysqli_query($db, $sql);
    $total_buy = 0; $total_sell = 0; $total_profit = 0;

    while ($row = mysqli_fetch_assoc($result)) {
        fputcsv($output, [
            $row['serial_no'], td_format_export_date($row['booking_date'] ?? ''), $row['passenger_name'], $row['customer_name'],
            $row['pnr'], $row['service_type'], $row['supplier_name'],
            $row['buying_cost'], $row['selling_cost'], $row['profit'],
            $row['assigned_user'], $row['status']
        ]);
        $total_buy += floatval($row['buying_cost']);
        $total_sell += floatval($row['selling_cost']);
        $total_profit += floatval($row['profit']);
    }

    fputcsv($output, []);
    fputcsv($output, [
        'Total Summary', '', '', '', '', '', 'Total:',
        $total_buy, $total_sell, $total_profit, '', ''
    ]);

    fclose($output);
    exit;
}

if (isset($_POST["export_supplier_report"])) {
    $supplier = mysqli_real_escape_string($db, $_POST["supplier"]);
    $start_date = mysqli_real_escape_string($db, $_POST["start_date"]);
    $end_date = mysqli_real_escape_string($db, $_POST["end_date"]);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=supplier_report_' . ($supplier == 'all' ? 'all' : strtolower(str_replace(' ', '_', $supplier))) . '_' . date('Y-m-d') . '.csv');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Supplier Booking Report']);
    fputcsv($output, ['Supplier:', $supplier == 'all' ? 'All Suppliers' : $supplier]);
    fputcsv($output, ['Date Range:', ($start_date ? td_format_date_dmy($start_date) : 'Any') . ' to ' . ($end_date ? td_format_date_dmy($end_date) : 'Any')]);
    fputcsv($output, []);

    $where = [];
    if (!empty($start_date)) $where[] = "booking_date >= '$start_date'";
    if (!empty($end_date)) $where[] = "booking_date <= '$end_date'";

    if ($supplier === 'all') {
        fputcsv($output, ['Supplier Name', 'Booking Count', 'Total Buying Cost (₹)', 'Total Selling Cost (₹)', 'Total Profit (₹)']);
        
        $sql = "SELECT supplier_name, COUNT(*) as count, SUM(buying_cost) as total_buy, SUM(selling_cost) as total_sell, SUM(profit) as total_profit FROM bookings";
        if (count($where) > 0) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " GROUP BY supplier_name ORDER BY total_profit DESC";
        
        $result = mysqli_query($db, $sql);
        $grand_count = 0; $grand_buy = 0; $grand_sell = 0; $grand_profit = 0;
        
        while ($row = mysqli_fetch_assoc($result)) {
            fputcsv($output, [
                $row['supplier_name'] ?: 'Unknown', $row['count'], $row['total_buy'], $row['total_sell'], $row['total_profit']
            ]);
            $grand_count += intval($row['count']);
            $grand_buy += floatval($row['total_buy']);
            $grand_sell += floatval($row['total_sell']);
            $grand_profit += floatval($row['total_profit']);
        }
        
        fputcsv($output, []);
        fputcsv($output, ['Grand Total', $grand_count, $grand_buy, $grand_sell, $grand_profit]);
    } else {
        fputcsv($output, [
            'Serial No', 'Booking Date', 'Passenger Name', 'Customer Name', 
            'PNR', 'Ticket Number', 'Service Type', 'Supplier Name', 
            'Buying Cost', 'Selling Cost', 'Profit', 'Assigned User', 'Status'
        ]);
        
        $where[] = "supplier_name = '$supplier'";
        $sql = "SELECT * FROM bookings WHERE " . implode(" AND ", $where) . " ORDER BY id DESC";
        
        $result = mysqli_query($db, $sql);
        $total_buy = 0; $total_sell = 0; $total_profit = 0;
        
        while ($row = mysqli_fetch_assoc($result)) {
            fputcsv($output, [
                $row['serial_no'], $row['booking_date'], $row['passenger_name'], $row['customer_name'],
                $row['pnr'], $row['ticket_number'], $row['service_type'], $row['supplier_name'],
                $row['buying_cost'], $row['selling_cost'], $row['profit'],
                $row['assigned_user'], $row['status']
            ]);
            $total_buy += floatval($row['buying_cost']);
            $total_sell += floatval($row['selling_cost']);
            $total_profit += floatval($row['profit']);
        }
        
        fputcsv($output, []);
        fputcsv($output, [
            'Total Summary', '', '', '', '', '', '', 'Total:',
            $total_buy, $total_sell, $total_profit, '', ''
        ]);
    }

    fclose($output);
    exit;
}

function report_currency($amount) {
    return '&#8377;' . number_format((float) $amount, 0);
}

$today = new DateTimeImmutable('today');
$today_key = $today->format('Y-m-d');
$week_start = $today->modify('monday this week');
$month_start = $today->modify('first day of this month');

$summary_sql = "
    SELECT
        SUM(CASE WHEN booking_date = '{$today_key}' THEN 1 ELSE 0 END) AS today_bookings,
        COALESCE(SUM(CASE WHEN booking_date = '{$today_key}' THEN selling_cost ELSE 0 END), 0) AS today_sales,
        COALESCE(SUM(CASE WHEN booking_date = '{$today_key}' THEN profit ELSE 0 END), 0) AS today_profit,
        SUM(CASE WHEN booking_date BETWEEN '{$week_start->format('Y-m-d')}' AND '{$today_key}' THEN 1 ELSE 0 END) AS week_bookings,
        COALESCE(SUM(CASE WHEN booking_date BETWEEN '{$week_start->format('Y-m-d')}' AND '{$today_key}' THEN selling_cost ELSE 0 END), 0) AS week_sales,
        COALESCE(SUM(CASE WHEN booking_date BETWEEN '{$week_start->format('Y-m-d')}' AND '{$today_key}' THEN profit ELSE 0 END), 0) AS week_profit,
        SUM(CASE WHEN booking_date BETWEEN '{$month_start->format('Y-m-d')}' AND '{$today_key}' THEN 1 ELSE 0 END) AS month_bookings,
        COALESCE(SUM(CASE WHEN booking_date BETWEEN '{$month_start->format('Y-m-d')}' AND '{$today_key}' THEN selling_cost ELSE 0 END), 0) AS month_sales,
        COALESCE(SUM(CASE WHEN booking_date BETWEEN '{$month_start->format('Y-m-d')}' AND '{$today_key}' THEN profit ELSE 0 END), 0) AS month_profit
    FROM bookings
";
$summary_result = mysqli_query($db, $summary_sql);
$summary_row = $summary_result ? (mysqli_fetch_assoc($summary_result) ?: []) : [];
$summary_cards = [
    [
        'label' => 'Today',
        'range' => $today->format('d M Y'),
        'bookings' => (int) ($summary_row['today_bookings'] ?? 0),
        'sales' => (float) ($summary_row['today_sales'] ?? 0),
        'profit' => (float) ($summary_row['today_profit'] ?? 0),
        'class' => 'today',
    ],
    [
        'label' => 'This Week',
        'range' => $week_start->format('d M') . ' - ' . $today->format('d M Y'),
        'bookings' => (int) ($summary_row['week_bookings'] ?? 0),
        'sales' => (float) ($summary_row['week_sales'] ?? 0),
        'profit' => (float) ($summary_row['week_profit'] ?? 0),
        'class' => 'week',
    ],
    [
        'label' => 'This Month',
        'range' => $month_start->format('M Y'),
        'bookings' => (int) ($summary_row['month_bookings'] ?? 0),
        'sales' => (float) ($summary_row['month_sales'] ?? 0),
        'profit' => (float) ($summary_row['month_profit'] ?? 0),
        'class' => 'month',
    ],
];

// Fetch agents for dropdown
$agents_res = mysqli_query($db, "
    SELECT DISTINCT name FROM users 
    UNION 
    SELECT DISTINCT assigned_user FROM bookings WHERE assigned_user != '' AND assigned_user IS NOT NULL
    ORDER BY name ASC
");

// Fetch suppliers for dropdown
$suppliers_res = mysqli_query($db, "
    SELECT DISTINCT supplier_name FROM bookings WHERE supplier_name != '' AND supplier_name IS NOT NULL
    ORDER BY supplier_name ASC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports console | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .report-analytics {
            margin: 22px 0 28px;
        }

        .report-section-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 14px;
        }

        .report-section-heading h2 {
            margin: 0 0 4px;
            color: #102a43;
            font-size: 20px;
        }

        .report-section-heading p {
            margin: 0;
            color: #64748b;
            font-size: 13px;
        }

        .report-summary-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }

        .report-summary-card {
            position: relative;
            overflow: hidden;
            padding: 18px;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
        }

        .report-summary-card::before {
            position: absolute;
            inset: 0 auto 0 0;
            width: 4px;
            content: "";
            background: #0f766e;
        }

        .report-summary-card.week::before {
            background: #2563eb;
        }

        .report-summary-card.month::before {
            background: #7c3aed;
        }

        .report-summary-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .report-summary-head strong {
            display: block;
            color: #102a43;
            font-size: 15px;
        }

        .report-summary-head span {
            display: block;
            margin-top: 3px;
            color: #64748b;
            font-size: 11px;
        }

        .report-booking-count {
            min-width: 42px;
            padding: 7px 9px;
            border-radius: 10px;
            color: #0f766e;
            background: #ecfdf5;
            text-align: center;
            font-size: 18px;
            line-height: 1;
        }

        .week .report-booking-count {
            color: #1d4ed8;
            background: #eff6ff;
        }

        .month .report-booking-count {
            color: #6d28d9;
            background: #f5f3ff;
        }

        .report-booking-count small {
            display: block;
            margin-top: 5px;
            color: inherit;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .report-summary-values {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .report-summary-values span {
            display: block;
            margin-bottom: 4px;
            color: #64748b;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .report-summary-values strong {
            color: #102a43;
            font-size: 14px;
        }

        .report-summary-values .is-profit {
            color: #15803d;
        }

        .report-summary-values .is-loss {
            color: #dc2626;
        }

        .report-export-heading {
            margin: 26px 0 14px;
            color: #102a43;
            font-size: 18px;
        }

        @media (max-width: 900px) {
            .report-summary-grid {
                grid-template-columns: 1fr;
            }

        }

        @media (max-width: 560px) {
            .report-section-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .report-summary-values {
                gap: 8px;
            }

        }
    </style>
    <script>if(localStorage.getItem("sidebar-locked")==="true")document.documentElement.classList.add("sidebar-pref-locked");</script>
    <script src="../../assets/js/sidebar.js" defer></script>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<div class="main">
    <div class="dashboard-title-row">
        <h1>Reports &amp; Analytics</h1>
        <a href="list.php" class="btn btn-secondary">Back to Bookings</a>
    </div>

    <section class="report-analytics" aria-labelledby="analytics-heading">
        <div class="report-section-heading">
            <div>
                <h2 id="analytics-heading">Booking Performance</h2>
                <p>Track booking volume, sales and profit across daily, weekly and monthly periods.</p>
            </div>
        </div>

        <div class="report-summary-grid">
            <?php foreach ($summary_cards as $summary): ?>
                <?php $margin = $summary['sales'] != 0 ? ($summary['profit'] / $summary['sales']) * 100 : 0; ?>
                <article class="report-summary-card <?php echo htmlspecialchars($summary['class']); ?>">
                    <div class="report-summary-head">
                        <div>
                            <strong><?php echo htmlspecialchars($summary['label']); ?></strong>
                            <span><?php echo htmlspecialchars($summary['range']); ?></span>
                        </div>
                        <div class="report-booking-count">
                            <?php echo number_format($summary['bookings']); ?>
                            <small>Bookings</small>
                        </div>
                    </div>
                    <div class="report-summary-values">
                        <div>
                            <span>Sales</span>
                            <strong><?php echo report_currency($summary['sales']); ?></strong>
                        </div>
                        <div>
                            <span>Profit</span>
                            <strong class="<?php echo $summary['profit'] < 0 ? 'is-loss' : 'is-profit'; ?>">
                                <?php echo report_currency($summary['profit']); ?>
                            </strong>
                        </div>
                        <div>
                            <span>Margin</span>
                            <strong class="<?php echo $margin < 0 ? 'is-loss' : 'is-profit'; ?>">
                                <?php echo number_format($margin, 1); ?>%
                            </strong>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

    </section>

    <h2 class="report-export-heading">Download Reports</h2>
    <div class="cards-row" style="grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));">
        
        <!-- 1. Daily Report Card -->
        <div class="card" style="display: flex; flex-direction: column; justify-content: space-between; min-height: 280px;">
            <div>
                <h3 style="font-size: 14px; font-weight: 700; color: var(--accent-color); margin-bottom: 8px;">📅 Daily Report</h3>
                <p style="color: var(--text-secondary); margin-bottom: 20px; font-size: 12px;">Export all booking transactions completed on a single chosen business day.</p>
                <form method="POST">
                    <div class="form-group">
                        <label for="daily_date">Select Date</label>
                        <input type="date" id="daily_date" name="date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
            </div>
            <div style="margin-top: 16px;">
                <button type="submit" name="export_daily_report" style="width: 100%; padding: 11px;">Export Daily CSV</button>
                </form>
            </div>
        </div>

        <!-- 2. Monthly Report Card -->
        <div class="card" style="display: flex; flex-direction: column; justify-content: space-between; min-height: 280px;">
            <div>
                <h3 style="font-size: 14px; font-weight: 700; color: var(--accent-color); margin-bottom: 8px;">📈 Monthly Summary Report</h3>
                <p style="color: var(--text-secondary); margin-bottom: 20px; font-size: 12px;">Export booking and revenue totals for a selected month.</p>
                <form method="POST">
                    <div class="form-group">
                        <label for="monthly_month">Select Month</label>
                        <input type="month" id="monthly_month" name="month" value="<?php echo date('Y-m'); ?>" required>
                    </div>
            </div>
            <div style="margin-top: 16px;">
                <button type="submit" name="export_monthly_report" style="width: 100%; padding: 11px;">Export Monthly CSV</button>
                </form>
            </div>
        </div>

        <!-- 3. Profit Report Card -->
        <div class="card" style="display: flex; flex-direction: column; justify-content: space-between; min-height: 280px;">
            <div>
                <h3 style="font-size: 14px; font-weight: 700; color: var(--accent-color); margin-bottom: 8px;">💰 Profit Report</h3>
                <p style="color: var(--text-secondary); margin-bottom: 20px; font-size: 12px;">Export a detailed profit summary of all bookings, calculating buying, selling costs, and margins.</p>
                <form method="POST">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="profit_start">Start Date</label>
                            <input type="date" id="profit_start" name="start_date">
                        </div>
                        <div class="form-group">
                            <label for="profit_end">End Date</label>
                            <input type="date" id="profit_end" name="end_date">
                        </div>
                    </div>
            </div>
            <div style="margin-top: 16px;">
                <button type="submit" name="export_profit_report" style="width: 100%; padding: 11px; background: #16a34a;">Export Profit CSV</button>
                </form>
            </div>
        </div>

        <!-- 4. User Wise Report Card -->
        <div class="card" style="display: flex; flex-direction: column; justify-content: space-between; min-height: 280px;">
            <div>
                <h3 style="font-size: 14px; font-weight: 700; color: var(--accent-color); margin-bottom: 8px;">👤 User Wise Report</h3>
                <p style="color: var(--text-secondary); margin-bottom: 20px; font-size: 12px;">Export all booking transactions logged by or assigned to a specific agent.</p>
                <form method="POST">
                    <div class="form-group">
                        <label for="agent">Select Agent / User</label>
                        <select id="agent" name="agent" style="width: 100%;">
                            <option value="all">All Agents</option>
                            <?php while ($agent_row = mysqli_fetch_assoc($agents_res)): ?>
                                <option value="<?php echo htmlspecialchars($agent_row['name']); ?>"><?php echo htmlspecialchars($agent_row['name']); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="user_start">Start Date</label>
                            <input type="date" id="user_start" name="start_date">
                        </div>
                        <div class="form-group">
                            <label for="user_end">End Date</label>
                            <input type="date" id="user_end" name="end_date">
                        </div>
                    </div>
            </div>
            <div style="margin-top: 16px;">
                <button type="submit" name="export_user_report" style="width: 100%; padding: 11px;">Export User CSV</button>
                </form>
            </div>
        </div>

        <!-- 5. Supplier Wise Report Card -->
        <div class="card" style="display: flex; flex-direction: column; justify-content: space-between; min-height: 280px;">
            <div>
                <h3 style="font-size: 14px; font-weight: 700; color: var(--accent-color); margin-bottom: 8px;">✈ Supplier Wise Report</h3>
                <p style="color: var(--text-secondary); margin-bottom: 20px; font-size: 12px;">Summarize margins grouped by supplier, or export transactions for a specific supplier.</p>
                <form method="POST">
                    <div class="form-group">
                        <label for="supplier">Select Supplier</label>
                        <select id="supplier" name="supplier" style="width: 100%;">
                            <option value="all">All Suppliers (Summary)</option>
                            <?php while ($sup_row = mysqli_fetch_assoc($suppliers_res)): ?>
                                <option value="<?php echo htmlspecialchars($sup_row['supplier_name']); ?>"><?php echo htmlspecialchars($sup_row['supplier_name']); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="supplier_start">Start Date</label>
                            <input type="date" id="supplier_start" name="start_date">
                        </div>
                        <div class="form-group">
                            <label for="supplier_end">End Date</label>
                            <input type="date" id="supplier_end" name="end_date">
                        </div>
                    </div>
            </div>
            <div style="margin-top: 16px;">
                <button type="submit" name="export_supplier_report" style="width: 100%; padding: 11px; background: #eab308; color: #1e293b;">Export Supplier CSV</button>
                </form>
            </div>
        </div>

    </div>
</div>

</body>
</html>


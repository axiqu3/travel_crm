<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
require_once(__DIR__ . "/../../includes/travel_desk_helper.php");
check_auth('admin');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=entries_export_' . date('Y-m-d') . '.csv');
echo "\xEF\xBB\xBF";

$output = fopen('php://output', 'w');
fputcsv($output, [
    'ID', 'Serial No', 'Booking Date', 'Passenger Name', 'Customer/Agency Name',
    'From City', 'To City', 'Departure Date', 'Departure Time',
    'Arrival Date', 'Arrival Time', 'PNR', 'Ticket Number',
    'Flight Number', 'Airline Name', 'Flight Class', 'Terminal',
    'Seat Number', 'Baggage', 'Booking Reference', 'Fare Basis',
    'Service Type', 'Supplier Name', 'Buying Cost', 'Selling Cost',
    'Profit', 'Paid Amount', 'Payment Method', 'Assigned User', 'Status'
]);

$where = [];
if (!empty($_GET['ids'])) {
    $ids = array_values(array_filter(array_map('intval', explode(',', $_GET['ids'])), fn($v) => $v > 0));
    if (!empty($ids)) {
        $where[] = 'id IN (' . implode(',', $ids) . ')';
    }
} else {
    $from_date = trim((string) ($_GET['from_date'] ?? ($_GET['start_date'] ?? '')));
    $to_date = trim((string) ($_GET['to_date'] ?? ($_GET['end_date'] ?? '')));
    $staff = trim((string) ($_GET['staff'] ?? ($_GET['agent'] ?? '')));
    $status = trim((string) ($_GET['status'] ?? ''));

    if ($from_date !== '') {
        $where[] = "booking_date >= '" . mysqli_real_escape_string($db, $from_date) . "'";
    }
    if ($to_date !== '') {
        $where[] = "booking_date <= '" . mysqli_real_escape_string($db, $to_date) . "'";
    }
    if ($staff !== '' && $staff !== 'All') {
        $safe_staff = mysqli_real_escape_string($db, $staff);
        $where[] = "(assigned_user = '$safe_staff' OR created_by = '$safe_staff')";
    }
    if ($status !== '' && $status !== 'All') {
        $where[] = "status = '" . mysqli_real_escape_string($db, $status) . "'";
    }
}

$where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
$result = mysqli_query($db, "SELECT * FROM bookings $where_sql ORDER BY id DESC");

while ($row = mysqli_fetch_assoc($result)) {
    fputcsv($output, [
        $row['id'], $row['serial_no'], td_format_export_date($row['booking_date'] ?? ''), $row['passenger_name'], $row['customer_name'],
        $row['from_city'], $row['to_city'], td_format_export_date($row['departure_date'] ?? ''), $row['departure_time'],
        td_format_export_date($row['arrival_date'] ?? ''), $row['arrival_time'], $row['pnr'], $row['ticket_number'],
        $row['flight_number'], $row['airline_name'], $row['flight_class'], $row['terminal'],
        $row['seat_number'], $row['baggage'], $row['booking_ref'], $row['fare_basis'],
        $row['service_type'], $row['supplier_name'], $row['buying_cost'], $row['selling_cost'],
        $row['profit'], $row['paid_amount'] ?? 0, $row['payment_method'], $row['assigned_user'], $row['status']
    ]);
}

fclose($output);
exit;

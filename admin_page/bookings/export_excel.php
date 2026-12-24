<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
require_once(__DIR__ . "/../../includes/travel_desk_helper.php");
check_auth('admin');

$allowedServices = ['entries', 'all', 'hotel', 'flight', 'package', 'tour', 'visa', 'insurance', 'transfer', 'cruise', 'car_rental', 'api_xml', 'white_label', 'corporate_travel'];
$selectedService = strtolower(trim((string) ($_GET['export_service'] ?? 'entries')));
if (!in_array($selectedService, $allowedServices, true)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['message' => 'Please select a valid service type.']);
    exit;
}

$isValidDate = static function ($value) {
    if ($value === '') return true;
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};

$startDate = trim((string) ($_GET['from_date'] ?? ($_GET['start_date'] ?? '')));
$endDate = trim((string) ($_GET['to_date'] ?? ($_GET['end_date'] ?? '')));
$agent = trim((string) ($_GET['staff'] ?? ($_GET['agent'] ?? '')));
if ($agent === 'All') $agent = '';
$customerType = trim((string) ($_GET['customer_type'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
if ($statusFilter === 'All') $statusFilter = '';
$serviceFilter = trim((string) ($_GET['service'] ?? 'All'));
$idsRaw = trim((string) ($_GET['ids'] ?? ''));

if (!$isValidDate($startDate) || !$isValidDate($endDate) || strlen($agent) > 255 || strlen($customerType) > 100) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['message' => 'One or more export filters are invalid.']);
    exit;
}

$where = [];
$params = [];
if ($idsRaw !== '') {
    $ids = array_values(array_filter(array_map('intval', explode(',', $idsRaw)), fn($v) => $v > 0));
    if (!empty($ids)) {
        $where[] = 'b.id IN (' . implode(',', $ids) . ')';
    }
}
if ($startDate !== '') {
    $where[] = 'b.booking_date >= ?';
    $params[] = $startDate;
}
if ($endDate !== '') {
    $where[] = 'b.booking_date <= ?';
    $params[] = $endDate;
}
if ($agent !== '') {
    $where[] = '(b.assigned_user = ? OR b.created_by = ?)';
    $params[] = $agent;
    $params[] = $agent;
}
if ($customerType !== '') {
    $where[] = 'b.customer_type = ?';
    $params[] = $customerType;
}
if ($statusFilter !== '') {
    $where[] = 'b.status = ?';
    $params[] = $statusFilter;
}
if (!in_array($selectedService, ['all', 'entries'], true)) {
    $where[] = booking_export_service_case_sql('b') . ' = ?';
    $params[] = $selectedService;
}
$serviceSql = td_entries_service_filter_sql($serviceFilter, 'b');
if ($serviceSql !== '') {
    $where[] = $serviceSql;
}

$sql = "SELECT b.*,
        COALESCE(NULLIF(cm.mobile, ''), NULLIF(cmn.mobile, ''), NULLIF(c.mobile, ''), '') AS customer_phone,
        COALESCE(NULLIF(cm.email, ''), NULLIF(cmn.email, ''), NULLIF(c.email, ''), '') AS customer_email
    FROM bookings b
    LEFT JOIN customer_master cm ON cm.id = b.customer_master_id
    LEFT JOIN customer_master cmn ON cmn.id = (
        SELECT MAX(cm2.id) FROM customer_master cm2 WHERE cm2.name = b.customer_name
    )
    LEFT JOIN customers c ON c.id = (
        SELECT MAX(c2.id) FROM customers c2 WHERE c2.name = b.customer_name
    )";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= $selectedService === 'entries'
    ? ' ORDER BY b.booking_date DESC, b.id ASC'
    : ' ORDER BY CAST(b.serial_no AS UNSIGNED) DESC, b.id DESC';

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

$result = mysqli_stmt_get_result($statement);
$bookings = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
mysqli_stmt_close($statement);

if (!$bookings) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['message' => 'No matching bookings were found for this export.']);
    exit;
}

$exportFormat = strtolower(trim((string) ($_GET['format'] ?? 'xlsx')));
$baseFilename = 'bookings_' . $selectedService . '_' . date('Y-m-d');
if ($selectedService === 'entries') {
    booking_export_send_entries_grouped($bookings, $baseFilename, $exportFormat);
}
booking_export_send_response(booking_export_columns($selectedService), $bookings, $baseFilename, $exportFormat);

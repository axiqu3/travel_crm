<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
require_once(__DIR__ . "/../../includes/travel_desk_helper.php");
require_once(__DIR__ . "/../../includes/booking_export.php");
check_auth();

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
$customerType = trim((string) ($_GET['customer_type'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
if ($statusFilter === 'All') $statusFilter = '';
$serviceFilter = trim((string) ($_GET['service'] ?? 'All'));
$idsRaw = trim((string) ($_GET['ids'] ?? ''));
$userName = (string) ($_SESSION['user_name'] ?? '');

if (!$isValidDate($startDate) || !$isValidDate($endDate) || strlen($customerType) > 100 || $userName === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['message' => 'One or more export filters are invalid.']);
    exit;
}

$scope_ctx = td_get_scope_context($db, false);
$scope_cond = td_scope_sql($db, $scope_ctx, 'b', 'bookings');
$where = ['1=1'];
if ($scope_cond !== '') {
    $where[] = ltrim(preg_replace('/^\s*AND\s+/i', '', $scope_cond));
}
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
    )
    WHERE " . implode(' AND ', $where) . ($selectedService === 'entries' ? '
    ORDER BY b.booking_date DESC, b.id ASC' : '
    ORDER BY CAST(b.serial_no AS UNSIGNED) DESC, b.id DESC');

$statement = mysqli_prepare($db, $sql);
if (!$statement || !mysqli_stmt_execute($statement, $params)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['message' => 'The booking export could not be generated.']);
    exit;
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
$isHayaUser = function_exists('td_is_haya_user') && td_is_haya_user();
if ($selectedService === 'entries') {
    $groupOverrides = $isHayaUser ? [
        'entries' => 'ticket_format_v2',
        'hotel_voucher' => 'hotel_voucher_v2',
    ] : [];
    booking_export_send_entries_grouped($bookings, $baseFilename, $exportFormat, $groupOverrides);
}
$serviceColumnMap = $isHayaUser ? [
    'flight' => 'ticket_format_v2',
    'hotel' => 'hotel_voucher_v2',
] : [];
$columnService = $serviceColumnMap[$selectedService] ?? $selectedService;
booking_export_send_response(booking_export_columns($columnService), $bookings, $baseFilename, $exportFormat);

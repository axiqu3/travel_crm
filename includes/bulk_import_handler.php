<?php
/**
 * Shared Bulk Import Handler for Travel CRM
 * Centralizes duplicate checks, validations, OCR parser, imports, and history view.
 */

require_once __DIR__ . '/session_bootstrap.php';
td_start_session();

require_once(__DIR__ . '/booking_ocr_helper.php');
require_once(__DIR__ . '/travel_desk_helper.php');

// Generate CSRF Token if not set
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Helper to sanitize database inserts
function esc($val) {
    global $db;
    return mysqli_real_escape_string($db, trim((string)$val));
}

// Handle AJAX actions
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    // CSRF Token Validation
    $req_token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($req_token) || !hash_equals($_SESSION['csrf_token'], $req_token)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'CSRF verification failed.']);
        exit;
    }

    $action = $_GET['action'];

    if ($action === 'fetch_google_sheet') {
        $url = $_POST['url'] ?? '';
        if (empty($url)) {
            echo json_encode(['status' => 'error', 'message' => 'Google Sheet URL is required.']);
            exit;
        }

        // Convert Google Sheets edit link to CSV export link
        $export_url = $url;
        if (preg_match('/\/spreadsheets\/d\/([a-zA-Z0-9-_]+)/i', $url, $matches)) {
            $spreadsheet_id = $matches[1];
            $export_url = "https://docs.google.com/spreadsheets/d/{$spreadsheet_id}/export?format=csv";
        }

        // Fetch CSV contents
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 15,
                'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\n"
            ]
        ]);
        $csv_data = @file_get_contents($export_url, false, $ctx);
        if ($csv_data === false) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to fetch Google Sheet data. Please make sure the sheet is public (Anyone with the link can view).']);
            exit;
        }

        echo json_encode(['status' => 'success', 'csv_data' => $csv_data]);
        exit;
    }

    if ($action === 'ocr_process') {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['status' => 'error', 'message' => 'No file uploaded or file upload error.']);
            exit;
        }

        $file_name = $_FILES['file']['name'];
        $file_tmp = $_FILES['file']['tmp_name'];
        $file_size = $_FILES['file']['size'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        // Security check: Uploaded file verification
        $allowed_exts = ['png', 'jpg', 'jpeg', 'pdf', 'txt'];
        if (!in_array($ext, $allowed_exts, true)) {
            echo json_encode(['status' => 'error', 'message' => 'Unsupported file type. Allowed: PNG, JPG, JPEG, PDF, TXT']);
            exit;
        }

        if ($file_size > 10 * 1024 * 1024) { // 10MB limit
            echo json_encode(['status' => 'error', 'message' => 'File size exceeds maximum upload limit of 10MB.']);
            exit;
        }

        $upload_dir = __DIR__ . "/../uploads/tickets/";
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $new_name = time() . "_" . uniqid() . "_" . preg_replace('/[^a-zA-Z0-9._-]/', '', $file_name);
        $target = $upload_dir . $new_name;

        if (move_uploaded_file($file_tmp, $target)) {
            $ocr_error = "";
            $secondary_text = "";
            $text = extract_ticket_text_local($target, realpath($upload_dir), $ocr_error, $secondary_text);

            if (!empty($text)) {
                $global_details = extract_flight_ocr_details($text, $secondary_text);
                $global_pnr = $global_details['pnr'] ?: val_local($text, 'PNR');
                $global_flight = $global_details['flight_number'] ?: val_local($text, 'Flight Number');
                $global_airline = $global_details['airline_name'] ?: val_local($text, 'Airline');
                $global_from = $global_details['from_city'] ?: val_local($text, 'From');
                $global_to = $global_details['to_city'] ?: val_local($text, 'To');
                $global_dep_date = $global_details['departure_date'] ?: val_local($text, 'Departure Date');
                $global_dep_time = $global_details['departure_time'] ?: val_local($text, 'Departure Time');

                $ticket_sections = split_ocr_text_into_tickets_local($text);
                $tickets_extracted = [];

                foreach ($ticket_sections as $part) {
                    $part_details = extract_flight_ocr_details($part);
                    $p_passenger = $part_details['passenger_name'] ?: val_local($part, 'Passenger');
                    if (empty($p_passenger)) {
                        if (preg_match('/\b(?:Mr|Mrs|Ms|Miss|Mstr)\b\.?\s+([a-zA-Z][a-zA-Z \t.\-]{3,})/i', $part, $m)) {
                            $p_passenger = clean_ocr_value_local($m[1]);
                        }
                    }
                    if (empty($p_passenger)) {
                        $first_line = trim(explode("\n", $part)[0]);
                        if (strlen($first_line) >= 3 && strlen($first_line) <= 45 && !preg_match('/[:=0-9]/', $first_line) && !preg_match('/\b(?:overview|details|summary|booking|pnr|airline|flight|date|from|to|class|seat|cabin|economy|baggage|pax|passenger)\b/i', $first_line)) {
                            $p_passenger = clean_ocr_value_local($first_line);
                        }
                    }

                    $p_pnr = $part_details['pnr'] ?: val_local($part, 'PNR') ?: $global_pnr;
                    $p_ticket = $part_details['ticket_number'] ?: val_local($part, 'Ticket');
                    if (empty($p_ticket)) {
                        $part_without_pin = preg_replace('/\bPIN\s*[:\-]?\s*\d+\b/i', '', $part);
                        if (preg_match('/\b([0-9]{10,16})\b/', $part_without_pin, $m)) {
                            $p_ticket = $m[1];
                        }
                    }
                    $p_flight = $part_details['flight_number'] ?: val_local($part, 'Flight Number') ?: $global_flight;
                    $p_airline = $part_details['airline_name'] ?: val_local($part, 'Airline') ?: $global_airline;
                    if (function_exists('td_resolve_airline_name')) {
                        $p_airline = td_resolve_airline_name($p_airline, $p_ticket, $p_flight);
                    }
                    $p_from = $part_details['from_city'] ?: val_local($part, 'From') ?: $global_from;
                    $p_to = $part_details['to_city'] ?: val_local($part, 'To') ?: $global_to;
                    $p_dep_date = $part_details['departure_date'] ?: val_local($part, 'Departure Date') ?: $global_dep_date;
                    $p_dep_time = $part_details['departure_time'] ?: val_local($part, 'Departure Time') ?: $global_dep_time;

                    // Skip non-booking pages (e.g. promotional or Terms & Conditions pages)
                    if (empty($p_passenger) && empty($p_pnr) && empty($p_ticket) && empty($p_flight)) {
                        continue;
                    }

                    $formatted_date = "";
                    if (!empty($p_dep_date)) {
                        $ts = strtotime($p_dep_date);
                        if ($ts) {
                            $formatted_date = date('Y-m-d', $ts);
                        }
                    }

                    $tickets_extracted[] = [
                        'passenger_name' => $p_passenger,
                        'customer_name' => '',
                        'customer_type' => 'Walk-in Customer',
                        'pnr' => $p_pnr,
                        'ticket_number' => $p_ticket,
                        'travel_date' => $formatted_date,
                        'from_city' => $p_from,
                        'to_city' => $p_to,
                        'departure_time' => $p_dep_time,
                        'flight_number' => $p_flight,
                        'airline_name' => $p_airline,
                        'ocr_confidence' => 85,
                        'file_path' => "uploads/tickets/" . $new_name
                    ];
                }

                echo json_encode([
                    'status' => 'success',
                    'file_path' => "uploads/tickets/" . $new_name,
                    'text' => $text,
                    'tickets' => $tickets_extracted
                ]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'OCR did not extract any text: ' . $ocr_error]);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Failed to store uploaded file.']);
        }
        exit;
    }

    if ($action === 'check_duplicates_and_validate') {
        $raw_data = file_get_contents('php://input');
        $payload = json_decode($raw_data, true);
        $records = $payload['records'] ?? [];

        $results = [];

        foreach ($records as $index => $row) {
            $passenger = trim($row['passenger_name'] ?? '');
            $customer = trim($row['customer_name'] ?? '');
            $pnr = trim($row['pnr'] ?? '');
            $ticket = trim($row['ticket_number'] ?? '');
            $date = trim($row['travel_date'] ?? '');
            $customer_type = trim($row['customer_type'] ?? 'Walk-in Customer');

            // 1. Validation
            $errors = [];
            if (empty($passenger)) {
                $errors[] = "Missing Passenger Name";
            }
            if (empty($pnr)) {
                $errors[] = "Missing PNR Code";
            } elseif (!preg_match('/^[a-zA-Z0-9]{5,8}$/', $pnr)) {
                $errors[] = "Invalid PNR (must be 5-8 alphanumeric characters)";
            }
            if (empty($ticket)) {
                $errors[] = "Missing Ticket Number";
            } elseif (!preg_match('/^\d{10,16}$/', $ticket)) {
                $errors[] = "Invalid Ticket Number (must be 10-16 digits)";
            }
            if (empty($date)) {
                $errors[] = "Missing Travel Date";
            } else {
                $ts = strtotime($date);
                if (!$ts || $ts < strtotime('2000-01-01')) {
                    $errors[] = "Invalid Date format (use YYYY-MM-DD)";
                }
            }
            if (empty($customer)) {
                $errors[] = "Missing Customer / Agency Name";
            }

            $is_valid = empty($errors);

            // 2. Duplicate Detection
            $is_duplicate = false;
            $dup_reason = "";
            $existing_id = null;
            $existing_details = "";

            if ($is_valid) {
                $db_passenger = esc($passenger);
                $db_pnr = esc($pnr);
                $db_ticket = esc($ticket);
                $db_date = date('Y-m-d', strtotime($date));

                // Check PNR duplicate
                $q = "SELECT id, passenger_name, customer_name, ticket_number, departure_date, pnr FROM bookings WHERE pnr = '$db_pnr' LIMIT 1";
                $res = mysqli_query($db, $q);
                if ($res && mysqli_num_rows($res) > 0) {
                    $is_duplicate = true;
                    $row_dup = mysqli_fetch_assoc($res);
                    $dup_reason = "PNR code duplicate";
                    $existing_id = $row_dup['id'];
                    $existing_details = "ID: {$row_dup['id']} | Pax: {$row_dup['passenger_name']} | Ticket: {$row_dup['ticket_number']} | Date: {$row_dup['departure_date']}";
                }

                // Check Ticket Number duplicate
                if (!$is_duplicate) {
                    $q = "SELECT id, passenger_name, customer_name, ticket_number, departure_date, pnr FROM bookings WHERE ticket_number = '$db_ticket' LIMIT 1";
                    $res = mysqli_query($db, $q);
                    if ($res && mysqli_num_rows($res) > 0) {
                        $is_duplicate = true;
                        $row_dup = mysqli_fetch_assoc($res);
                        $dup_reason = "Ticket Number duplicate";
                        $existing_id = $row_dup['id'];
                        $existing_details = "ID: {$row_dup['id']} | Pax: {$row_dup['passenger_name']} | PNR: {$row_dup['pnr']} | Date: {$row_dup['departure_date']}";
                    }
                }

                // Check Passenger + Travel Date duplicate
                if (!$is_duplicate) {
                    $q = "SELECT id, passenger_name, customer_name, ticket_number, departure_date, pnr FROM bookings WHERE passenger_name = '$db_passenger' AND departure_date = '$db_date' LIMIT 1";
                    $res = mysqli_query($db, $q);
                    if ($res && mysqli_num_rows($res) > 0) {
                        $is_duplicate = true;
                        $row_dup = mysqli_fetch_assoc($res);
                        $dup_reason = "Passenger & Travel Date duplicate";
                        $existing_id = $row_dup['id'];
                        $existing_details = "ID: {$row_dup['id']} | PNR: {$row_dup['pnr']} | Ticket: {$row_dup['ticket_number']} | Date: {$row_dup['departure_date']}";
                    }
                }
            }

            $results[] = [
                'index' => $index,
                'valid' => $is_valid,
                'errors' => $errors,
                'is_duplicate' => $is_duplicate,
                'duplicate_reason' => $dup_reason,
                'existing_id' => $existing_id,
                'existing_details' => $existing_details
            ];
        }

        echo json_encode(['status' => 'success', 'results' => $results]);
        exit;
    }

    if ($action === 'import_records') {
        $raw_data = file_get_contents('php://input');
        $payload = json_decode($raw_data, true);
        $records = $payload['records'] ?? [];
        $file_name = esc($payload['file_name'] ?? 'Manual/Direct');
        $file_type = esc($payload['file_type'] ?? 'JSON');

        $start_time = microtime(true);

        $total = count($records);
        $imported = 0;
        $failed = 0;
        $duplicates = 0;

        $detailed_log = [];

        // Begin Transaction
        mysqli_begin_transaction($db);

        try {
            // Get Serial Numbers
            $max_serial_res = mysqli_query($db, "SELECT MAX(CAST(serial_no AS UNSIGNED)) AS max_serial FROM bookings WHERE serial_no REGEXP '^[0-9]+$'");
            $max_serial_row = mysqli_fetch_assoc($max_serial_res);
            $max_serial_val = intval($max_serial_row['max_serial'] ?? 0);
            $max_id_res = mysqli_query($db, "SELECT MAX(id) AS max_id FROM bookings");
            $max_id_row = mysqli_fetch_assoc($max_id_res);
            $max_id_val = intval($max_id_row['max_id'] ?? 0);
            $next_serial = max($max_serial_val, $max_id_val) + 1;

            $username = $_SESSION['user_name'] ?? 'System';

            foreach ($records as $row) {
                $row_action = $row['action'] ?? 'insert'; // 'insert', 'replace', or 'skip'

                if ($row_action === 'skip') {
                    $duplicates++;
                    $detailed_log[] = [
                        'passenger_name' => $row['passenger_name'],
                        'ticket_number' => $row['ticket_number'],
                        'pnr' => $row['pnr'],
                        'status' => 'Skipped',
                        'message' => 'Duplicate row skipped by user preference'
                    ];
                    continue;
                }

                $passenger_name = esc($row['passenger_name']);
                $customer_name = esc($row['customer_name']);
                $customer_type = esc($row['customer_type'] ?? 'Walk-in Customer');
                $customer_mobile = esc($row['customer_mobile'] ?? '');
                $customer_email = esc($row['customer_email'] ?? '');
                $pnr = esc($row['pnr']);
                $ticket_number = esc($row['ticket_number']);
                $travel_date = date('Y-m-d', strtotime($row['travel_date']));
                
                $from_city = esc($row['from_city'] ?? '');
                $to_city = esc($row['to_city'] ?? '');
                $departure_time = esc($row['departure_time'] ?? '');
                $flight_number = esc($row['flight_number'] ?? '');
                $raw_airline_name = trim((string) ($row['airline_name'] ?? ''));
                if (function_exists('td_resolve_airline_name')) {
                    $raw_airline_name = td_resolve_airline_name($raw_airline_name, $row['ticket_number'] ?? '', $row['flight_number'] ?? '');
                }
                $airline_name = esc($raw_airline_name);
                $buying_cost = floatval($row['buying_cost'] ?? 0);
                $selling_cost = floatval($row['selling_cost'] ?? 0);
                $profit = $selling_cost - $buying_cost;
                $supplier_name = esc($row['supplier_name'] ?? 'Bulk Supplier');
                $payment_method = esc($row['payment_method'] ?? 'Cash');
                $status = esc($row['status'] ?? 'Booked');
                $remarks = esc($row['remarks'] ?? 'Imported in bulk');
                $ticket_path = esc($row['file_path'] ?? '');

                // Create or find customer
                $customer_master_id = 0;
                $customer_search = mysqli_query($db, "SELECT id FROM customer_master WHERE name = '$customer_name' LIMIT 1");
                if ($customer_search && mysqli_num_rows($customer_search) > 0) {
                    $cust_row = mysqli_fetch_assoc($customer_search);
                    $customer_master_id = $cust_row['id'];
                } else {
                    mysqli_query($db, "INSERT INTO customer_master (customer_type, name, mobile, email, created_by) VALUES ('$customer_type', '$customer_name', '$customer_mobile', '$customer_email', '$username')");
                    $customer_master_id = mysqli_insert_id($db);
                }

                if ($row_action === 'replace') {
                    $dup_id = intval($row['existing_id']);
                    // Update booking
                    $q = "UPDATE bookings SET 
                        passenger_name = '$passenger_name', 
                        customer_name = '$customer_name', 
                        customer_type = '$customer_type', 
                        from_city = '$from_city', 
                        to_city = '$to_city', 
                        departure_date = '$travel_date', 
                        departure_time = '$departure_time', 
                        pnr = '$pnr', 
                        ticket_number = '$ticket_number', 
                        flight_number = '$flight_number', 
                        airline_name = '$airline_name', 
                        buying_cost = $buying_cost, 
                        selling_cost = $selling_cost, 
                        profit = $profit, 
                        supplier_name = '$supplier_name', 
                        payment_method = '$payment_method', 
                        status = '$status', 
                        remarks = '$remarks',
                        customer_master_id = $customer_master_id
                        WHERE id = $dup_id";

                    if (mysqli_query($db, $q)) {
                        $imported++;
                        mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$username', 'Updated Booking #$dup_id (Passenger: $passenger_name) via Bulk Import', 'Booking', NOW())");
                        $detailed_log[] = [
                            'passenger_name' => $passenger_name,
                            'ticket_number' => $ticket_number,
                            'pnr' => $pnr,
                            'status' => 'Replaced',
                            'message' => "Replaced Booking ID: $dup_id"
                        ];
                    } else {
                        throw new Exception("Failed to update duplicate record: " . mysqli_error($db));
                    }

                } else {
                    // Insert new booking
                    $serial = $next_serial++;
                    $q = "INSERT INTO bookings (
                        serial_no, booking_date, passenger_name, customer_name, customer_type, 
                        from_city, to_city, departure_date, departure_time,
                        pnr, ticket_number, flight_number, airline_name, 
                        service_type, supplier_name, buying_cost, selling_cost, 
                        profit, payment_method, assigned_user, status, remarks, ticket_path,
                        created_by, customer_master_id
                    ) VALUES (
                        '$serial', NOW(), '$passenger_name', '$customer_name', '$customer_type',
                        '$from_city', '$to_city', '$travel_date', '$departure_time',
                        '$pnr', '$ticket_number', '$flight_number', '$airline_name',
                        'Flight', '$supplier_name', $buying_cost, $selling_cost, 
                        $profit, '$payment_method', '$username', '$status', '$remarks', " . ($ticket_path ? "'$ticket_path'" : "NULL") . ",
                        '$username', $customer_master_id
                    )";

                    if (mysqli_query($db, $q)) {
                        $imported_id = mysqli_insert_id($db);
                        $imported++;

                        // Add attachment if OCR processed ticket
                        if (!empty($ticket_path)) {
                            $file_type_map = ['ticket' => 'Ticket', 'visa' => 'Visa', 'holiday' => 'Voucher', 'voucher' => 'Voucher', 'passport' => 'Passport'];
                            $attachment_type = 'Ticket';
                            $att_name = "Imported Ticket (" . basename($ticket_path) . ")";
                            mysqli_query($db, "INSERT INTO booking_attachments (booking_id, file_path, file_name, file_type) VALUES ($imported_id, '$ticket_path', '$att_name', '$attachment_type')");
                        }

                        mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$username', 'Created Booking #$imported_id (Passenger: $passenger_name) via Bulk Import', 'Booking', NOW())");
                        $detailed_log[] = [
                            'passenger_name' => $passenger_name,
                            'ticket_number' => $ticket_number,
                            'pnr' => $pnr,
                            'status' => 'Imported',
                            'message' => "Created Booking ID: $imported_id"
                        ];
                    } else {
                        throw new Exception("Failed to insert record: " . mysqli_error($db));
                    }
                }
            }

            $end_time = microtime(true);
            $proc_time_ms = round(($end_time - $start_time) * 1000);

            // Log activity
            mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$username', 'Bulk Import Completed: $imported bookings processed', 'Booking', NOW())");

            // Save history
            $json_log = esc(json_encode($detailed_log));
            mysqli_query($db, "INSERT INTO import_history (username, file_name, file_type, total_records, imported_records, failed_records, duplicate_records, processing_time_ms, details) VALUES ('$username', '$file_name', '$file_type', $total, $imported, $failed, $duplicates, $proc_time_ms, '$json_log')");

            // Commit
            mysqli_commit($db);

            echo json_encode([
                'status' => 'success',
                'summary' => [
                    'total' => $total,
                    'imported' => $imported,
                    'failed' => $failed,
                    'duplicates' => $duplicates,
                    'time_ms' => $proc_time_ms
                ]
            ]);

        } catch (Exception $e) {
            mysqli_rollback($db);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'get_import_history') {
        $q = "SELECT id, import_date, username, file_name, file_type, total_records, imported_records, failed_records, duplicate_records, processing_time_ms FROM import_history ORDER BY id DESC LIMIT 50";
        $res = mysqli_query($db, $q);
        $list = [];
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $list[] = $row;
            }
        }
        echo json_encode(['status' => 'success', 'history' => $list]);
        exit;
    }

    if ($action === 'get_import_details') {
        $id = intval($_GET['id']);
        $res = mysqli_query($db, "SELECT details FROM import_history WHERE id = $id");
        if ($res && mysqli_num_rows($res) > 0) {
            $row = mysqli_fetch_assoc($res);
            echo json_encode(['status' => 'success', 'details' => json_decode($row['details'], true)]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Details not found.']);
        }
        exit;
    }

    if ($action === 'download_sample') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=bookings_bulk_import_template.csv');
        echo "\xEF\xBB\xBF"; // UTF-8 BOM

        $output = fopen('php://output', 'w');
        fputcsv($output, [
            'Passenger Name', 'Customer/Agency Name', 'Customer Type', 'Customer Mobile', 'Customer Email', 
            'PNR', 'Ticket Number', 'Travel Date', 'From City', 'To City', 
            'Departure Time', 'Flight Number', 'Airline Name', 'Buying Cost', 'Selling Cost', 
            'Supplier Name', 'Payment Method', 'Status', 'Remarks'
        ]);
        fputcsv($output, [
            'John Doe', 'Direct Client', 'Walk-in Customer', '9876543210', 'john@example.com', 
            'PNR123', '9991234567890', date('Y-m-d'), 'Mumbai', 'Dubai', 
            '10:30', 'EK501', 'Emirates', '15000', '18000', 
            'Supplier A', 'UPI', 'Booked', 'Family trip booking'
        ]);
        fclose($output);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Invalid endpoint action.']);
    exit;
}

// Local helper functions for OCR processing
function ocr_command_exists_local($command) {
    if (file_exists($command) && !is_dir($command)) {
        return true;
    }
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    if (in_array('exec', $disabled, true)) {
        return false;
    }
    $check = stripos(PHP_OS, 'WIN') === 0 ? 'where ' : 'command -v ';
    $output = [];
    $code = 1;
    @exec($check . escapeshellarg($command), $output, $code);
    return $code === 0;
}

function find_ocr_command_local($commands) {
    foreach ($commands as $command) {
        if (ocr_command_exists_local($command)) {
            return $command;
        }
    }
    return null;
}

function run_ocr_command_local($command) {
    $output = [];
    $code = 0;
    @exec($command . " 2>&1", $output, $code);
    return [$code, implode("\n", $output)];
}

function normalize_ticket_text_local($text) {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = preg_replace('/\n{3,}/', "\n\n", $text);
    return trim($text);
}

function clean_ocr_value_local($value) {
    $value = preg_replace('/[ \t]+/', ' ', trim($value));
    $value = preg_replace('/\s*(?:\||,|;)\s*$/', '', $value);
    return trim($value);
}

function extract_ticket_text_local($target, $upload_real, &$error = "", &$secondary_text = "") {
    $target_real = realpath($target);
    if (!$target_real) {
        $error = "Uploaded file could not be read.";
        return "";
    }

    $extension = strtolower(pathinfo($target_real, PATHINFO_EXTENSION));
    $text = extract_booking_ticket_text($target, $upload_real, $error, $secondary_text);
    if ($extension === 'txt' && file_exists($target_real)) {
        @unlink($target_real);
    }
    return $text;
}

function split_ocr_text_into_tickets_local($text) {
    if (empty($text)) return [];
    
    $text = str_replace("\r", "", $text);
    $lines = explode("\n", $text);
    $split_indices = [];
    
    for ($i = 0; $i < count($lines); $i++) {
        $line = trim($lines[$i]);
        if (empty($line)) continue;
        
        $is_ticket_line = false;
        if (stripos($line, 'ticket') !== false && preg_match('/\b\d{10,16}\b/', $line)) {
            $is_ticket_line = true;
        } elseif (preg_match('/^\s*\d{10,16}\s*$/', $line)) {
            $is_ticket_line = true;
        }
        
        if ($is_ticket_line) {
            for ($j = $i - 1; $j >= 0; $j--) {
                $prev_line = trim($lines[$j]);
                if (empty($prev_line)) continue;
                
                if (stripos($prev_line, 'ticket') !== false || preg_match('/\b\d{10,16}\b/', $prev_line)) {
                    break;
                }
                
                if (strlen($prev_line) >= 3 && strlen($prev_line) <= 45 && !preg_match('/[:=]/', $prev_line) && !preg_match('/\b(?:overview|details|summary|booking|pnr|airline|flight|date|from|to|class|seat|cabin|economy|baggage|pax|passenger)\b/i', $prev_line)) {
                    $split_indices[] = $j;
                    break;
                }
                break;
            }
        }
    }
    
    for ($i = 0; $i < count($lines); $i++) {
        $line = trim($lines[$i]);
        if (preg_match('/^(?:Name of Passenger|Passenger Name|Passenger:|pax name|\b(?:Mr|Mrs|Ms|Miss|Mstr)\b\.?\s+[a-zA-Z])/i', $line)) {
            // Skip table header lines containing typical table keywords
            if (preg_match('/\b(?:segment|flight|baggage|status|check\s*in|check-in|hand|gate|pax|passenger)\b/i', $line)) {
                continue;
            }
            if (!in_array($i, $split_indices, true)) {
                $split_indices[] = $i;
            }
        }
    }
    
    sort($split_indices);
    $split_indices = array_unique($split_indices);
    
    $tickets = [];
    if (count($split_indices) <= 1) {
        $tickets[] = $text;
    } else {
        $current_segment = [];
        $first_split_seen = false;
        for ($i = 0; $i < count($lines); $i++) {
            if (in_array($i, $split_indices, true)) {
                if (!$first_split_seen) {
                    $first_split_seen = true;
                } else {
                    $tickets[] = implode("\n", $current_segment);
                    $current_segment = [];
                }
            }
            $current_segment[] = $lines[$i];
        }
        if (!empty($current_segment)) {
            $tickets[] = implode("\n", $current_segment);
        }
    }
    
    $cleaned_tickets = [];
    foreach ($tickets as $ticket) {
        $ticket = trim($ticket);
        if (strlen($ticket) > 40) {
            $cleaned_tickets[] = $ticket;
        }
    }
    
    return empty($cleaned_tickets) ? [$text] : $cleaned_tickets;
}

function val_local($text, $key) {
    if (empty($text)) return "";

    if ($key === 'Passenger') {
        if (preg_match_all('/([a-zA-Z][a-zA-Z \t.\-]{2,})\r?\nTicket\s*(?:number|No)/i', $text, $matches)) {
            return implode(", ", array_map('clean_ocr_value_local', $matches[1]));
        }
    }
    if ($key === 'Ticket') {
        if (preg_match_all('/Ticket\s*(?:number|No|Number|TKT)\s*[:\-]?\s*([0-9]{5,16})/i', $text, $matches)) {
            return implode(", ", array_map('clean_ocr_value_local', $matches[1]));
        }
    }


    $line = '[a-zA-Z0-9 \t\/\-.,]';
    $date = '[0-9]{1,2}[ \t]*[a-zA-Z]{3,9}[ \t]*[0-9]{2,4}|[0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{2,4}|[0-9]{4}[\/\-][0-9]{1,2}[\/\-][0-9]{1,2}';
    $time = '[0-9]{1,2}:[0-9]{2}(?:\s*[aApPmM]*)?';

    $patterns = [
        'Passenger' => [
            '/\b(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?\s+([a-zA-Z][a-zA-Z \t.\-]{1,30}?)(?:\s+(?:[A-Z]{3}\s*(?:\?|\-|to|>|\/|✈)\s*[A-Z]{3}|\b[A-Z]{2}\d{2,5}\b|Cabin|Seat|Economy|Class|CONFIRMED))/i',
            '/\b(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?\s+([a-zA-Z][a-zA-Z \t.\-]{3,})/i',
            '/(?:Passenger|Pax|Traveller|Traveler|Name)(?:\s*Name)?\s*[:\-]?\s*([a-zA-Z][a-zA-Z \t\/.\-]{2,})/i',
            '/^[ \t]*(?:Mstr|Mr|Ms|Mrs|Miss|Mses)\.?\s+([a-zA-Z \t\/.\-]+)/im'
        ],
        'PNR' => [
            '/(?:PNR|Booking\s*(?:Ref|Reference)|Airline\s*PNR)\s*[:\-#]?\s*([A-Z0-9]{5,8})/i'
        ],
        'Ticket' => [
            '/(?:Ticket|TKT|E-?Ticket)(?:\s*(?:Number|No|#|Number\(s\)|number\s*\(s\)))?\s*[:\-#\r\n\s]*\s*([0-9]{3}[\- ]?[0-9]{6,13}|[0-9]{10,16})/i',
            '/\b([0-9]{3}[\- ]?[0-9]{10})\b/'
        ],
        'From' => [
            '/DEPARTURE\s*\n\s*([A-Z]{3})/i',
            '/(?:\d{1,2}\s*[a-zA-Z]{3}\s*\d{0,4})?\s+([a-zA-Z ]+)\s*(?:\([^)]+\))?\s+\d{2}:\d{2}\s+\d{2}:\d{2}\s+[a-zA-Z ]+\s+\d{2}:\d{2}/i',
            '/([a-zA-Z ]+)\s+\d+h\s+\d+m\s+(?:\+\s+)?(?:Non\s*Stop|Stop|Direct)\s+[a-zA-Z\s]+/i',
            '/(?:From|Origin|Departure)\s*[:\-]?\s*(' . $line . '+)/i',
            '/\b([a-zA-Z]{3,15})\s*(?:‘|’|\'|‘|’|\-|to|>|\/|\?|✈)\s*[a-zA-Z ]{3,15}\b/i',
            '/\b([A-Z]{3})\s*(?:-|to|>)\s*[A-Z]{3}\b/i'
        ],
        'To' => [
            '/ARRIVAL\s*\n\s*([A-Z]{3})/i',
            '/(?:\d{1,2}\s*[a-zA-Z]{3}\s*\d{0,4})?\s+[a-zA-Z ]+\s*(?:\([^)]+\))?\s+\d{2}:\d{2}\s+\d{2}:\d{2}\s+([a-zA-Z ]+)\s+\d{2}:\d{2}/i',
            '/[a-zA-Z\s]+\s+\d+h\s+\d+m\s+(?:\+\s+)?(?:Non\s*Stop|Stop|Direct)\s+([a-zA-Z ]+)/i',
            '/(?:To|Destination|Arrival)\s*[:\-]?\s*(' . $line . '+)/i',
            '/\b[a-zA-Z]{3,15}\s*(?:‘|’|\'|‘|’|\-|to|>|\/|\?|✈)\s*([a-zA-Z ]{3,15})\b/i',
            '/\b[A-Z]{3}\s*(?:-|to|>)\s*([A-Z]{3})\b/i'
        ],
        'Departure Date' => [
            '/DEPARTURE\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*\d{2}:\d{2}\s*\n\s*(' . $date . ')/i',
            '/([0-9]{1,2}[ \t]*[a-zA-Z]{3,9}[ \t]*[0-9]{2,4})\s+[a-zA-Z ]+\s*(?:\([^)]+\))?\s+\d{2}:\d{2}/i',
            '/([a-zA-Z]{3}\s+\d{1,2})\s+[a-zA-Z]{3}\s+\d{1,2}/i',
            '/(?:Dep|Departure|Depart|Date)\s*(?:Date)?\s*[:\-]?\s*(' . $date . ')/i',
            '/\b(' . $date . ')\b/i'
        ],
        'Departure Time' => [
            '/DEPARTURE\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*(' . $time . ')/i',
            '/[a-zA-Z ]+\s*(?:\([^)]+\))?\s+(\d{2}:\d{2})\s+\d{2}:\d{2}/i',
            '/(\d{2}:\d{2})\s+\d{2}:\d{2}/',
            '/(?:Dep|Departs|Departure|Depart)(?:\s*Time)?\s*[:\-]?\s*(?:' . $date . ')?\s*(' . $time . ')/i',
            '/\b(' . $time . ')\b/'
        ],
        'Arrival Date' => [
            '/ARRIVAL\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*\d{2}:\d{2}\s*\n\s*(' . $date . ')/i',
            '/[a-zA-Z]{3}\s+\d{1,2}\s+([a-zA-Z]{3}\s+\d{1,2})/i',
            '/Arr(?:ival)?\s*(?:Date)?\s*[:\-]?\s*(' . $date . ')/i'
        ],
        'Arrival Time' => [
            '/ARRIVAL\s*\n\s*[A-Z]{3}\s*\n\s*[A-Z\s]+\s*\n\s*(' . $time . ')/i',
            '/[a-zA-Z ]+\s+(\d{2}:\d{2})\s*$/mi',
            '/\d{2}:\d{2}\s+(\d{2}:\d{2})/',
            '/Arr(?:ival)?(?:\s*Time)?\s*[:\-]?\s*(?:' . $date . ')?\s*(' . $time . ')/i'
        ],
        'Flight Number' => [
            '/(?:Flight|Flt)(?:\s*(?:Number|No))?\s*[:\-#]?\s*([A-Z0-9]{2}\s*[0-9]{2,5}[A-Z]?)/i',
            '/\b(6E\s*[0-9]{3,5})\b/i',
            '/\b([A-Z]{2,3}\s*[0-9]{3,5})\b/i',
            '/\b((?=[A-Z0-9]*[A-Z])[A-Z0-9]{2}\s*[0-9]{2,5}[A-Z]?)\b/'
        ],
        'Airline' => [
            '/^(?!Flight|Flt|No|Booking|Ticket|Passenger)([a-zA-Z ]{3,40})\s+\b[A-Z]{2}\d{2,5}\b/im',
            '/\b(Air India Express|Air India|IndiGo|Emirates|Etihad Airways|Etihad|Qatar Airways|Vistara|SpiceJet|Akasa Air|Oman Air|Saudia|Flydubai)\b/i',
            '/Airline(?: Name)?\s*[:\-]?\s*([a-zA-Z][a-zA-Z \t.&-]+)/i'
        ],
    ];

    $pList = $patterns[$key] ?? ["/$key" . "[: ]*(.*)/i"];
    foreach ($pList as $pattern) {
        if (preg_match($pattern, $text, $m)) {
            $val = clean_ocr_value_local($m[1]);
            if ($val !== "") return $val;
        }
    }

    if ($key === 'Airline') {
        $flight = val_local($text, 'Flight Number');
        if (!empty($flight)) {
            $prefix = strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', $flight), 0, 2));
            $mappings = [
                '6E' => 'IndiGo', 'EY' => 'Etihad Airways', 'EK' => 'Emirates', 'AI' => 'Air India',
                'IX' => 'Air India Express', 'SG' => 'SpiceJet', 'QP' => 'Akasa Air', 'WY' => 'Oman Air',
                'SV' => 'Saudia', 'FZ' => 'Flydubai', 'QR' => 'Qatar Airways', 'UK' => 'Vistara'
            ];
            return $mappings[$prefix] ?? '';
        }
    }
    return "";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Import Center | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <!-- Stylesheets relative to call location -->
    <link rel="stylesheet" href="../../assets/css/style.css">
    
    <!-- Third-party Javascript libraries -->
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.min.js"></script>
    
    <script>
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.worker.min.js';
        if(localStorage.getItem("sidebar-locked")==="true")document.documentElement.classList.add("sidebar-pref-locked");
    </script>
    <script src="../../assets/js/sidebar.js" defer></script>

    <style>
        .import-tab-btn {
            padding: 10px 24px;
            font-size: 14px;
            font-weight: 600;
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
            border-radius: 8px 8px 0 0;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-right: 4px;
            border-bottom: none;
        }
        .import-tab-btn.active {
            background: #fff;
            color: var(--accent-color);
            border-color: var(--border-dark);
            border-bottom: 2px solid #fff;
            position: relative;
            z-index: 10;
        }
        .tab-content {
            background: #fff;
            border: 1px solid var(--border-dark);
            border-radius: 0 12px 12px 12px;
            padding: 24px;
            margin-top: -1px;
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.05);
        }
        .upload-dragzone {
            border: 2px dashed #cbd5e1;
            background: #f8fafc;
            border-radius: 12px;
            padding: 40px 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
        }
        .upload-dragzone:hover, .upload-dragzone.dragover {
            border-color: var(--accent-color);
            background: #f0f9ff;
        }
        .upload-icon {
            font-size: 48px;
            color: #64748b;
        }
        .btn-glow {
            box-shadow: 0 4px 14px 0 rgba(99, 102, 241, 0.4);
        }
        .progress-bar-container {
            width: 100%;
            background-color: #e2e8f0;
            border-radius: 9999px;
            height: 20px;
            overflow: hidden;
            margin: 16px 0;
            position: relative;
        }
        .progress-bar-fill {
            height: 100%;
            background-color: var(--accent-color);
            width: 0%;
            transition: width 0.3s ease;
        }
        .progress-label {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            font-size: 11px;
            font-weight: 700;
            color: #1e293b;
        }
        .preview-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
            font-size: 13px;
        }
        .preview-table th, .preview-table td {
            border: 1px solid var(--border-dark);
            padding: 10px;
            text-align: left;
        }
        .preview-table th {
            background-color: #f8fafc;
            font-weight: 600;
            color: #334155;
        }
        .preview-table tr.has-error {
            background-color: #fef2f2;
        }
        .preview-table tr.has-dup {
            background-color: #fffbeb;
        }
        .badge {
            padding: 3px 8px;
            font-size: 11px;
            font-weight: 600;
            border-radius: 9999px;
            display: inline-block;
        }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        .badge-warning { background: #fef3c7; color: #92400e; }
        .badge-success { background: #dcfce7; color: #166534; }
        .cell-editable {
            outline: none;
            padding: 4px;
            border-radius: 4px;
            transition: background 0.1s;
        }
        .cell-editable:focus {
            background: #fff;
            border: 1px solid var(--accent-color);
            box-shadow: 0 0 0 2px rgba(99, 102, 241, 0.2);
        }
        .mapping-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin: 20px 0;
            padding: 16px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid var(--border-dark);
        }
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.4);
            backdrop-filter: blur(4px);
        }
        .modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 24px;
            border: 1px solid #888;
            width: 80%;
            max-width: 900px;
            border-radius: 12px;
            box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1);
        }
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        .close:hover { color: black; }
    </style>
    <link rel="stylesheet" href="../../assets/css/bulk-import.css">
</head>
<body>

<?php include(__DIR__ . "/sidebar.php"); ?>

<div class="main bulk-import-page">
    <header class="import-page-header">
        <div>
            <h1 class="import-page-title">Bulk Import</h1>
            <p class="import-page-subtitle">Upload booking data, review detected fields and import validated records in one simple workflow.</p>
        </div>
        <div class="import-page-actions">
            <a href="?action=download_sample&csrf_token=<?= $csrf_token ?>" class="btn">Download Template</a>
            <a href="list.php" class="btn btn-secondary">Back to Bookings</a>
        </div>
    </header>

    <nav class="import-tabs" aria-label="Bulk import sections">
        <button type="button" class="import-tab-btn active" data-import-tab="import" aria-selected="true" aria-controls="tab-import" onclick="switchTab('import')">New Import</button>
        <button type="button" class="import-tab-btn" data-import-tab="history" aria-selected="false" aria-controls="tab-history" onclick="switchTab('history')">Import History</button>
    </nav>

    <!-- Tab 1: Bulk Import Center -->
    <div id="tab-import" class="tab-content">
        <div class="import-workflow" aria-label="Import progress">
            <ol class="import-steps">
                <li class="import-step active" data-import-step="upload">
                    <span class="import-step-number">1</span>
                    <span class="import-step-label">Upload file</span>
                </li>
                <li class="import-step" data-import-step="review">
                    <span class="import-step-number">2</span>
                    <span class="import-step-label">Review data</span>
                </li>
                <li class="import-step" data-import-step="complete">
                    <span class="import-step-number">3</span>
                    <span class="import-step-label">Complete</span>
                </li>
            </ol>
        </div>

        <!-- Step 1: Upload Zone -->
        <div id="step-upload">
            <div class="import-layout">
                <div class="import-source-stack">
                    <section class="import-panel">
                        <div class="upload-dragzone" id="drop-zone" role="button" tabindex="0"
                             aria-label="Choose files to import"
                             onclick="document.getElementById('file-input').click()"
                             onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();document.getElementById('file-input').click();}">
                            <span class="upload-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5"/><path d="M5 14v4a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4"/></svg>
                            </span>
                            <h3>Drop files here</h3>
                            <p>Upload a spreadsheet or ticket document. Multiple images can be selected together.</p>
                            <span class="upload-choose-btn">Choose Files</span>
                            <div class="file-type-list" aria-label="Accepted file types">
                                <span>CSV</span>
                                <span>XLSX</span>
                                <span>PDF</span>
                                <span>JPG / PNG</span>
                                <span>ZIP</span>
                            </div>
                            <input type="file" id="file-input" hidden accept=".csv,.xlsx,.xls,.pdf,.zip,.jpg,.jpeg,.png" multiple>
                        </div>
                    </section>

                    <!-- Google Sheets Import Panel -->
                    <section class="import-panel import-sheet-panel">
                        <div>
                            <h2 class="import-panel-heading">Import from Google Sheets</h2>
                            <p class="import-panel-copy">Use a sheet shared as “Anyone with the link can view”.</p>
                        </div>
                        <div class="import-sheet-form">
                            <input type="url" id="gss-url" placeholder="Paste Google Sheets link">
                            <button type="button" onclick="fetchGoogleSheet()">Load Sheet</button>
                        </div>
                    </section>
                </div>

                <aside class="import-panel import-help-panel">
                    <h2 class="import-panel-heading">How it works</h2>
                    <p class="import-panel-copy">The importer checks the data before anything is saved.</p>
                    <ol class="import-help-list">
                        <li class="import-help-item"><span>01</span><div><strong>Upload your file</strong><p>Headers are mapped automatically when possible.</p></div></li>
                        <li class="import-help-item"><span>02</span><div><strong>Review extracted records</strong><p>Edit cells and resolve validation or duplicate warnings.</p></div></li>
                        <li class="import-help-item"><span>03</span><div><strong>Confirm the import</strong><p>Only validated records are written to bookings.</p></div></li>
                        <li class="import-help-item"><span>04</span><div><strong>Document reading</strong><p>PDF, image and ZIP tickets are scanned for booking details.</p></div></li>
                    </ol>
                </aside>
            </div>
        </div>

        <!-- Step 2: Column Mapping Screen -->
        <div id="step-mapping" style="display: none;">
            <section class="import-panel">
                <h3 class="import-panel-heading">Match Spreadsheet Columns</h3>
                <p class="import-panel-copy">Select the spreadsheet column that belongs to each required booking field.</p>
                <div class="mapping-grid" id="mapping-fields"></div>
                <div class="preview-actions">
                    <button type="button" class="btn btn-secondary" onclick="resetImport()">Cancel</button>
                    <button type="button" class="btn" onclick="applyMapping()">Apply &amp; Review</button>
                </div>
            </section>
        </div>

        <!-- Step 3: Import Progress -->
        <div id="step-progress" style="display: none;">
            <section class="import-panel progress-panel">
                <div class="progress-spinner" aria-hidden="true"></div>
                <h3 class="import-panel-heading" id="progress-status">Reading uploaded files...</h3>
                <div class="progress-bar-container">
                    <div class="progress-bar-fill" id="progress-bar"></div>
                    <div class="progress-label" id="progress-percentage">0%</div>
                </div>
                <p class="import-panel-copy" id="progress-detail"></p>
            </section>
        </div>

        <!-- Step 4: Preview & Edit -->
        <div id="step-preview" style="display: none;">
            <section class="import-panel preview-panel">
                <div class="preview-header">
                    <div>
                        <h3 class="import-panel-heading">Review Import Data</h3>
                        <p class="import-panel-copy">Edit any cell before confirming. Validation and duplicate warnings are highlighted.</p>
                    </div>
                    <span id="preview-counts" class="badge badge-success">0 Records Loaded</span>
                </div>
                <div id="preview-tables-container" style="display: flex; flex-direction: column; gap: 24px;"></div>
                <div class="preview-actions">
                    <button type="button" class="btn btn-secondary" onclick="resetImport()">Cancel &amp; Clear</button>
                    <button type="button" class="btn btn-glow" id="btn-submit-import" onclick="executeImport()">Confirm Import</button>
                </div>
            </section>
        </div>

        <!-- Step 5: Summary Report -->
        <div id="step-summary" style="display: none;">
            <section class="import-panel summary-panel">
                <span class="summary-success-icon" aria-hidden="true">&#10003;</span>
                <h2 class="import-panel-heading">Import Complete</h2>
                <p class="import-panel-copy">Your booking records have been processed successfully.</p>
                <div class="summary-stats">
                    <div class="summary-stat">
                        <h4>Total Rows</h4>
                        <h2 id="sum-total">0</h2>
                    </div>
                    <div class="summary-stat success">
                        <h4>Success</h4>
                        <h2 id="sum-imported">0</h2>
                    </div>
                    <div class="summary-stat warning">
                        <h4>Duplicates</h4>
                        <h2 id="sum-duplicates">0</h2>
                    </div>
                    <div class="summary-stat danger">
                        <h4>Failed</h4>
                        <h2 id="sum-failed">0</h2>
                    </div>
                    <div class="summary-stat">
                        <h4>Time Taken</h4>
                        <h2 id="sum-time">0 ms</h2>
                    </div>
                </div>
                <div class="d-flex gap-2 justify-content-center">
                    <button type="button" class="btn btn-secondary" onclick="downloadImportReport()">Download CSV Report</button>
                    <button type="button" class="btn" onclick="resetImport()">Start New Import</button>
                </div>
            </section>
        </div>
    </div>

    <!-- Tab 2: Import History Log -->
    <div id="tab-history" class="tab-content" style="display: none;">
        <section class="import-panel history-panel">
            <h3 class="import-panel-heading">Import History</h3>
            <p class="import-panel-copy">Review previous uploads, processing results and row-level details.</p>
            <div class="history-table-wrap">
                <table class="preview-table">
                    <thead>
                        <tr>
                            <th>Import ID</th>
                            <th>Date & Time</th>
                            <th>User</th>
                            <th>File Name</th>
                            <th>File Type</th>
                            <th>Total Records</th>
                            <th>Success</th>
                            <th>Duplicates</th>
                            <th>Failed</th>
                            <th>Proc. Time</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody id="history-tbody">
                        <tr>
                            <td colspan="11" style="text-align: center; color: #64748b;">Loading history logs...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<!-- Import Details Modal -->
<div id="details-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-title">
    <div class="modal-content">
        <button type="button" class="close" aria-label="Close import details" onclick="closeModal()">&times;</button>
        <h3 id="modal-title" class="import-panel-heading">Import Details</h3>
        <p id="modal-meta" class="import-panel-copy" style="margin-bottom: 16px;"></p>
        
        <div class="modal-table-wrap">
            <table class="preview-table">
                <thead>
                    <tr>
                        <th>Passenger Name</th>
                        <th>Ticket Number</th>
                        <th>PNR</th>
                        <th>Status</th>
                        <th>Log/Reason</th>
                    </tr>
                </thead>
                <tbody id="modal-tbody"></tbody>
            </table>
        </div>
    </div>
</div>

<script>
    // State management variables
    const csrfToken = "<?= $csrf_token ?>";
    let importedRows = [];
    let headersList = [];
    let detectedMapping = {};
    let finalPayload = [];
    let currentFileName = "Manual/Direct";
    let currentFileType = "CSV/Excel";
    let latestReportLog = [];

    // Switch between Import and History Tab
    function switchTab(tab) {
        document.querySelectorAll('.import-tab-btn').forEach(btn => {
            const isActive = btn.dataset.importTab === tab;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        document.querySelectorAll('.tab-content').forEach(cont => cont.style.display = 'none');
        
        if (tab === 'import') {
            document.getElementById('tab-import').style.display = 'block';
        } else {
            document.getElementById('tab-history').style.display = 'block';
            loadImportHistory();
        }
    }

    function setImportStage(stage) {
        const order = ['upload', 'review', 'complete'];
        const currentIndex = order.indexOf(stage);

        document.querySelectorAll('.import-step').forEach(step => {
            const stepIndex = order.indexOf(step.dataset.importStep);
            step.classList.toggle('active', stepIndex === currentIndex);
            step.classList.toggle('complete', stepIndex < currentIndex);
        });
    }

    // Drag and drop event listeners
    const dropZone = document.getElementById('drop-zone');
    ['dragenter', 'dragover'].forEach(eventName => {
        dropZone.addEventListener(eventName, (e) => {
            e.preventDefault();
            dropZone.classList.add('dragover');
        }, false);
    });
    ['dragleave', 'drop'].forEach(eventName => {
        dropZone.addEventListener(eventName, (e) => {
            e.preventDefault();
            dropZone.classList.remove('dragover');
        }, false);
    });

    dropZone.addEventListener('drop', (e) => {
        const dt = e.dataTransfer;
        const files = dt.files;
        handleFiles(files);
    }, false);

    document.getElementById('file-input').addEventListener('change', function(e) {
        handleFiles(this.files);
    });

    // Master function handling file uploads
    function handleFiles(files) {
        if (files.length === 0) return;
        
        // Save metadata
        currentFileName = files[0].name;
        const ext = currentFileName.split('.').pop().toLowerCase();
        
        if (ext === 'xlsx' || ext === 'xls' || ext === 'csv') {
            currentFileType = ext.toUpperCase();
            readSpreadsheet(files[0]);
        } else if (ext === 'pdf') {
            currentFileType = 'PDF';
            readPdf(files[0]);
        } else if (ext === 'zip') {
            currentFileType = 'ZIP';
            readZip(files[0]);
        } else if (['png', 'jpg', 'jpeg'].includes(ext)) {
            currentFileType = 'IMAGE';
            readImages(files);
        } else {
            alert("Unsupported file type. Please upload a valid CSV, Excel, PDF, Image, or ZIP.");
        }
    }

    // Google Sheets link loader
    function fetchGoogleSheet() {
        const url = document.getElementById('gss-url').value.trim();
        if (!url) {
            alert("Please paste a valid Google Sheets URL first.");
            return;
        }

        showProgress("Connecting to Google Sheets...", 20);
        currentFileName = "Google Sheet Sync";
        currentFileType = "Google Sheet";

        const fd = new FormData();
        fd.append('url', url);
        fd.append('csrf_token', csrfToken);

        fetch('?action=fetch_google_sheet', {
            method: 'POST',
            body: fd
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                // Parse CSV contents client-side using SheetJS
                const workbook = XLSX.read(data.csv_data, {type: 'string', cellDates: true});
                const sheet = workbook.Sheets[workbook.SheetNames[0]];
                const rows = XLSX.utils.sheet_to_json(sheet, {header: 1, defval: ""});
                processSpreadsheetRows(rows);
            } else {
                resetImport();
                alert(data.message);
            }
        })
        .catch(err => {
            resetImport();
            alert("Error fetching Google Sheet: " + err.message);
        });
    }

    // Parse Excel and CSV files client-side
    function readSpreadsheet(file) {
        showProgress("Reading Spreadsheet File...", 10);
        const reader = new FileReader();
        reader.onload = function(e) {
            try {
                const data = new Uint8Array(e.target.result);
                const workbook = XLSX.read(data, {type: 'array', cellDates: true});
                const sheet = workbook.Sheets[workbook.SheetNames[0]];
                const rows = XLSX.utils.sheet_to_json(sheet, {header: 1, defval: ""});
                processSpreadsheetRows(rows);
            } catch (err) {
                resetImport();
                alert("Failed to parse Excel file: " + err.message);
            }
        };
        reader.readAsArrayBuffer(file);
    }

    // Processes extracted Excel/CSV raw rows
    function processSpreadsheetRows(rows) {
        if (rows.length < 2) {
            resetImport();
            alert("Spreadsheet file must contain at least a header row and one data row.");
            return;
        }

        headersList = rows[0].map(h => String(h).trim());
        importedRows = rows.slice(1);

        // Required keys
        const required = ['passenger_name', 'customer_name', 'pnr', 'ticket_number', 'travel_date'];
        
        // Auto column mapping logic
        detectedMapping = {};
        const mappingKeywords = {
            passenger_name: ['passenger', 'passenger name', 'pax', 'pax name', 'name'],
            customer_name: ['customer', 'customer name', 'agency', 'agency name', 'client'],
            pnr: ['pnr', 'pnr code', 'booking ref', 'booking reference', 'airline pnr'],
            ticket_number: ['ticket', 'ticket number', 'ticket no', 'tkt', 'tkt no'],
            travel_date: ['travel date', 'departure date', 'date', 'travel_date', 'departure_date']
        };

        // Other optional columns we can capture automatically
        const optionalKeywords = {
            customer_type: ['customer type', 'type'],
            customer_mobile: ['mobile', 'phone', 'customer mobile', 'contact'],
            customer_email: ['email', 'customer email'],
            from_city: ['from', 'origin', 'from city'],
            to_city: ['to', 'destination', 'to city'],
            departure_time: ['time', 'dep time', 'departure time'],
            flight_number: ['flight', 'flight no', 'flight number'],
            airline_name: ['airline', 'carrier', 'airline name'],
            buying_cost: ['buy', 'buying cost', 'cost'],
            selling_cost: ['sell', 'selling cost', 'price'],
            supplier_name: ['supplier', 'vendor'],
            payment_method: ['payment', 'payment method'],
            status: ['status'],
            remarks: ['remarks', 'notes', 'comment']
        };

        // Check exact match
        required.forEach(field => {
            const index = headersList.findIndex(h => mappingKeywords[field].includes(h.toLowerCase()));
            if (index !== -1) detectedMapping[field] = index;
        });

        // Scan optional fields
        Object.keys(optionalKeywords).forEach(field => {
            const index = headersList.findIndex(h => optionalKeywords[field].includes(h.toLowerCase()));
            if (index !== -1) detectedMapping[field] = index;
        });

        // Check if all required fields are mapped
        const missingRequired = required.filter(f => detectedMapping[f] === undefined);
        if (missingRequired.length > 0) {
            // Render manual mapping screen
            showMappingScreen(missingRequired);
        } else {
            // Proceed to duplicate check & preview
            applyMapping();
        }
    }

    // Renders manual column mapping dropdowns
    function showMappingScreen(missingFields) {
        document.getElementById('step-upload').style.display = 'none';
        document.getElementById('step-progress').style.display = 'none';
        document.getElementById('step-mapping').style.display = 'block';
        setImportStage('review');

        const container = document.getElementById('mapping-fields');
        container.innerHTML = '';

        const fieldsToMap = ['passenger_name', 'customer_name', 'pnr', 'ticket_number', 'travel_date'];
        const labels = {
            passenger_name: 'Passenger Name *',
            customer_name: 'Customer / Agency Name *',
            pnr: 'PNR Code *',
            ticket_number: 'Ticket Number *',
            travel_date: 'Travel Date (Departure Date) *'
        };

        fieldsToMap.forEach(field => {
            const formGroup = document.createElement('div');
            formGroup.className = 'form-group';
            
            const label = document.createElement('label');
            label.textContent = labels[field];
            
            const select = document.createElement('select');
            select.id = 'map-' + field;
            select.className = 'form-control';
            select.innerHTML = '<option value="">-- Choose Column --</option>';

            headersList.forEach((header, index) => {
                const isSelected = detectedMapping[field] === index ? 'selected' : '';
                select.innerHTML += `<option value="${index}" ${isSelected}>Column ${index + 1}: ${header}</option>`;
            });

            formGroup.appendChild(label);
            formGroup.appendChild(select);
            container.appendChild(formGroup);
        });
    }

    // Applies column configurations and checks database constraints
    function applyMapping() {
        const required = ['passenger_name', 'customer_name', 'pnr', 'ticket_number', 'travel_date'];
        
        // If manual screen was active, read selections
        if (document.getElementById('step-mapping').style.display === 'block') {
            let hasError = false;
            required.forEach(field => {
                const val = document.getElementById('map-' + field).value;
                if (val === '') {
                    alert('Please map all required columns before proceeding.');
                    hasError = true;
                    return;
                }
                detectedMapping[field] = parseInt(val);
            });
            if (hasError) return;
        }

        document.getElementById('step-mapping').style.display = 'none';
        showProgress("Normalizing and Validating Row Cells...", 40);

        // Convert raw rows to payload structure
        finalPayload = importedRows.map(row => {
            const record = {};
            
            // Required columns
            record.passenger_name = cleanCellVal(row[detectedMapping.passenger_name]);
            record.customer_name = cleanCellVal(row[detectedMapping.customer_name]);
            record.pnr = cleanCellVal(row[detectedMapping.pnr]).toUpperCase();
            record.ticket_number = cleanCellVal(row[detectedMapping.ticket_number]).replace(/[^0-9]/g, '');
            record.travel_date = formatExcelDate(row[detectedMapping.travel_date]);

            // Optional columns
            const optionalFields = [
                'customer_type', 'customer_mobile', 'customer_email', 'from_city', 'to_city', 
                'departure_time', 'flight_number', 'airline_name', 'buying_cost', 'selling_cost', 
                'supplier_name', 'payment_method', 'status', 'remarks'
            ];

            optionalFields.forEach(field => {
                if (detectedMapping[field] !== undefined) {
                    let val = row[detectedMapping[field]];
                    if (field === 'buying_cost' || field === 'selling_cost') {
                        val = parseFloat(String(val).replace(/[^0-9.]/g, '')) || 0;
                    } else {
                        val = cleanCellVal(val);
                    }
                    record[field] = val;
                } else {
                    // Default values
                    if (field === 'customer_type') record.customer_type = 'Walk-in Customer';
                    else if (field === 'buying_cost' || field === 'selling_cost') record[field] = 0;
                    else if (field === 'status') record.status = 'Booked';
                    else if (field === 'payment_method') record.payment_method = 'Cash';
                    else record[field] = '';
                }
            });

            return record;
        });

        // Run validation & duplicate check server-side in batches
        checkDuplicatesAndValidateServer();
    }

    // Helper functions for cell formatting
    function cleanCellVal(val) {
        if (val === undefined || val === null) return '';
        return String(val).trim();
    }

    function formatExcelDate(val) {
        if (!val) return '';
        if (val instanceof Date) {
            return val.toISOString().split('T')[0];
        }
        const str = String(val).trim();
        // check if YYYY-MM-DD
        if (/^\d{4}-\d{2}-\d{2}$/.test(str)) return str;
        // Try standard parse
        const ts = Date.parse(str);
        if (!isNaN(ts)) {
            return new Date(ts).toISOString().split('T')[0];
        }
        return str; // return raw, server validation will catch it
    }

    // PDF processing client-side
    function readPdf(file) {
        showProgress("Analyzing PDF pages...", 10);
        const reader = new FileReader();
        reader.onload = async function() {
            try {
                const typedarray = new Uint8Array(this.result);
                const pdf = await pdfjsLib.getDocument(typedarray).promise;
                const numPages = pdf.numPages;
                
                finalPayload = [];
                showProgress(`Processing 1 of ${numPages} PDF page(s)...`, 20);

                for (let pageNum = 1; pageNum <= numPages; pageNum++) {
                    const progress = Math.round(20 + (pageNum / numPages) * 70);
                    showProgress(`Extracting and processing PDF Page ${pageNum} of ${numPages}...`, progress);

                    const page = await pdf.getPage(pageNum);
                    const textContent = await page.getTextContent();
                    const pageText = textContent.items.map(item => item.str).join(" ");
                    
                    if (pageText.trim().length > 50) {
                        // Digital PDF: parse fields directly via mock upload endpoint by posting text
                        await processPdfPageText(pageText, pageNum);
                    } else {
                        // Scanned PDF: Render page to canvas, convert to blob, and send to OCR API
                        const viewport = page.getViewport({scale: 2.0});
                        const canvas = document.createElement('canvas');
                        const context = canvas.getContext('2d');
                        canvas.height = viewport.height;
                        canvas.width = viewport.width;
                        await page.render({canvasContext: context, viewport: viewport}).promise;
                        
                        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.9));
                        await uploadOcrFileToServer(blob, `page_${pageNum}.jpg`);
                    }
                }

                const mergedPayload = [];
                finalPayload.forEach(item => {
                    const pnrKey = (item.pnr || '').trim().toUpperCase();
                    const paxKey = (item.passenger_name || '').trim().toLowerCase();
                    const existing = pnrKey ? mergedPayload.find(x => (x.pnr || '').trim().toUpperCase() === pnrKey && ((x.passenger_name || '').trim().toLowerCase() === paxKey || !paxKey || !x.passenger_name)) : null;
                    if (existing) {
                        if (!existing.ticket_number && item.ticket_number) existing.ticket_number = item.ticket_number;
                        if (!existing.passenger_name && item.passenger_name) existing.passenger_name = item.passenger_name;
                        if (!existing.flight_number && item.flight_number) existing.flight_number = item.flight_number;
                        if (!existing.airline_name && item.airline_name) existing.airline_name = item.airline_name;
                        if (!existing.from_city && item.from_city) existing.from_city = item.from_city;
                        if (!existing.to_city && item.to_city) existing.to_city = item.to_city;
                        if (!existing.travel_date && item.travel_date) existing.travel_date = item.travel_date;
                        if (!existing.departure_time && item.departure_time) existing.departure_time = item.departure_time;
                    } else {
                        mergedPayload.push(item);
                    }
                });
                finalPayload = mergedPayload;

                if (finalPayload.length === 0) {
                    throw new Error("No bookings extracted from PDF.");
                }
                checkDuplicatesAndValidateServer();

            } catch (err) {
                resetImport();
                alert("Failed to process PDF: " + err.message);
            }
        };
        reader.readAsArrayBuffer(file);
    }

    // Digital PDF text parser caller
    async function processPdfPageText(text, pageNum) {
        // Send page text to parser API to extract details without files
        const fd = new FormData();
        const blob = new Blob([text], {type: 'text/plain'});
        fd.append('file', blob, `page_${pageNum}.txt`);
        fd.append('csrf_token', csrfToken);

        // We can rename file to txt, and we will update allowed extensions in ocr_process to include txt!
        try {
            // Let's modify allowed exts in PHP mentally to allow txt
            const res = await fetch('?action=ocr_process', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (data.status === 'success') {
                data.tickets.forEach(ticket => {
                    finalPayload.push(ticket);
                });
            }
        } catch (err) {
            console.error("Failed to parse text page: " + pageNum, err);
        }
    }

    // Parse ZIP archives containing multiple ticket images
    function readZip(file) {
        showProgress("Extracting ZIP archive...", 15);
        JSZip.loadAsync(file).then(async function(zip) {
            const files = [];
            zip.forEach(function (relativePath, zipEntry) {
                if (!zipEntry.dir && /\.(png|jpe?g)$/i.test(zipEntry.name)) {
                    files.push(zipEntry);
                }
            });
            if (files.length === 0) {
                resetImport();
                alert("No supported images (.png, .jpg, .jpeg) found in ZIP archive.");
                return;
            }

            finalPayload = [];
            const count = files.length;
            
            for (let i = 0; i < count; i++) {
                const entry = files[i];
                const progress = Math.round(15 + ((i + 1) / count) * 75);
                showProgress(`Extracting and OCR processing ZIP image ${i+1} of ${count}...`, progress);

                const blob = await entry.async("blob");
                await uploadOcrFileToServer(blob, entry.name);
            }

            checkDuplicatesAndValidateServer();
        }).catch(err => {
            resetImport();
            alert("Failed to read ZIP file: " + err.message);
        });
    }

    // Process multiple images uploaded
    async function readImages(files) {
        finalPayload = [];
        const count = files.length;
        for (let i = 0; i < count; i++) {
            const progress = Math.round(10 + ((i + 1) / count) * 80);
            showProgress("OCR Processing Image " + (i+1) + " of " + count + "...", progress);
            await uploadOcrFileToServer(files[i], files[i].name);
        }
        checkDuplicatesAndValidateServer();
    }

    // Core function to upload image blobs to Tesseract OCR endpoint
    async function uploadOcrFileToServer(blob, filename) {
        const fd = new FormData();
        fd.append('file', blob, filename);
        fd.append('csrf_token', csrfToken);

        try {
            const res = await fetch('?action=ocr_process', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (data.status === 'success') {
                data.tickets.forEach(ticket => {
                    finalPayload.push(ticket);
                });
            }
        } catch (err) {
            console.error("Failed to run OCR for file: " + filename, err);
        }
    }

    // Batch validation and duplicate checker on the server
    function checkDuplicatesAndValidateServer() {
        showProgress("Verifying records & duplicate analysis...", 80);

        fetch('?action=check_duplicates_and_validate', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({records: finalPayload})
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                // Merge validation results into payload
                data.results.forEach(res => {
                    const idx = res.index;
                    finalPayload[idx].valid = res.valid;
                    finalPayload[idx].errors = res.errors;
                    finalPayload[idx].is_duplicate = res.is_duplicate;
                    finalPayload[idx].duplicate_reason = res.duplicate_reason;
                    finalPayload[idx].existing_id = res.existing_id;
                    finalPayload[idx].existing_details = res.existing_details;
                    
                    // Set default action for duplicates
                    finalPayload[idx].action = res.is_duplicate ? 'skip' : 'insert';
                });
                renderPreviewTable();
            } else {
                resetImport();
                alert("Validation error: " + data.message);
            }
        })
        .catch(err => {
            resetImport();
            alert("Failed to validate records: " + err.message);
        });
    }

    // Renders the editable preview table
    function renderPreviewTable() {
        document.getElementById('step-upload').style.display = 'none';
        document.getElementById('step-mapping').style.display = 'none';
        document.getElementById('step-progress').style.display = 'none';
        document.getElementById('step-preview').style.display = 'block';
        setImportStage('review');

        const tbody = document.getElementById('preview-tbody');
        tbody.innerHTML = '';

        document.getElementById('preview-counts').textContent = finalPayload.length + " Records Loaded";

        finalPayload.forEach((row, index) => {
            const tr = document.createElement('tr');
            if (!row.valid) tr.className = 'has-error';
            else if (row.is_duplicate) tr.className = 'has-dup';

            // Passenger Cell
            const passengerCell = `<td class="cell-editable" contenteditable="true" onblur="updateRowField(${index}, 'passenger_name', this.innerText)">${escapeHtml(row.passenger_name)}</td>`;
            // Customer Cell
            const customerCell = `<td class="cell-editable" contenteditable="true" onblur="updateRowField(${index}, 'customer_name', this.innerText)">${escapeHtml(row.customer_name)}</td>`;
            // PNR Cell
            const pnrCell = `<td class="cell-editable" contenteditable="true" onblur="updateRowField(${index}, 'pnr', this.innerText)">${escapeHtml(row.pnr)}</td>`;
            // Ticket Cell
            const ticketCell = `<td class="cell-editable" contenteditable="true" onblur="updateRowField(${index}, 'ticket_number', this.innerText)">${escapeHtml(row.ticket_number)}</td>`;
            // Travel Date Cell
            const dateCell = `<td class="cell-editable" contenteditable="true" onblur="updateRowField(${index}, 'travel_date', this.innerText)">${escapeHtml(row.travel_date)}</td>`;
            // Route
            const routeCell = `<td>${escapeHtml(row.from_city)} - ${escapeHtml(row.to_city)}</td>`;
            // Flight / Airline
            const flightCell = `<td>${escapeHtml(row.flight_number)} / ${escapeHtml(row.airline_name)}</td>`;
            // Cost Buy / Sell
            const costCell = `<td>B: ${row.buying_cost} / S: ${row.selling_cost}</td>`;

            const groupDiv = document.createElement('div');
            groupDiv.className = 'group-section';
            groupDiv.style.marginBottom = '24px';

            const groupTitle = document.createElement('h4');
            groupTitle.style.color = 'var(--accent-color)';
            groupTitle.style.marginBottom = '12px';
            groupTitle.style.fontSize = '15px';
            groupTitle.style.fontWeight = 'bold';
            groupTitle.style.display = 'flex';
            groupTitle.style.justifyContent = 'space-between';
            groupTitle.textContent = `${serviceType} Bookings (${items.length})`;
            groupDiv.appendChild(groupTitle);

            const tableWrap = document.createElement('div');
            tableWrap.style.overflowX = 'auto';
            tableWrap.style.border = '1px solid var(--border-dark)';
            tableWrap.style.borderRadius = '8px';

            const table = document.createElement('table');
            table.className = 'preview-table';

            let headers = '';
            if (serviceType === 'Passport') {
                headers = `
                    <tr>
                        <th>#</th>
                        <th>Passport No *</th>
                        <th>Type</th>
                        <th>Issuing Country *</th>
                        <th>Country Code</th>
                        <th>Full Name *</th>
                        <th>Customer Name *</th>
                        <th>Surname</th>
                        <th>Given Names</th>
                        <th>Nationality *</th>
                        <th>Gender</th>
                        <th>DOB *</th>
                        <th>Place of Birth</th>
                        <th>Issue Date *</th>
                        <th>Expiry Date *</th>
                        <th>Place of Issue</th>
                        <th>Authority</th>
                        <th>MRZ Line 1</th>
                        <th>MRZ Line 2</th>
                        <th>Validation</th>
                        <th>Duplicate / Action</th>
                    </tr>
                `;
            } else if (serviceType === 'Visa') {
                headers = `
                    <tr>
                        <th>#</th>
                        <th>Full Name *</th>
                        <th>Customer Name</th>
                        <th>Passport No *</th>
                        <th>UID/App No</th>
                        <th>Visa Type *</th>
                        <th>Country *</th>
                        <th>Issue Date *</th>
                        <th>Valid Until *</th>
                        <th>Entry Type</th>
                        <th>Duration</th>
                        <th>Validation</th>
                        <th>Duplicate / Action</th>
                    </tr>
                `;
            } else if (serviceType === 'Voucher') {
                headers = `
                    <tr>
                        <th>#</th>
                        <th>Guest Names *</th>
                        <th>Customer Name</th>
                        <th>Confirmation No *</th>
                        <th>Hotel Name *</th>
                        <th>City *</th>
                        <th>Country</th>
                        <th>Check-in *</th>
                        <th>Check-out *</th>
                        <th>Nights</th>
                        <th>Rooms</th>
                        <th>Meal Plan</th>
                        <th>Validation</th>
                        <th>Duplicate / Action</th>
                    </tr>
                `;
            } else if (serviceType === 'Holiday Package') {
                headers = `
                    <tr>
                        <th>#</th>
                        <th>Guest Names *</th>
                        <th>Customer Name</th>
                        <th>Voucher No *</th>
                        <th>Package Name *</th>
                        <th>Destinations *</th>
                        <th>Country</th>
                        <th>Start Date *</th>
                        <th>End Date *</th>
                        <th>Days</th>
                        <th>Nights</th>
                        <th>Validation</th>
                        <th>Duplicate / Action</th>
                    </tr>
                `;
            } else if (serviceType === 'Insurance') {
                headers = `
                    <tr>
                        <th>#</th>
                        <th>Insured Name *</th>
                        <th>Customer Name</th>
                        <th>Policy No *</th>
                        <th>Provider *</th>
                        <th>Passport No</th>
                        <th>Destination</th>
                        <th>Start Date *</th>
                        <th>End Date *</th>
                        <th>Days</th>
                        <th>Validation</th>
                        <th>Duplicate / Action</th>
                    </tr>
                `;
            } else {
                // Default: Flight / Other
                headers = `
                    <tr>
                        <th>#</th>
                        <th>Passenger Name *</th>
                        <th>Customer Name</th>
                        <th>PNR *</th>
                        <th>Ticket Number *</th>
                        <th>Dep Date *</th>
                        <th>Dep Time</th>
                        <th>Arr Date</th>
                        <th>Arr Time</th>
                        <th>Route (From-To)</th>
                        <th>Flight / Airline</th>
                        <th>Cost (Buy/Sell)</th>
                        <th>Validation</th>
                        <th>Duplicate / Action</th>
                    </tr>
                `;
            }

            // Duplicate dropdown / options
            let dupAction = `None`;
            if (row.is_duplicate) {
                dupAction = `
                    <div style="font-size: 11px; margin-bottom: 4px; color: #92400e;">
                        <strong>Duplicate</strong> (${row.duplicate_reason})<br>
                        <a href="#" onclick="alert('Existing Booking: \\n${row.existing_details}'); return false;" style="text-decoration: underline;">View Existing</a>
                    </div>
                    <select onchange="updateRowAction(${index}, this.value)" style="padding: 4px; font-size: 11px; border-radius: 4px; border: 1px solid #d97706; background: #fff;">
                        <option value="skip" ${row.action === 'skip' ? 'selected' : ''}>Skip (Default)</option>
                        <option value="replace" ${row.action === 'replace' ? 'selected' : ''}>Replace (Overwrite)</option>
                    </select>
                `;
            } else if (!row.valid) {
                dupAction = `<span class="badge badge-danger">Cannot Import</span>`;
            } else {
                dupAction = `<span class="badge badge-success">New Insert</span>`;
            }

            tr.innerHTML = `
                <td>${index + 1}</td>
                ${passengerCell}
                ${customerCell}
                ${pnrCell}
                ${ticketCell}
                ${dateCell}
                ${routeCell}
                ${flightCell}
                ${costCell}
                <td>${valBadge}</td>
                <td>${dupAction}</td>
            `;

            tbody.appendChild(tr);
        });
    }

    // Event updates from cell editing
    function updateRowField(index, field, value) {
        finalPayload[index][field] = value.trim();
        // Re-validate row after changes
        revalidateRow(index);
    }

    function updateRowAction(index, actionVal) {
        finalPayload[index].action = actionVal;
    }

    // Re-evaluates a row client-side and triggers a partial re-validation UI refresh
    function revalidateRow(index) {
        const row = finalPayload[index];
        const errors = [];
        
        if (!row.passenger_name) errors.push("Missing Passenger Name");
        if (!row.pnr) errors.push("Missing PNR");
        else if (!/^[a-zA-Z0-9]{5,8}$/.test(row.pnr)) errors.push("Invalid PNR");
        
        if (!row.ticket_number) errors.push("Missing Ticket Number");
        else if (!/^\d{10,16}$/.test(row.ticket_number)) errors.push("Invalid Ticket Number");
        
        if (!row.travel_date) errors.push("Missing Travel Date");
        else if (!/^\d{4}-\d{2}-\d{2}$/.test(row.travel_date)) errors.push("Invalid Date format");
        
        if (!row.customer_name) errors.push("Missing Customer");

        row.valid = errors.length === 0;
        row.errors = errors;

        // Recheck duplicates & final state
        fetch('?action=check_duplicates_and_validate', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({records: [row]})
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                const res = data.results[0];
                finalPayload[index].valid = res.valid;
                finalPayload[index].errors = res.errors;
                finalPayload[index].is_duplicate = res.is_duplicate;
                finalPayload[index].duplicate_reason = res.duplicate_reason;
                finalPayload[index].existing_id = res.existing_id;
                finalPayload[index].existing_details = res.existing_details;
                
                // Keep chosen replace action if duplicate, otherwise default
                if (res.is_duplicate) {
                    if (finalPayload[index].action !== 'replace') {
                        finalPayload[index].action = 'skip';
                    }
                } else {
                    finalPayload[index].action = 'insert';
                }
                
                renderPreviewTable();
            }
        });
    }

    // Execute bulk import in transaction
    function executeImport() {
        // Filter out completely invalid rows that are not duplicates skipped
        const invalidRows = finalPayload.filter(row => !row.valid);
        if (invalidRows.length > 0) {
            alert("Please fix all validation errors before proceeding with import.");
            return;
        }

        const confirmImport = confirm("Are you sure you want to process these " + finalPayload.length + " bookings?");
        if (!confirmImport) return;

        showProgress("Writing transaction to database...", 90);

        fetch('?action=import_records', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                records: finalPayload,
                file_name: currentFileName,
                file_type: currentFileType
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                latestReportLog = finalPayload; // save for download report
                showSummaryScreen(data.summary);
            } else {
                document.getElementById('step-progress').style.display = 'none';
                document.getElementById('step-preview').style.display = 'block';
                alert("Import failed: " + data.message);
            }
        })
        .catch(err => {
            document.getElementById('step-progress').style.display = 'none';
            document.getElementById('step-preview').style.display = 'block';
            alert("Database Error during import: " + err.message);
        });
    }

    // Show import summary statistics
    function showSummaryScreen(sum) {
        document.getElementById('step-preview').style.display = 'none';
        document.getElementById('step-progress').style.display = 'none';
        document.getElementById('step-summary').style.display = 'block';
        setImportStage('complete');

        document.getElementById('sum-total').textContent = sum.total;
        document.getElementById('sum-imported').textContent = sum.imported;
        document.getElementById('sum-duplicates').textContent = sum.duplicates;
        document.getElementById('sum-failed').textContent = sum.failed;
        document.getElementById('sum-time').textContent = sum.time_ms + " ms";
    }

    // Detailed import report generator
    function downloadImportReport() {
        let csv = "\xEF\xBB\xBFPassenger Name,Customer Name,PNR,Ticket Number,Travel Date,Import Action,Status,Message\n";
        
        latestReportLog.forEach(row => {
            const action = row.action || 'insert';
            let status = 'Succeeded';
            let msg = action === 'replace' ? "Overwrote Booking #" + row.existing_id : 'Inserted Booking';
            
            if (action === 'skip') {
                status = 'Skipped';
                msg = "Duplicate detected: " + row.duplicate_reason;
            }

            csv += `"${escapeCsv(row.passenger_name)}","${escapeCsv(row.customer_name)}","${escapeCsv(row.pnr)}","${escapeCsv(row.ticket_number)}","${escapeCsv(row.travel_date)}","${action}","${status}","${msg}"\n`;
        });

        const blob = new Blob([csv], {type: 'text/csv;charset=utf-8;'});
        const link = document.createElement("a");
        link.href = URL.createObjectURL(blob);
        link.setAttribute("download", "Import_Report_" + new Date().toISOString().split('T')[0] + ".csv");
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    // Fetch and load historical logs
    function loadImportHistory() {
        const tbody = document.getElementById('history-tbody');
        tbody.innerHTML = '<tr><td colspan="11" style="text-align: center; color: #64748b;">Loading history logs...</td></tr>';

        fetch('?action=get_import_history&csrf_token=' + csrfToken)
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                tbody.innerHTML = '';
                if (data.history.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="11" style="text-align: center; color: #64748b;">No import history logs found.</td></tr>';
                    return;
                }
                data.history.forEach(log => {
                    tbody.innerHTML += `
                        <tr>
                            <td>#${log.id}</td>
                            <td>${log.import_date}</td>
                            <td>${escapeHtml(log.username)}</td>
                            <td title="${escapeHtml(log.file_name)}">${escapeHtml(log.file_name.substring(0, 25))}${log.file_name.length > 25 ? '...' : ''}</td>
                            <td><span class="badge" style="background:#e2e8f0; color:#334155;">${escapeHtml(log.file_type)}</span></td>
                            <td><strong>${log.total_records}</strong></td>
                            <td><span class="badge badge-success">${log.imported_records}</span></td>
                            <td><span class="badge badge-warning">${log.duplicate_records}</span></td>
                            <td><span class="badge badge-danger">${log.failed_records}</span></td>
                            <td>${log.processing_time_ms} ms</td>
                            <td><button onclick="viewHistoryDetails(${log.id})" style="padding: 4px 8px; font-size:11px;">View Log</button></td>
                        </tr>
                    `;
                });
            }
        });
    }

    // Modal Details Loader
    function viewHistoryDetails(id) {
        const modal = document.getElementById('details-modal');
        const tbody = document.getElementById('modal-tbody');
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;">Loading details...</td></tr>';
        modal.style.display = 'block';

        fetch(`?action=get_import_details&id=${id}&csrf_token=${csrfToken}`)
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                document.getElementById('modal-title').textContent = "Import Details Log #" + id;
                tbody.innerHTML = '';
                
                data.details.forEach(item => {
                    let badgeClass = 'badge-success';
                    if (item.status === 'Skipped') badgeClass = 'badge-warning';
                    if (item.status === 'Failed') badgeClass = 'badge-danger';

                    tbody.innerHTML += `
                        <tr>
                            <td>${escapeHtml(item.passenger_name)}</td>
                            <td>${escapeHtml(item.ticket_number)}</td>
                            <td>${escapeHtml(item.pnr)}</td>
                            <td><span class="badge ${badgeClass}">${item.status}</span></td>
                            <td>${escapeHtml(item.message)}</td>
                        </tr>
                    `;
                });
            }
        });
    }

    function closeModal() {
        document.getElementById('details-modal').style.display = 'none';
    }

    window.onclick = function(event) {
        const modal = document.getElementById('details-modal');
        if (event.target == modal) {
            modal.style.display = "none";
        }
    }

    // Helper functions
    function showProgress(status, percent) {
        document.getElementById('step-upload').style.display = 'none';
        document.getElementById('step-mapping').style.display = 'none';
        document.getElementById('step-preview').style.display = 'none';
        document.getElementById('step-summary').style.display = 'none';
        document.getElementById('step-progress').style.display = 'block';

        document.getElementById('progress-status').textContent = status;
        document.getElementById('progress-bar').style.width = percent + '%';
        document.getElementById('progress-percentage').textContent = percent + '%';
    }

    function resetImport() {
        document.getElementById('file-input').value = '';
        document.getElementById('gss-url').value = '';
        importedRows = [];
        headersList = [];
        detectedMapping = {};
        finalPayload = [];

        document.getElementById('step-mapping').style.display = 'none';
        document.getElementById('step-preview').style.display = 'none';
        document.getElementById('step-progress').style.display = 'none';
        document.getElementById('step-summary').style.display = 'none';
        document.getElementById('step-upload').style.display = 'block';
        setImportStage('upload');
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function escapeCsv(text) {
        if (!text) return '';
        return String(text).replace(/"/g, '""');
    }
</script>
</body>
</html>

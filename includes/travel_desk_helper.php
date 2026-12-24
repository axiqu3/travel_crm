<?php

/**
 * Shared helpers for Travel Desk workflows (Entries, Collections, Cash book, Dashboard).
 */

function td_ensure_schema($db) {
    $paid_col_res = mysqli_query($db, "SHOW COLUMNS FROM `bookings` LIKE 'paid_amount'");
    $had_paid_col = $paid_col_res && mysqli_num_rows($paid_col_res) > 0;

    ensure_column_exists($db, 'bookings', 'paid_amount', 'DECIMAL(10,2) DEFAULT 0.00');
    ensure_column_exists($db, 'bookings', 'invoiced', 'TINYINT(1) DEFAULT 0');
    ensure_column_exists($db, 'bookings', 'invoiced_at', 'DATETIME NULL');

    if (!$had_paid_col) {
        mysqli_query($db, "UPDATE bookings SET paid_amount = selling_cost WHERE payment_method = 'Cash' AND status <> 'Cancelled' AND selling_cost > 0");
    }

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS collections (
        id INT AUTO_INCREMENT PRIMARY KEY,
        receipt_no VARCHAR(50) NOT NULL,
        collection_date DATE NOT NULL,
        customer_name VARCHAR(255) NOT NULL,
        amount_received DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        payment_type VARCHAR(50) NOT NULL DEFAULT 'Cash',
        staff_name VARCHAR(255) DEFAULT '',
        notes TEXT DEFAULT NULL,
        created_by VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(collection_date),
        INDEX(customer_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS collection_allocations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        collection_id INT NOT NULL,
        booking_id INT NOT NULL,
        allocated_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(collection_id),
        INDEX(booking_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS cash_book_entries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        entry_date DATE NOT NULL,
        doc_no VARCHAR(50) NOT NULL,
        entry_type VARCHAR(50) NOT NULL DEFAULT 'manual',
        party_narration VARCHAR(255) NOT NULL,
        received_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        staff_name VARCHAR(255) DEFAULT '',
        booking_id INT NULL,
        collection_id INT NULL,
        created_by VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(entry_date),
        INDEX(staff_name),
        INDEX(booking_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS cash_book_closures (
        id INT AUTO_INCREMENT PRIMARY KEY,
        close_date DATE NOT NULL,
        staff_name VARCHAR(255) NOT NULL DEFAULT 'All',
        opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        total_received DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        total_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        expected_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        cash_counted DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        difference DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        closed_by VARCHAR(255) DEFAULT '',
        closed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_date_staff (close_date, staff_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
}

function td_format_money($amount, $decimals = 2, $with_symbol = false) {
    $formatted = number_format((float) $amount, $decimals);
    return $with_symbol ? '&#8377;' . $formatted : $formatted;
}

function td_format_date($date_str) {
    if (empty($date_str) || $date_str === '0000-00-00') {
        return '-';
    }
    $ts = strtotime($date_str);
    return $ts ? date('d/m/Y', $ts) : htmlspecialchars($date_str);
}

/**
 * Formats a date string as dd-mm-yyyy for display or text headers.
 */
function td_format_date_dmy($date_str) {
    $raw = trim((string) $date_str);
    if ($raw === '' || $raw === '0000-00-00' || $raw === '0000-00-00 00:00:00') {
        return '';
    }
    $ts = strtotime($raw);
    return $ts !== false ? date('d-m-Y', $ts) : $raw;
}

/**
 * Formats a date string as dd-mm-yyyy wrapped in an Excel text formula
 * so Excel does not auto-reformat it to locale short-date (e.g. dd-mm-yy).
 */
function td_format_export_date($date_str) {
    $formatted = td_format_date_dmy($date_str);
    if ($formatted === '') {
        return '';
    }
    return '="' . $formatted . '"';
}

function td_booking_service_label($service_type) {
    $raw = trim((string) $service_type);
    if ($raw === '') {
        return 'Ticket';
    }
    $map = [
        'flight_ticket' => 'Ticket',
        'flight' => 'Ticket',
        'hotel_voucher' => 'Hotel',
        'hotel' => 'Hotel',
        'visa' => 'Visa',
        'insurance' => 'Insurance',
        'package' => 'Package',
        'passport' => 'Passport',
        'other' => 'Other',
    ];
    $key = strtolower($raw);
    return $map[$key] ?? ucfirst($raw);
}

function td_booking_reference($row) {
    $candidates = [
        $row['ticket_number'] ?? '',
        $row['pnr'] ?? '',
        $row['booking_ref'] ?? '',
        $row['voucher_number'] ?? '',
        $row['visa_app_no'] ?? '',
        $row['insurance_policy_no'] ?? '',
        $row['ref_no'] ?? '',
    ];
    foreach ($candidates as $val) {
        $val = trim((string) $val);
        if ($val !== '') {
            return $val;
        }
    }
    if (!empty($row['serial_no'])) {
        return 'SL-' . str_pad((string) $row['serial_no'], 4, '0', STR_PAD_LEFT);
    }
    return 'SL-' . str_pad((string) ($row['id'] ?? 0), 4, '0', STR_PAD_LEFT);
}

function td_next_doc_no($db, $prefix, $table, $column) {
    $safe_prefix = mysqli_real_escape_string($db, $prefix);
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
    $sql = "SELECT `$column` AS doc FROM `$table` WHERE `$column` LIKE '$safe_prefix-%' ORDER BY id DESC LIMIT 50";
    $res = mysqli_query($db, $sql);
    $max_num = 0;
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/i', trim((string) $row['doc']), $m)) {
                $max_num = max($max_num, (int) $m[1]);
            }
        }
    }
    return $prefix . '-' . str_pad((string) ($max_num + 1), 4, '0', STR_PAD_LEFT);
}

function td_record_sale_cash_entry($db, $booking_id, $booking_date, $selling_cost, $payment_method, $staff_name, $customer_name = '', $created_by = '') {
    $booking_id = (int) $booking_id;
    $selling_cost = round((float) $selling_cost, 2);
    if ($booking_id <= 0 || $selling_cost <= 0) {
        return;
    }

    if (strcasecmp(trim((string) $payment_method), 'Cash') !== 0) {
        return;
    }

    mysqli_query($db, "UPDATE bookings SET paid_amount = $selling_cost WHERE id = $booking_id");

    $exists = mysqli_query($db, "SELECT id FROM cash_book_entries WHERE booking_id = $booking_id AND entry_type = 'sale' LIMIT 1");
    if ($exists && mysqli_num_rows($exists) > 0) {
        return;
    }

    $entry_date = !empty($booking_date) ? $booking_date : date('Y-m-d');
    $doc_no = 'SL-' . str_pad((string) $booking_id, 4, '0', STR_PAD_LEFT);
    $narration = 'Cash sale' . ($customer_name !== '' ? ' - ' . $customer_name : '');

    $stmt = mysqli_prepare($db, "INSERT INTO cash_book_entries (entry_date, doc_no, entry_type, party_narration, received_amount, paid_amount, staff_name, booking_id, created_by) VALUES (?, ?, 'sale', ?, ?, 0, ?, ?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'sssdsis', $entry_date, $doc_no, $narration, $selling_cost, $staff_name, $booking_id, $created_by);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

function td_mark_bookings_invoiced($db, $booking_ids, $actor_name, $scope_user = null) {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $booking_ids), fn($id) => $id > 0)));
    if (empty($ids)) {
        return 0;
    }

    $id_list = implode(',', $ids);
    $scope_sql = '';
    if ($scope_user !== null && $scope_user !== '') {
        $safe_user = mysqli_real_escape_string($db, $scope_user);
        $scope_sql = " AND (assigned_user = '$safe_user' OR created_by = '$safe_user')";
    }

    $sql = "UPDATE bookings SET status = 'Invoiced', invoiced = 1, invoiced_at = NOW() WHERE id IN ($id_list) AND status <> 'Cancelled' $scope_sql";
    if (!mysqli_query($db, $sql)) {
        return 0;
    }

    $affected = mysqli_affected_rows($db);
    if ($affected > 0) {
        $safe_actor = mysqli_real_escape_string($db, $actor_name ?: 'System');
        $safe_action = mysqli_real_escape_string($db, "Marked $affected booking(s) as Invoiced (IDs: $id_list)");
        mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Entries', NOW())");
    }
    return $affected;
}

function td_get_collection_customers($db, $scope_user = null) {
    $scope_sql = '';
    if ($scope_user !== null && $scope_user !== '') {
        $safe_user = mysqli_real_escape_string($db, $scope_user);
        $scope_sql = " AND (assigned_user = '$safe_user' OR created_by = '$safe_user')";
    }

    $customers = [];
    $res = mysqli_query($db, "SELECT customer_name, SUM(GREATEST(selling_cost - COALESCE(paid_amount, 0), 0)) AS total_due FROM bookings WHERE customer_name IS NOT NULL AND customer_name <> '' AND status <> 'Cancelled' $scope_sql GROUP BY customer_name ORDER BY total_due DESC, customer_name ASC");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $customers[$row['customer_name']] = (float) $row['total_due'];
        }
    }

    $cm_res = mysqli_query($db, "SELECT DISTINCT name FROM customer_master WHERE name IS NOT NULL AND name <> '' ORDER BY name ASC");
    if ($cm_res) {
        while ($row = mysqli_fetch_assoc($cm_res)) {
            if (!array_key_exists($row['name'], $customers)) {
                $customers[$row['name']] = 0.0;
            }
        }
    }

    return $customers;
}

function td_get_due_bookings($db, $customer_name = '', $scope_user = null) {
    $where = ["status <> 'Cancelled'", "selling_cost > COALESCE(paid_amount, 0)"];
    if ($customer_name !== '') {
        $safe_cust = mysqli_real_escape_string($db, $customer_name);
        $where[] = "customer_name = '$safe_cust'";
    }
    if ($scope_user !== null && $scope_user !== '') {
        $safe_user = mysqli_real_escape_string($db, $scope_user);
        $where[] = "(assigned_user = '$safe_user' OR created_by = '$safe_user')";
    }

    $sql = "SELECT id, serial_no, booking_date, customer_name, passenger_name, service_type, ticket_number, pnr, booking_ref, voucher_number, visa_app_no, insurance_policy_no, ref_no, selling_cost, COALESCE(paid_amount, 0) AS paid_amount, GREATEST(selling_cost - COALESCE(paid_amount, 0), 0) AS due_amount, status FROM bookings WHERE " . implode(' AND ', $where) . " ORDER BY booking_date ASC, id ASC";
    $rows = [];
    $res = mysqli_query($db, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $row['reference'] = td_booking_reference($row);
            $rows[] = $row;
        }
    }
    return $rows;
}

function td_save_collection($db, $customer_name, $collection_date, $amount_received, $receipt_no, $payment_type, $allocations, $staff_name, $created_by, $scope_user = null) {
    $customer_name = trim((string) $customer_name);
    $collection_date = trim((string) $collection_date) ?: date('Y-m-d');
    $amount_received = round((float) $amount_received, 2);
    $receipt_no = trim((string) $receipt_no);
    $payment_type = trim((string) $payment_type) ?: 'Cash';

    if ($customer_name === '') {
        return ['ok' => false, 'error' => 'Please select a customer.'];
    }
    if ($amount_received <= 0) {
        return ['ok' => false, 'error' => 'Amount received must be greater than zero.'];
    }
    if ($receipt_no === '') {
        $receipt_no = td_next_doc_no($db, 'RV', 'collections', 'receipt_no');
    }

    $allowed_types = ['Cash', 'POS / card', 'Bank transfer', 'Cheque'];
    if (!in_array($payment_type, $allowed_types, true)) {
        $payment_type = 'Cash';
    }

    mysqli_begin_transaction($db);
    try {
        $stmt = mysqli_prepare($db, "INSERT INTO collections (receipt_no, collection_date, customer_name, amount_received, payment_type, staff_name, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            throw new Exception(mysqli_error($db));
        }
        mysqli_stmt_bind_param($stmt, 'sssdsss', $receipt_no, $collection_date, $customer_name, $amount_received, $payment_type, $staff_name, $created_by);
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception(mysqli_stmt_error($stmt));
        }
        $collection_id = mysqli_insert_id($db);
        mysqli_stmt_close($stmt);

        $remaining = $amount_received;
        foreach ($allocations as $booking_id => $alloc_amt) {
            $booking_id = (int) $booking_id;
            $alloc_amt = round((float) $alloc_amt, 2);
            if ($booking_id <= 0 || $alloc_amt <= 0 || $remaining <= 0) {
                continue;
            }
            $scope_sql = '';
            if ($scope_user !== null && $scope_user !== '') {
                $safe_user = mysqli_real_escape_string($db, $scope_user);
                $scope_sql = " AND (assigned_user = '$safe_user' OR created_by = '$safe_user')";
            }
            $bq = mysqli_query($db, "SELECT selling_cost, COALESCE(paid_amount, 0) AS paid_amount FROM bookings WHERE id = $booking_id $scope_sql LIMIT 1");
            if (!$bq || mysqli_num_rows($bq) === 0) {
                continue;
            }
            $brow = mysqli_fetch_assoc($bq);
            $due = max(0, round((float) $brow['selling_cost'] - (float) $brow['paid_amount'], 2));
            $apply = min($alloc_amt, $due, $remaining);
            if ($apply <= 0) {
                continue;
            }

            $astmt = mysqli_prepare($db, "INSERT INTO collection_allocations (collection_id, booking_id, allocated_amount) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($astmt, 'iid', $collection_id, $booking_id, $apply);
            mysqli_stmt_execute($astmt);
            mysqli_stmt_close($astmt);

            mysqli_query($db, "UPDATE bookings SET paid_amount = LEAST(selling_cost, COALESCE(paid_amount, 0) + $apply) WHERE id = $booking_id");
            $remaining = round($remaining - $apply, 2);
        }

        if ($payment_type === 'Cash') {
            $narration = 'Collection - ' . $customer_name;
            $cstmt = mysqli_prepare($db, "INSERT INTO cash_book_entries (entry_date, doc_no, entry_type, party_narration, received_amount, paid_amount, staff_name, collection_id, created_by) VALUES (?, ?, 'collection', ?, ?, 0, ?, ?, ?)");
            mysqli_stmt_bind_param($cstmt, 'sssdsis', $collection_date, $receipt_no, $narration, $amount_received, $staff_name, $collection_id, $created_by);
            mysqli_stmt_execute($cstmt);
            mysqli_stmt_close($cstmt);
        }

        $safe_actor = mysqli_real_escape_string($db, $created_by ?: 'System');
        $safe_action = mysqli_real_escape_string($db, "Recorded collection $receipt_no from $customer_name ($amount_received via $payment_type)");
        mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Collections', NOW())");

        mysqli_commit($db);
        return ['ok' => true, 'collection_id' => $collection_id, 'receipt_no' => $receipt_no];
    } catch (Throwable $e) {
        mysqli_rollback($db);
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function td_get_cash_book_data($db, $entry_date, $staff_filter = 'All') {
    $safe_date = mysqli_real_escape_string($db, $entry_date);
    $staff_filter = trim((string) $staff_filter) ?: 'All';
    $staff_sql = '';
    if ($staff_filter !== 'All') {
        $safe_staff = mysqli_real_escape_string($db, $staff_filter);
        $staff_sql = " AND staff_name = '$safe_staff'";
    }

    // Opening balance: use latest closure before $entry_date if one exists, else cumulative net before $entry_date
    $safe_staff_key = mysqli_real_escape_string($db, $staff_filter);
    $closure_prev_q = mysqli_query($db, "SELECT close_date, cash_counted FROM cash_book_closures WHERE close_date < '$safe_date' AND staff_name = '$safe_staff_key' ORDER BY close_date DESC LIMIT 1");
    $opening_balance = 0.0;
    if ($closure_prev_q && mysqli_num_rows($closure_prev_q) > 0) {
        $prev_closure = mysqli_fetch_assoc($closure_prev_q);
        $opening_balance = (float) $prev_closure['cash_counted'];
        $after_date = mysqli_real_escape_string($db, $prev_closure['close_date']);
        $gap_q = mysqli_query($db, "SELECT COALESCE(SUM(received_amount - paid_amount), 0) AS net FROM cash_book_entries WHERE entry_date > '$after_date' AND entry_date < '$safe_date' $staff_sql");
        if ($gap_q) {
            $opening_balance += (float) (mysqli_fetch_assoc($gap_q)['net'] ?? 0);
        }
    } else {
        $prior_q = mysqli_query($db, "SELECT COALESCE(SUM(received_amount - paid_amount), 0) AS net FROM cash_book_entries WHERE entry_date < '$safe_date' $staff_sql");
        if ($prior_q) {
            $opening_balance = (float) (mysqli_fetch_assoc($prior_q)['net'] ?? 0);
        }
    }

    $entries = [];
    $running = round($opening_balance, 2);
    $total_received = 0.0;
    $total_paid = 0.0;

    $res = mysqli_query($db, "SELECT * FROM cash_book_entries WHERE entry_date = '$safe_date' $staff_sql ORDER BY id ASC");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $rec = round((float) $row['received_amount'], 2);
            $paid = round((float) $row['paid_amount'], 2);
            $running = round($running + $rec - $paid, 2);
            $total_received += $rec;
            $total_paid += $paid;
            $row['running_balance'] = $running;
            $entries[] = $row;
        }
    }

    $today_closure = null;
    $tc_q = mysqli_query($db, "SELECT * FROM cash_book_closures WHERE close_date = '$safe_date' AND staff_name = '$safe_staff_key' LIMIT 1");
    if ($tc_q && mysqli_num_rows($tc_q) > 0) {
        $today_closure = mysqli_fetch_assoc($tc_q);
    }

    return [
        'opening_balance' => round($opening_balance, 2),
        'entries' => $entries,
        'total_received' => round($total_received, 2),
        'total_paid' => round($total_paid, 2),
        'closing_balance' => round($running, 2),
        'closure' => $today_closure,
    ];
}

function td_add_cash_book_entry($db, $entry_date, $entry_type, $party_narration, $received_amount, $paid_amount, $staff_name, $created_by) {
    $prefix_map = [
        'handover' => 'HO',
        'bank_deposit' => 'BD',
        'payment' => 'PV',
        'receipt' => 'CR',
    ];
    $prefix = $prefix_map[$entry_type] ?? 'CB';
    $doc_no = td_next_doc_no($db, $prefix, 'cash_book_entries', 'doc_no');
    $received_amount = round((float) $received_amount, 2);
    $paid_amount = round((float) $paid_amount, 2);

    $stmt = mysqli_prepare($db, "INSERT INTO cash_book_entries (entry_date, doc_no, entry_type, party_narration, received_amount, paid_amount, staff_name, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        return ['ok' => false, 'error' => mysqli_error($db)];
    }
    mysqli_stmt_bind_param($stmt, 'ssssddss', $entry_date, $doc_no, $entry_type, $party_narration, $received_amount, $paid_amount, $staff_name, $created_by);
    $ok = mysqli_stmt_execute($stmt);
    $err = mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);

    if ($ok) {
        $safe_actor = mysqli_real_escape_string($db, $created_by ?: 'System');
        $safe_action = mysqli_real_escape_string($db, "Cash book entry $doc_no: $party_narration");
        mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Cash book', NOW())");
        return ['ok' => true, 'doc_no' => $doc_no];
    }
    return ['ok' => false, 'error' => $err];
}

function td_close_cash_day($db, $close_date, $staff_name, $cash_counted, $closed_by) {
    $data = td_get_cash_book_data($db, $close_date, $staff_name);
    $expected = (float) $data['closing_balance'];
    $cash_counted = round((float) $cash_counted, 2);
    $difference = round($cash_counted - $expected, 2);
    $staff_key = trim((string) $staff_name) ?: 'All';

    $stmt = mysqli_prepare($db, "INSERT INTO cash_book_closures (close_date, staff_name, opening_balance, total_received, total_paid, expected_balance, cash_counted, difference, closed_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE opening_balance = VALUES(opening_balance), total_received = VALUES(total_received), total_paid = VALUES(total_paid), expected_balance = VALUES(expected_balance), cash_counted = VALUES(cash_counted), difference = VALUES(difference), closed_by = VALUES(closed_by), closed_at = CURRENT_TIMESTAMP");
    if (!$stmt) {
        return ['ok' => false, 'error' => mysqli_error($db)];
    }
    mysqli_stmt_bind_param($stmt, 'ssdddddds', $close_date, $staff_key, $data['opening_balance'], $data['total_received'], $data['total_paid'], $expected, $cash_counted, $difference, $closed_by);
    $ok = mysqli_stmt_execute($stmt);
    $err = mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);

    if ($ok) {
        $safe_actor = mysqli_real_escape_string($db, $closed_by ?: 'System');
        $safe_action = mysqli_real_escape_string($db, "Closed cash book for $close_date ($staff_key) with counted $cash_counted");
        mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Cash book', NOW())");
        return ['ok' => true];
    }
    return ['ok' => false, 'error' => $err];
}

function td_get_dashboard_stats($db, $from_date = '', $to_date = '', $scope_user = null) {
    $where = ["status <> 'Cancelled'"];
    if ($from_date !== '') {
        $safe_from = mysqli_real_escape_string($db, $from_date);
        $where[] = "booking_date >= '$safe_from'";
    }
    if ($to_date !== '') {
        $safe_to = mysqli_real_escape_string($db, $to_date);
        $where[] = "booking_date <= '$safe_to'";
    }
    if ($scope_user !== null && $scope_user !== '') {
        $safe_user = mysqli_real_escape_string($db, $scope_user);
        $where[] = "(assigned_user = '$safe_user' OR created_by = '$safe_user')";
    }
    $where_sql = implode(' AND ', $where);

    $kpi_sql = "SELECT
        COALESCE(SUM(selling_cost), 0) AS total_sales,
        COALESCE(SUM(profit), 0) AS service_fee,
        COALESCE(SUM(COALESCE(paid_amount, 0)), 0) AS bookings_paid,
        COALESCE(SUM(GREATEST(selling_cost - COALESCE(paid_amount, 0), 0)), 0) AS still_due
        FROM bookings WHERE $where_sql";
    $kpi_res = mysqli_query($db, $kpi_sql);
    $kpi = $kpi_res ? mysqli_fetch_assoc($kpi_res) : [];

    // Also include standalone collections in range if bookings paid_amount hasn't been used for older records
    $col_where = ["1=1"];
    if ($from_date !== '') {
        $col_where[] = "collection_date >= '" . mysqli_real_escape_string($db, $from_date) . "'";
    }
    if ($to_date !== '') {
        $col_where[] = "collection_date <= '" . mysqli_real_escape_string($db, $to_date) . "'";
    }
    if ($scope_user !== null && $scope_user !== '') {
        $safe_user = mysqli_real_escape_string($db, $scope_user);
        $col_where[] = "(staff_name = '$safe_user' OR created_by = '$safe_user')";
    }
    $col_res = mysqli_query($db, "SELECT COALESCE(SUM(amount_received), 0) AS total_collections FROM collections WHERE " . implode(' AND ', $col_where));
    $total_collections = $col_res ? (float) (mysqli_fetch_assoc($col_res)['total_collections'] ?? 0) : 0.0;

    $bookings_paid = (float) ($kpi['bookings_paid'] ?? 0);
    $collected = max($bookings_paid, $total_collections);

    $staff_sql = "SELECT
        COALESCE(NULLIF(assigned_user, ''), NULLIF(created_by, ''), 'Unassigned') AS staff_name,
        COUNT(*) AS entries_count,
        COALESCE(SUM(selling_cost), 0) AS total_sales,
        COALESCE(SUM(profit), 0) AS service_fee,
        COALESCE(SUM(COALESCE(paid_amount, 0)), 0) AS collected
        FROM bookings
        WHERE $where_sql
        GROUP BY staff_name
        ORDER BY total_sales DESC, entries_count DESC";
    $staff_rows = [];
    $staff_res = mysqli_query($db, $staff_sql);
    if ($staff_res) {
        while ($row = mysqli_fetch_assoc($staff_res)) {
            $staff_rows[] = $row;
        }
    }

    return [
        'sales' => (float) ($kpi['total_sales'] ?? 0),
        'service_fee' => (float) ($kpi['service_fee'] ?? 0),
        'collected' => $collected,
        'still_due' => (float) ($kpi['still_due'] ?? 0),
        'staff_rows' => $staff_rows,
    ];
}

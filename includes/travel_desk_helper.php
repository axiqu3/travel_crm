<?php

/**
 * Shared helpers for Travel Desk workflows (Entries, Collections, Cash book, Dashboard).
 */

require_once __DIR__ . '/customer_search.php';

function td_ensure_all_bookings_columns($db) {
    $res = mysqli_query($db, "SHOW COLUMNS FROM `bookings`");
    if (!$res) {
        return;
    }
    $existing = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $existing[$row['Field']] = true;
    }
    $required = [
        'enquiry_id' => 'INT NULL DEFAULT NULL',
        'serial_no' => "VARCHAR(100) NULL DEFAULT ''",
        'booking_date' => 'DATE NULL DEFAULT NULL',
        'passenger_name' => "VARCHAR(255) NULL DEFAULT ''",
        'customer_name' => "VARCHAR(255) NULL DEFAULT ''",
        'customer_type' => "VARCHAR(100) NULL DEFAULT ''",
        'from_city' => "VARCHAR(100) NULL DEFAULT ''",
        'to_city' => "VARCHAR(100) NULL DEFAULT ''",
        'departure_date' => 'DATE NULL DEFAULT NULL',
        'departure_time' => "VARCHAR(50) NULL DEFAULT ''",
        'arrival_date' => 'DATE NULL DEFAULT NULL',
        'arrival_time' => "VARCHAR(50) NULL DEFAULT ''",
        'pnr' => "VARCHAR(100) NULL DEFAULT ''",
        'ticket_number' => "VARCHAR(100) NULL DEFAULT ''",
        'flight_number' => "VARCHAR(100) NULL DEFAULT ''",
        'airline_name' => "VARCHAR(100) NULL DEFAULT ''",
        'flight_class' => "VARCHAR(100) NULL DEFAULT ''",
        'terminal' => "VARCHAR(50) NULL DEFAULT ''",
        'seat_number' => "VARCHAR(50) NULL DEFAULT ''",
        'baggage' => "VARCHAR(100) NULL DEFAULT ''",
        'booking_ref' => "VARCHAR(100) NULL DEFAULT ''",
        'fare_basis' => "VARCHAR(100) NULL DEFAULT ''",
        'service_type' => "VARCHAR(100) NULL DEFAULT 'Flight'",
        'supplier_name' => "VARCHAR(255) NULL DEFAULT ''",
        'buying_cost' => 'DECIMAL(10,2) NULL DEFAULT 0.00',
        'selling_cost' => 'DECIMAL(10,2) NULL DEFAULT 0.00',
        'profit' => 'DECIMAL(10,2) NULL DEFAULT 0.00',
        'payment_method' => "VARCHAR(100) NULL DEFAULT ''",
        'assigned_user' => "VARCHAR(255) NULL DEFAULT ''",
        'status' => "VARCHAR(50) NULL DEFAULT 'Booked'",
        'remarks' => 'TEXT NULL DEFAULT NULL',
        'ticket_path' => 'VARCHAR(255) NULL DEFAULT NULL',
        'created_by' => "VARCHAR(255) NULL DEFAULT ''",
        'customer_master_id' => 'INT NULL DEFAULT NULL',
        'pax_type' => 'VARCHAR(50) NULL DEFAULT NULL',
        'ticket_type' => 'VARCHAR(50) NULL DEFAULT NULL',
        'issue_date' => 'DATE NULL DEFAULT NULL',
        'refund_eligibility_end_date' => 'DATE NULL DEFAULT NULL',
        'traveler_id' => 'VARCHAR(100) NULL DEFAULT NULL',
        'original_issue' => 'VARCHAR(100) NULL DEFAULT NULL',
        'travel_rbd' => 'VARCHAR(50) NULL DEFAULT NULL',
        'return_rbd' => 'VARCHAR(50) NULL DEFAULT NULL',
        'return_class' => 'VARCHAR(50) NULL DEFAULT NULL',
        'sector' => 'VARCHAR(100) NULL DEFAULT NULL',
        'gds' => 'VARCHAR(50) NULL DEFAULT NULL',
        'booking_staff' => 'VARCHAR(255) NULL DEFAULT NULL',
        'issuing_staff' => 'VARCHAR(255) NULL DEFAULT NULL',
        'ticketing_staff' => 'VARCHAR(255) NULL DEFAULT NULL',
        'last_conj' => 'VARCHAR(100) NULL DEFAULT NULL',
        'tour_code' => 'VARCHAR(100) NULL DEFAULT NULL',
        'region' => 'VARCHAR(100) NULL DEFAULT NULL',
        'branch' => 'VARCHAR(100) NULL DEFAULT NULL',
        'file_number' => 'VARCHAR(100) NULL DEFAULT NULL',
        'additional_ref' => 'VARCHAR(100) NULL DEFAULT NULL',
        'coupon_remark' => 'TEXT NULL DEFAULT NULL',
        'customer_emp_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'voucher_number' => 'VARCHAR(100) NULL DEFAULT NULL',
        'country' => 'VARCHAR(100) NULL DEFAULT NULL',
        'city' => 'VARCHAR(100) NULL DEFAULT NULL',
        'hotel' => 'VARCHAR(100) NULL DEFAULT NULL',
        'origin_country' => 'VARCHAR(100) NULL DEFAULT NULL',
        'supplier_conf_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'hotel_conf_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'guests' => 'TEXT NULL DEFAULT NULL',
        'check_in' => 'DATE NULL DEFAULT NULL',
        'check_out' => 'DATE NULL DEFAULT NULL',
        'room_type' => 'VARCHAR(100) NULL DEFAULT NULL',
        'meals_plan' => 'VARCHAR(100) NULL DEFAULT NULL',
        'no_of_adults' => 'INT NULL DEFAULT NULL',
        'no_of_children' => 'INT NULL DEFAULT NULL',
        'no_of_infants' => 'INT NULL DEFAULT NULL',
        'no_of_rooms' => 'INT NULL DEFAULT NULL',
        'no_of_nights' => 'INT NULL DEFAULT NULL',
        'booking_details' => 'TEXT NULL DEFAULT NULL',
        'rate_per_night' => 'DECIMAL(10,2) NULL DEFAULT NULL',
        'terms_and_conditions' => 'TINYINT(1) NULL DEFAULT 0',
        'pick_up' => 'TINYINT(1) NULL DEFAULT 0',
        'drop_off' => 'TINYINT(1) NULL DEFAULT 0',
        'other_service_type' => 'VARCHAR(100) NULL DEFAULT NULL',
        'ref_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'from_date' => 'DATE NULL DEFAULT NULL',
        'to_date' => 'DATE NULL DEFAULT NULL',
        'document_type' => "VARCHAR(30) NULL DEFAULT 'ticket'",
        'hotel_country' => 'VARCHAR(100) NULL DEFAULT NULL',
        'hotel_city' => 'VARCHAR(100) NULL DEFAULT NULL',
        'hotel_address' => 'VARCHAR(255) NULL DEFAULT NULL',
        'hotel_nights_count' => 'INT NULL DEFAULT NULL',
        'hotel_meal_plan' => 'VARCHAR(100) NULL DEFAULT NULL',
        'hotel_adults_count' => 'INT NULL DEFAULT NULL',
        'hotel_children_count' => 'INT NULL DEFAULT NULL',
        'hotel_guest_names' => 'TEXT NULL DEFAULT NULL',
        'hotel_booking_details' => 'TEXT NULL DEFAULT NULL',
        'visa_entry_type' => 'VARCHAR(50) NULL DEFAULT NULL',
        'visa_duration_days' => 'INT NULL DEFAULT NULL',
        'visa_issue_place' => 'VARCHAR(100) NULL DEFAULT NULL',
        'visa_uid_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'visa_full_name' => 'VARCHAR(255) NULL DEFAULT NULL',
        'visa_nationality' => 'VARCHAR(100) NULL DEFAULT NULL',
        'visa_place_of_birth' => 'VARCHAR(150) NULL DEFAULT NULL',
        'visa_date_of_birth' => 'DATE NULL DEFAULT NULL',
        'visa_passport_type' => 'VARCHAR(50) NULL DEFAULT NULL',
        'visa_passport_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'visa_profession' => 'VARCHAR(150) NULL DEFAULT NULL',
        'other_service_name' => 'VARCHAR(150) NULL DEFAULT NULL',
        'other_reference_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'other_service_date' => 'DATE NULL DEFAULT NULL',
        'other_details' => 'TEXT NULL DEFAULT NULL',
        'other_end_date' => 'DATE NULL DEFAULT NULL',
        'other_country' => 'VARCHAR(100) NULL DEFAULT NULL',
        'other_city' => 'VARCHAR(100) NULL DEFAULT NULL',
        'other_from' => 'VARCHAR(150) NULL DEFAULT NULL',
        'other_to' => 'VARCHAR(150) NULL DEFAULT NULL',
        'passport_number' => 'VARCHAR(100) NULL DEFAULT NULL',
        'passport_type' => 'VARCHAR(50) NULL DEFAULT NULL',
        'passport_issuing_country' => 'VARCHAR(100) NULL DEFAULT NULL',
        'passport_country_code' => 'VARCHAR(10) NULL DEFAULT NULL',
        'passport_full_name' => 'VARCHAR(255) NULL DEFAULT NULL',
        'passport_surname' => 'VARCHAR(150) NULL DEFAULT NULL',
        'passport_given_names' => 'VARCHAR(255) NULL DEFAULT NULL',
        'passport_nationality' => 'VARCHAR(100) NULL DEFAULT NULL',
        'passport_gender' => 'VARCHAR(20) NULL DEFAULT NULL',
        'passport_date_of_birth' => 'DATE NULL DEFAULT NULL',
        'passport_place_of_birth' => 'VARCHAR(150) NULL DEFAULT NULL',
        'passport_date_of_issue' => 'DATE NULL DEFAULT NULL',
        'passport_date_of_expiry' => 'DATE NULL DEFAULT NULL',
        'passport_place_of_issue' => 'VARCHAR(150) NULL DEFAULT NULL',
        'passport_authority' => 'VARCHAR(150) NULL DEFAULT NULL',
        'passport_mrz_line1' => 'VARCHAR(100) NULL DEFAULT NULL',
        'passport_mrz_line2' => 'VARCHAR(100) NULL DEFAULT NULL',
        'insurance_insured_name' => 'VARCHAR(255) NULL DEFAULT NULL',
        'insurance_passport_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'insurance_issue_date' => 'DATE NULL DEFAULT NULL',
        'insurance_days' => 'INT NULL DEFAULT NULL',
        'insurance_premium_amount' => 'DECIMAL(12,2) NULL DEFAULT NULL',
        'insurance_emergency_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'insurance_certificate_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'insurance_coverage_details' => 'TEXT NULL DEFAULT NULL',
        'insurance_remarks' => 'TEXT NULL DEFAULT NULL',
        'package_voucher_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'package_country' => 'VARCHAR(100) NULL DEFAULT NULL',
        'package_guest_names' => 'TEXT NULL DEFAULT NULL',
        'package_days_count' => 'INT NULL DEFAULT NULL',
        'package_nights_count' => 'INT NULL DEFAULT NULL',
        'package_infants_count' => 'INT NULL DEFAULT NULL',
        'package_room_type' => 'VARCHAR(100) NULL DEFAULT NULL',
        'package_transportation' => 'VARCHAR(255) NULL DEFAULT NULL',
        'package_pickup_details' => 'TEXT NULL DEFAULT NULL',
        'package_dropoff_details' => 'TEXT NULL DEFAULT NULL',
        'package_confirmation_no' => 'VARCHAR(100) NULL DEFAULT NULL',
        'package_inclusions' => 'TEXT NULL DEFAULT NULL',
        'package_exclusions' => 'TEXT NULL DEFAULT NULL',
        'package_details' => 'TEXT NULL DEFAULT NULL',
        'package_terms' => 'TEXT NULL DEFAULT NULL',
    ];
    foreach ($required as $col => $def) {
        if (!isset($existing[$col])) {
            mysqli_query($db, "ALTER TABLE `bookings` ADD COLUMN `$col` $def");
        }
    }
}

function td_ensure_schema($db) {
    td_ensure_all_bookings_columns($db);
    $paid_col_res = mysqli_query($db, "SHOW COLUMNS FROM `bookings` LIKE 'paid_amount'");
    $had_paid_col = $paid_col_res && mysqli_num_rows($paid_col_res) > 0;

    ensure_column_exists($db, 'bookings', 'paid_amount', 'DECIMAL(10,2) DEFAULT 0.00');
    ensure_column_exists($db, 'bookings', 'invoiced', 'TINYINT(1) DEFAULT 0');
    ensure_column_exists($db, 'bookings', 'invoiced_at', 'DATETIME NULL');
    ensure_column_exists($db, 'bookings', 'transaction_type', "VARCHAR(20) NOT NULL DEFAULT 'Sale'");
    ensure_column_exists($db, 'bookings', 'refund_of_booking_id', 'INT NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'customer_payment_type', 'VARCHAR(30) NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'bank_payment_mode', 'VARCHAR(30) NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'bank_type', 'VARCHAR(50) NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'bank_reference_no', 'VARCHAR(100) NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'pos_type', 'VARCHAR(50) NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'pos_approval_code', 'VARCHAR(100) NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'pos_cc_number', 'VARCHAR(50) NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'pos_card_type', 'VARCHAR(50) NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'pos_reference_no', 'VARCHAR(100) NULL DEFAULT NULL');
    ensure_column_exists($db, 'bookings', 'gsheets_sync_status', "VARCHAR(20) NOT NULL DEFAULT 'pending'");
    ensure_column_exists($db, 'bookings', 'gsheets_synced_at', 'DATETIME NULL');
    ensure_column_exists($db, 'bookings', 'gsheets_row_range', 'VARCHAR(100) NULL');
    ensure_column_exists($db, 'bookings', 'gsheets_last_error', 'TEXT NULL');
    ensure_column_exists($db, 'bookings', 'gsheets_retry_count', 'INT NOT NULL DEFAULT 0');
    ensure_column_exists($db, 'bookings', 'gsheets_last_attempt_at', 'DATETIME NULL');
    ensure_column_exists($db, 'bookings', 'hotel_infants_count', 'INT NULL');
    ensure_column_exists($db, 'bookings', 'adult_count', 'INT NULL');
    ensure_column_exists($db, 'bookings', 'lpo_to_no', 'VARCHAR(100) NULL DEFAULT NULL');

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

    ensure_column_exists($db, 'collections', 'bank_payment_mode', 'VARCHAR(30) NULL DEFAULT NULL');
    ensure_column_exists($db, 'collections', 'bank_type', 'VARCHAR(50) NULL DEFAULT NULL');
    ensure_column_exists($db, 'collections', 'bank_reference_no', 'VARCHAR(100) NULL DEFAULT NULL');
    ensure_column_exists($db, 'collections', 'pos_type', 'VARCHAR(50) NULL DEFAULT NULL');
    ensure_column_exists($db, 'collections', 'pos_approval_code', 'VARCHAR(100) NULL DEFAULT NULL');
    ensure_column_exists($db, 'collections', 'pos_cc_number', 'VARCHAR(50) NULL DEFAULT NULL');
    ensure_column_exists($db, 'collections', 'pos_card_type', 'VARCHAR(50) NULL DEFAULT NULL');
    ensure_column_exists($db, 'collections', 'pos_reference_no', 'VARCHAR(100) NULL DEFAULT NULL');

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

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS suppliers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(100) DEFAULT '',
        name VARCHAR(255) NOT NULL,
        mobile VARCHAR(100) DEFAULT '',
        email VARCHAR(255) DEFAULT '',
        location VARCHAR(255) DEFAULT '',
        address TEXT DEFAULT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'Active',
        created_by VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(code),
        INDEX(name),
        INDEX(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    ensure_column_exists($db, 'suppliers', 'code', "VARCHAR(100) DEFAULT '' AFTER id");
    ensure_column_exists($db, 'customer_master', 'code', "VARCHAR(100) DEFAULT '' AFTER id");
    ensure_column_exists($db, 'customer_master', 'status', "VARCHAR(50) NOT NULL DEFAULT 'Active'");

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS banks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(100) DEFAULT '',
        name VARCHAR(255) NOT NULL,
        mobile VARCHAR(100) DEFAULT '',
        email VARCHAR(255) DEFAULT '',
        location VARCHAR(255) DEFAULT '',
        status VARCHAR(30) NOT NULL DEFAULT 'Active',
        created_by VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(code),
        INDEX(name),
        INDEX(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS pos_accounts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(100) DEFAULT '',
        name VARCHAR(255) NOT NULL,
        mobile VARCHAR(100) DEFAULT '',
        email VARCHAR(255) DEFAULT '',
        location VARCHAR(255) DEFAULT '',
        status VARCHAR(30) NOT NULL DEFAULT 'Active',
        created_by VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(code),
        INDEX(name),
        INDEX(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS airlines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL DEFAULT NULL,
        code VARCHAR(100) DEFAULT '',
        airline_code VARCHAR(50) DEFAULT '',
        numeric_code VARCHAR(50) DEFAULT '',
        name VARCHAR(255) NOT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'Active',
        created_by VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id),
        INDEX(code),
        INDEX(airline_code),
        INDEX(name),
        INDEX(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS supplier_cards (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL DEFAULT NULL,
        code VARCHAR(100) DEFAULT '',
        name VARCHAR(255) NOT NULL,
        mobile VARCHAR(100) DEFAULT '',
        email VARCHAR(255) DEFAULT '',
        location VARCHAR(255) DEFAULT '',
        status VARCHAR(30) NOT NULL DEFAULT 'Active',
        created_by VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id),
        INDEX(code),
        INDEX(name),
        INDEX(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    mysqli_query($db, "CREATE TABLE IF NOT EXISTS client_staff (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL DEFAULT NULL,
        code VARCHAR(100) DEFAULT '',
        name VARCHAR(255) NOT NULL,
        mobile VARCHAR(100) DEFAULT '',
        email VARCHAR(255) DEFAULT '',
        location VARCHAR(255) DEFAULT '',
        status VARCHAR(30) NOT NULL DEFAULT 'Active',
        created_by VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id),
        INDEX(code),
        INDEX(name),
        INDEX(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    foreach (['suppliers', 'customer_master', 'banks', 'pos_accounts', 'airlines', 'supplier_cards', 'client_staff'] as $tbl) {
        ensure_column_exists($db, $tbl, 'user_id', 'INT NULL DEFAULT NULL AFTER id');
        ensure_index_exists($db, $tbl, 'idx_' . $tbl . '_user_id', 'user_id');
        ensure_column_exists($db, $tbl, 'sort_order', 'INT NOT NULL DEFAULT 0');
    }
    ensure_column_exists($db, 'pos_accounts', 'pos_category', "VARCHAR(30) NOT NULL DEFAULT 'pos_type' AFTER name");
    ensure_column_exists($db, 'users', 'parent_user_id', 'INT NULL DEFAULT NULL');
    ensure_column_exists($db, 'users', 'staff_code', 'VARCHAR(100) NULL DEFAULT NULL');
    ensure_index_exists($db, 'users', 'idx_users_parent_user_id', 'parent_user_id');
    ensure_index_exists($db, 'users', 'idx_users_staff_code', 'staff_code');
    ensure_column_exists($db, 'client_staff', 'staff_user_id', 'INT NULL DEFAULT NULL AFTER user_id');
    ensure_index_exists($db, 'client_staff', 'idx_client_staff_staff_user_id', 'staff_user_id');

    foreach (['bookings', 'collections', 'cash_book_entries', 'cash_book_closures'] as $scoped_tbl) {
        ensure_column_exists($db, $scoped_tbl, 'client_id', 'INT NULL DEFAULT NULL');
        ensure_column_exists($db, $scoped_tbl, 'created_by_user_id', 'INT NULL DEFAULT NULL');
        ensure_index_exists($db, $scoped_tbl, 'idx_' . $scoped_tbl . '_client_id', 'client_id');
        ensure_index_exists($db, $scoped_tbl, 'idx_' . $scoped_tbl . '_created_by_uid', 'created_by_user_id');
    }
}

function td_current_user_id() {
    return (int) ($_SESSION['user_id'] ?? 0);
}

function td_current_user_role() {
    return strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
}

function td_is_staff_role() {
    return td_current_user_role() === 'staff';
}

function td_is_client_role() {
    return td_current_user_role() === 'agent';
}

function td_effective_client_id() {
    $role = td_current_user_role();
    if ($role === 'staff') {
        $cid = (int) ($_SESSION['client_user_id'] ?? 0);
        if ($cid > 0) {
            return $cid;
        }
    }
    if ($role === 'agent') {
        return td_current_user_id();
    }
    return 0;
}

function td_effective_client_name() {
    $role = td_current_user_role();
    if ($role === 'staff') {
        return trim((string) ($_SESSION['client_name'] ?? ''));
    }
    if ($role === 'agent') {
        return trim((string) ($_SESSION['user_name'] ?? ''));
    }
    return '';
}

function td_get_client_scope_names($db, $client_id) {
    $client_id = (int) $client_id;
    if ($client_id <= 0 || !($db instanceof mysqli)) {
        return [];
    }
    $names = [];
    $res = @mysqli_query($db, "SELECT name FROM users WHERE id = $client_id OR parent_user_id = $client_id ORDER BY name ASC");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $n = trim((string) ($row['name'] ?? ''));
            if ($n !== '') {
                $names[$n] = true;
            }
        }
    }
    $st_res = @mysqli_query($db, "SELECT name FROM client_staff WHERE user_id = $client_id ORDER BY name ASC");
    if ($st_res) {
        while ($row = mysqli_fetch_assoc($st_res)) {
            $n = trim((string) ($row['name'] ?? ''));
            if ($n !== '') {
                $names[$n] = true;
            }
        }
    }
    return array_keys($names);
}

function td_get_scope_context($db, $is_admin = false) {
    if ($is_admin || td_current_user_role() === 'admin') {
        return ['mode' => 'all', 'user_id' => td_current_user_id(), 'user_name' => (string) ($_SESSION['user_name'] ?? ''), 'client_id' => 0, 'allowed_names' => []];
    }
    $uid = td_current_user_id();
    $uname = trim((string) ($_SESSION['user_name'] ?? ''));
    if (td_is_staff_role()) {
        return [
            'mode' => 'staff',
            'user_id' => $uid,
            'user_name' => $uname,
            'client_id' => td_effective_client_id(),
            'allowed_names' => $uname !== '' ? [$uname] : [],
        ];
    }
    $cid = td_effective_client_id();
    $names = td_get_client_scope_names($db, $cid);
    if ($uname !== '' && !in_array($uname, $names, true)) {
        $names[] = $uname;
    }
    return [
        'mode' => 'client',
        'user_id' => $uid,
        'user_name' => $uname,
        'client_id' => $cid,
        'allowed_names' => $names,
    ];
}

function td_scope_sql($db, $scope, $alias = '', $table_type = 'bookings') {
    if ($scope === null || $scope === '') {
        return '';
    }
    $p = $alias !== '' ? ($alias . '.') : '';
    $owner_col = ($table_type === 'bookings') ? 'assigned_user' : 'staff_name';

    if (is_array($scope)) {
        $mode = $scope['mode'] ?? 'all';
        if ($mode === 'all') {
            return '';
        }
        if ($mode === 'staff') {
            $uid = (int) ($scope['user_id'] ?? 0);
            $safe_name = mysqli_real_escape_string($db, (string) ($scope['user_name'] ?? ''));
            $parts = [];
            if ($safe_name !== '') {
                $parts[] = "({$p}{$owner_col} = '$safe_name' OR {$p}created_by = '$safe_name')";
            }
            if ($uid > 0) {
                $name_cond = !empty($parts) ? " AND " . $parts[0] : '';
                return " AND ({$p}created_by_user_id = $uid OR (({$p}created_by_user_id IS NULL OR {$p}created_by_user_id = 0)$name_cond))";
            }
            return !empty($parts) ? " AND " . $parts[0] : " AND 1=0";
        }
        if ($mode === 'client') {
            $cid = (int) ($scope['client_id'] ?? 0);
            $names = array_values(array_filter(array_map('strval', (array) ($scope['allowed_names'] ?? []))));
            $name_cond = '';
            if (!empty($names)) {
                $in = implode(',', array_map(fn($n) => "'" . mysqli_real_escape_string($db, $n) . "'", $names));
                $name_cond = "({$p}{$owner_col} IN ($in) OR {$p}created_by IN ($in))";
            }
            if ($cid > 0) {
                $legacy = $name_cond !== '' ? " OR (({$p}client_id IS NULL OR {$p}client_id = 0) AND $name_cond)" : '';
                return " AND ({$p}client_id = $cid$legacy)";
            }
            return $name_cond !== '' ? " AND $name_cond" : " AND 1=0";
        }
        return '';
    }

    $safe_user = mysqli_real_escape_string($db, (string) $scope);
    return " AND ({$p}{$owner_col} = '$safe_user' OR {$p}created_by = '$safe_user')";
}

function td_format_money($amount, $decimals = 2, $with_symbol = false) {
    $formatted = number_format((float) $amount, $decimals);
    return $with_symbol ? $formatted . ' QAR' : $formatted;
}

function td_format_date($date_str) {
    if (empty($date_str) || $date_str === '0000-00-00') {
        return '-';
    }
    $ts = strtotime($date_str);
    return $ts ? date('d/m/Y', $ts) : htmlspecialchars($date_str);
}

function td_entries_service_options() {
    $opts = ['Flights', 'Hotels', 'Visa', 'Insurance', 'Other'];
    if ((function_exists('td_current_user_role') && td_current_user_role() === 'admin') || (function_exists('td_is_aziziya_user') && td_is_aziziya_user())) {
        array_splice($opts, 4, 0, ['HAYYA']);
    }
    return $opts;
}

function td_entries_service_filter_sql($service_filter, $alias = 'bookings') {
    $key = strtolower(trim((string) $service_filter));
    if ($key === '' || $key === 'all') {
        return '';
    }
    $a = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $alias) ?: 'bookings';
    $svc = "LOWER(TRIM(COALESCE($a.service_type, '')))";
    $doc = "LOWER(TRIM(COALESCE($a.document_type, '')))";
    $map = [
        'flights' => "($svc IN ('flight', 'flights', 'flight ticket') OR $doc IN ('ticket', 'flight', 'flight ticket'))",
        'hotels' => "($svc IN ('hotel', 'hotels', 'hotel voucher') OR $doc = 'hotel')",
        'visa' => "($svc = 'visa' OR $doc = 'visa')",
        'hayya' => "($svc = 'hayya' OR $doc = 'hayya')",
        'insurance' => "($svc IN ('insurance', 'travel insurance') OR $doc = 'insurance')",
        'other' => "($svc IN ('other', 'transfers', 'cruises', 'car rental', 'api/xml', 'white label', 'corporate travel') OR $doc IN ('other', 'transfer', 'cruise', 'car_rental', 'api_xml', 'white_label', 'corporate_travel'))",
    ];
    return $map[$key] ?? '';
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
        'hayya' => 'HAYYA',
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

function td_record_sale_cash_entry($db, $booking_id, $booking_date, $selling_cost, $payment_method, $staff_name, $customer_name = '', $created_by = '', $transaction_type = 'Sale') {
    $booking_id = (int) $booking_id;
    $selling_cost = round((float) $selling_cost, 2);
    if ($booking_id <= 0 || $selling_cost <= 0) {
        return;
    }

    $is_refund = strcasecmp(trim((string) $transaction_type), 'Refund') === 0;
    $mode = strtolower(trim((string) $payment_method));
    if (in_array($mode, ['cash', 'pos', 'bank', 'bank transfer', 'transfer', 'cheque'], true)) {
        mysqli_query($db, "UPDATE bookings SET paid_amount = $selling_cost WHERE id = $booking_id");
    }

    if ($mode !== 'cash') {
        return;
    }

    $entry_type = $is_refund ? 'refund' : 'sale';
    $exists = mysqli_query($db, "SELECT id FROM cash_book_entries WHERE booking_id = $booking_id AND entry_type = '$entry_type' LIMIT 1");
    if ($exists && mysqli_num_rows($exists) > 0) {
        return;
    }

    $entry_date = !empty($booking_date) ? $booking_date : date('Y-m-d');
    $doc_no = ($is_refund ? 'RF-' : 'SL-') . str_pad((string) $booking_id, 4, '0', STR_PAD_LEFT);
    $narration = ($is_refund ? 'Cash refund' : 'Cash sale') . ($customer_name !== '' ? ' - ' . $customer_name : '');
    $received_amt = $is_refund ? 0.0 : $selling_cost;
    $paid_amt = $is_refund ? $selling_cost : 0.0;

    $client_id = td_effective_client_id();
    $created_by_uid = td_current_user_id();
    $db_client_id = $client_id > 0 ? $client_id : null;
    $db_created_uid = $created_by_uid > 0 ? $created_by_uid : null;
    $stmt = mysqli_prepare($db, "INSERT INTO cash_book_entries (entry_date, doc_no, entry_type, party_narration, received_amount, paid_amount, staff_name, booking_id, created_by, client_id, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ssssddsisii', $entry_date, $doc_no, $entry_type, $narration, $received_amt, $paid_amt, $staff_name, $booking_id, $created_by, $db_client_id, $db_created_uid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

function td_is_adnan_user() {
    $name = strtoupper(trim((string) ($_SESSION['user_name'] ?? '')));
    $client_name = strtoupper(td_effective_client_name());
    $role = td_current_user_role();
    return ($name === 'ADNAN' || $client_name === 'ADNAN') && $role !== 'admin';
}

function td_is_aziziya_user() {
    $name = strtoupper(trim((string) ($_SESSION['user_name'] ?? '')));
    $client_name = strtoupper(td_effective_client_name());
    $role = td_current_user_role();
    return ($name === 'AZIZIYA' || $client_name === 'AZIZIYA') && $role !== 'admin';
}

function td_is_haya_user() {
    $name = strtoupper(trim((string) ($_SESSION['user_name'] ?? '')));
    $client_name = strtoupper(td_effective_client_name());
    $role = td_current_user_role();
    return $role !== 'admin' && ($name === 'HAYA' || $client_name === 'HAYA' || strpos($name, 'HAYA') !== false || strpos($client_name, 'HAYA') !== false);
}

/**
 * Normalizes and extracts customer payment type fields from POST data.
 */
function td_get_client_dropdown_options($db, $table, $user_id = 0, $role = '', $pos_category = '') {
    $allowed = ['banks', 'pos_accounts', 'supplier_cards', 'client_staff'];
    if (!$db || !in_array($table, $allowed, true)) {
        return [];
    }
    $role_norm = strtolower(trim((string) $role));
    $uid = (int) $user_id;
    if ($role_norm === 'staff') {
        $eff = td_effective_client_id();
        if ($eff > 0) {
            $uid = $eff;
        }
    }
    $is_agent = $role_norm !== 'admin' && $uid > 0;
    $where = ["status = 'Active'"];
    if ($is_agent) {
        $where[] = "user_id = $uid";
    }
    if ($table === 'pos_accounts' && in_array($pos_category, ['pos_type', 'pos_card_type'], true)) {
        $safe_cat = mysqli_real_escape_string($db, $pos_category);
        $where[] = "pos_category = '$safe_cat'";
    }
    $sql = "SELECT DISTINCT name, code FROM `$table` WHERE " . implode(' AND ', $where) . " ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC";
    $res = @mysqli_query($db, $sql);
    $items = [];
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $n = trim((string) ($row['name'] ?? ''));
            if ($n !== '') {
                $items[] = [
                    'code' => trim((string) ($row['code'] ?? '')),
                    'name' => $n,
                ];
            }
        }
    }
    return $items;
}

function td_extract_customer_payment_post($post) {
    $raw_type = trim((string) ($post['customer_payment_type'] ?? ''));
    $allowed = ['Cash', 'POS', 'Bank', 'Credit'];
    $type = '';
    foreach ($allowed as $opt) {
        if (strcasecmp($raw_type, $opt) === 0) {
            $type = $opt;
            break;
        }
    }

    $bank_mode = '';
    $bank_type = '';
    $bank_ref = '';
    $pos_type = '';
    $pos_auth = '';
    $pos_cc = '';
    $pos_card = '';
    $pos_ref = '';

    if ($type === 'Bank') {
        $raw_bank = trim((string) ($post['bank_payment_mode'] ?? ''));
        if (strcasecmp($raw_bank, 'Transfer') === 0) {
            $bank_mode = 'Transfer';
        } elseif (strcasecmp($raw_bank, 'Cheque') === 0) {
            $bank_mode = 'Cheque';
        }
        $bank_type = trim((string) ($post['bank_type'] ?? ''));
        $bank_ref = trim((string) ($post['bank_reference_no'] ?? ''));
    } elseif ($type === 'POS') {
        $pos_type = trim((string) ($post['pos_type'] ?? ''));
        $pos_auth = trim((string) ($post['pos_approval_code'] ?? ''));
        $pos_cc = trim((string) ($post['pos_cc_number'] ?? ''));
        $pos_card = trim((string) ($post['pos_card_type'] ?? ''));
        $pos_ref = trim((string) ($post['pos_reference_no'] ?? ''));
    }

    return [
        'customer_payment_type' => $type,
        'bank_payment_mode' => $bank_mode,
        'bank_type' => $bank_type,
        'bank_reference_no' => $bank_ref,
        'pos_type' => $pos_type,
        'pos_approval_code' => $pos_auth,
        'pos_cc_number' => $pos_cc,
        'pos_card_type' => $pos_card,
        'pos_reference_no' => $pos_ref,
    ];
}

/**
 * Renders the single-select payment type tick block and its conditional fields.
 */
function td_render_customer_payment_selector($id_prefix = 'single', $values = [], $config = []) {
    $selected_type = (string) ($values['customer_payment_type'] ?? '');
    $bank_mode = (string) ($values['bank_payment_mode'] ?? '');
    $bank_type = (string) ($values['bank_type'] ?? '');
    $bank_ref = (string) ($values['bank_reference_no'] ?? '');
    $pos_type = (string) ($values['pos_type'] ?? '');
    $pos_auth = (string) ($values['pos_approval_code'] ?? '');
    $pos_cc = (string) ($values['pos_cc_number'] ?? '');
    $pos_card = (string) ($values['pos_card_type'] ?? '');
    $pos_ref = (string) ($values['pos_reference_no'] ?? '');

    $label = trim((string) ($config['label'] ?? 'Customer payment type'));
    $refund_label = trim((string) ($config['refund_label'] ?? ''));
    $options = (isset($config['options']) && is_array($config['options']) && !empty($config['options']))
        ? array_values($config['options'])
        : ['Cash', 'POS', 'Bank', 'Credit'];
    $box_class = trim((string) ($config['class'] ?? 'form-group field-group-always span-4'));
    $grid_class = count($options) === 3 ? 'td-tick-grid td-tick-grid-3' : 'td-tick-grid';

    $is_bank = $selected_type === 'Bank';
    $is_pos = $selected_type === 'POS';
    global $db;
    $sess_uid = (int) ($_SESSION['user_id'] ?? 0);
    $sess_role = (string) ($_SESSION['user_role'] ?? '');
    $db_banks = td_get_client_dropdown_options($db ?? null, 'banks', $sess_uid, $sess_role);
    $db_pos = td_get_client_dropdown_options($db ?? null, 'pos_accounts', $sess_uid, $sess_role, 'pos_type');
    $db_pos_cards = td_get_client_dropdown_options($db ?? null, 'pos_accounts', $sess_uid, $sess_role, 'pos_card_type');
    $bank_types = !empty($db_banks) ? array_values(array_unique(array_column($db_banks, 'name'))) : ['QIS BANK', 'UNSA BANK', 'CBQ BANK'];
    $pos_types = !empty($db_pos) ? array_values(array_unique(array_column($db_pos, 'name'))) : ['HUNZA TRADING POS', 'QIB POS'];
    $card_types = !empty($db_pos_cards) ? array_values(array_unique(array_column($db_pos_cards, 'name'))) : ['Visa', 'Mastercard', 'NAPS / Debit', 'Amex', 'Other'];
    if ($bank_type !== '' && !in_array($bank_type, $bank_types, true)) {
        $bank_types[] = $bank_type;
    }
    if ($pos_type !== '' && !in_array($pos_type, $pos_types, true)) {
        $pos_types[] = $pos_type;
    }
    if ($pos_card !== '' && !in_array($pos_card, $card_types, true)) {
        $card_types[] = $pos_card;
    }
    ?>
    <div class="<?php echo htmlspecialchars($box_class); ?> td-customer-payment-box" data-payment-box="1">
        <label class="td-tick-group-label"><span<?php if ($refund_label !== ''): ?> data-sale-label="<?php echo htmlspecialchars($label); ?>" data-refund-label="<?php echo htmlspecialchars($refund_label); ?>"<?php endif; ?>><?php echo htmlspecialchars($label); ?></span> <span class="required-asterisk">*</span></label>
        <div class="<?php echo $grid_class; ?>" role="radiogroup" aria-label="<?php echo htmlspecialchars($label); ?>">
            <?php foreach ($options as $opt):
                $opt_id = htmlspecialchars($id_prefix . '_pay_' . strtolower($opt));
                $is_checked = ($selected_type === $opt);
                ?>
                <label class="td-tick-option<?php echo $is_checked ? ' is-selected' : ''; ?>" for="<?php echo $opt_id; ?>">
                    <input
                        type="radio"
                        id="<?php echo $opt_id; ?>"
                        name="customer_payment_type"
                        value="<?php echo htmlspecialchars($opt); ?>"
                        class="td-tick-radio"
                        <?php echo $is_checked ? 'checked' : ''; ?>
                        required
                    >
                    <span class="td-tick-box" aria-hidden="true">
                        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.5 8.5L6.5 11.5L12.5 4.5" />
                        </svg>
                    </span>
                    <span class="td-tick-text"><?php echo htmlspecialchars($opt); ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="td-subpayment-panel" data-panel="Bank"<?php echo $is_bank ? '' : ' style="display:none;"'; ?>>
            <div class="td-subpayment-grid td-subpayment-bank-grid">
                <div class="form-group">
                    <label>Bank option <span class="required-asterisk">*</span></label>
                    <div class="td-subtick-row" role="radiogroup" aria-label="Bank payment mode">
                        <?php foreach (['Transfer', 'Cheque'] as $bopt):
                            $bopt_id = htmlspecialchars($id_prefix . '_bank_' . strtolower($bopt));
                            $b_checked = ($bank_mode === $bopt);
                            ?>
                            <label class="td-tick-option td-tick-option-sm<?php echo $b_checked ? ' is-selected' : ''; ?>" for="<?php echo $bopt_id; ?>">
                                <input
                                    type="radio"
                                    id="<?php echo $bopt_id; ?>"
                                    name="bank_payment_mode"
                                    value="<?php echo htmlspecialchars($bopt); ?>"
                                    class="td-subtick-radio"
                                    <?php echo $b_checked ? 'checked' : ''; ?>
                                    <?php echo $is_bank ? 'required' : 'disabled'; ?>
                                >
                                <span class="td-tick-box" aria-hidden="true">
                                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.5 8.5L6.5 11.5L12.5 4.5" />
                                    </svg>
                                </span>
                                <span class="td-tick-text"><?php echo htmlspecialchars($bopt); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="form-group">
                    <label for="<?php echo htmlspecialchars($id_prefix . '_bank_type'); ?>">Bank Type</label>
                    <select
                        id="<?php echo htmlspecialchars($id_prefix . '_bank_type'); ?>"
                        name="bank_type"
                        <?php echo $is_bank ? '' : 'disabled'; ?>
                    >
                        <option value="">Select bank type</option>
                        <?php foreach ($bank_types as $bt): ?>
                            <option value="<?php echo htmlspecialchars($bt); ?>"<?php echo $bank_type === $bt ? ' selected' : ''; ?>><?php echo htmlspecialchars($bt); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="<?php echo htmlspecialchars($id_prefix . '_bank_reference_no'); ?>">Transfer / Cheque no. <span class="required-asterisk">*</span></label>
                    <input
                        type="text"
                        id="<?php echo htmlspecialchars($id_prefix . '_bank_reference_no'); ?>"
                        name="bank_reference_no"
                        placeholder="<?php echo $bank_mode === 'Cheque' ? 'Cheque number' : 'Transfer reference'; ?>"
                        value="<?php echo htmlspecialchars($bank_ref); ?>"
                        <?php echo $is_bank ? 'required' : 'disabled'; ?>
                    >
                </div>
            </div>
        </div>

        <div class="td-subpayment-panel" data-panel="POS"<?php echo $is_pos ? '' : ' style="display:none;"'; ?>>
            <div class="td-subpayment-grid td-subpayment-pos-grid">
                <div class="form-group">
                    <label for="<?php echo htmlspecialchars($id_prefix . '_pos_type'); ?>">POS Type</label>
                    <select
                        id="<?php echo htmlspecialchars($id_prefix . '_pos_type'); ?>"
                        name="pos_type"
                        <?php echo $is_pos ? '' : 'disabled'; ?>
                    >
                        <option value="">Select POS type</option>
                        <?php foreach ($pos_types as $pt): ?>
                            <option value="<?php echo htmlspecialchars($pt); ?>"<?php echo $pos_type === $pt ? ' selected' : ''; ?>><?php echo htmlspecialchars($pt); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="<?php echo htmlspecialchars($id_prefix . '_pos_approval_code'); ?>">Auth Code</label>
                    <input
                        type="text"
                        id="<?php echo htmlspecialchars($id_prefix . '_pos_approval_code'); ?>"
                        name="pos_approval_code"
                        placeholder="e.g. 123456"
                        value="<?php echo htmlspecialchars($pos_auth); ?>"
                        <?php echo $is_pos ? '' : 'disabled'; ?>
                    >
                </div>
                <div class="form-group">
                    <label for="<?php echo htmlspecialchars($id_prefix . '_pos_cc_number'); ?>">CC Number</label>
                    <input
                        type="text"
                        id="<?php echo htmlspecialchars($id_prefix . '_pos_cc_number'); ?>"
                        name="pos_cc_number"
                        placeholder="Last 4 digits / Card No."
                        value="<?php echo htmlspecialchars($pos_cc); ?>"
                        <?php echo $is_pos ? '' : 'disabled'; ?>
                    >
                </div>
                <div class="form-group">
                    <label for="<?php echo htmlspecialchars($id_prefix . '_pos_card_type'); ?>">POS Card Type</label>
                    <select
                        id="<?php echo htmlspecialchars($id_prefix . '_pos_card_type'); ?>"
                        name="pos_card_type"
                        <?php echo $is_pos ? '' : 'disabled'; ?>
                    >
                        <option value="">Select card</option>
                        <?php foreach ($card_types as $ct): ?>
                            <option value="<?php echo htmlspecialchars($ct); ?>"<?php echo $pos_card === $ct ? ' selected' : ''; ?>><?php echo htmlspecialchars($ct); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="<?php echo htmlspecialchars($id_prefix . '_pos_reference_no'); ?>">POS / Batch Ref</label>
                    <input
                        type="text"
                        id="<?php echo htmlspecialchars($id_prefix . '_pos_reference_no'); ?>"
                        name="pos_reference_no"
                        placeholder="RRN / Receipt no."
                        value="<?php echo htmlspecialchars($pos_ref); ?>"
                        <?php echo $is_pos ? '' : 'disabled'; ?>
                    >
                </div>
            </div>
        </div>
    </div>
    <?php
}

function td_render_customer_payment_script() {
    ?>
    <script>
    (function () {
        function syncPaymentBox(box) {
            const typeRadios = Array.from(box.querySelectorAll('input[name="customer_payment_type"]'));
            const selected = typeRadios.find(r => r.checked);
            const selectedVal = selected ? selected.value : '';

            typeRadios.forEach(r => {
                const lbl = r.closest('.td-tick-option');
                if (lbl) lbl.classList.toggle('is-selected', r.checked);
            });

            box.querySelectorAll('.td-subpayment-panel').forEach(panel => {
                const panelType = panel.getAttribute('data-panel');
                const active = (panelType === selectedVal);
                panel.style.display = active ? '' : 'none';
                panel.querySelectorAll('input, select, textarea').forEach(ctrl => {
                    ctrl.disabled = !active;
                    if (ctrl.name === 'bank_payment_mode' || ctrl.name === 'bank_reference_no') {
                        ctrl.required = active;
                    }
                });
            });

            const bankRadios = Array.from(box.querySelectorAll('input[name="bank_payment_mode"]'));
            const bankSelected = bankRadios.find(r => r.checked);
            bankRadios.forEach(r => {
                const lbl = r.closest('.td-tick-option');
                if (lbl) lbl.classList.toggle('is-selected', r.checked);
            });
            const bankRefInput = box.querySelector('input[name="bank_reference_no"]');
            if (bankRefInput) {
                bankRefInput.placeholder = (bankSelected && bankSelected.value === 'Cheque')
                    ? 'Cheque number'
                    : 'Transfer reference';
            }

            const section = box.closest('.td-shared-customer-section[data-adnan-payment-customer="1"]');
            if (section) {
                const custGroup = section.querySelector('.td-customer-field-group');
                const custInput = section.querySelector('#customer_name');
                const hideCustomer = (selectedVal === 'Cash' || selectedVal === 'POS' || selectedVal === 'Bank');
                if (custGroup) {
                    custGroup.style.display = hideCustomer ? 'none' : '';
                }
                if (custInput) {
                    custInput.required = !hideCustomer;
                    custInput.disabled = hideCustomer;
                    if (hideCustomer) {
                        const form = section.closest('form');
                        const idInput = form ? form.querySelector('input[name="customer_master_id"]') : null;
                        if (idInput) idInput.value = '';
                    }
                }
            }

            const aziziyaSection = box.closest('.td-shared-customer-section[data-aziziya-optional-customer="1"]');
            if (aziziyaSection) {
                const custInput = aziziyaSection.querySelector('#customer_name');
                const asterisk = aziziyaSection.querySelector('.td-customer-field-group .required-asterisk');
                const isCredit = (selectedVal === 'Credit');
                const isCash = (selectedVal === 'Cash');
                const form = aziziyaSection.closest('form');
                const idInput = form ? form.querySelector('input[name="customer_master_id"]') : null;
                if (custInput) {
                    custInput.required = isCredit;
                    if (isCash) {
                        if (custInput.value.trim() === '' || custInput.dataset.autoCashCustomer === '1') {
                            custInput.value = 'CASH IN HAND';
                            custInput.dataset.autoCashCustomer = '1';
                            if (idInput) idInput.value = '';
                        }
                    } else if (custInput.dataset.autoCashCustomer === '1') {
                        custInput.value = '';
                        custInput.dataset.autoCashCustomer = '';
                        if (idInput) idInput.value = '';
                    }
                }
                if (asterisk) {
                    asterisk.style.display = isCredit ? '' : 'none';
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.td-shared-customer-section[data-aziziya-optional-customer="1"] #customer_name').forEach(function (custInput) {
                custInput.addEventListener('input', function () {
                    if (custInput.value.trim().toUpperCase() !== 'CASH IN HAND') {
                        custInput.dataset.autoCashCustomer = '';
                    }
                });
            });
            document.querySelectorAll('.td-customer-payment-box').forEach(function (box) {
                syncPaymentBox(box);
                box.addEventListener('change', function (e) {
                    if (e.target && (e.target.name === 'customer_payment_type' || e.target.name === 'bank_payment_mode')) {
                        syncPaymentBox(box);
                    }
                });
            });
        });
    })();
    </script>
    <?php
}

function td_mark_bookings_invoiced($db, $booking_ids, $actor_name, $scope_user = null) {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $booking_ids), fn($id) => $id > 0)));
    if (empty($ids)) {
        return 0;
    }

    $id_list = implode(',', $ids);
    $scope_sql = td_scope_sql($db, $scope_user, '', 'bookings');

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

function td_delete_bookings($db, $booking_ids, $actor_name) {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $booking_ids), fn($id) => $id > 0)));
    if (empty($ids)) {
        return 0;
    }

    $id_list = implode(',', $ids);
    mysqli_begin_transaction($db);
    try {
        mysqli_query($db, "DELETE FROM cash_book_entries WHERE booking_id IN ($id_list)");
        mysqli_query($db, "DELETE FROM collection_allocations WHERE booking_id IN ($id_list)");
        mysqli_query($db, "DELETE FROM booking_attachments WHERE booking_id IN ($id_list)");
        mysqli_query($db, "UPDATE enquiries SET booking_id = NULL WHERE booking_id IN ($id_list)");
        mysqli_query($db, "UPDATE bookings SET refund_of_booking_id = NULL WHERE refund_of_booking_id IN ($id_list)");
        if (!mysqli_query($db, "DELETE FROM bookings WHERE id IN ($id_list)")) {
            throw new Exception(mysqli_error($db));
        }
        $affected = mysqli_affected_rows($db);
        if ($affected > 0) {
            $safe_actor = mysqli_real_escape_string($db, $actor_name ?: 'Admin');
            $safe_action = mysqli_real_escape_string($db, "Deleted $affected entry(s) (IDs: $id_list)");
            mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Entries', NOW())");
        }
        mysqli_commit($db);
        return $affected;
    } catch (Throwable $e) {
        mysqli_rollback($db);
        return 0;
    }
}

function td_delete_collections($db, $collection_ids, $actor_name) {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $collection_ids), fn($id) => $id > 0)));
    if (empty($ids)) {
        return 0;
    }

    $id_list = implode(',', $ids);
    mysqli_begin_transaction($db);
    try {
        $alloc_res = mysqli_query($db, "SELECT booking_id, COALESCE(SUM(allocated_amount), 0) AS amt FROM collection_allocations WHERE collection_id IN ($id_list) GROUP BY booking_id");
        if ($alloc_res) {
            while ($arow = mysqli_fetch_assoc($alloc_res)) {
                $bid = (int) $arow['booking_id'];
                $amt = round((float) $arow['amt'], 2);
                if ($bid > 0 && $amt > 0) {
                    mysqli_query($db, "UPDATE bookings SET paid_amount = GREATEST(0, COALESCE(paid_amount, 0) - $amt) WHERE id = $bid");
                }
            }
        }
        mysqli_query($db, "DELETE FROM collection_allocations WHERE collection_id IN ($id_list)");
        mysqli_query($db, "DELETE FROM cash_book_entries WHERE collection_id IN ($id_list)");
        if (!mysqli_query($db, "DELETE FROM collections WHERE id IN ($id_list)")) {
            throw new Exception(mysqli_error($db));
        }
        $affected = mysqli_affected_rows($db);
        if ($affected > 0) {
            $safe_actor = mysqli_real_escape_string($db, $actor_name ?: 'Admin');
            $safe_action = mysqli_real_escape_string($db, "Deleted $affected collection(s) (IDs: $id_list)");
            mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Collections', NOW())");
        }
        mysqli_commit($db);
        return $affected;
    } catch (Throwable $e) {
        mysqli_rollback($db);
        return 0;
    }
}

function td_delete_cash_book_entries($db, $entry_ids, $actor_name) {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $entry_ids), fn($id) => $id > 0)));
    if (empty($ids)) {
        return 0;
    }

    $id_list = implode(',', $ids);
    mysqli_begin_transaction($db);
    try {
        if (!mysqli_query($db, "DELETE FROM cash_book_entries WHERE id IN ($id_list)")) {
            throw new Exception(mysqli_error($db));
        }
        $affected = mysqli_affected_rows($db);
        if ($affected > 0) {
            $safe_actor = mysqli_real_escape_string($db, $actor_name ?: 'Admin');
            $safe_action = mysqli_real_escape_string($db, "Deleted $affected cash book entry(s) (IDs: $id_list)");
            mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Cash book', NOW())");
        }
        mysqli_commit($db);
        return $affected;
    } catch (Throwable $e) {
        mysqli_rollback($db);
        return 0;
    }
}

function td_get_pending_customers($db, $scope_user = null) {
    $scope_sql = td_scope_sql($db, $scope_user, '', 'bookings');

    $rows = [];
    $sql = "SELECT
                customer_name,
                COUNT(*) AS pending_count,
                MIN(booking_date) AS oldest_date,
                COALESCE(SUM(selling_cost), 0) AS total_sales,
                COALESCE(SUM(COALESCE(paid_amount, 0)), 0) AS total_paid,
                COALESCE(SUM(GREATEST(selling_cost - COALESCE(paid_amount, 0), 0)), 0) AS total_due
            FROM bookings
            WHERE customer_name IS NOT NULL
              AND customer_name <> ''
              AND status <> 'Cancelled'
              AND selling_cost > COALESCE(paid_amount, 0)
              $scope_sql
            GROUP BY customer_name
            HAVING total_due > 0
            ORDER BY total_due DESC, customer_name ASC";
    $res = mysqli_query($db, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function td_get_collection_customers($db, $scope_user = null) {
    $scope_sql = td_scope_sql($db, $scope_user, '', 'bookings');

    $customers = [];
    $res = mysqli_query($db, "SELECT customer_name, SUM(GREATEST(selling_cost - COALESCE(paid_amount, 0), 0)) AS total_due FROM bookings WHERE customer_name IS NOT NULL AND customer_name <> '' AND status <> 'Cancelled' $scope_sql GROUP BY customer_name ORDER BY total_due DESC, customer_name ASC");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $customers[$row['customer_name']] = (float) $row['total_due'];
        }
    }

    $cm_user_filter = '';
    if (is_array($scope_user) && !empty($scope_user['client_id'])) {
        $cm_user_filter = " AND user_id = " . (int) $scope_user['client_id'];
    } elseif (!is_array($scope_user) && td_effective_client_id() > 0) {
        $cm_user_filter = " AND user_id = " . td_effective_client_id();
    }
    $cm_res = mysqli_query($db, "SELECT DISTINCT name FROM customer_master WHERE name IS NOT NULL AND name <> '' $cm_user_filter ORDER BY (CASE WHEN sort_order > 0 THEN 0 ELSE 1 END) ASC, sort_order ASC, name ASC");
    if ($cm_res) {
        while ($row = mysqli_fetch_assoc($cm_res)) {
            if (!array_key_exists($row['name'], $customers)) {
                $customers[$row['name']] = 0.0;
            }
        }
    }

    $col_where = td_scope_sql($db, $scope_user, '', 'collections');
    $col_res = mysqli_query($db, "SELECT DISTINCT customer_name FROM collections WHERE customer_name IS NOT NULL AND customer_name <> '' $col_where ORDER BY customer_name ASC");
    if ($col_res) {
        while ($row = mysqli_fetch_assoc($col_res)) {
            if (!array_key_exists($row['customer_name'], $customers)) {
                $customers[$row['customer_name']] = 0.0;
            }
        }
    }

    uksort($customers, function ($a, $b) use ($customers) {
        $da = $customers[$a] ?? 0.0;
        $db_val = $customers[$b] ?? 0.0;
        $pa = $da > 0 ? 1 : 0;
        $pb = $db_val > 0 ? 1 : 0;
        if ($pa !== $pb) {
            return $pb <=> $pa;
        }
        if ($pa === 1 && abs($db_val - $da) > 0.001) {
            return $db_val <=> $da;
        }
        return strcasecmp($a, $b);
    });

    return $customers;
}

function td_get_due_bookings($db, $customer_name = '', $scope_user = null) {
    $where = ["status <> 'Cancelled'", "selling_cost > COALESCE(paid_amount, 0)"];
    if ($customer_name !== '') {
        $safe_cust = mysqli_real_escape_string($db, $customer_name);
        $where[] = "customer_name = '$safe_cust'";
    }
    $scope_cond = td_scope_sql($db, $scope_user, '', 'bookings');
    if ($scope_cond !== '') {
        $where[] = ltrim(preg_replace('/^\s*AND\s+/i', '', $scope_cond));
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

function td_save_collection($db, $customer_name, $collection_date, $amount_received, $receipt_no, $payment_type, $allocations, $staff_name, $created_by, $scope_user = null, $payment_details = []) {
    $customer_name = trim((string) $customer_name);
    $collection_date = trim((string) $collection_date) ?: date('Y-m-d');
    $amount_received = round((float) $amount_received, 2);
    $receipt_no = trim((string) $receipt_no);
    $payment_type = trim((string) $payment_type) ?: 'Cash';

    $cpt = trim((string) ($payment_details['customer_payment_type'] ?? ''));
    $bank_mode = trim((string) ($payment_details['bank_payment_mode'] ?? ''));
    $bank_type = trim((string) ($payment_details['bank_type'] ?? ''));
    $bank_ref = trim((string) ($payment_details['bank_reference_no'] ?? ''));
    $pos_type = trim((string) ($payment_details['pos_type'] ?? ''));
    $pos_auth = trim((string) ($payment_details['pos_approval_code'] ?? ''));
    $pos_cc = trim((string) ($payment_details['pos_cc_number'] ?? ''));
    $pos_card = trim((string) ($payment_details['pos_card_type'] ?? ''));
    $pos_ref = trim((string) ($payment_details['pos_reference_no'] ?? ''));
    $notes = trim((string) ($payment_details['notes'] ?? ''));

    if ($cpt !== '') {
        if ($cpt === 'Bank') {
            if ($bank_mode !== 'Transfer' && $bank_mode !== 'Cheque') {
                return ['ok' => false, 'error' => 'Please select Transfer or Cheque for Bank payment.'];
            }
            if ($bank_ref === '') {
                return ['ok' => false, 'error' => 'Please enter Transfer / Cheque no. for Bank payment.'];
            }
            $payment_type = $bank_mode === 'Cheque' ? 'Cheque' : 'Bank transfer';
            $pos_type = $pos_auth = $pos_cc = $pos_card = $pos_ref = '';
        } elseif ($cpt === 'POS') {
            $payment_type = 'POS / card';
            $bank_mode = $bank_type = $bank_ref = '';
        } elseif ($cpt === 'Cash') {
            $payment_type = 'Cash';
            $bank_mode = $bank_type = $bank_ref = $pos_type = $pos_auth = $pos_cc = $pos_card = $pos_ref = '';
        } elseif ($cpt === 'Credit') {
            $payment_type = 'Credit';
            $bank_mode = $bank_type = $bank_ref = $pos_type = $pos_auth = $pos_cc = $pos_card = $pos_ref = '';
        }
    }

    if ($customer_name === '') {
        return ['ok' => false, 'error' => 'Please select a customer.'];
    }
    if ($amount_received <= 0) {
        return ['ok' => false, 'error' => 'Amount received must be greater than zero.'];
    }
    if ($receipt_no === '') {
        $receipt_no = td_next_doc_no($db, 'RV', 'collections', 'receipt_no');
    }

    $allowed_types = ['Cash', 'POS / card', 'Bank transfer', 'Cheque', 'Credit'];
    if (!in_array($payment_type, $allowed_types, true)) {
        $payment_type = 'Cash';
    }

    $db_bank_mode = $bank_mode !== '' ? $bank_mode : null;
    $db_bank_type = $bank_type !== '' ? $bank_type : null;
    $db_bank_ref = $bank_ref !== '' ? $bank_ref : null;
    $db_pos_type = $pos_type !== '' ? $pos_type : null;
    $db_pos_auth = $pos_auth !== '' ? $pos_auth : null;
    $db_pos_cc = $pos_cc !== '' ? $pos_cc : null;
    $db_pos_card = $pos_card !== '' ? $pos_card : null;
    $db_pos_ref = $pos_ref !== '' ? $pos_ref : null;
    $db_notes = $notes !== '' ? $notes : null;

    mysqli_begin_transaction($db);
    try {
        $client_id = td_effective_client_id();
        $created_by_uid = td_current_user_id();
        $db_client_id = $client_id > 0 ? $client_id : null;
        $db_created_uid = $created_by_uid > 0 ? $created_by_uid : null;
        $stmt = mysqli_prepare($db, "INSERT INTO collections (receipt_no, collection_date, customer_name, amount_received, payment_type, bank_payment_mode, bank_type, bank_reference_no, pos_type, pos_approval_code, pos_cc_number, pos_card_type, pos_reference_no, notes, staff_name, created_by, client_id, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            throw new Exception(mysqli_error($db));
        }
        mysqli_stmt_bind_param($stmt, 'sssdssssssssssssii', $receipt_no, $collection_date, $customer_name, $amount_received, $payment_type, $db_bank_mode, $db_bank_type, $db_bank_ref, $db_pos_type, $db_pos_auth, $db_pos_cc, $db_pos_card, $db_pos_ref, $db_notes, $staff_name, $created_by, $db_client_id, $db_created_uid);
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
            $scope_sql = td_scope_sql($db, $scope_user, '', 'bookings');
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
            $cstmt = mysqli_prepare($db, "INSERT INTO cash_book_entries (entry_date, doc_no, entry_type, party_narration, received_amount, paid_amount, staff_name, collection_id, created_by, client_id, created_by_user_id) VALUES (?, ?, 'collection', ?, ?, 0, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($cstmt, 'sssdsisii', $collection_date, $receipt_no, $narration, $amount_received, $staff_name, $collection_id, $created_by, $db_client_id, $db_created_uid);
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

function td_get_cash_book_data($db, $entry_date, $staff_filter = 'All', $scope = null) {
    $safe_date = mysqli_real_escape_string($db, $entry_date);
    $staff_filter = trim((string) $staff_filter) ?: 'All';
    $staff_sql = '';
    if ($staff_filter !== 'All') {
        $safe_staff = mysqli_real_escape_string($db, $staff_filter);
        $staff_sql = " AND staff_name = '$safe_staff'";
    }
    $scope_sql = td_scope_sql($db, $scope, '', 'cash_book_entries');
    $combined_sql = $staff_sql . $scope_sql;

    $closure_client_sql = '';
    if (is_array($scope) && ($scope['mode'] ?? '') === 'client' && !empty($scope['client_id'])) {
        $cid = (int) $scope['client_id'];
        $closure_client_sql = " AND (client_id = $cid OR client_id IS NULL OR client_id = 0)";
    } elseif (is_array($scope) && ($scope['mode'] ?? '') === 'staff' && !empty($scope['user_id'])) {
        $uid = (int) $scope['user_id'];
        $closure_client_sql = " AND (created_by_user_id = $uid OR created_by_user_id IS NULL OR created_by_user_id = 0)";
    }

    // Opening balance: use latest closure before $entry_date if one exists, else cumulative net before $entry_date
    $safe_staff_key = mysqli_real_escape_string($db, $staff_filter);
    $closure_prev_q = mysqli_query($db, "SELECT close_date, cash_counted FROM cash_book_closures WHERE close_date < '$safe_date' AND staff_name = '$safe_staff_key' $closure_client_sql ORDER BY close_date DESC LIMIT 1");
    $opening_balance = 0.0;
    if ($closure_prev_q && mysqli_num_rows($closure_prev_q) > 0) {
        $prev_closure = mysqli_fetch_assoc($closure_prev_q);
        $opening_balance = (float) $prev_closure['cash_counted'];
        $after_date = mysqli_real_escape_string($db, $prev_closure['close_date']);
        $gap_q = mysqli_query($db, "SELECT COALESCE(SUM(received_amount - paid_amount), 0) AS net FROM cash_book_entries WHERE entry_date > '$after_date' AND entry_date < '$safe_date' $combined_sql");
        if ($gap_q) {
            $opening_balance += (float) (mysqli_fetch_assoc($gap_q)['net'] ?? 0);
        }
    } else {
        $prior_q = mysqli_query($db, "SELECT COALESCE(SUM(received_amount - paid_amount), 0) AS net FROM cash_book_entries WHERE entry_date < '$safe_date' $combined_sql");
        if ($prior_q) {
            $opening_balance = (float) (mysqli_fetch_assoc($prior_q)['net'] ?? 0);
        }
    }

    $entries = [];
    $running = round($opening_balance, 2);
    $total_received = 0.0;
    $total_paid = 0.0;

    $res = mysqli_query($db, "SELECT * FROM cash_book_entries WHERE entry_date = '$safe_date' $combined_sql ORDER BY id ASC");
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
    $tc_q = mysqli_query($db, "SELECT * FROM cash_book_closures WHERE close_date = '$safe_date' AND staff_name = '$safe_staff_key' $closure_client_sql LIMIT 1");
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

    $client_id = td_effective_client_id();
    $created_by_uid = td_current_user_id();
    $db_client_id = $client_id > 0 ? $client_id : null;
    $db_created_uid = $created_by_uid > 0 ? $created_by_uid : null;
    $stmt = mysqli_prepare($db, "INSERT INTO cash_book_entries (entry_date, doc_no, entry_type, party_narration, received_amount, paid_amount, staff_name, created_by, client_id, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        return ['ok' => false, 'error' => mysqli_error($db)];
    }
    mysqli_stmt_bind_param($stmt, 'ssssddssii', $entry_date, $doc_no, $entry_type, $party_narration, $received_amount, $paid_amount, $staff_name, $created_by, $db_client_id, $db_created_uid);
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

function td_close_cash_day($db, $close_date, $staff_name, $cash_counted, $closed_by, $scope = null) {
    $data = td_get_cash_book_data($db, $close_date, $staff_name, $scope);
    $expected = (float) $data['closing_balance'];
    $cash_counted = round((float) $cash_counted, 2);
    $difference = round($cash_counted - $expected, 2);
    $staff_key = trim((string) $staff_name) ?: 'All';
    $client_id = td_effective_client_id();
    $created_by_uid = td_current_user_id();
    $db_client_id = $client_id > 0 ? $client_id : null;
    $db_created_uid = $created_by_uid > 0 ? $created_by_uid : null;

    $stmt = mysqli_prepare($db, "INSERT INTO cash_book_closures (close_date, staff_name, opening_balance, total_received, total_paid, expected_balance, cash_counted, difference, closed_by, client_id, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE opening_balance = VALUES(opening_balance), total_received = VALUES(total_received), total_paid = VALUES(total_paid), expected_balance = VALUES(expected_balance), cash_counted = VALUES(cash_counted), difference = VALUES(difference), closed_by = VALUES(closed_by), client_id = VALUES(client_id), created_by_user_id = VALUES(created_by_user_id), closed_at = CURRENT_TIMESTAMP");
    if (!$stmt) {
        return ['ok' => false, 'error' => mysqli_error($db)];
    }
    mysqli_stmt_bind_param($stmt, 'ssddddddsii', $close_date, $staff_key, $data['opening_balance'], $data['total_received'], $data['total_paid'], $expected, $cash_counted, $difference, $closed_by, $db_client_id, $db_created_uid);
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
    $scope_cond = td_scope_sql($db, $scope_user, '', 'bookings');
    if ($scope_cond !== '') {
        $where[] = ltrim(preg_replace('/^\s*AND\s+/i', '', $scope_cond));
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
    $col_scope_cond = td_scope_sql($db, $scope_user, '', 'collections');
    if ($col_scope_cond !== '') {
        $col_where[] = ltrim(preg_replace('/^\s*AND\s+/i', '', $col_scope_cond));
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

function td_src_text($db, array $source, $key, $default = '') {
    return mysqli_real_escape_string($db, trim((string) ($source[$key] ?? $default)));
}

function td_src_date($db, array $source, $key) {
    $value = trim((string) ($source[$key] ?? ''));
    if ($value === '') {
        return '';
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return ($date && $date->format('Y-m-d') === $value) ? mysqli_real_escape_string($db, $value) : '';
}

function td_search_refundable_sales($db, $query = '', $scope_user = null) {
    $where = ["status <> 'Cancelled'", "COALESCE(transaction_type, 'Sale') <> 'Refund'"];
    $scope_cond = td_scope_sql($db, $scope_user, '', 'bookings');
    if ($scope_cond !== '') {
        $where[] = ltrim(preg_replace('/^\s*AND\s+/i', '', $scope_cond));
    }
    $q = trim((string) $query);
    if ($q !== '') {
        $like = '%' . mysqli_real_escape_string($db, $q) . '%';
        $search_cols = [
            'serial_no', 'passenger_name', 'customer_name', 'ticket_number', 'pnr', 'booking_ref',
            'airline_name', 'sector', 'passport_number', 'visa_passport_no', 'insurance_passport_no',
            'visa_app_no', 'hotel_confirmation_no', 'hotel_name', 'hotel_guest_names',
            'insurance_policy_no', 'insurance_insured_name', 'visa_full_name',
            'other_service_name', 'other_reference_no', 'supplier_name', 'lpo_to_no',
        ];
        $parts = array_map(fn($c) => "COALESCE($c, '') LIKE '$like'", $search_cols);
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }

    $sql = "SELECT * FROM bookings WHERE " . implode(' AND ', $where) . " ORDER BY id DESC LIMIT 15";
    $res = mysqli_query($db, $sql);
    $rows = [];
    if ($res) {
        while ($b = mysqli_fetch_assoc($res)) {
            $doc_type = strtolower(trim((string) ($b['document_type'] ?? '')));
            if ($doc_type === '' || !in_array($doc_type, ['ticket', 'hotel', 'visa', 'hayya', 'insurance', 'other'], true)) {
                $svc = strtolower(trim((string) ($b['service_type'] ?? '')));
                if (in_array($svc, ['flight', 'flights', 'flight ticket'], true)) $doc_type = 'ticket';
                elseif (in_array($svc, ['hotel', 'hotels', 'hotel voucher'], true)) $doc_type = 'hotel';
                elseif ($svc === 'hayya') $doc_type = 'hayya';
                elseif ($svc === 'visa') $doc_type = 'visa';
                elseif (in_array($svc, ['insurance', 'travel insurance'], true)) $doc_type = 'insurance';
                else $doc_type = 'other';
            }
            $mobile = '';
            $cm_id = (int) ($b['customer_master_id'] ?? 0);
            if ($cm_id > 0) {
                $cmq = mysqli_query($db, "SELECT mobile FROM customer_master WHERE id = $cm_id LIMIT 1");
                if ($cmq && ($cmr = mysqli_fetch_assoc($cmq))) {
                    $mobile = (string) ($cmr['mobile'] ?? '');
                }
            }
            $passport = trim((string) ($b['visa_passport_no'] ?: ($b['insurance_passport_no'] ?: ($b['passport_number'] ?: ''))));
            $rows[] = [
                'id' => (int) $b['id'],
                'serial_no' => (string) ($b['serial_no'] ?: $b['id']),
                'booking_date' => td_format_date($b['booking_date'] ?? ''),
                'document_type' => $doc_type,
                'service_label' => td_booking_service_label($b['service_type'] ?? ''),
                'reference' => td_booking_reference($b),
                'passport_no' => $passport,
                'customer_name' => (string) ($b['customer_name'] ?? ''),
                'customer_mobile' => $mobile,
                'passenger_name' => (string) ($b['passenger_name'] ?? ''),
                'ticket_number' => (string) ($b['ticket_number'] ?? ''),
                'pnr' => (string) ($b['pnr'] ?? ''),
                'airline_name' => (string) ($b['airline_name'] ?? ''),
                'sector' => (string) ($b['sector'] ?? ''),
                'departure_date' => (string) ($b['departure_date'] ?? ''),
                'arrival_date' => (string) ($b['arrival_date'] ?? ''),
                'flight_class' => (string) ($b['flight_class'] ?? ''),
                'hotel_guest_names' => (string) ($b['hotel_guest_names'] ?? ''),
                'hotel_confirmation_no' => (string) ($b['hotel_confirmation_no'] ?? ''),
                'hotel_name' => (string) ($b['hotel_name'] ?? ''),
                'hotel_room_type' => (string) ($b['hotel_room_type'] ?? ''),
                'hotel_city' => (string) ($b['hotel_city'] ?? ''),
                'hotel_country' => (string) ($b['hotel_country'] ?? ''),
                'hotel_check_in' => (string) ($b['hotel_check_in'] ?? ''),
                'hotel_check_out' => (string) ($b['hotel_check_out'] ?? ''),
                'hotel_nights_count' => ($b['hotel_nights_count'] ?? null) !== null && (int) $b['hotel_nights_count'] > 0 ? (string) (int) $b['hotel_nights_count'] : '',
                'hotel_adults_count' => ($b['hotel_adults_count'] ?? null) !== null && (int) $b['hotel_adults_count'] > 0 ? (string) (int) $b['hotel_adults_count'] : '',
                'hotel_children_count' => ($b['hotel_children_count'] ?? null) !== null && (int) $b['hotel_children_count'] > 0 ? (string) (int) $b['hotel_children_count'] : '',
                'hotel_infants_count' => ($b['hotel_infants_count'] ?? null) !== null && (int) $b['hotel_infants_count'] > 0 ? (string) (int) $b['hotel_infants_count'] : '',
                'visa_full_name' => (string) ($b['visa_full_name'] ?? ''),
                'visa_app_no' => (string) ($b['visa_app_no'] ?? ''),
                'visa_passport_no' => (string) ($b['visa_passport_no'] ?? ''),
                'visa_type' => (string) ($b['visa_type'] ?? ''),
                'visa_country' => (string) ($b['visa_country'] ?? ''),
                'visa_submission_date' => (string) ($b['visa_submission_date'] ?? ''),
                'visa_delivery_date' => (string) ($b['visa_delivery_date'] ?? ''),
                'insurance_insured_name' => (string) ($b['insurance_insured_name'] ?? ''),
                'insurance_policy_no' => (string) ($b['insurance_policy_no'] ?? ''),
                'insurance_passport_no' => (string) ($b['insurance_passport_no'] ?? ''),
                'insurance_coverage_type' => (string) ($b['insurance_coverage_type'] ?? ''),
                'insurance_start_date' => (string) ($b['insurance_start_date'] ?? ''),
                'insurance_end_date' => (string) ($b['insurance_end_date'] ?? ''),
                'other_service_name' => (string) ($b['other_service_name'] ?? ''),
                'other_reference_no' => (string) ($b['other_reference_no'] ?? ''),
                'other_city' => (string) ($b['other_city'] ?? ''),
                'other_service_date' => (string) ($b['other_service_date'] ?? ''),
                'other_end_date' => (string) ($b['other_end_date'] ?? ''),
                'other_details' => (string) ($b['other_details'] ?? ''),
                'adult_count' => ($b['adult_count'] ?? null) !== null && (int) $b['adult_count'] > 0 ? (string) (int) $b['adult_count'] : '',
                'supplier_name' => (string) ($b['supplier_name'] ?? ''),
                'lpo_to_no' => (string) ($b['lpo_to_no'] ?? ''),
                'payment_method' => (string) ($b['payment_method'] ?? ''),
                'buying_cost' => number_format((float) ($b['buying_cost'] ?? 0), 2, '.', ''),
                'selling_cost' => number_format((float) ($b['selling_cost'] ?? 0), 2, '.', ''),
                'remarks' => (string) ($b['remarks'] ?? ''),
            ];
        }
    }
    return $rows;
}

function td_render_sale_item_block($index, array $booking_service_types, $active_service_type, array $ocr_values = [], $include_shared_customer = false, $prefill_customer = '', $prefill_mobile = '') {
    $idx = (int) $index;
    $prefix = "item_{$idx}_";
    $name_prefix = "items[{$idx}]";
    $p_passenger = $ocr_values['passenger'] ?? '';
    $ticket_no = $ocr_values['ticket_number'] ?? '';
    $pnr = $ocr_values['pnr'] ?? '';
    $airline = td_normalize_saved_airline_name($ocr_values['airline'] ?? '');
    $ocr_sector = $ocr_values['sector'] ?? '';
    $dep_date_val = $ocr_values['departure_date'] ?? '';
    $arr_date_val = $ocr_values['arrival_date'] ?? '';
    $flight_class = $ocr_values['flight_class'] ?? '';
    $hotel_ocr = $ocr_values['hotel'] ?? ['guest_names' => '', 'confirmation_no' => '', 'name' => '', 'room_type' => '', 'city' => '', 'country' => '', 'check_in' => '', 'check_out' => ''];
    $visa_ocr = $ocr_values['visa'] ?? ['full_name' => '', 'app_no' => '', 'passport_no' => '', 'visa_type' => '', 'country' => '', 'issue_date' => '', 'valid_until' => ''];
    $insurance_ocr = $ocr_values['insurance'] ?? ['insured_name' => '', 'policy_no' => '', 'passport_no' => '', 'coverage_type' => '', 'start_date' => '', 'end_date' => ''];
    $service_label = $booking_service_types[$active_service_type] ?? 'Flights';
    ?>
    <div class="td-sale-item" data-item-index="<?php echo $idx; ?>">
        <div class="td-item-summary-row" aria-label="Added item summary">
            <div class="td-sum-cell td-sum-service">
                <span class="td-sum-index" data-summary="index">#<?php echo $idx + 1; ?></span>
                <span data-summary="service"><?php echo htmlspecialchars($service_label); ?></span>
            </div>
            <div class="td-sum-cell td-sum-passenger" data-summary="passenger">-</div>
            <div class="td-sum-cell td-sum-ref" data-summary="ref">-</div>
            <div class="td-sum-cell td-sum-details" data-summary="details">-</div>
            <div class="td-sum-cell td-sum-supplier" data-summary="supplier">-</div>
            <div class="td-sum-cell td-sum-price" data-summary="selling">0.00</div>
            <div class="td-sum-actions">
                <button type="button" class="btn btn-outline td-edit-item-btn">Edit</button>
            </div>
        </div>

        <div class="td-item-editor">
        <div class="td-sale-item-header">
            <div class="td-item-header-left">
                <span class="td-sale-item-badge">Person / Service #<?php echo $idx + 1; ?></span>
                <?php if (!$include_shared_customer): ?>
                    <div class="td-item-drop-zone" tabindex="0" role="button" aria-label="Upload document for item" title="Drop PDF/image, click to browse, or press Ctrl+V to auto-fill">
                        <input type="file" class="td-item-file-input" accept="image/*,.pdf" hidden>
                        <div class="td-item-drop-left">
                            <span class="td-item-drop-badge" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m6.75 12l-3-3m0 0l-3 3m3-3v6m-1.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" /></svg>
                            </span>
                            <div>
                                <div class="td-item-drop-title">Upload ticket or doc (auto-fill)</div>
                                <div class="td-item-drop-sub">Drop PDF/image, click to browse, or press Ctrl+V to auto-fill</div>
                            </div>
                        </div>
                        <span class="btn btn-outline td-item-browse-pill">Browse file</span>
                    </div>
                    <span class="td-item-upload-status"></span>
                <?php endif; ?>
            </div>
            <div class="td-item-header-actions">
                <button type="button" class="btn btn-outline td-collapse-item-btn">Done</button>
            </div>
        </div>

        <input type="hidden" data-field="service_type" name="<?php echo $name_prefix; ?>[service_type]" value="<?php echo htmlspecialchars($service_label); ?>">
        <input type="hidden" data-field="ticket_path" name="<?php echo $name_prefix; ?>[ticket_path]" value="">
        <input type="hidden" data-field="refund_of_booking_id" name="<?php echo $name_prefix; ?>[refund_of_booking_id]" value="0">

        <div class="booking-grid">
            <div class="form-group field-group-always">
                <label for="<?php echo $prefix; ?>document_type">Service <span class="required-asterisk">*</span></label>
                <select id="<?php echo $prefix; ?>document_type" data-field="document_type" name="<?php echo $name_prefix; ?>[document_type]" class="td-item-service-select" required>
                    <?php if ($active_service_type === ''): ?>
                        <option value="">-- Select service --</option>
                    <?php endif; ?>
                    <?php foreach ($booking_service_types as $service_key => $s_label): ?>
                        <option value="<?php echo htmlspecialchars($service_key); ?>" <?php echo ($active_service_type === $service_key) ? 'selected' : ''; ?>><?php echo htmlspecialchars($s_label); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($idx === 0 && $include_shared_customer): ?>
                    <small id="detected-type-msg" style="font-size: 11px; color: var(--status-booked-text, #0369a1); margin-top: 4px; display: block;"></small>
                <?php endif; ?>
            </div>

            <!-- Flight fields -->
            <div class="form-group field-group" data-types="ticket" style="position:relative;">
                <label for="<?php echo $prefix; ?>passenger_name">Passenger <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>passenger_name" data-field="passenger_name" name="<?php echo $name_prefix; ?>[passenger_name]" data-required="1" data-person-clear="1" placeholder="Passenger Name" autocomplete="off" value="<?php echo htmlspecialchars($p_passenger); ?>">
                <div class="autocomplete-dropdown td-passenger-dropdown" style="display:none;"></div>
            </div>
            <?php $ticket_or_pnr_only = td_is_haya_user(); ?>
            <div class="form-group field-group" data-types="ticket">
                <label for="<?php echo $prefix; ?>ticket_number">Ticket no.<?php if ($ticket_or_pnr_only): ?> <span style="font-weight:400;color:#64748b;font-size:11px;">(or PNR)</span><?php endif; ?></label>
                <input type="text" id="<?php echo $prefix; ?>ticket_number" data-field="ticket_number" name="<?php echo $name_prefix; ?>[ticket_number]" data-person-clear="1" placeholder="Ticket Number" value="<?php echo htmlspecialchars($ticket_no); ?>">
            </div>
            <div class="form-group field-group" data-types="ticket">
                <label for="<?php echo $prefix; ?>pnr">PNR<?php if ($ticket_or_pnr_only): ?> <span style="font-weight:400;color:#64748b;font-size:11px;">(or Ticket no.)</span><?php else: ?> <span class="required-asterisk">*</span><?php endif; ?></label>
                <input type="text" id="<?php echo $prefix; ?>pnr" data-field="pnr" name="<?php echo $name_prefix; ?>[pnr]"<?php echo $ticket_or_pnr_only ? '' : ' data-required="1"'; ?> placeholder="PNR" value="<?php echo htmlspecialchars($pnr); ?>">
            </div>
            <div class="form-group field-group" data-types="ticket">
                <label for="<?php echo $prefix; ?>airline_name">Airline <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>airline_name" data-field="airline_name" name="<?php echo $name_prefix; ?>[airline_name]" data-required="1" placeholder="Airline" autocomplete="off" value="<?php echo htmlspecialchars($airline); ?>">
            </div>
            <div class="form-group field-group" data-types="ticket">
                <label for="<?php echo $prefix; ?>sector">Sector <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>sector" data-field="sector" name="<?php echo $name_prefix; ?>[sector]" data-required="1" placeholder="e.g. DOH/COK" value="<?php echo htmlspecialchars($ocr_sector); ?>">
            </div>
            <div class="form-group field-group" data-types="ticket">
                <label for="<?php echo $prefix; ?>departure_date">Travel date <span class="required-asterisk">*</span></label>
                <input type="date" id="<?php echo $prefix; ?>departure_date" data-field="departure_date" name="<?php echo $name_prefix; ?>[departure_date]" data-required="1" value="<?php echo htmlspecialchars($dep_date_val); ?>">
            </div>
            <div class="form-group field-group" data-types="ticket">
                <label for="<?php echo $prefix; ?>arrival_date">Return date</label>
                <input type="date" id="<?php echo $prefix; ?>arrival_date" data-field="arrival_date" name="<?php echo $name_prefix; ?>[arrival_date]" value="<?php echo htmlspecialchars($arr_date_val); ?>">
            </div>
            <div class="form-group field-group" data-types="ticket">
                <label for="<?php echo $prefix; ?>flight_class">Class</label>
                <?php
                $flight_class_options = ['Economy', 'Premium Economy', 'Business', 'First'];
                $selected_flight_class = trim((string) ($flight_class ?? '')) !== '' ? $flight_class : 'Economy';
                ?>
                <select id="<?php echo $prefix; ?>flight_class" data-field="flight_class" name="<?php echo $name_prefix; ?>[flight_class]" autocomplete="off">
                    <option value="">Select class</option>
                    <?php foreach ($flight_class_options as $fco): ?>
                        <option value="<?php echo htmlspecialchars($fco); ?>"<?php echo strcasecmp($selected_flight_class, $fco) === 0 ? ' selected' : ''; ?>><?php echo htmlspecialchars($fco); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Hotel fields -->
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_guest_names">Guest name <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>hotel_guest_names" data-field="hotel_guest_names" name="<?php echo $name_prefix; ?>[hotel_guest_names]" data-required="1" data-person-clear="1" placeholder="Guest Name(s)" value="<?php echo htmlspecialchars($hotel_ocr['guest_names']); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_confirmation_no">Confirmation no. <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>hotel_confirmation_no" data-field="hotel_confirmation_no" name="<?php echo $name_prefix; ?>[hotel_confirmation_no]" data-required="1" placeholder="Confirmation No." value="<?php echo htmlspecialchars($hotel_ocr['confirmation_no']); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_name">Hotel name <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>hotel_name" data-field="hotel_name" name="<?php echo $name_prefix; ?>[hotel_name]" data-required="1" placeholder="Hotel Name" value="<?php echo htmlspecialchars($hotel_ocr['name']); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_room_type">Room type <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>hotel_room_type" data-field="hotel_room_type" name="<?php echo $name_prefix; ?>[hotel_room_type]" data-required="1" placeholder="Room Type" value="<?php echo htmlspecialchars($hotel_ocr['room_type']); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_city">City <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>hotel_city" data-field="hotel_city" name="<?php echo $name_prefix; ?>[hotel_city]" data-required="1" placeholder="City" value="<?php echo htmlspecialchars($hotel_ocr['city'] ?? ''); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_country">Country</label>
                <input type="text" id="<?php echo $prefix; ?>hotel_country" data-field="hotel_country" name="<?php echo $name_prefix; ?>[hotel_country]" placeholder="Country" value="<?php echo htmlspecialchars($hotel_ocr['country'] ?? ''); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_check_in">Check in <span class="required-asterisk">*</span></label>
                <input type="date" id="<?php echo $prefix; ?>hotel_check_in" data-field="hotel_check_in" name="<?php echo $name_prefix; ?>[hotel_check_in]" data-required="1" value="<?php echo htmlspecialchars($hotel_ocr['check_in']); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_check_out">Check out <span class="required-asterisk">*</span></label>
                <input type="date" id="<?php echo $prefix; ?>hotel_check_out" data-field="hotel_check_out" name="<?php echo $name_prefix; ?>[hotel_check_out]" data-required="1" value="<?php echo htmlspecialchars($hotel_ocr['check_out']); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_nights_count">No. of nights</label>
                <input type="number" min="0" step="1" id="<?php echo $prefix; ?>hotel_nights_count" data-field="hotel_nights_count" name="<?php echo $name_prefix; ?>[hotel_nights_count]" placeholder="0" value="<?php echo htmlspecialchars((string) ($ocr_values['hotel_nights_count'] ?? (!empty($hotel_ocr['nights']) ? (int) $hotel_ocr['nights'] : ''))); ?>">
                <small class="td-hotel-days-hint" style="display:block;font-size:11px;color:#64748b;margin-top:2px;"></small>
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_adults_count">Adults</label>
                <input type="number" min="0" step="1" id="<?php echo $prefix; ?>hotel_adults_count" data-field="hotel_adults_count" name="<?php echo $name_prefix; ?>[hotel_adults_count]" placeholder="0" value="<?php echo htmlspecialchars((string) ($ocr_values['hotel_adults_count'] ?? (!empty($hotel_ocr['adults']) ? (int) $hotel_ocr['adults'] : ''))); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_children_count">Child</label>
                <input type="number" min="0" step="1" id="<?php echo $prefix; ?>hotel_children_count" data-field="hotel_children_count" name="<?php echo $name_prefix; ?>[hotel_children_count]" placeholder="0" value="<?php echo htmlspecialchars((string) ($ocr_values['hotel_children_count'] ?? (!empty($hotel_ocr['children']) ? (int) $hotel_ocr['children'] : ''))); ?>">
            </div>
            <div class="form-group field-group" data-types="hotel">
                <label for="<?php echo $prefix; ?>hotel_infants_count">Infant</label>
                <input type="number" min="0" step="1" id="<?php echo $prefix; ?>hotel_infants_count" data-field="hotel_infants_count" name="<?php echo $name_prefix; ?>[hotel_infants_count]" placeholder="0" value="<?php echo htmlspecialchars((string) ($ocr_values['hotel_infants_count'] ?? (!empty($hotel_ocr['infants']) ? (int) $hotel_ocr['infants'] : ''))); ?>">
            </div>

            <!-- Visa fields -->
            <div class="form-group field-group" data-types="visa,hayya">
                <label for="<?php echo $prefix; ?>visa_full_name">Passenger <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>visa_full_name" data-field="visa_full_name" name="<?php echo $name_prefix; ?>[visa_full_name]" data-required="1" data-person-clear="1" placeholder="Full Name" value="<?php echo htmlspecialchars($visa_ocr['full_name']); ?>">
            </div>
            <div class="form-group field-group" data-types="visa,hayya">
                <label for="<?php echo $prefix; ?>visa_app_no">Visa / Permit no. <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>visa_app_no" data-field="visa_app_no" name="<?php echo $name_prefix; ?>[visa_app_no]" data-required="1" data-person-clear="1" placeholder="Entry Permit / Visa / App No." value="<?php echo htmlspecialchars($visa_ocr['app_no']); ?>">
            </div>
            <div class="form-group field-group" data-types="visa,hayya">
                <label for="<?php echo $prefix; ?>visa_passport_no">Passport no.</label>
                <input type="text" id="<?php echo $prefix; ?>visa_passport_no" data-field="visa_passport_no" name="<?php echo $name_prefix; ?>[visa_passport_no]" data-person-clear="1" placeholder="Passport No." value="<?php echo htmlspecialchars($visa_ocr['passport_no']); ?>">
            </div>
            <div class="form-group field-group" data-types="visa,hayya">
                <label for="<?php echo $prefix; ?>visa_type">Visa type <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>visa_type" data-field="visa_type" name="<?php echo $name_prefix; ?>[visa_type]" data-required="1" placeholder="Visa Type" value="<?php echo htmlspecialchars($visa_ocr['visa_type']); ?>">
            </div>
            <div class="form-group field-group" data-types="visa,hayya">
                <label for="<?php echo $prefix; ?>visa_submission_date">Issue date</label>
                <input type="date" id="<?php echo $prefix; ?>visa_submission_date" data-field="visa_submission_date" name="<?php echo $name_prefix; ?>[visa_submission_date]" value="<?php echo htmlspecialchars($visa_ocr['issue_date']); ?>">
            </div>
            <div class="form-group field-group" data-types="visa,hayya">
                <label for="<?php echo $prefix; ?>visa_delivery_date">Valid until</label>
                <input type="date" id="<?php echo $prefix; ?>visa_delivery_date" data-field="visa_delivery_date" name="<?php echo $name_prefix; ?>[visa_delivery_date]" value="<?php echo htmlspecialchars($visa_ocr['valid_until']); ?>">
            </div>

            <!-- Insurance fields -->
            <div class="form-group field-group" data-types="insurance">
                <label for="<?php echo $prefix; ?>insurance_insured_name">Pax Name <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>insurance_insured_name" data-field="insurance_insured_name" name="<?php echo $name_prefix; ?>[insurance_insured_name]" data-required="1" data-person-clear="1" placeholder="Pax Name" value="<?php echo htmlspecialchars($insurance_ocr['insured_name']); ?>">
            </div>
            <div class="form-group field-group" data-types="insurance">
                <label for="<?php echo $prefix; ?>insurance_policy_no">Policy no. <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>insurance_policy_no" data-field="insurance_policy_no" name="<?php echo $name_prefix; ?>[insurance_policy_no]" data-required="1" data-person-clear="1" placeholder="Policy Number" value="<?php echo htmlspecialchars($insurance_ocr['policy_no']); ?>">
            </div>
            <div class="form-group field-group" data-types="insurance">
                <label for="<?php echo $prefix; ?>insurance_passport_no">Passport no.</label>
                <input type="text" id="<?php echo $prefix; ?>insurance_passport_no" data-field="insurance_passport_no" name="<?php echo $name_prefix; ?>[insurance_passport_no]" data-person-clear="1" placeholder="Passport Number" value="<?php echo htmlspecialchars($insurance_ocr['passport_no']); ?>">
            </div>
            <div class="form-group field-group" data-types="insurance">
                <label for="<?php echo $prefix; ?>insurance_coverage_type">Plan / coverage <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>insurance_coverage_type" data-field="insurance_coverage_type" name="<?php echo $name_prefix; ?>[insurance_coverage_type]" data-required="1" placeholder="Plan / Coverage Type" value="<?php echo htmlspecialchars($insurance_ocr['coverage_type']); ?>">
            </div>
            <div class="form-group field-group" data-types="insurance">
                <label for="<?php echo $prefix; ?>insurance_start_date">Start date <span class="required-asterisk">*</span></label>
                <input type="date" id="<?php echo $prefix; ?>insurance_start_date" data-field="insurance_start_date" class="insurance-start-date" name="<?php echo $name_prefix; ?>[insurance_start_date]" data-required="1" value="<?php echo htmlspecialchars($insurance_ocr['start_date']); ?>">
            </div>
            <div class="form-group field-group" data-types="insurance">
                <label for="<?php echo $prefix; ?>insurance_end_date">End date <span class="required-asterisk">*</span></label>
                <input type="date" id="<?php echo $prefix; ?>insurance_end_date" data-field="insurance_end_date" class="insurance-end-date" name="<?php echo $name_prefix; ?>[insurance_end_date]" data-required="1" value="<?php echo htmlspecialchars($insurance_ocr['end_date']); ?>">
            </div>

            <!-- Other service fields -->
            <div class="form-group field-group" data-types="other">
                <label for="<?php echo $prefix; ?>other_service_name">Service name <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>other_service_name" data-field="other_service_name" name="<?php echo $name_prefix; ?>[other_service_name]" data-required="1" placeholder="e.g. Transfer, Tour, Misc">
            </div>
            <div class="form-group field-group" data-types="other">
                <label for="<?php echo $prefix; ?>other_passenger_name">Pax Name</label>
                <input type="text" id="<?php echo $prefix; ?>other_passenger_name" data-field="passenger_name" name="<?php echo $name_prefix; ?>[passenger_name]" data-person-clear="1" placeholder="Pax Name">
            </div>
            <div class="form-group field-group" data-types="other">
                <label for="<?php echo $prefix; ?>other_reference_no">Reference no.</label>
                <input type="text" id="<?php echo $prefix; ?>other_reference_no" data-field="other_reference_no" name="<?php echo $name_prefix; ?>[other_reference_no]" data-person-clear="1" placeholder="Reference / Voucher No.">
            </div>
            <div class="form-group field-group" data-types="other">
                <label for="<?php echo $prefix; ?>other_city">City / Country</label>
                <input type="text" id="<?php echo $prefix; ?>other_city" data-field="other_city" name="<?php echo $name_prefix; ?>[other_city]" placeholder="City / Destination">
            </div>
            <div class="form-group field-group" data-types="other">
                <label for="<?php echo $prefix; ?>other_service_date">Service date</label>
                <input type="date" id="<?php echo $prefix; ?>other_service_date" data-field="other_service_date" name="<?php echo $name_prefix; ?>[other_service_date]">
            </div>
            <div class="form-group field-group" data-types="other">
                <label for="<?php echo $prefix; ?>other_end_date">End date</label>
                <input type="date" id="<?php echo $prefix; ?>other_end_date" data-field="other_end_date" name="<?php echo $name_prefix; ?>[other_end_date]">
            </div>
            <div class="form-group field-group" data-types="other">
                <label for="<?php echo $prefix; ?>other_details" data-sale-label="Details" data-refund-label="Refund details">Details</label>
                <input type="text" id="<?php echo $prefix; ?>other_details" data-field="other_details" name="<?php echo $name_prefix; ?>[other_details]" placeholder="Service details">
            </div>
            <div class="form-group field-group" data-types="visa,hayya,insurance,other">
                <label for="<?php echo $prefix; ?>adult_count">Adult <span class="required-asterisk">*</span></label>
                <input type="number" min="1" step="1" id="<?php echo $prefix; ?>adult_count" data-field="adult_count" name="<?php echo $name_prefix; ?>[adult_count]" data-required="1" placeholder="1" value="<?php echo htmlspecialchars((string) (($ocr_values['adult_count'] ?? '') !== '' ? $ocr_values['adult_count'] : '1')); ?>">
            </div>

            <!-- Supplier, Company card, Cost, Selling price, Service fee -->
            <div class="form-group field-group-always">
                <label for="<?php echo $prefix; ?>supplier_name">Supplier <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>supplier_name" data-field="supplier_name" name="<?php echo $name_prefix; ?>[supplier_name]" placeholder="Supplier Name" required>
            </div>
            <?php
            $hide_company_card = stripos((string) ($_SESSION['user_name'] ?? ''), 'AZIZIYA') !== false;
            if (!$hide_company_card):
            ?>
            <div class="form-group field-group-always">
                <label for="<?php echo $prefix; ?>payment_method" data-sale-label="Company card (if used)" data-refund-label="Refund card / mode">Company card (if used)</label>
                <input type="text" id="<?php echo $prefix; ?>payment_method" data-field="payment_method" name="<?php echo $name_prefix; ?>[payment_method]" placeholder="Select supplier card" autocomplete="off">
            </div>
            <?php endif; ?>
            <div class="form-group field-group-always">
                <label for="<?php echo $prefix; ?>buying_cost"><span data-sale-label="Cost (QAR)" data-refund-label="Supplier refund (QAR)">Cost (QAR)</span> <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>buying_cost" data-field="buying_cost" name="<?php echo $name_prefix; ?>[buying_cost]" class="td-item-buying-cost" placeholder="0.00" required>
            </div>
            <div class="form-group field-group-always">
                <label for="<?php echo $prefix; ?>selling_cost"><span data-sale-label="Selling price (QAR)" data-refund-label="Customer refund (QAR)">Selling price (QAR)</span> <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>selling_cost" data-field="selling_cost" name="<?php echo $name_prefix; ?>[selling_cost]" class="td-item-selling-cost" placeholder="0.00" required>
            </div>
            <div class="form-group field-group-always">
                <label for="<?php echo $prefix; ?>profit" data-sale-label="Service fee" data-refund-label="Agent fee (QAR)">Service fee</label>
                <input type="text" id="<?php echo $prefix; ?>profit" data-field="profit" name="<?php echo $name_prefix; ?>[profit]" class="td-sale-item-profit" placeholder="0.00" readonly>
            </div>
            <?php if (td_is_staff_role()): ?>
                <input type="hidden" id="<?php echo $prefix; ?>staff_name" data-field="staff_name" name="<?php echo $name_prefix; ?>[staff_name]" value="<?php echo htmlspecialchars((string) ($_SESSION['user_name'] ?? '')); ?>">
            <?php else: ?>
                <div class="form-group field-group-always">
                    <label for="<?php echo $prefix; ?>staff_name">Staff</label>
                    <input type="text" id="<?php echo $prefix; ?>staff_name" data-field="staff_name" name="<?php echo $name_prefix; ?>[staff_name]" placeholder="Select staff" autocomplete="off">
                </div>
            <?php endif; ?>
            <?php if (td_is_aziziya_user()): ?>
            <div class="form-group field-group-always">
                <label for="<?php echo $prefix; ?>lpo_to_no">LPO/TO No. <span class="required-asterisk">*</span></label>
                <input type="text" id="<?php echo $prefix; ?>lpo_to_no" data-field="lpo_to_no" name="<?php echo $name_prefix; ?>[lpo_to_no]" data-required="1" placeholder="LPO/TO No." value="<?php echo htmlspecialchars((string) ($ocr_values['lpo_to_no'] ?? '')); ?>" required>
            </div>
            <?php endif; ?>
        </div>
        </div>
    </div>
    <?php
}

/**
 * Renders the shared bottom Customer payment type, Customer, Contact number, and Remarks section.
 */
function td_render_shared_customer_section($prefill_customer = '', $prefill_mobile = '', $prefill_remarks = '') {
    $is_adnan = td_is_adnan_user();
    $is_aziziya = td_is_aziziya_user();
    ?>
    <div class="td-shared-customer-section"<?php echo $is_adnan ? ' data-adnan-payment-customer="1"' : ''; ?><?php echo $is_aziziya ? ' data-aziziya-optional-customer="1"' : ''; ?>>
        <?php td_render_customer_payment_selector('single', [], ['label' => 'Customer payment type', 'refund_label' => 'Refund payment type']); ?>

        <div class="form-group field-group-always td-customer-field-group">
            <label for="customer_name">Customer <span class="required-asterisk"<?php echo $is_aziziya ? ' style="display: none;"' : ''; ?>>*</span></label>
            <input type="text" id="customer_name" name="customer_name" placeholder="Customer Name" value="<?php echo htmlspecialchars($prefill_customer); ?>"<?php echo $is_aziziya ? '' : ' required'; ?>>
        </div>
        <div class="form-group field-group-always">
            <label for="customer_mobile">Contact number</label>
            <input type="text" id="customer_mobile" name="customer_mobile" placeholder="Contact Number" value="<?php echo htmlspecialchars($prefill_mobile); ?>">
        </div>
        <div class="form-group field-group-always span-2">
            <label for="shared_remarks" data-sale-label="Remarks" data-refund-label="Refund remarks">Remarks</label>
            <input type="text" id="shared_remarks" name="remarks" placeholder="Remarks" value="<?php echo htmlspecialchars($prefill_remarks); ?>">
        </div>
    </div>
    <?php
}

function td_render_sale_multi_item_script($active_service_type = 'ticket', $has_uploaded_doc = false, $has_enquiry_prefill = false) {
    ?>
    <script>
    (function () {
        const typeLabels = {
            ticket: 'Flights',
            hotel: 'Hotels',
            visa: 'Visa',
            <?php if (td_current_user_role() === 'admin' || td_is_aziziya_user()): ?>
            hayya: 'HAYYA',
            <?php endif; ?>
            insurance: 'Insurance',
            other: 'Other',
        };

        const cityCountryMap = <?php echo json_encode(td_city_country_map(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const airlineTables = <?php echo json_encode(td_airline_lookup_tables(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        function resolveAirlineFromTicket(ticketRaw) {
            const digits = String(ticketRaw || '').replace(/\D+/g, '');
            if (digits.length < 3) return '';
            const prefix3 = digits.slice(0, 3);
            return (airlineTables.num && airlineTables.num[prefix3]) ? airlineTables.num[prefix3] : '';
        }

        function resolveAirlineFromCode(raw) {
            const rawTrim = String(raw || '').trim();
            if (!rawTrim) return '';
            const lowerName = rawTrim.toLowerCase();
            if (airlineTables.names && airlineTables.names[lowerName]) return airlineTables.names[lowerName];
            const aliases = {
                fludubai: 'flydubai',
                etihad: 'etihadairways',
                etihadairways: 'etihad',
                turkishairlines: 'thyturkishairlines',
                thyturkishairlines: 'turkishairlines',
                saudia: 'saudiarabianairlines',
                saudiarabianairlines: 'saudia',
                indigo: 'indigoairlines',
                indigoairlines: 'indigo',
                qatar: 'qatarairways',
            };
            const compactName = lowerName.replace(/[^a-z0-9]+/g, '');
            if (compactName && airlineTables.names_compact && airlineTables.names_compact[compactName]) {
                return airlineTables.names_compact[compactName];
            }
            if (compactName && aliases[compactName] && airlineTables.names_compact && airlineTables.names_compact[aliases[compactName]]) {
                return airlineTables.names_compact[aliases[compactName]];
            }
            const code = rawTrim.toUpperCase().replace(/\s+/g, '');
            if (airlineTables.ac && airlineTables.ac[code]) return airlineTables.ac[code];
            if (airlineTables.num && airlineTables.num[code]) return airlineTables.num[code];
            if (airlineTables.chr && airlineTables.chr[code]) return airlineTables.chr[code];
            return '';
        }

        function syncTicketAirline(itemEl) {
            if (!itemEl) return;
            const ticketEl = itemEl.querySelector('[data-field="ticket_number"]');
            const airlineEl = itemEl.querySelector('[data-field="airline_name"]');
            if (!airlineEl) return;

            const currentAirline = airlineEl.value.trim();
            const currentResolved = resolveAirlineFromCode(currentAirline);
            if (currentResolved) {
                airlineEl.value = currentResolved;
                airlineEl.dataset.autoFilled = '1';
                return;
            }
            const isManual = airlineEl.dataset.autoFilled === '0' && currentAirline !== '';
            if (isManual || !ticketEl) return;

            const inferred = resolveAirlineFromTicket(ticketEl.value);
            if (inferred) {
                airlineEl.value = inferred;
                airlineEl.dataset.autoFilled = '1';
            } else if (airlineEl.dataset.autoFilled === '1' && currentAirline === '') {
                airlineEl.value = '';
                airlineEl.dataset.autoFilled = '';
            }
        }

        function inferCountryFromCity(cityRaw) {
            const raw = String(cityRaw || '').trim();
            if (!raw) return '';
            const normalized = raw.toLowerCase().replace(/[()]/g, ' ').replace(/\s+/g, ' ').trim();
            if (cityCountryMap[normalized]) {
                return cityCountryMap[normalized];
            }
            const parts = raw.split(/[,\/\-]+/).map(p => p.trim().toLowerCase()).filter(Boolean);
            for (const part of parts) {
                if (cityCountryMap[part]) {
                    return cityCountryMap[part];
                }
            }
            for (const key in cityCountryMap) {
                if (Object.prototype.hasOwnProperty.call(cityCountryMap, key) && key.length >= 4) {
                    const re = new RegExp('\\b' + key.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\b', 'i');
                    if (re.test(raw)) {
                        return cityCountryMap[key];
                    }
                }
            }
            return '';
        }

        function syncHotelCountry(itemEl) {
            if (!itemEl) return;
            const cityEl = itemEl.querySelector('[data-field="hotel_city"]');
            const countryEl = itemEl.querySelector('[data-field="hotel_country"]');
            if (!cityEl || !countryEl) return;
            const isManual = countryEl.dataset.autoFilled === '0' && countryEl.value.trim() !== '';
            if (isManual) return;
            const inferred = inferCountryFromCity(cityEl.value);
            if (inferred) {
                countryEl.value = inferred;
                countryEl.dataset.autoFilled = '1';
            } else if (countryEl.dataset.autoFilled === '1') {
                countryEl.value = '';
                countryEl.dataset.autoFilled = '';
            }
        }

        window.applyItemServiceType = function (itemEl, type, isAutoDetected = false) {
            if (!itemEl) return;
            const selectEl = itemEl.querySelector('.td-item-service-select');
            const serviceHidden = itemEl.querySelector('input[data-field="service_type"]');
            const detectedMsg = itemEl.querySelector('#detected-type-msg');

            if (!type || !typeLabels[type]) {
                if (selectEl) selectEl.value = '';
                if (serviceHidden) serviceHidden.value = '';
                if (detectedMsg) detectedMsg.textContent = 'Select Flights, Hotels, Visa, Insurance, or Other.';
                itemEl.querySelectorAll('.field-group').forEach(function (row) {
                    row.style.display = 'none';
                    row.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
                        ctrl.disabled = true;
                        ctrl.required = false;
                    });
                });
                return;
            }

            if (selectEl) selectEl.value = type;
            if (serviceHidden) serviceHidden.value = typeLabels[type];
            if (detectedMsg) {
                detectedMsg.textContent = isAutoDetected ? ('Auto-detected: ' + typeLabels[type]) : '';
            }

            itemEl.querySelectorAll('.field-group').forEach(function (row) {
                const allowed = (row.getAttribute('data-types') || '').split(',');
                const active = allowed.includes(type);
                row.style.display = active ? '' : 'none';
                row.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
                    ctrl.disabled = !active;
                    ctrl.required = active && ctrl.getAttribute('data-required') === '1';
                });
            });
        };

        window.getTransactionType = function () {
            const checked = document.querySelector('input[name="transaction_type"]:checked');
            return (checked && checked.value === 'Refund') ? 'Refund' : 'Sale';
        };

        window.calculateItemProfit = function (itemEl) {
            if (!itemEl) return;
            const buyEl = itemEl.querySelector('.td-item-buying-cost');
            const sellEl = itemEl.querySelector('.td-item-selling-cost');
            const profitEl = itemEl.querySelector('.td-sale-item-profit');
            const buy = parseFloat(buyEl ? buyEl.value : '0') || 0;
            const sell = parseFloat(sellEl ? sellEl.value : '0') || 0;
            if (profitEl) {
                const isRefund = window.getTransactionType() === 'Refund';
                profitEl.value = (isRefund ? (buy - sell) : (sell - buy)).toFixed(2);
            }
        };

        let nextSortOrder = 1;

        function getAddedListEl() {
            return document.getElementById('td-added-items-list');
        }

        function getAllSaleItems() {
            const container = document.getElementById('sale-items-container');
            const addedList = getAddedListEl();
            const all = [];
            if (container) {
                container.querySelectorAll('.td-sale-item').forEach(function (el) { all.push(el); });
            }
            if (addedList) {
                addedList.querySelectorAll('.td-sale-item').forEach(function (el) { all.push(el); });
            }
            all.sort(function (a, b) {
                return (parseInt(a.dataset.sortOrder || '0', 10) || 0) - (parseInt(b.dataset.sortOrder || '0', 10) || 0);
            });
            return all;
        }

        function insertIntoAddedListSorted(itemEl) {
            const addedList = getAddedListEl();
            if (!addedList || !itemEl) return;
            const order = parseInt(itemEl.dataset.sortOrder || '0', 10) || 0;
            const existing = Array.from(addedList.querySelectorAll('.td-sale-item'));
            const beforeNode = existing.find(function (el) {
                return (parseInt(el.dataset.sortOrder || '0', 10) || 0) > order;
            });
            if (beforeNode) {
                addedList.insertBefore(itemEl, beforeNode);
            } else {
                addedList.appendChild(itemEl);
            }
        }

        window.updateSaleTotals = function () {
            const totalsBar = document.getElementById('td-sale-totals');
            const addedList = getAddedListEl();
            if (!totalsBar) return;
            const allItems = getAllSaleItems();
            const activeItems = allItems.filter(function (item) {
                return item.dataset.draftUntouched !== '1';
            });
            const collapsedCount = addedList ? addedList.querySelectorAll('.td-sale-item').length : 0;
            let totalCost = 0;
            let totalSell = 0;
            activeItems.forEach(function (item) {
                totalCost += parseFloat((item.querySelector('.td-item-buying-cost') || {}).value || '0') || 0;
                totalSell += parseFloat((item.querySelector('.td-item-selling-cost') || {}).value || '0') || 0;
            });
            const isRefund = window.getTransactionType() === 'Refund';
            const totalFee = isRefund ? (totalCost - totalSell) : (totalSell - totalCost);
            const countEl = document.getElementById('td-total-items-count');
            const costEl = document.getElementById('td-total-cost');
            const sellEl = document.getElementById('td-total-selling');
            const feeEl = document.getElementById('td-total-fee');
            if (countEl) countEl.textContent = String(activeItems.length);
            if (costEl) costEl.textContent = totalCost.toFixed(2) + ' QAR';
            if (sellEl) sellEl.textContent = totalSell.toFixed(2) + ' QAR';
            if (feeEl) feeEl.textContent = totalFee.toFixed(2) + ' QAR';
            totalsBar.classList.toggle('is-visible', collapsedCount > 0 || activeItems.length > 1);
        };

        function getActiveItemFieldVal(itemEl, field) {
            if (!itemEl) return '';
            const ctrls = Array.from(itemEl.querySelectorAll('[data-field="' + field + '"]'));
            const enabled = ctrls.find(function (c) { return !c.disabled; });
            const target = enabled || ctrls[0];
            return target ? String(target.value || '').trim() : '';
        }

        function populateItemSummaryRow(itemEl, idx) {
            if (!itemEl) return;
            const row = itemEl.querySelector('.td-item-summary-row');
            if (!row) return;

            const selectEl = itemEl.querySelector('.td-item-service-select');
            const docType = selectEl ? selectEl.value : '';
            const serviceLabel = (selectEl && selectEl.selectedOptions && selectEl.selectedOptions[0])
                ? selectEl.selectedOptions[0].textContent.trim()
                : (getActiveItemFieldVal(itemEl, 'service_type') || 'Service');

            let passenger = getActiveItemFieldVal(itemEl, 'passenger_name');
            if (!passenger && docType === 'hotel') passenger = getActiveItemFieldVal(itemEl, 'hotel_guest_names');
            if (!passenger && docType === 'insurance') passenger = getActiveItemFieldVal(itemEl, 'insurance_insured_name');
            if (!passenger && (docType === 'visa' || docType === 'hayya')) passenger = getActiveItemFieldVal(itemEl, 'visa_full_name');

            let ref = '';
            if (docType === 'ticket') {
                ref = getActiveItemFieldVal(itemEl, 'ticket_number') || getActiveItemFieldVal(itemEl, 'pnr');
            } else if (docType === 'hotel') {
                ref = getActiveItemFieldVal(itemEl, 'hotel_confirmation_no');
            } else if (docType === 'visa' || docType === 'hayya') {
                ref = getActiveItemFieldVal(itemEl, 'visa_app_no') || getActiveItemFieldVal(itemEl, 'visa_passport_no');
            } else if (docType === 'insurance') {
                ref = getActiveItemFieldVal(itemEl, 'insurance_policy_no') || getActiveItemFieldVal(itemEl, 'insurance_passport_no');
            } else {
                ref = getActiveItemFieldVal(itemEl, 'other_reference_no');
            }

            let detailParts = [];
            if (docType === 'ticket') {
                detailParts = [getActiveItemFieldVal(itemEl, 'airline_name'), getActiveItemFieldVal(itemEl, 'sector')].filter(Boolean);
            } else if (docType === 'hotel') {
                detailParts = [getActiveItemFieldVal(itemEl, 'hotel_name'), getActiveItemFieldVal(itemEl, 'hotel_city')].filter(Boolean);
            } else if (docType === 'visa' || docType === 'hayya') {
                detailParts = [getActiveItemFieldVal(itemEl, 'visa_country'), getActiveItemFieldVal(itemEl, 'visa_type')].filter(Boolean);
            } else if (docType === 'insurance') {
                detailParts = [getActiveItemFieldVal(itemEl, 'insurance_destination'), getActiveItemFieldVal(itemEl, 'insurance_coverage_type')].filter(Boolean);
            } else {
                detailParts = [getActiveItemFieldVal(itemEl, 'other_service_name'), getActiveItemFieldVal(itemEl, 'other_city')].filter(Boolean);
            }

            const supplier = getActiveItemFieldVal(itemEl, 'supplier_name');
            const sellingNum = parseFloat(getActiveItemFieldVal(itemEl, 'selling_cost') || '0') || 0;

            const setText = function (key, val) {
                const el = row.querySelector('[data-summary="' + key + '"]');
                if (el) el.textContent = val;
            };
            if (typeof idx === 'number') {
                setText('index', '#' + (idx + 1));
            }
            setText('service', serviceLabel || 'Service');
            setText('passenger', passenger || '-');
            setText('ref', ref || '-');
            setText('details', detailParts.length ? detailParts.join(' · ') : '-');
            setText('supplier', supplier || '-');
            setText('selling', sellingNum.toFixed(2));
        }

        function syncAddedRowsChrome() {
            const addedWrap = document.getElementById('td-added-items-wrap');
            const addedList = getAddedListEl();
            const collapsedCount = addedList ? addedList.querySelectorAll('.td-sale-item').length : 0;
            if (addedWrap) {
                addedWrap.style.display = collapsedCount > 0 ? '' : 'none';
            }
        }

        function reindexSaleItems() {
            const container = document.getElementById('sale-items-container');
            const addedList = getAddedListEl();
            if (!container) return;
            const allItems = getAllSaleItems();
            const containerItems = Array.from(container.querySelectorAll('.td-sale-item'));
            const addedCount = addedList ? addedList.querySelectorAll('.td-sale-item').length : 0;

            container.classList.toggle('has-multiple', allItems.length > 1 || addedCount > 0);
            allItems.forEach(function (item, idx) {
                if (!item.dataset.sortOrder) {
                    item.dataset.sortOrder = String(idx);
                    if (idx >= nextSortOrder) nextSortOrder = idx + 1;
                }
                item.setAttribute('data-item-index', String(idx));
                const badge = item.querySelector('.td-sale-item-badge');
                if (badge) badge.textContent = 'Person / Service #' + (idx + 1);
                const collapseBtn = item.querySelector('.td-collapse-item-btn');
                if (collapseBtn) {
                    collapseBtn.style.display = addedCount > 0 ? '' : 'none';
                }

                item.querySelectorAll('[data-field]').forEach(function (ctrl) {
                    const field = ctrl.getAttribute('data-field');
                    const oldId = ctrl.id;
                    const newId = 'item_' + idx + '_' + field + (ctrl.closest('[data-types="other"]') && field === 'passenger_name' ? '_other' : '');
                    ctrl.name = 'items[' + idx + '][' + field + ']';
                    ctrl.id = newId;
                    if (oldId) {
                        const lbl = item.querySelector('label[for="' + oldId + '"]');
                        if (lbl) lbl.setAttribute('for', newId);
                    }
                });
                item.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
                    if (ctrl.required && !ctrl.dataset.origRequired) {
                        ctrl.dataset.origRequired = '1';
                    }
                    if (item.dataset.draftUntouched === '1' && allItems.length > 1) {
                        ctrl.required = false;
                    } else if (!ctrl.disabled && (ctrl.dataset.origRequired === '1' || ctrl.getAttribute('data-required') === '1')) {
                        ctrl.required = true;
                    }
                });
                populateItemSummaryRow(item, idx);
            });
            if (containerItems.length === 0 && addedCount > 0) {
                syncAddedRowsChrome();
                window.updateSaleTotals();
                return;
            }
            syncAddedRowsChrome();
            window.updateSaleTotals();
        }

        function expandSaleItem(itemEl) {
            const container = document.getElementById('sale-items-container');
            if (!itemEl || !container) return;
            itemEl.classList.remove('is-collapsed');
            itemEl.dataset.draftUntouched = '0';
            if (itemEl.parentElement !== container) {
                container.appendChild(itemEl);
            }
            reindexSaleItems();
        }

        function collapseSaleItem(itemEl) {
            if (!itemEl) return;
            itemEl.classList.add('is-collapsed');
            itemEl.dataset.draftUntouched = '0';
            insertIntoAddedListSorted(itemEl);
            reindexSaleItems();
        }

        function validateSaleItem(itemEl) {
            if (!itemEl) return true;
            const editor = itemEl.querySelector('.td-item-editor') || itemEl;
            const docTypeEl = itemEl.querySelector('.td-item-service-select, [data-field="document_type"]');
            const isTicketType = !docTypeEl || docTypeEl.value === 'ticket';
            <?php if (td_is_haya_user()): ?>
            if (isTicketType) {
                const tktEl = editor.querySelector('[data-field="ticket_number"]');
                const pnrEl = editor.querySelector('[data-field="pnr"]');
                if (tktEl) tktEl.setCustomValidity('');
                if (pnrEl) pnrEl.setCustomValidity('');
                const tktVal = tktEl ? tktEl.value.trim() : '';
                const pnrVal = pnrEl ? pnrEl.value.trim() : '';
                if (!tktVal && !pnrVal && (tktEl || pnrEl)) {
                    const targetEl = pnrEl || tktEl;
                    if (itemEl.classList.contains('is-collapsed')) {
                        expandSaleItem(itemEl);
                    }
                    itemEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    targetEl.setCustomValidity('Please enter either Ticket no. or PNR.');
                    targetEl.reportValidity();
                    targetEl.addEventListener('input', function clearPairValidity() {
                        if (tktEl) tktEl.setCustomValidity('');
                        if (pnrEl) pnrEl.setCustomValidity('');
                    }, { once: true });
                    return false;
                }
            }
            <?php endif; ?>
            const ctrls = Array.from(editor.querySelectorAll('input, select, textarea')).filter(function (c) {
                return !c.disabled && (c.required || c.dataset.origRequired === '1' || c.getAttribute('data-required') === '1');
            });
            for (const ctrl of ctrls) {
                ctrl.required = true;
                if (!ctrl.checkValidity()) {
                    if (itemEl.classList.contains('is-collapsed')) {
                        const container = document.getElementById('sale-items-container');
                        if (container) {
                            Array.from(container.querySelectorAll('.td-sale-item')).forEach(function (other) {
                                if (other === itemEl) return;
                                if (other.dataset.draftUntouched === '1') {
                                    other.remove();
                                } else {
                                    collapseSaleItem(other);
                                }
                            });
                        }
                        expandSaleItem(itemEl);
                    }
                    ctrl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    ctrl.focus({ preventScroll: true });
                    ctrl.reportValidity();
                    return false;
                }
            }
            return true;
        }

        function resetTopUploadPreview() {
            const preview = document.getElementById('ticket-preview');
            const zone = document.getElementById('ticket-drop-zone');
            const input = document.getElementById('ticket');
            const err = document.getElementById('ticket-upload-error');
            if (preview) preview.innerHTML = '';
            if (zone) zone.classList.remove('has-file');
            if (input) input.value = '';
            if (err) err.textContent = '';
        }

        function createDraftFromItem(container, sourceItem) {
            const tpl = document.getElementById('td-extra-item-template');
            if (!container || !tpl) return null;

            const fragment = tpl.content.cloneNode(true);
            const clone = fragment.querySelector('.td-sale-item');
            if (!clone) return null;

            const srcPaxCheck = sourceItem ? sourceItem.querySelector('input[data-field="passenger_name"]') : null;
            const hasMultiPax = Boolean(
                (srcPaxCheck && (srcPaxCheck.dataset.paxPairs || srcPaxCheck.dataset.paxOptions)) ||
                (Array.isArray(window.TD_ACTIVE_PAX_PAIRS) && window.TD_ACTIVE_PAX_PAIRS.length >= 2)
            );
            const nextType = (hasMultiPax && sourceItem)
                ? ((sourceItem.querySelector('.td-item-service-select') || {}).value || 'ticket')
                : 'ticket';
            if (sourceItem && hasMultiPax) {
                sourceItem.querySelectorAll('[data-field]').forEach(function (srcCtrl) {
                    const field = srcCtrl.getAttribute('data-field');
                    if (srcCtrl.disabled || srcCtrl.getAttribute('data-person-clear') === '1' || field === 'service_type' || field === 'document_type' || field === 'ticket_path') {
                        return;
                    }
                    const destCtrl = clone.querySelector('[data-field="' + field + '"]');
                    if (destCtrl && destCtrl.getAttribute('data-person-clear') !== '1') {
                        destCtrl.value = srcCtrl.value;
                    }
                });
            }

            clone.dataset.sortOrder = String(nextSortOrder++);
            clone.dataset.draftUntouched = '1';
            container.appendChild(clone);
            reindexSaleItems();
            window.applyItemServiceType(clone, nextType, false);
            if (sourceItem) {
                const srcPax = sourceItem.querySelector('input[data-field="passenger_name"]');
                const destPax = clone.querySelector('input[data-field="passenger_name"]');
                const fallbackPairs = Array.isArray(window.TD_ACTIVE_PAX_PAIRS) ? window.TD_ACTIVE_PAX_PAIRS : [];
                if (destPax && ((srcPax && srcPax.dataset.paxPairs) || fallbackPairs.length >= 2)) {
                    destPax.dataset.paxPairs = (srcPax && srcPax.dataset.paxPairs) ? srcPax.dataset.paxPairs : JSON.stringify(fallbackPairs);
                    destPax.dataset.paxOptions = (srcPax && srcPax.dataset.paxOptions) ? srcPax.dataset.paxOptions : JSON.stringify(fallbackPairs.map(function (p) { return p.name; }));
                    if (typeof window.tdRenderPassengerDropdown === 'function') {
                        window.tdRenderPassengerDropdown(clone, true);
                    }
                }
            }
            window.calculateItemProfit(clone);
            window.updateSaleTotals();
            return clone;
        }

        function addSaleItem() {
            const container = document.getElementById('sale-items-container');
            if (!container) return;
            const activeItems = Array.from(container.querySelectorAll('.td-sale-item'));
            const activeItem = activeItems[activeItems.length - 1] || null;

            if (activeItem) {
                if (!validateSaleItem(activeItem)) {
                    return;
                }
                collapseSaleItem(activeItem);
            }

            const allItems = getAllSaleItems();
            const sourceItem = activeItem || allItems[allItems.length - 1] || null;
            const clone = createDraftFromItem(container, sourceItem);
            if (!clone) return;
            resetTopUploadPreview();

            const firstPersonInput = Array.from(clone.querySelectorAll('[data-person-clear="1"]')).find(el => !el.disabled);
            container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            if (firstPersonInput) firstPersonInput.focus({ preventScroll: true });
        }

        document.addEventListener('DOMContentLoaded', function () {
            const container = document.getElementById('sale-items-container');
            if (!container) return;

            const firstItem = container.querySelector('.td-sale-item');
            const savedType = <?php echo json_encode($active_service_type); ?>;
            const hasUploadedDoc = <?php echo $has_uploaded_doc ? 'true' : 'false'; ?>;
            const hasEnquiryPrefill = <?php echo $has_enquiry_prefill ? 'true' : 'false'; ?>;

            if (firstItem) {
                if (!savedType && (hasUploadedDoc || hasEnquiryPrefill)) {
                    window.applyItemServiceType(firstItem, '', false);
                    const fallbackMsg = document.getElementById('detected-type-msg');
                    if (fallbackMsg) {
                        fallbackMsg.textContent = hasUploadedDoc
                            ? 'Could not auto-detect service type. Please select Flights, Hotels, Visa, Insurance, or Other.'
                            : 'Select Flights, Hotels, Visa, Insurance, or Other.';
                    }
                } else {
                    window.applyItemServiceType(firstItem, savedType || 'ticket', hasUploadedDoc);
                }
                window.calculateItemProfit(firstItem);
                syncHotelCountry(firstItem);
                syncHotelNights(firstItem);
                syncTicketAirline(firstItem);
            }
            reindexSaleItems();

            container.addEventListener('change', function (e) {
                const itemEl = e.target ? e.target.closest('.td-sale-item') : null;
                if (!itemEl) return;
                if (e.target.matches('input, select, textarea') && !e.target.classList.contains('td-item-file-input')) {
                    const wasDraft = itemEl.dataset.draftUntouched === '1';
                    itemEl.dataset.draftUntouched = '0';
                    if (wasDraft) reindexSaleItems();
                }
                if (e.target.classList.contains('td-item-service-select')) {
                    window.applyItemServiceType(itemEl, e.target.value, false);
                } else if (e.target.getAttribute('data-field') === 'hotel_city') {
                    const adultInput = itemEl.querySelector('input[data-field="adult_count"]');
                if (adultInput && !adultInput.disabled && (adultInput.value || '').trim() === '') {
                    adultInput.value = '1';
                }
                syncHotelCountry(itemEl);
                } else if (e.target.getAttribute('data-field') === 'hotel_check_in' || e.target.getAttribute('data-field') === 'hotel_check_out') {
                    syncHotelNights(itemEl);
                } else if (e.target.getAttribute('data-field') === 'hotel_nights_count') {
                    updateHotelDaysHint(itemEl);
                } else if (e.target.getAttribute('data-field') === 'ticket_number') {
                    syncTicketAirline(itemEl);
                } else if (e.target.getAttribute('data-field') === 'airline_name') {
                    const resolved = resolveAirlineFromCode(e.target.value);
                    if (resolved) {
                        e.target.value = resolved;
                        e.target.dataset.autoFilled = '1';
                    }
                }
                populateItemSummaryRow(itemEl);
                window.updateSaleTotals();
            });

            container.addEventListener('input', function (e) {
                const itemEl = e.target ? e.target.closest('.td-sale-item') : null;
                if (!itemEl) return;
                if (e.target.matches('input, select, textarea')) {
                    const wasDraft = itemEl.dataset.draftUntouched === '1';
                    itemEl.dataset.draftUntouched = '0';
                    if (wasDraft) reindexSaleItems();
                }
                if (e.target.classList.contains('td-item-buying-cost') || e.target.classList.contains('td-item-selling-cost')) {
                    window.calculateItemProfit(itemEl);
                    window.updateSaleTotals();
                } else if (e.target.getAttribute('data-field') === 'hotel_city') {
                    const adultInput = itemEl.querySelector('input[data-field="adult_count"]');
                if (adultInput && !adultInput.disabled && (adultInput.value || '').trim() === '') {
                    adultInput.value = '1';
                }
                syncHotelCountry(itemEl);
                } else if (e.target.getAttribute('data-field') === 'hotel_country') {
                    e.target.dataset.autoFilled = e.target.value.trim() === '' ? '' : '0';
                } else if (e.target.getAttribute('data-field') === 'ticket_number') {
                    syncTicketAirline(itemEl);
                } else if (e.target.getAttribute('data-field') === 'airline_name') {
                    e.target.dataset.autoFilled = e.target.value.trim() === '' ? '' : '0';
                }
                populateItemSummaryRow(itemEl);
            });

            const addedList = getAddedListEl();
            if (addedList) {
                addedList.addEventListener('click', function (e) {
                    const editBtn = e.target ? e.target.closest('.td-edit-item-btn') : null;
                    if (!editBtn) return;
                    const targetItem = editBtn.closest('.td-sale-item');
                    if (!targetItem) return;

                    const activeItems = Array.from(container.querySelectorAll('.td-sale-item'));
                    activeItems.forEach(function (other) {
                        if (other === targetItem) return;
                        if (other.dataset.draftUntouched === '1' && getAllSaleItems().length > 1) {
                            other.remove();
                        } else {
                            collapseSaleItem(other);
                        }
                    });

                    expandSaleItem(targetItem);
                    container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    const focusEl = Array.from(targetItem.querySelectorAll('input:not([type="hidden"]), select')).find(function (el) {
                        return !el.disabled && el.offsetParent !== null;
                    });
                    if (focusEl) focusEl.focus({ preventScroll: true });
                });
            }

            container.addEventListener('click', function (e) {
                const collapseBtn = e.target ? e.target.closest('.td-collapse-item-btn') : null;
                if (collapseBtn) {
                    const targetItem = collapseBtn.closest('.td-sale-item');
                    if (targetItem && validateSaleItem(targetItem)) {
                        collapseSaleItem(targetItem);
                        if (container.querySelectorAll('.td-sale-item').length === 0) {
                            createDraftFromItem(container, targetItem);
                        }
                    }
                    return;
                }
            });

            const addSaleItemBtn = document.getElementById('add-sale-item-btn');
            if (addSaleItemBtn) {
                addSaleItemBtn.addEventListener('click', addSaleItem);
            }

            const saveSaleBtn = document.getElementById('header-save-booking');
            if (saveSaleBtn) {
                saveSaleBtn.addEventListener('click', function (e) {
                    const allItems = getAllSaleItems();
                    const nonDraftItems = allItems.filter(function (it) { return it.dataset.draftUntouched !== '1'; });
                    if (nonDraftItems.length >= 1) {
                        allItems.forEach(function (it) {
                            if (it.dataset.draftUntouched === '1') {
                                it.remove();
                            }
                        });
                        reindexSaleItems();
                    }
                    const finalItems = getAllSaleItems();
                    for (const it of finalItems) {
                        if (!validateSaleItem(it)) {
                            e.preventDefault();
                            return;
                        }
                    }
                });
            }

            function updateHotelDaysHint(itemEl) {
                if (!itemEl) return;
                const nightsEl = itemEl.querySelector('[data-field="hotel_nights_count"]');
                const hintEl = itemEl.querySelector('.td-hotel-days-hint');
                if (!hintEl) return;
                const n = nightsEl ? parseInt(nightsEl.value, 10) : NaN;
                if (!isNaN(n) && n >= 0 && nightsEl.value !== '') {
                    const d = n + 1;
                    hintEl.textContent = n + ' Night' + (n === 1 ? '' : 's') + ' / ' + d + ' Day' + (d === 1 ? '' : 's');
                } else {
                    hintEl.textContent = '';
                }
            }

            function syncHotelNights(itemEl) {
                if (!itemEl) return;
                const inEl = itemEl.querySelector('[data-field="hotel_check_in"]');
                const outEl = itemEl.querySelector('[data-field="hotel_check_out"]');
                const nightsEl = itemEl.querySelector('[data-field="hotel_nights_count"]');
                if (!inEl || !outEl || !nightsEl) return;
                const inVal = (inEl.value || '').trim();
                const outVal = (outEl.value || '').trim();
                if (/^\d{4}-\d{2}-\d{2}$/.test(inVal) && /^\d{4}-\d{2}-\d{2}$/.test(outVal)) {
                    const inDate = new Date(inVal + 'T00:00:00');
                    const outDate = new Date(outVal + 'T00:00:00');
                    const diffDays = Math.round((outDate.getTime() - inDate.getTime()) / 86400000);
                    if (!isNaN(diffDays) && diffDays >= 0) {
                        nightsEl.value = String(diffDays);
                    }
                }
                updateHotelDaysHint(itemEl);
            }

            function fillItemFromOcrPayload(itemEl, payload, ticketPath, filename, ocrMessage, ocrOk) {
                if (!itemEl || !payload) return;
                itemEl.dataset.draftUntouched = '0';
                const pathInput = itemEl.querySelector('input[data-field="ticket_path"]');
                const isSameDocumentPass = !!(pathInput && ticketPath && pathInput.value === ticketPath);
                if (pathInput && ticketPath) {
                    pathInput.value = ticketPath;
                }

                const detectedType = payload.service_type || '';
                if (detectedType) {
                    window.applyItemServiceType(itemEl, detectedType, true);
                }

                const fields = payload.fields || {};
                itemEl.querySelectorAll('[data-field]').forEach(function (ctrl) {
                    const fieldKey = ctrl.getAttribute('data-field');
                    if (Object.prototype.hasOwnProperty.call(fields, fieldKey) && !ctrl.disabled) {
                        const val = fields[fieldKey];
                        const nextVal = (val !== null && val !== undefined) ? String(val) : '';
                        if (isSameDocumentPass && nextVal === '' && String(ctrl.value || '').trim() !== '') {
                            return;
                        }
                        ctrl.value = nextVal;
                    }
                });
                const paxInput = itemEl.querySelector('input[data-field="passenger_name"]');
                const tktInput = itemEl.querySelector('input[data-field="ticket_number"]');
                let paxPairs = Array.isArray(payload.passenger_pairs) ? payload.passenger_pairs.filter(function (p) { return p && p.name; }) : [];
                let paxOptions = Array.isArray(payload.passenger_options) ? payload.passenger_options.filter(Boolean) : [];
                if (paxPairs.length < 2) {
                    if (paxOptions.length < 2 && fields.passenger_name && fields.passenger_name.indexOf(', ') !== -1) {
                        paxOptions = fields.passenger_name.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
                    }
                    if (paxOptions.length >= 2) {
                        paxPairs = paxOptions.map(function (n) { return { name: n, ticket: '' }; });
                    }
                } else {
                    paxOptions = paxPairs.map(function (p) { return p.name; });
                }
                if (paxInput) {
                    paxInput.dataset.paxPairs = paxPairs.length >= 2 ? JSON.stringify(paxPairs) : '';
                    paxInput.dataset.paxOptions = paxOptions.length >= 2 ? JSON.stringify(paxOptions) : '';
                    window.TD_ACTIVE_PAX_PAIRS = paxPairs.length >= 2 ? paxPairs : [];
                    if (paxPairs.length >= 2) {
                        if (!paxInput.disabled) paxInput.value = '';
                        if (tktInput && !tktInput.disabled) tktInput.value = '';
                    }
                }
                window.tdRenderPassengerDropdown(itemEl, paxPairs.length >= 2);
                const adultInput = itemEl.querySelector('input[data-field="adult_count"]');
                if (adultInput && !adultInput.disabled && (adultInput.value || '').trim() === '') {
                    adultInput.value = '1';
                }
                syncHotelCountry(itemEl);
                syncHotelNights(itemEl);
                syncTicketAirline(itemEl);
                populateItemSummaryRow(itemEl);
                window.calculateItemProfit(itemEl);
                window.updateSaleTotals();

                const statusEl = itemEl.querySelector('.td-item-upload-status');
                if (statusEl) {
                    statusEl.classList.remove('is-success', 'is-error');
                    if (ocrOk) {
                        statusEl.classList.add('is-success');
                        statusEl.textContent = '✓ ' + (filename || 'Document') + ' auto-filled';
                    } else {
                        statusEl.classList.add('is-error');
                        statusEl.textContent = ocrMessage || 'Could not auto-read text; please fill fields.';
                    }
                }
            }

            function tdGetUsedPassengerSet(excludeItem) {
                const usedNames = new Set();
                const usedTickets = new Set();
                getAllSaleItems().forEach(function (it) {
                    if (it === excludeItem) return;
                    const pEl = it.querySelector('input[data-field="passenger_name"]');
                    const tEl = it.querySelector('input[data-field="ticket_number"]');
                    const pVal = pEl ? String(pEl.value || '').trim().toLowerCase() : '';
                    const tVal = tEl ? String(tEl.value || '').replace(/\D+/g, '') : '';
                    if (pVal !== '' && pVal.indexOf(',') === -1) usedNames.add(pVal);
                    if (tVal !== '') usedTickets.add(tVal);
                });
                return { names: usedNames, tickets: usedTickets };
            }

            window.tdRenderPassengerDropdown = function (itemEl, openAfterRender) {
                if (!itemEl) return;
                const paxInput = itemEl.querySelector('input[data-field="passenger_name"]');
                const paxDropdown = itemEl.querySelector('.td-passenger-dropdown');
                if (!paxInput || !paxDropdown) return;

                if (!paxInput.dataset.origPlaceholder) {
                    paxInput.dataset.origPlaceholder = paxInput.placeholder || 'Passenger Name';
                }

                let paxPairs = [];
                try {
                    if (paxInput.dataset.paxPairs) {
                        paxPairs = JSON.parse(paxInput.dataset.paxPairs) || [];
                    } else if (paxInput.dataset.paxOptions) {
                        const opts = JSON.parse(paxInput.dataset.paxOptions) || [];
                        paxPairs = opts.map(function (n) { return { name: n, ticket: '' }; });
                    } else if (Array.isArray(window.TD_ACTIVE_PAX_PAIRS) && window.TD_ACTIVE_PAX_PAIRS.length >= 2) {
                        paxPairs = window.TD_ACTIVE_PAX_PAIRS;
                    }
                } catch (err) {
                    paxPairs = [];
                }

                const used = tdGetUsedPassengerSet(itemEl);
                const available = paxPairs.filter(function (p) {
                    const nLow = String((p && p.name) || '').trim().toLowerCase();
                    const tDig = String((p && p.ticket) || '').replace(/\D+/g, '');
                    if (nLow === '') return false;
                    if (used.names.has(nLow)) return false;
                    if (tDig !== '' && used.tickets.has(tDig)) return false;
                    return true;
                });

                paxDropdown.innerHTML = '';
                if (paxPairs.length >= 2) {
                    paxInput.placeholder = available.length > 0
                        ? ('Choose passenger (' + available.length + ' found)')
                        : paxInput.dataset.origPlaceholder;
                } else {
                    paxInput.placeholder = paxInput.dataset.origPlaceholder;
                }

                if (available.length > 0 && paxPairs.length >= 2) {
                    available.forEach(function (pair, idx) {
                        const optEl = document.createElement('div');
                        optEl.className = 'autocomplete-item';
                        optEl.dataset.paxValue = pair.name;
                        optEl.dataset.ticketValue = pair.ticket || '';
                        const info = document.createElement('div');
                        info.className = 'autocomplete-info';
                        const title = document.createElement('span');
                        title.className = 'autocomplete-name';
                        title.textContent = pair.name;
                        const sub = document.createElement('span');
                        sub.className = 'autocomplete-mobile';
                        sub.textContent = pair.ticket ? ('Ticket: ' + pair.ticket) : ('Passenger ' + (idx + 1));
                        info.appendChild(title);
                        info.appendChild(sub);
                        optEl.appendChild(info);
                        paxDropdown.appendChild(optEl);
                    });
                    if (openAfterRender) {
                        paxDropdown.style.display = 'block';
                    }
                } else {
                    paxDropdown.style.display = 'none';
                }
            };

            container.addEventListener('click', function (e) {
                const paxOpt = e.target.closest('.td-passenger-dropdown .autocomplete-item');
                if (paxOpt) {
                    const dropdown = paxOpt.closest('.td-passenger-dropdown');
                    const itemEl = paxOpt.closest('.td-sale-item');
                    const paxInput = itemEl ? itemEl.querySelector('input[data-field="passenger_name"]') : null;
                    const tktInput = itemEl ? itemEl.querySelector('input[data-field="ticket_number"]') : null;
                    if (paxInput) {
                        paxInput.value = paxOpt.dataset.paxValue || '';
                        paxInput.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    if (tktInput && paxOpt.dataset.ticketValue) {
                        tktInput.value = paxOpt.dataset.ticketValue;
                        tktInput.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    if (itemEl) {
                        populateItemSummaryRow(itemEl);
                    }
                    if (dropdown) dropdown.style.display = 'none';
                    return;
                }
                const paxInputClicked = e.target.closest('input[data-field="passenger_name"]');
                if (paxInputClicked && (paxInputClicked.dataset.paxPairs || paxInputClicked.dataset.paxOptions)) {
                    const itemEl = paxInputClicked.closest('.td-sale-item');
                    window.tdRenderPassengerDropdown(itemEl, true);
                }
            });
            container.addEventListener('focusin', function (e) {
                const paxInputFocused = e.target.closest('input[data-field="passenger_name"]');
                if (paxInputFocused && (paxInputFocused.dataset.paxPairs || paxInputFocused.dataset.paxOptions || (Array.isArray(window.TD_ACTIVE_PAX_PAIRS) && window.TD_ACTIVE_PAX_PAIRS.length >= 2))) {
                    const itemEl = paxInputFocused.closest('.td-sale-item');
                    window.tdRenderPassengerDropdown(itemEl, true);
                }
            });
            document.addEventListener('click', function (e) {
                if (!e.target || !e.target.closest('.td-passenger-dropdown, input[data-field="passenger_name"], #add-sale-item-btn')) {
                    container.querySelectorAll('.td-passenger-dropdown').forEach(function (dd) {
                        dd.style.display = 'none';
                    });
                }
            });

            window.tdApplyTopOcrResult = function (data) {
                if (!data || data.status !== 'success') return;
                const items = Array.from(container.querySelectorAll('.td-sale-item'));
                let targetItem = items[items.length - 1] || null;
                if (!targetItem) {
                    const allItems = getAllSaleItems();
                    targetItem = createDraftFromItem(container, allItems[allItems.length - 1] || null);
                }
                if (!targetItem) return;
                fillItemFromOcrPayload(targetItem, data.primary, data.ticket_path || '', data.filename || '', data.message || '', !!data.ocr_ok);
                if (Array.isArray(data.extra_items) && data.extra_items.length > 0) {
                    data.extra_items.forEach(function (extraPayload) {
                        appendOcrExtraItem(extraPayload, data.ticket_path || '', data.filename || '');
                    });
                }
            };

            function appendOcrExtraItem(payload, ticketPath, filename) {
                const tpl = document.getElementById('td-extra-item-template');
                if (!tpl) return null;
                const fragment = tpl.content.cloneNode(true);
                const clone = fragment.querySelector('.td-sale-item');
                if (!clone) return null;

                const items = Array.from(container.querySelectorAll('.td-sale-item'));
                const lastItem = items[items.length - 1];
                if (lastItem) {
                    lastItem.querySelectorAll('[data-field]').forEach(function (srcCtrl) {
                        const field = srcCtrl.getAttribute('data-field');
                        if (srcCtrl.disabled || srcCtrl.getAttribute('data-person-clear') === '1' || field === 'service_type' || field === 'document_type' || field === 'ticket_path') {
                            return;
                        }
                        const destCtrl = clone.querySelector('[data-field="' + field + '"]');
                        if (destCtrl && destCtrl.getAttribute('data-person-clear') !== '1') {
                            destCtrl.value = srcCtrl.value;
                        }
                    });
                }

                container.appendChild(clone);
                reindexSaleItems();
                fillItemFromOcrPayload(clone, payload, ticketPath, filename, '', true);
                window.calculateItemProfit(clone);
                window.updateSaleTotals();
                return clone;
            }

            function handleItemTextPaste(itemEl, pastedText) {
                const text = String(pastedText || '').trim();
                if (!itemEl || !text) return;
                const statusEl = itemEl.querySelector('.td-item-upload-status');
                const dropZone = itemEl.querySelector('.td-item-drop-zone');
                const useTopZone = (!dropZone || dropZone.offsetParent === null) && !!document.getElementById('ticket-drop-zone');
                const topZone = useTopZone ? document.getElementById('ticket-drop-zone') : null;
                const topPreview = useTopZone ? document.getElementById('ticket-preview') : null;
                let topStatus = null;
                if (topZone) topZone.setAttribute('aria-busy', 'true');
                if (topPreview) {
                    topPreview.innerHTML = '';
                    topStatus = document.createElement('div');
                    topStatus.style.marginTop = '6px';
                    topStatus.style.color = '#2563eb';
                    topStatus.style.fontWeight = '700';
                    topStatus.textContent = 'Reading pasted text...';
                    topPreview.appendChild(topStatus);
                }
                if (dropZone) dropZone.classList.add('is-uploading');
                if (statusEl) {
                    statusEl.className = 'td-item-upload-status';
                    statusEl.textContent = 'Reading pasted text...';
                }

                const fd = new FormData();
                fd.append('ajax_extract_item', '1');
                fd.append('client_ocr_text', text);

                fetch(window.location.href, {
                    method: 'POST',
                    body: fd
                })
                .then(res => res.json())
                .then(function (data) {
                    if (topZone) topZone.removeAttribute('aria-busy');
                    if (dropZone) dropZone.classList.remove('is-uploading');
                    if (data && data.status === 'success') {
                        fillItemFromOcrPayload(itemEl, data.primary, data.ticket_path || '', data.filename || 'Pasted text', data.message || '', !!data.ocr_ok);
                        if (topStatus) {
                            topStatus.style.color = data.ocr_ok ? '#15803d' : '#b45309';
                            topStatus.textContent = data.ocr_ok
                                ? (String.fromCharCode(10003) + ' Pasted text auto-filled')
                                : (data.message || 'Could not auto-read text; please fill fields.');
                        }
                        if (Array.isArray(data.extra_items) && data.extra_items.length > 0) {
                            data.extra_items.forEach(function (extraPayload) {
                                appendOcrExtraItem(extraPayload, data.ticket_path || '', data.filename || 'Pasted text');
                            });
                        }
                    } else {
                        if (topStatus) {
                            topStatus.style.color = '#ef4444';
                            topStatus.textContent = (data && data.message) ? data.message : 'Could not parse pasted text.';
                        }
                        if (statusEl) {
                            statusEl.className = 'td-item-upload-status is-error';
                            statusEl.textContent = (data && data.message) ? data.message : 'Could not parse pasted text.';
                        }
                    }
                })
                .catch(function () {
                    if (topZone) topZone.removeAttribute('aria-busy');
                    if (topStatus) {
                        topStatus.style.color = '#ef4444';
                        topStatus.textContent = 'Network error while reading pasted text.';
                    }
                    if (dropZone) dropZone.classList.remove('is-uploading');
                    if (statusEl) {
                        statusEl.className = 'td-item-upload-status is-error';
                        statusEl.textContent = 'Network error while reading pasted text.';
                    }
                });
            }

            function handleItemFileUpload(itemEl, file) {
                if (!itemEl || !file) return;
                const allowedExt = /\.(pdf|jpe?g|png|webp|tiff?)$/i.test(file.name || '');
                const allowedMime = file.type === 'application/pdf' || (file.type && file.type.startsWith('image/'));
                const statusEl = itemEl.querySelector('.td-item-upload-status');
                const dropZone = itemEl.querySelector('.td-item-drop-zone');

                if (!allowedExt && !allowedMime) {
                    if (statusEl) {
                        statusEl.className = 'td-item-upload-status is-error';
                        statusEl.textContent = 'Only PDF and image files are allowed.';
                    }
                    return;
                }
                if (file.size > 10 * 1024 * 1024) {
                    if (statusEl) {
                        statusEl.className = 'td-item-upload-status is-error';
                        statusEl.textContent = 'File too large (max 10MB).';
                    }
                    return;
                }

                if (dropZone) dropZone.classList.add('is-uploading');
                if (statusEl) {
                    statusEl.className = 'td-item-upload-status';
                    statusEl.textContent = 'Reading ' + file.name + '...';
                }

                const fd = new FormData();
                fd.append('ajax_extract_item', '1');
                fd.append('ticket', file);

                fetch(window.location.href, {
                    method: 'POST',
                    body: fd
                })
                .then(res => res.json())
                .then(async function (data) {
                    if (data && data.status === 'success' && data.needs_client_ocr && typeof window.tdRunBrowserOcrFallback === 'function') {
                        if (statusEl) {
                            statusEl.className = 'td-item-upload-status';
                            statusEl.textContent = 'Running browser OCR...';
                        }
                        try {
                            const ocrText = await window.tdRunBrowserOcrFallback(file);
                            if (ocrText) {
                                const fd2 = new FormData();
                                fd2.append('ajax_extract_item', '1');
                                fd2.append('existing_ticket_path', data.ticket_path || '');
                                fd2.append('filename', data.filename || file.name);
                                fd2.append('client_ocr_text', ocrText);
                                const res2 = await fetch(window.location.href, { method: 'POST', body: fd2 });
                                const data2 = await res2.json();
                                if (data2 && data2.status === 'success') {
                                    data = data2;
                                }
                            }
                        } catch (ocrErr) {
                            console.warn('Browser OCR fallback failed:', ocrErr);
                            data.message = 'Browser OCR failed: ' + (ocrErr && ocrErr.message ? ocrErr.message : String(ocrErr));
                        }
                    }
                    if (dropZone) dropZone.classList.remove('is-uploading');
                    if (data && data.status === 'success') {
                        fillItemFromOcrPayload(itemEl, data.primary, data.ticket_path || '', data.filename || file.name, data.message || '', !!data.ocr_ok);
                        if (Array.isArray(data.extra_items) && data.extra_items.length > 0) {
                            data.extra_items.forEach(function (extraPayload) {
                                appendOcrExtraItem(extraPayload, data.ticket_path || '', data.filename || file.name);
                            });
                        }
                    } else {
                        if (statusEl) {
                            statusEl.className = 'td-item-upload-status is-error';
                            statusEl.textContent = (data && data.message) ? data.message : 'Upload failed.';
                        }
                    }
                })
                .catch(function () {
                    if (dropZone) dropZone.classList.remove('is-uploading');
                    if (statusEl) {
                        statusEl.className = 'td-item-upload-status is-error';
                        statusEl.textContent = 'Could not extract document.';
                    }
                });
            }

            function normalizeItemClipboardFile(file) {
                if (!file) return null;
                if (/\.(pdf|jpe?g|png|webp|tiff?)$/i.test(file.name || '')) {
                    return file;
                }
                const mime = (file.type || '').toLowerCase();
                const extMap = {
                    'image/png': 'png',
                    'image/jpeg': 'jpg',
                    'image/jpg': 'jpg',
                    'image/webp': 'webp',
                    'image/tiff': 'tiff',
                    'application/pdf': 'pdf',
                };
                const ext = extMap[mime] || 'png';
                return new File([file], 'pasted_document_' + Date.now() + '.' + ext, {
                    type: mime || 'image/png',
                    lastModified: file.lastModified || Date.now(),
                });
            }

            window.__tdActivePasteItem = null;
            document.addEventListener('pointerdown', function (e) {
                const topZone = e.target ? e.target.closest('#ticket-drop-zone, .td-upload-card') : null;
                if (topZone) {
                    window.__tdActivePasteItem = null;
                    return;
                }
                const itemEl = e.target ? e.target.closest('.td-sale-item') : null;
                window.__tdActivePasteItem = (itemEl && itemEl.querySelector('.td-item-drop-zone')) ? itemEl : null;
            });
            document.addEventListener('focusin', function (e) {
                const topZone = e.target ? e.target.closest('#ticket-drop-zone, .td-upload-card') : null;
                if (topZone) {
                    window.__tdActivePasteItem = null;
                    return;
                }
                const itemEl = e.target ? e.target.closest('.td-sale-item') : null;
                window.__tdActivePasteItem = (itemEl && itemEl.querySelector('.td-item-drop-zone')) ? itemEl : null;
            });

            container.addEventListener('click', function (e) {
                const dropZone = e.target ? e.target.closest('.td-item-drop-zone') : null;
                if (!dropZone) return;
                const itemEl = dropZone.closest('.td-sale-item');
                window.__tdActivePasteItem = itemEl;
                const fileInput = dropZone.querySelector('.td-item-file-input');
                if (fileInput) fileInput.click();
            });

            container.addEventListener('keydown', function (e) {
                const dropZone = e.target ? e.target.closest('.td-item-drop-zone') : null;
                if (!dropZone) return;
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    const fileInput = dropZone.querySelector('.td-item-file-input');
                    if (fileInput) fileInput.click();
                }
            });

            container.addEventListener('change', function (e) {
                if (e.target && e.target.classList.contains('td-item-file-input')) {
                    const itemEl = e.target.closest('.td-sale-item');
                    const file = e.target.files && e.target.files[0];
                    if (itemEl && file) {
                        handleItemFileUpload(itemEl, file);
                    }
                    e.target.value = '';
                }
            });

            container.addEventListener('dragover', function (e) {
                const itemEl = e.target ? e.target.closest('.td-sale-item') : null;
                if (!itemEl || !itemEl.querySelector('.td-item-file-input')) return;
                e.preventDefault();
                itemEl.classList.add('is-drag-over');
                const dz = itemEl.querySelector('.td-item-drop-zone');
                if (dz) dz.classList.add('drag-over');
            });

            container.addEventListener('dragleave', function (e) {
                const itemEl = e.target ? e.target.closest('.td-sale-item') : null;
                if (itemEl) {
                    itemEl.classList.remove('is-drag-over');
                    const dz = itemEl.querySelector('.td-item-drop-zone');
                    if (dz) dz.classList.remove('drag-over');
                }
            });

            container.addEventListener('drop', function (e) {
                const itemEl = e.target ? e.target.closest('.td-sale-item') : null;
                if (!itemEl || !itemEl.querySelector('.td-item-file-input')) return;
                e.preventDefault();
                itemEl.classList.remove('is-drag-over');
                const dz = itemEl.querySelector('.td-item-drop-zone');
                if (dz) dz.classList.remove('drag-over');
                const file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
                if (file) {
                    window.__tdActivePasteItem = itemEl;
                    handleItemFileUpload(itemEl, file);
                }
            });

            document.addEventListener('paste', function (e) {
                const activeEl = e.target || document.activeElement;
                const isTextInput = activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.isContentEditable);
                const clipboard = e.clipboardData || window.clipboardData;
                if (!clipboard) return;
                if (isTextInput && clipboard.getData && String(clipboard.getData('text/plain') || '') !== '') {
                    return;
                }

                const targetItemFromEvent = (e.target && e.target.closest) ? e.target.closest('.td-sale-item') : null;
                const targetItem = (targetItemFromEvent && targetItemFromEvent.querySelector('.td-item-drop-zone'))
                    ? targetItemFromEvent
                    : ((window.__tdActivePasteItem && document.body.contains(window.__tdActivePasteItem))
                        ? window.__tdActivePasteItem
                        : container.querySelector('.td-sale-item'));
                if (!targetItem) return;
                let pastedFile = null;
                const files = clipboard.files || [];
                for (const f of files) {
                    if (f && (f.type === 'application/pdf' || (f.type && f.type.startsWith('image/')) || /\.(pdf|jpe?g|png|webp|tiff?)$/i.test(f.name || ''))) {
                        pastedFile = normalizeItemClipboardFile(f);
                        break;
                    }
                }
                if (!pastedFile && clipboard.items) {
                    for (const item of clipboard.items) {
                        if (item.kind === 'file') {
                            const f = item.getAsFile();
                            if (f && (f.type === 'application/pdf' || (f.type && f.type.startsWith('image/')) || /\.(pdf|jpe?g|png|webp|tiff?)$/i.test(f.name || ''))) {
                                pastedFile = normalizeItemClipboardFile(f);
                                break;
                            }
                        }
                    }
                }
                if (pastedFile) {
                    const dz = targetItem.querySelector('.td-item-drop-zone');
                    const isItemZoneVisible = !!(dz && dz.offsetParent !== null);
                    if (!isItemZoneVisible && document.getElementById('ticket-drop-zone')) {
                        return;
                    }
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    handleItemFileUpload(targetItem, pastedFile);
                    return;
                }

                const pastedText = clipboard.getData ? String(clipboard.getData('text/plain') || '').trim() : '';
                if (!pastedText) return;

                e.preventDefault();
                e.stopImmediatePropagation();
                handleItemTextPaste(targetItem, pastedText);
            }, true);

            function syncTransactionModeUI() {
                const isRefund = window.getTransactionType() === 'Refund';
                const card = document.querySelector('.compact-booking-card');
                if (card) card.classList.toggle('is-refund-mode', isRefund);

                document.querySelectorAll('input[name="transaction_type"]').forEach(function (r) {
                    const lbl = r.closest('.td-tick-option');
                    if (lbl) lbl.classList.toggle('is-selected', r.checked);
                });

                const lookupBox = document.getElementById('td-refund-lookup-box');
                if (lookupBox) lookupBox.style.display = isRefund ? '' : 'none';

                const pageH1 = document.querySelector('.booking-header h1');
                if (pageH1) pageH1.textContent = isRefund ? 'New refund' : 'New sale';

                const saveBtn = document.getElementById('header-save-booking');
                if (saveBtn) saveBtn.textContent = isRefund ? 'Save refund' : 'Save sale';

                document.querySelectorAll('[data-sale-label][data-refund-label]').forEach(function (el) {
                    el.textContent = isRefund ? el.getAttribute('data-refund-label') : el.getAttribute('data-sale-label');
                });

                if (!isRefund) {
                    const topRefId = document.getElementById('refund_of_booking_id');
                    if (topRefId) topRefId.value = '0';
                }

                getAllSaleItems().forEach(function (item) {
                    window.calculateItemProfit(item);
                });
                window.updateSaleTotals();
            }

            window.syncTransactionModeUI = syncTransactionModeUI;
            document.querySelectorAll('input[name="transaction_type"]').forEach(function (r) {
                r.addEventListener('change', syncTransactionModeUI);
            });
            syncTransactionModeUI();

            const refundSearchInput = document.getElementById('td-refund-sale-search');
            const refundResultsBox = document.getElementById('td-refund-sale-results');
            const refundLinkedBar = document.getElementById('td-refund-linked-bar');
            const refundLinkedText = document.getElementById('td-refund-linked-text');
            const refundClearBtn = document.getElementById('td-clear-refund-link');
            let refundDebounce = null;

            function fillItemFromExistingSale(sale) {
                if (!sale) return;
                const activeItems = Array.from(container.querySelectorAll('.td-sale-item'));
                let targetItem = activeItems[activeItems.length - 1] || null;
                if (!targetItem) {
                    targetItem = createDraftFromItem(container, null);
                }
                if (!targetItem) return;

                targetItem.dataset.draftUntouched = '0';
                if (sale.document_type) {
                    window.applyItemServiceType(targetItem, sale.document_type, false);
                }

                const refInput = targetItem.querySelector('input[data-field="refund_of_booking_id"]');
                if (refInput) refInput.value = String(sale.id || 0);
                const topRefId = document.getElementById('refund_of_booking_id');
                if (topRefId) topRefId.value = String(sale.id || 0);

                targetItem.querySelectorAll('[data-field]').forEach(function (ctrl) {
                    const field = ctrl.getAttribute('data-field');
                    if (!field || ctrl.disabled || field === 'service_type' || field === 'document_type' || field === 'ticket_path' || field === 'refund_of_booking_id' || field === 'profit') {
                        return;
                    }
                    if (Object.prototype.hasOwnProperty.call(sale, field) && sale[field] !== null && sale[field] !== undefined) {
                        ctrl.value = String(sale[field]);
                    }
                });

                const custInput = document.getElementById('customer_name');
                if (custInput && sale.customer_name) custInput.value = sale.customer_name;
                const mobInput = document.getElementById('customer_mobile');
                if (mobInput && sale.customer_mobile) mobInput.value = sale.customer_mobile;

                syncHotelCountry(targetItem);
                syncTicketAirline(targetItem);
                window.calculateItemProfit(targetItem);
                populateItemSummaryRow(targetItem);
                reindexSaleItems();

                if (refundLinkedBar && refundLinkedText) {
                    const labelParts = ['Sale #' + (sale.serial_no || sale.id)];
                    if (sale.passenger_name) labelParts.push(sale.passenger_name);
                    if (sale.passport_no) labelParts.push('Passport: ' + sale.passport_no);
                    else if (sale.reference) labelParts.push('Ref: ' + sale.reference);
                    refundLinkedText.textContent = labelParts.join(' · ');
                    refundLinkedBar.style.display = 'flex';
                }
                if (refundResultsBox) refundResultsBox.style.display = 'none';
                if (refundSearchInput) refundSearchInput.value = '';
            }

            function renderRefundResults(list) {
                if (!refundResultsBox) return;
                if (!Array.isArray(list) || list.length === 0) {
                    refundResultsBox.innerHTML = '<div class="td-refund-empty">No matching sales found. You can still enter refund details manually below.</div>';
                    refundResultsBox.style.display = '';
                    return;
                }
                refundResultsBox.innerHTML = '';
                list.forEach(function (sale) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'td-refund-result-item';
                    const subParts = [sale.service_label];
                    if (sale.reference && sale.reference !== '-') subParts.push('Ref: ' + sale.reference);
                    if (sale.passport_no) subParts.push('Passport: ' + sale.passport_no);
                    if (sale.customer_name) subParts.push('Customer: ' + sale.customer_name);
                    if (sale.supplier_name) subParts.push('Supplier: ' + sale.supplier_name);
                    btn.innerHTML =
                        '<div class="td-refund-res-main"><strong>#' + (sale.serial_no || sale.id) + ' · ' + (sale.passenger_name || sale.customer_name || 'Sale') + '</strong><span>' + subParts.join(' · ') + '</span></div>' +
                        '<div class="td-refund-res-right"><strong>' + Number(sale.selling_cost || 0).toFixed(2) + ' QAR</strong><span>' + (sale.booking_date || '') + '</span></div>';
                    btn.addEventListener('click', function () {
                        fillItemFromExistingSale(sale);
                    });
                    refundResultsBox.appendChild(btn);
                });
                refundResultsBox.style.display = '';
            }

            function fetchRefundableSales(q) {
                fetch('add.php?ajax_search_sales=1&q=' + encodeURIComponent(q || ''))
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (data && data.status === 'success') {
                            renderRefundResults(data.sales || []);
                        }
                    })
                    .catch(function () {});
            }

            if (refundSearchInput) {
                refundSearchInput.addEventListener('focus', function () {
                    fetchRefundableSales(refundSearchInput.value.trim());
                });
                refundSearchInput.addEventListener('input', function () {
                    window.clearTimeout(refundDebounce);
                    refundDebounce = window.setTimeout(function () {
                        fetchRefundableSales(refundSearchInput.value.trim());
                    }, 180);
                });
            }

            document.addEventListener('click', function (e) {
                if (refundResultsBox && e.target && !e.target.closest('#td-refund-lookup-box')) {
                    refundResultsBox.style.display = 'none';
                }
            });

            if (refundClearBtn) {
                refundClearBtn.addEventListener('click', function () {
                    const topRefId = document.getElementById('refund_of_booking_id');
                    if (topRefId) topRefId.value = '0';
                    const activeItems = Array.from(container.querySelectorAll('.td-sale-item'));
                    activeItems.forEach(function (it) {
                        const refInput = it.querySelector('input[data-field="refund_of_booking_id"]');
                        if (refInput) refInput.value = '0';
                    });
                    if (refundLinkedBar) refundLinkedBar.style.display = 'none';
                });
            }
        });
    })();
    </script>
    <?php
}

function td_save_sale_bookings($db, array $post, array $booking_service_types, $booking_enquiry_id = 0, $booking_enquiry = null) {
    $created_by_raw = trim((string) ($_SESSION['user_name'] ?? 'System'));
    $created_by = mysqli_real_escape_string($db, $created_by_raw);
    $assigned_user_raw = trim((string) ($_SESSION['user_name'] ?? 'System'));
    $assigned_user = mysqli_real_escape_string($db, $assigned_user_raw);

    $is_manual_booking = ($post['booking_mode'] ?? '') === 'manual';
    $posted_ticket_path = (string) ($post['ticket_path'] ?? '');
    if (!$is_manual_booking && (empty($_SESSION['verified_booking_document']['ticket_path']) || !hash_equals((string) $_SESSION['verified_booking_document']['ticket_path'], $posted_ticket_path))) {
        return ['ok' => false, 'message' => 'Document verification expired. Please upload the document again.'];
    }
    if ($is_manual_booking) {
        $posted_ticket_path = '';
    }
    $ticket_path = mysqli_real_escape_string($db, $posted_ticket_path);

    $serial_no_raw = trim((string) ($post['serial_no'] ?? ''));
    $booking_date = td_src_date($db, $post, 'booking_date');
    $customer_name_raw = trim((string) ($post['customer_name'] ?? ''));
    $customer_name = mysqli_real_escape_string($db, $customer_name_raw);
    $customer_mobile = mysqli_real_escape_string($db, trim((string) ($post['customer_mobile'] ?? '')));
    $customer_email = mysqli_real_escape_string($db, trim((string) ($post['customer_email'] ?? '')));

    if ($booking_enquiry_id > 0 && $booking_enquiry) {
        if ($customer_name_raw === '') {
            $customer_name_raw = trim((string) ($booking_enquiry['customer_name'] ?? ''));
            $customer_name = mysqli_real_escape_string($db, $customer_name_raw);
        }
        if ($customer_mobile === '') {
            $customer_mobile = mysqli_real_escape_string($db, trim((string) ($booking_enquiry['mobile'] ?? '')));
        }
        if ($customer_email === '') {
            $customer_email = mysqli_real_escape_string($db, trim((string) ($booking_enquiry['email'] ?? '')));
        }
    }

    $transaction_type = strcasecmp(trim((string) ($post['transaction_type'] ?? 'Sale')), 'Refund') === 0 ? 'Refund' : 'Sale';
    $is_refund = ($transaction_type === 'Refund');
    $top_refund_of_id = max(0, intval($post['refund_of_booking_id'] ?? 0));

    $customer_type_for_selection = 'Customer';
    $customer_type = mysqli_real_escape_string($db, $customer_type_for_selection);
    $customer_payment_data = td_extract_customer_payment_post($post);
    $is_adnan_auto_customer = false;
    if (td_is_adnan_user()) {
        $adnan_cpt = $customer_payment_data['customer_payment_type'];
        if ($adnan_cpt === 'Cash') {
            $customer_name_raw = 'CASH IN HAND';
            $customer_name = mysqli_real_escape_string($db, $customer_name_raw);
            $is_adnan_auto_customer = true;
        } elseif ($adnan_cpt === 'POS' || $adnan_cpt === 'Bank') {
            $customer_name_raw = 'ADVANCE FROM CUSTOMERS';
            $customer_name = mysqli_real_escape_string($db, $customer_name_raw);
            $is_adnan_auto_customer = true;
        }
    }
    $customer_payment_type = mysqli_real_escape_string($db, $customer_payment_data['customer_payment_type']);
    $bank_payment_mode = mysqli_real_escape_string($db, $customer_payment_data['bank_payment_mode']);
    $bank_type = mysqli_real_escape_string($db, $customer_payment_data['bank_type']);
    $bank_reference_no = mysqli_real_escape_string($db, $customer_payment_data['bank_reference_no']);
    $pos_type = mysqli_real_escape_string($db, $customer_payment_data['pos_type']);
    $pos_approval_code = mysqli_real_escape_string($db, $customer_payment_data['pos_approval_code']);
    $pos_cc_number = mysqli_real_escape_string($db, $customer_payment_data['pos_cc_number']);
    $pos_card_type = mysqli_real_escape_string($db, $customer_payment_data['pos_card_type']);
    $pos_reference_no = mysqli_real_escape_string($db, $customer_payment_data['pos_reference_no']);

    $shared_missing = [];
    if ($customer_payment_data['customer_payment_type'] === '') {
        $shared_missing[] = 'Customer payment type (Cash, POS, Bank, or Credit)';
    }
    if ($customer_payment_data['customer_payment_type'] === 'Bank' && $customer_payment_data['bank_payment_mode'] === '') {
        $shared_missing[] = 'Bank option (Transfer or Cheque)';
    }
    if ($customer_payment_data['customer_payment_type'] === 'Bank' && $customer_payment_data['bank_reference_no'] === '') {
        $shared_missing[] = 'Transfer / Cheque no.';
    }
    $customer_required = !td_is_aziziya_user() || $customer_payment_data['customer_payment_type'] === 'Credit';
    if ($customer_required && $customer_name === '') {
        $shared_missing[] = 'Customer';
    }

    $raw_items = (isset($post['items']) && is_array($post['items']) && count($post['items']) > 0)
        ? array_values($post['items'])
        : [$post];
    $multi_mode = count($raw_items) > 1;
    $prepared_items = [];
    $all_missing = $shared_missing;

    $file_type_map = [
        'ticket' => 'Flight',
        'hotel' => 'Hotel',
        'visa' => 'Visa',
        'hayya' => 'Visa',
        'insurance' => 'Insurance',
        'other' => 'Other',
    ];
    $type_variables = [
        'ticket' => ['sector','from_city','to_city','departure_date','departure_time','arrival_date','arrival_time','pnr','ticket_number','flight_number','airline_name','flight_class','terminal','seat_number','fare_basis','baggage','booking_ref'],
        'hotel' => ['hotel_name','hotel_country','hotel_city','hotel_address','hotel_check_in','hotel_check_out','hotel_room_type','hotel_rooms_count','hotel_nights_count','hotel_meal_plan','hotel_adults_count','hotel_children_count','hotel_guest_names','hotel_booking_details','hotel_confirmation_no'],
        'visa' => ['visa_type','visa_country','visa_app_no','visa_submission_date','visa_delivery_date','visa_entry_type','visa_duration_days','visa_issue_place','visa_uid_no','visa_full_name','visa_nationality','visa_place_of_birth','visa_date_of_birth','visa_passport_type','visa_passport_no','visa_profession'],
        'passport' => ['passport_number','passport_type','passport_issuing_country','passport_country_code','passport_full_name','passport_surname','passport_given_names','passport_nationality','passport_gender','passport_date_of_birth','passport_place_of_birth','passport_date_of_issue','passport_date_of_expiry','passport_place_of_issue','passport_authority','passport_mrz_line1','passport_mrz_line2'],
        'insurance' => ['insurance_policy_no','insurance_provider','insurance_insured_name','insurance_coverage_type','insurance_passport_no','insurance_destination','insurance_issue_date','insurance_start_date','insurance_end_date','insurance_days','insurance_sum_insured','insurance_premium_amount','insurance_emergency_no','insurance_certificate_no','insurance_coverage_details','insurance_remarks'],
        'package' => ['package_voucher_no','package_name','package_destinations','package_country','package_guest_names','package_start_date','package_end_date','package_days_count','package_nights_count','package_adults_count','package_children_count','package_infants_count','package_accommodation','package_room_type','package_meals','package_transportation','package_pickup_details','package_dropoff_details','package_confirmation_no','package_itinerary','package_inclusions','package_exclusions','package_details','package_terms'],
        'other' => ['other_service_name','other_reference_no','other_service_date','other_end_date','other_country','other_city','other_from','other_to','other_details'],
    ];
    $numeric_variables = ['hotel_rooms_count','hotel_nights_count','hotel_adults_count','hotel_children_count','visa_duration_days','insurance_days','insurance_sum_insured','insurance_premium_amount','package_days_count','package_nights_count','package_adults_count','package_children_count','package_infants_count'];

    foreach ($raw_items as $idx => $src) {
        if (!is_array($src)) continue;
        $doc_type = (string) ($src['document_type'] ?? '');
        if (!array_key_exists($doc_type, $booking_service_types)) {
            $all_missing[] = ($multi_mode ? 'Item #' . ($idx + 1) . ' ' : '') . 'Service type';
            continue;
        }

        $passenger_name = td_src_text($db, $src, 'passenger_name');
        if ($passenger_name === '' && $booking_enquiry_id > 0 && $booking_enquiry && $idx === 0) {
            $passenger_name = mysqli_real_escape_string($db, trim((string) ($booking_enquiry['customer_name'] ?? '')));
        }
        $sector = td_src_text($db, $src, 'sector');
        $from_city = td_src_text($db, $src, 'from_city');
        $to_city = td_src_text($db, $src, 'to_city');
        if (($from_city === '' || $to_city === '') && $sector !== '') {
            $sector_parts = preg_split('/\s*(?:\/|-|>|\bto\b)\s*/i', $sector, 2);
            if (count($sector_parts) === 2) {
                if ($from_city === '') $from_city = mysqli_real_escape_string($db, trim($sector_parts[0]));
                if ($to_city === '') $to_city = mysqli_real_escape_string($db, trim($sector_parts[1]));
            }
        }
        $departure_date = td_src_date($db, $src, 'departure_date');
        $departure_time = td_src_text($db, $src, 'departure_time');
        $arrival_date = td_src_date($db, $src, 'arrival_date');
        $arrival_time = td_src_text($db, $src, 'arrival_time');
        $pnr = td_src_text($db, $src, 'pnr');
        $ticket_number = td_src_text($db, $src, 'ticket_number');
        $flight_number = td_src_text($db, $src, 'flight_number');
        $raw_airline_name = trim((string) ($src['airline_name'] ?? ''));
        $raw_ticket_no = trim((string) ($src['ticket_number'] ?? ''));
        $raw_flight_no = trim((string) ($src['flight_number'] ?? ''));
        if ($raw_airline_name === '') {
            $raw_airline_name = td_infer_airline_from_code($raw_ticket_no, $raw_flight_no);
        } else {
            $resolved_from_code = td_infer_airline_from_code($raw_airline_name);
            if ($resolved_from_code !== '') {
                $raw_airline_name = $resolved_from_code;
            }
        }
        $airline_name = mysqli_real_escape_string($db, $raw_airline_name);
        $flight_class = td_src_text($db, $src, 'flight_class');
        $terminal = '';
        $seat_number = '';
        $fare_basis = '';
        $baggage = '';
        $booking_ref = '';

        $service_type = mysqli_real_escape_string($db, $booking_service_types[$doc_type]);
        $supplier_name = td_src_text($db, $src, 'supplier_name');
        $lpo_to_no = td_src_text($db, $src, 'lpo_to_no');
        $buying_cost = floatval($src['buying_cost'] ?? 0);
        $selling_cost = floatval($src['selling_cost'] ?? 0);
        $profit = $is_refund ? ($buying_cost - $selling_cost) : ($selling_cost - $buying_cost);
        $item_refund_of_id = max(0, intval($src['refund_of_booking_id'] ?? $top_refund_of_id));
        $payment_method = td_src_text($db, $src, 'payment_method', '');
        $item_remarks = trim((string) ($src['remarks'] ?? ''));
        $shared_remarks = trim((string) ($post['remarks'] ?? ''));
        $remarks = mysqli_real_escape_string($db, $item_remarks !== '' ? $item_remarks : $shared_remarks);

        $hotel_name = td_src_text($db, $src, 'hotel_name');
        $hotel_city = td_src_text($db, $src, 'hotel_city');
        $raw_hotel_country = trim((string) ($src['hotel_country'] ?? ''));
        if ($raw_hotel_country === '' && trim((string) ($src['hotel_city'] ?? '')) !== '') {
            $raw_hotel_country = td_infer_country_from_city((string) ($src['hotel_city'] ?? ''));
        }
        $hotel_country = mysqli_real_escape_string($db, $raw_hotel_country);
        $hotel_address = td_src_text($db, $src, 'hotel_address');
        $hotel_check_in = td_src_date($db, $src, 'hotel_check_in');
        $hotel_check_out = td_src_date($db, $src, 'hotel_check_out');
        $hotel_room_type = td_src_text($db, $src, 'hotel_room_type');
        $hotel_rooms_count = intval($src['hotel_rooms_count'] ?? 0);
        $hotel_nights_count = intval($src['hotel_nights_count'] ?? 0);
        $hotel_meal_plan = td_src_text($db, $src, 'hotel_meal_plan');
        $hotel_adults_count = max(0, intval($src['hotel_adults_count'] ?? 0));
        $hotel_children_count = max(0, intval($src['hotel_children_count'] ?? 0));
        $hotel_infants_count = max(0, intval($src['hotel_infants_count'] ?? 0));
        $hotel_guest_names = td_src_text($db, $src, 'hotel_guest_names');
        $hotel_booking_details = td_src_text($db, $src, 'hotel_booking_details');
        $hotel_confirmation_no = td_src_text($db, $src, 'hotel_confirmation_no');

        $visa_type = td_src_text($db, $src, 'visa_type');
        $visa_country = td_src_text($db, $src, 'visa_country');
        $visa_app_no = td_src_text($db, $src, 'visa_app_no');
        $visa_submission_date = td_src_date($db, $src, 'visa_submission_date');
        $visa_delivery_date = td_src_date($db, $src, 'visa_delivery_date');
        $visa_entry_type = td_src_text($db, $src, 'visa_entry_type');
        $visa_duration_days = intval($src['visa_duration_days'] ?? 0);
        $visa_issue_place = td_src_text($db, $src, 'visa_issue_place');
        $visa_uid_no = td_src_text($db, $src, 'visa_uid_no');
        $visa_full_name = td_src_text($db, $src, 'visa_full_name');
        $visa_nationality = td_src_text($db, $src, 'visa_nationality');
        $visa_place_of_birth = td_src_text($db, $src, 'visa_place_of_birth');
        $visa_date_of_birth = td_src_date($db, $src, 'visa_date_of_birth');
        $visa_passport_type = td_src_text($db, $src, 'visa_passport_type');
        $visa_passport_no = td_src_text($db, $src, 'visa_passport_no');
        $visa_profession = td_src_text($db, $src, 'visa_profession');

        $passport_number = td_src_text($db, $src, 'passport_number');
        $passport_type = td_src_text($db, $src, 'passport_type');
        $passport_issuing_country = td_src_text($db, $src, 'passport_issuing_country');
        $passport_country_code = td_src_text($db, $src, 'passport_country_code');
        $passport_full_name = td_src_text($db, $src, 'passport_full_name');
        $passport_surname = td_src_text($db, $src, 'passport_surname');
        $passport_given_names = td_src_text($db, $src, 'passport_given_names');
        $passport_nationality = td_src_text($db, $src, 'passport_nationality');
        $passport_gender = td_src_text($db, $src, 'passport_gender');
        $passport_date_of_birth = td_src_date($db, $src, 'passport_date_of_birth');
        $passport_place_of_birth = td_src_text($db, $src, 'passport_place_of_birth');
        $passport_date_of_issue = td_src_date($db, $src, 'passport_date_of_issue');
        $passport_date_of_expiry = td_src_date($db, $src, 'passport_date_of_expiry');
        $passport_place_of_issue = td_src_text($db, $src, 'passport_place_of_issue');
        $passport_authority = td_src_text($db, $src, 'passport_authority');
        $passport_mrz_line1 = td_src_text($db, $src, 'passport_mrz_line1');
        $passport_mrz_line2 = td_src_text($db, $src, 'passport_mrz_line2');

        $insurance_policy_no = td_src_text($db, $src, 'insurance_policy_no');
        $insurance_provider = td_src_text($db, $src, 'insurance_provider');
        $insurance_insured_name = td_src_text($db, $src, 'insurance_insured_name');
        $insurance_coverage_type = td_src_text($db, $src, 'insurance_coverage_type');
        $insurance_passport_no = td_src_text($db, $src, 'insurance_passport_no');
        $insurance_destination = td_src_text($db, $src, 'insurance_destination');
        $insurance_issue_date = td_src_date($db, $src, 'insurance_issue_date');
        $insurance_start_date = td_src_date($db, $src, 'insurance_start_date');
        $insurance_end_date = td_src_date($db, $src, 'insurance_end_date');
        $insurance_days = intval($src['insurance_days'] ?? 0);
        $insurance_sum_insured = is_numeric($src['insurance_sum_insured'] ?? null) ? (float) $src['insurance_sum_insured'] : 0;
        $insurance_premium_amount = is_numeric($src['insurance_premium_amount'] ?? null) ? (float) $src['insurance_premium_amount'] : 0;
        $insurance_emergency_no = td_src_text($db, $src, 'insurance_emergency_no');
        $insurance_certificate_no = td_src_text($db, $src, 'insurance_certificate_no');
        $insurance_coverage_details = td_src_text($db, $src, 'insurance_coverage_details');
        $insurance_remarks = td_src_text($db, $src, 'insurance_remarks');

        $package_voucher_no = td_src_text($db, $src, 'package_voucher_no');
        $package_name = td_src_text($db, $src, 'package_name');
        $package_destinations = td_src_text($db, $src, 'package_destinations');
        $package_country = td_src_text($db, $src, 'package_country');
        $package_guest_names = td_src_text($db, $src, 'package_guest_names');
        $package_start_date = td_src_date($db, $src, 'package_start_date');
        $package_end_date = td_src_date($db, $src, 'package_end_date');
        $package_days_count = intval($src['package_days_count'] ?? 0);
        $package_nights_count = intval($src['package_nights_count'] ?? 0);
        $package_adults_count = intval($src['package_adults_count'] ?? 0);
        $package_children_count = intval($src['package_children_count'] ?? 0);
        $package_infants_count = intval($src['package_infants_count'] ?? 0);
        $package_accommodation = td_src_text($db, $src, 'package_accommodation');
        $package_room_type = td_src_text($db, $src, 'package_room_type');
        $package_meals = td_src_text($db, $src, 'package_meals');
        $package_transportation = td_src_text($db, $src, 'package_transportation');
        $package_pickup_details = td_src_text($db, $src, 'package_pickup_details');
        $package_dropoff_details = td_src_text($db, $src, 'package_dropoff_details');
        $package_confirmation_no = td_src_text($db, $src, 'package_confirmation_no');
        $package_itinerary = td_src_text($db, $src, 'package_itinerary');
        $package_inclusions = td_src_text($db, $src, 'package_inclusions');
        $package_exclusions = td_src_text($db, $src, 'package_exclusions');
        $package_details = td_src_text($db, $src, 'package_details');
        $package_terms = td_src_text($db, $src, 'package_terms');

        $other_service_name = td_src_text($db, $src, 'other_service_name');
        $other_reference_no = td_src_text($db, $src, 'other_reference_no');
        $other_service_date = td_src_date($db, $src, 'other_service_date');
        $other_end_date = td_src_date($db, $src, 'other_end_date');
        $other_country = td_src_text($db, $src, 'other_country');
        $other_city = td_src_text($db, $src, 'other_city');
        $other_from = td_src_text($db, $src, 'other_from');
        $other_to = td_src_text($db, $src, 'other_to');
        $other_details = td_src_text($db, $src, 'other_details');
        $adult_count = max(0, intval($src['adult_count'] ?? 0));

        if (in_array($doc_type, ['visa', 'hayya'], true) && $passenger_name === '') $passenger_name = $visa_full_name;
        if ($doc_type === 'hotel') {
            if ($passenger_name === '') $passenger_name = $hotel_guest_names;
            if ($hotel_nights_count <= 0 && $hotel_check_in !== '' && $hotel_check_out !== '' && $hotel_check_out >= $hotel_check_in) {
                $hotel_nights_count = max(1, (int) ((strtotime($hotel_check_out) - strtotime($hotel_check_in)) / 86400));
            }
            if ($hotel_rooms_count <= 0) $hotel_rooms_count = 1;
        }
        if ($doc_type === 'passport' && $passenger_name === '') $passenger_name = $passport_full_name;
        if ($doc_type === 'insurance' && $passenger_name === '') $passenger_name = $insurance_insured_name;
        if (in_array($doc_type, ['package', 'tour'], true) && $passenger_name === '') $passenger_name = $package_guest_names;

        $ticket_or_pnr_val = td_is_haya_user()
            ? ($ticket_number !== '' ? $ticket_number : $pnr)
            : $pnr;
        $ticket_or_pnr_label = td_is_haya_user() ? 'Ticket no. or PNR' : 'PNR';
        $required_by_type = [
            'ticket' => ['Passenger' => $passenger_name, $ticket_or_pnr_label => $ticket_or_pnr_val, 'Airline' => $airline_name, 'Sector' => ($sector !== '' ? $sector : trim($from_city . $to_city)), 'Travel date' => $departure_date],
            'hotel' => ['Guest name' => $hotel_guest_names, 'Confirmation no.' => $hotel_confirmation_no, 'Hotel name' => $hotel_name, 'Room type' => $hotel_room_type, 'City' => $hotel_city, 'Check in' => $hotel_check_in, 'Check out' => $hotel_check_out],
            'visa' => ['Passenger / Full name' => $visa_full_name, 'Visa / Permit no.' => $visa_app_no, 'Visa type' => $visa_type, 'Adult' => ($adult_count > 0 ? (string) $adult_count : '')],
            'hayya' => ['Passenger / Full name' => $visa_full_name, 'Visa / Permit no.' => $visa_app_no, 'Visa type' => $visa_type, 'Adult' => ($adult_count > 0 ? (string) $adult_count : '')],
            'insurance' => ['Pax Name' => $insurance_insured_name, 'Policy no.' => $insurance_policy_no, 'Plan / Coverage type' => $insurance_coverage_type, 'Start date' => $insurance_start_date, 'End date' => $insurance_end_date, 'Adult' => ($adult_count > 0 ? (string) $adult_count : '')],
            'other' => ['Service name' => $other_service_name, 'Adult' => ($adult_count > 0 ? (string) $adult_count : '')],
        ];
        $item_prefix = $multi_mode ? ('Item #' . ($idx + 1) . ' ') : '';
        foreach ($required_by_type[$doc_type] ?? [] as $label => $value) {
            if (trim((string) $value) === '') $all_missing[] = $item_prefix . $label;
        }
        if ($doc_type === 'hotel' && $hotel_check_in && $hotel_check_out && $hotel_check_out < $hotel_check_in) {
            $all_missing[] = $item_prefix . 'Check out date after check in date';
        }
        if ($doc_type === 'insurance' && $insurance_start_date && $insurance_end_date && $insurance_end_date < $insurance_start_date) {
            $all_missing[] = $item_prefix . 'Coverage end date after start date';
        }
        if (in_array($doc_type, ['other', 'cruise', 'car_rental', 'corporate_travel'], true) && $other_service_date && $other_end_date && $other_end_date < $other_service_date) {
            $all_missing[] = $item_prefix . 'End date after start date';
        }
        if ($supplier_name === '') $all_missing[] = $item_prefix . 'Supplier';
        if (td_is_aziziya_user() && $lpo_to_no === '') $all_missing[] = $item_prefix . 'LPO/TO No.';
        if (!isset($src['buying_cost']) || $src['buying_cost'] === '' || !is_numeric($src['buying_cost'])) {
            $all_missing[] = $item_prefix . 'Valid Cost (QAR)';
        }
        if (!isset($src['selling_cost']) || $src['selling_cost'] === '' || !is_numeric($src['selling_cost'])) {
            $all_missing[] = $item_prefix . 'Valid Selling price (QAR)';
        }

        $storage_type = in_array($doc_type, ['package', 'tour'], true)
            ? 'package'
            : ($doc_type === 'hayya'
                ? 'visa'
                : (in_array($doc_type, ['other', 'transfer', 'cruise', 'car_rental', 'api_xml', 'white_label', 'corporate_travel'], true) ? 'other' : $doc_type));
        foreach ($type_variables as $type => $variables) {
            if ($type === $storage_type) continue;
            foreach ($variables as $variable) {
                $$variable = in_array($variable, $numeric_variables, true) ? 0 : '';
            }
        }

        $item_serial = ($serial_no_raw !== '' && ctype_digit($serial_no_raw))
            ? (string) ((int) $serial_no_raw + $idx)
            : mysqli_real_escape_string($db, $serial_no_raw);

        $item_ticket_path_raw = trim((string) ($src['ticket_path'] ?? ''));
        $item_ticket_path = '';
        if ($item_ticket_path_raw !== '' && !empty($_SESSION['verified_booking_documents'][$item_ticket_path_raw])) {
            $item_ticket_path = mysqli_real_escape_string($db, $item_ticket_path_raw);
        } elseif ($idx === 0 && $ticket_path !== '') {
            $item_ticket_path = $ticket_path;
        }

        $item_staff_raw = td_is_staff_role() ? $assigned_user_raw : trim((string) ($src['staff_name'] ?? $post['staff_name'] ?? ''));
        if ($item_staff_raw === '') {
            $item_staff_raw = $assigned_user_raw;
        }
        $item_staff_esc = mysqli_real_escape_string($db, $item_staff_raw);

        $prepared_items[] = [
            'staff_name_raw' => $item_staff_raw,
            'staff_name' => $item_staff_esc,
            'doc_type' => $doc_type,
            'attachment_type' => $file_type_map[$doc_type] ?? 'Other',
            'ticket_path' => $item_ticket_path,
            'refund_of_booking_id' => $item_refund_of_id,
            'serial_no' => $item_serial,
            'passenger_name' => $passenger_name,
            'sector' => $sector, 'from_city' => $from_city, 'to_city' => $to_city,
            'departure_date' => $departure_date, 'departure_time' => $departure_time,
            'arrival_date' => $arrival_date, 'arrival_time' => $arrival_time,
            'pnr' => $pnr, 'ticket_number' => $ticket_number, 'flight_number' => $flight_number,
            'airline_name' => $airline_name, 'flight_class' => $flight_class,
            'terminal' => $terminal, 'seat_number' => $seat_number, 'fare_basis' => $fare_basis,
            'baggage' => $baggage, 'booking_ref' => $booking_ref,
            'service_type' => $service_type, 'supplier_name' => $supplier_name, 'lpo_to_no' => $lpo_to_no,
            'buying_cost' => $buying_cost, 'selling_cost' => $selling_cost, 'profit' => $profit,
            'payment_method' => $payment_method, 'remarks' => $remarks,
            'hotel_name' => $hotel_name, 'hotel_country' => $hotel_country, 'hotel_city' => $hotel_city,
            'hotel_address' => $hotel_address, 'hotel_check_in' => $hotel_check_in, 'hotel_check_out' => $hotel_check_out,
            'hotel_room_type' => $hotel_room_type, 'hotel_rooms_count' => $hotel_rooms_count,
            'hotel_nights_count' => $hotel_nights_count, 'hotel_meal_plan' => $hotel_meal_plan,
            'hotel_adults_count' => $hotel_adults_count, 'hotel_children_count' => $hotel_children_count,
            'hotel_infants_count' => $hotel_infants_count,
            'hotel_guest_names' => $hotel_guest_names, 'hotel_booking_details' => $hotel_booking_details,
            'hotel_confirmation_no' => $hotel_confirmation_no,
            'visa_type' => $visa_type, 'visa_country' => $visa_country, 'visa_app_no' => $visa_app_no,
            'visa_submission_date' => $visa_submission_date, 'visa_delivery_date' => $visa_delivery_date,
            'visa_entry_type' => $visa_entry_type, 'visa_duration_days' => $visa_duration_days,
            'visa_issue_place' => $visa_issue_place, 'visa_uid_no' => $visa_uid_no,
            'visa_full_name' => $visa_full_name, 'visa_nationality' => $visa_nationality,
            'visa_place_of_birth' => $visa_place_of_birth, 'visa_date_of_birth' => $visa_date_of_birth,
            'visa_passport_type' => $visa_passport_type, 'visa_passport_no' => $visa_passport_no,
            'visa_profession' => $visa_profession,
            'passport_number' => $passport_number, 'passport_type' => $passport_type,
            'passport_issuing_country' => $passport_issuing_country, 'passport_country_code' => $passport_country_code,
            'passport_full_name' => $passport_full_name, 'passport_surname' => $passport_surname,
            'passport_given_names' => $passport_given_names, 'passport_nationality' => $passport_nationality,
            'passport_gender' => $passport_gender, 'passport_date_of_birth' => $passport_date_of_birth,
            'passport_place_of_birth' => $passport_place_of_birth, 'passport_date_of_issue' => $passport_date_of_issue,
            'passport_date_of_expiry' => $passport_date_of_expiry, 'passport_place_of_issue' => $passport_place_of_issue,
            'passport_authority' => $passport_authority, 'passport_mrz_line1' => $passport_mrz_line1,
            'passport_mrz_line2' => $passport_mrz_line2,
            'insurance_policy_no' => $insurance_policy_no, 'insurance_provider' => $insurance_provider,
            'insurance_insured_name' => $insurance_insured_name, 'insurance_coverage_type' => $insurance_coverage_type,
            'insurance_passport_no' => $insurance_passport_no, 'insurance_destination' => $insurance_destination,
            'insurance_issue_date' => $insurance_issue_date, 'insurance_start_date' => $insurance_start_date,
            'insurance_end_date' => $insurance_end_date, 'insurance_days' => $insurance_days,
            'insurance_sum_insured' => $insurance_sum_insured, 'insurance_premium_amount' => $insurance_premium_amount,
            'insurance_emergency_no' => $insurance_emergency_no, 'insurance_certificate_no' => $insurance_certificate_no,
            'insurance_coverage_details' => $insurance_coverage_details, 'insurance_remarks' => $insurance_remarks,
            'package_voucher_no' => $package_voucher_no, 'package_name' => $package_name,
            'package_destinations' => $package_destinations, 'package_country' => $package_country,
            'package_guest_names' => $package_guest_names, 'package_start_date' => $package_start_date,
            'package_end_date' => $package_end_date, 'package_days_count' => $package_days_count,
            'package_nights_count' => $package_nights_count, 'package_adults_count' => $package_adults_count,
            'package_children_count' => $package_children_count, 'package_infants_count' => $package_infants_count,
            'package_accommodation' => $package_accommodation, 'package_room_type' => $package_room_type,
            'package_meals' => $package_meals, 'package_transportation' => $package_transportation,
            'package_pickup_details' => $package_pickup_details, 'package_dropoff_details' => $package_dropoff_details,
            'package_confirmation_no' => $package_confirmation_no, 'package_itinerary' => $package_itinerary,
            'package_inclusions' => $package_inclusions, 'package_exclusions' => $package_exclusions,
            'package_details' => $package_details, 'package_terms' => $package_terms,
            'other_service_name' => $other_service_name, 'other_reference_no' => $other_reference_no,
            'other_service_date' => $other_service_date, 'other_end_date' => $other_end_date,
            'other_country' => $other_country, 'other_city' => $other_city,
            'other_from' => $other_from, 'other_to' => $other_to, 'other_details' => $other_details,
            'adult_count' => $adult_count,
        ];
    }

    if ($all_missing) {
        return ['ok' => false, 'message' => 'Please fill: ' . implode(', ', $all_missing)];
    }

    $booking_client_id = td_effective_client_id();
    $allow_duplicate = !empty($post['confirm_duplicate']) && (string) $post['confirm_duplicate'] === '1';
    $used_dup_suffixes = [];
    $batch_dup_keys = [];
    foreach ($prepared_items as $idx => &$it) {
        $raw_src = isset($raw_items[$idx]) && is_array($raw_items[$idx]) ? $raw_items[$idx] : [];
        $dup = td_find_duplicate_booking($db, $it, $raw_src, $transaction_type, $booking_client_id);
        $spec = td_duplicate_check_spec($db, $it, $raw_src);
        $batch_key = $spec['batch_key'] ?? '';
        $is_batch_dup = ($batch_key !== '' && isset($batch_dup_keys[$batch_key]));

        if ($dup || $is_batch_dup) {
            if (!$allow_duplicate) {
                $dup_info = $dup ?: [
                    'booking_id' => 0,
                    'passenger_name' => $spec['passenger_raw'],
                    'reference' => $spec['ref_raw'],
                    'date' => $spec['date_raw'],
                ];
                $label_parts = array_filter([
                    $dup_info['passenger_name'] !== '' ? 'Passenger: ' . $dup_info['passenger_name'] : '',
                    $dup_info['reference'] !== '' ? 'Ref: ' . $dup_info['reference'] : '',
                    $dup_info['date'] !== '' ? 'Date: ' . $dup_info['date'] : '',
                ]);
                $detail = $label_parts ? (' (' . implode(', ', $label_parts) . ')') : '';
                return [
                    'ok' => false,
                    'duplicate' => true,
                    'duplicate_info' => $dup_info,
                    'message' => 'This entry has already been created' . $detail . '. Do you want to save it again?',
                ];
            }
            td_apply_duplicate_suffix($db, $it, $raw_src, $transaction_type, $booking_client_id, $used_dup_suffixes);
        }
        if ($batch_key !== '') {
            $batch_dup_keys[$batch_key] = true;
        }
    }
    unset($it);

    $enquiry_id = isset($post['enquiry_id']) ? intval($post['enquiry_id']) : 0;
    mysqli_begin_transaction($db);

    if ($enquiry_id > 0) {
        $locked_enquiry = enquiry_fetch($db, $enquiry_id, true, true);
        if (!$locked_enquiry || !enquiry_can_convert($locked_enquiry['status'], $locked_enquiry['booking_id'] ?? null)) {
            mysqli_rollback($db);
            return ['ok' => false, 'enquiry_redirect' => true, 'enquiry_id' => $enquiry_id, 'message' => 'Only an authorized Confirmed, unconverted enquiry can create a booking.'];
        }
    }

    if ($is_adnan_auto_customer) {
        $adnan_uid = td_effective_client_id() ?: (int) ($_SESSION['user_id'] ?? 0);
        $adnan_uid_sql = $adnan_uid > 0 ? " AND user_id = $adnan_uid" : '';
        $check_q = mysqli_query($db, "SELECT id FROM customer_master WHERE LOWER(TRIM(name)) = LOWER('$customer_name') AND status = 'Active'$adnan_uid_sql ORDER BY id DESC LIMIT 1");
        if ($check_q && mysqli_num_rows($check_q) > 0) {
            $customer_master_id = intval(mysqli_fetch_assoc($check_q)['id']);
        } elseif ($customer_payment_data['customer_payment_type'] === 'Cash') {
            $insert_cash_sql = "INSERT INTO customer_master (user_id, code, customer_type, name, created_by, status) VALUES ($adnan_uid, '123101', 'Customer', 'CASH IN HAND', '$created_by', 'Active')";
            if (mysqli_query($db, $insert_cash_sql)) {
                $customer_master_id = mysqli_insert_id($db);
            }
        }
    } else {
        $customer_master_id = booking_selected_customer_master_id(
            $db,
            $post['customer_master_id'] ?? 0,
            $customer_name_raw
        );

        if ($customer_master_id === 0 && $customer_name !== '') {
            $check_q = null;
            if ($customer_mobile !== '') {
                $check_q = mysqli_query($db, "SELECT id FROM customer_master WHERE mobile = '$customer_mobile' AND status = 'Active' LIMIT 1");
            } else {
                $check_q = mysqli_query($db, "SELECT id FROM customer_master WHERE name = '$customer_name' AND status = 'Active' LIMIT 1");
            }
            if ($check_q && mysqli_num_rows($check_q) > 0) {
                $customer_master_id = intval(mysqli_fetch_assoc($check_q)['id']);
            } else {
                $type = 'Customer';
                $eff_client_id = td_effective_client_id();
                $cm_uid_sql = $eff_client_id > 0 ? (string) $eff_client_id : 'NULL';
                $insert_cust_sql = "INSERT INTO customer_master (user_id, customer_type, name, mobile, email, created_by) VALUES ($cm_uid_sql, '$type', '$customer_name', '$customer_mobile', '$customer_email', '$created_by')";
                if (mysqli_query($db, $insert_cust_sql)) {
                    $customer_master_id = mysqli_insert_id($db);
                    $log_user = mysqli_real_escape_string($db, $created_by_raw ?: 'System');
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$log_user', 'Created Customer #$customer_master_id ($customer_name) via Booking Form', 'Customer Master', NOW())");
                    $first_remarks = mysqli_real_escape_string($db, $prepared_items[0]['remarks'] ?? '');
                    mysqli_query($db, "INSERT INTO customers (name, mobile, email, notes) VALUES ('$customer_name', '$customer_mobile', '$customer_email', '$first_remarks')");
                }
            }
        }
    }

    $status = $is_refund ? 'Refund' : 'Booked';
    $safe_tx_type = mysqli_real_escape_string($db, $transaction_type);
    $booking_client_id = td_effective_client_id();
    $booking_created_uid = td_current_user_id();
    $booking_client_id_sql = $booking_client_id > 0 ? (string) $booking_client_id : 'NULL';
    $booking_created_uid_sql = $booking_created_uid > 0 ? (string) $booking_created_uid : 'NULL';
    $booking_ids = [];
    foreach ($prepared_items as $idx => $it) {
        $q = "INSERT INTO bookings (
            serial_no, booking_date, passenger_name, customer_name, customer_type,
            sector, from_city, to_city, departure_date, departure_time,
            arrival_date, arrival_time, pnr, ticket_number,
            flight_number, airline_name, flight_class, terminal,
            seat_number, baggage, booking_ref, fare_basis,
            service_type, supplier_name, buying_cost, selling_cost,
            profit, payment_method, customer_payment_type, bank_payment_mode, bank_type, bank_reference_no,
            pos_type, pos_approval_code, pos_cc_number, pos_card_type, pos_reference_no, assigned_user, status, transaction_type, refund_of_booking_id, remarks, ticket_path,
            created_by, client_id, created_by_user_id, customer_master_id, document_type,
            hotel_name, hotel_country, hotel_city, hotel_address, hotel_check_in, hotel_check_out,
            hotel_room_type, hotel_rooms_count, hotel_nights_count, hotel_meal_plan, hotel_adults_count,
            hotel_children_count, hotel_infants_count, hotel_guest_names, hotel_booking_details, hotel_confirmation_no,
            visa_type, visa_country, visa_app_no, visa_submission_date, visa_delivery_date, visa_entry_type,
            visa_duration_days, visa_issue_place, visa_uid_no, visa_full_name, visa_nationality,
            visa_place_of_birth, visa_date_of_birth, visa_passport_type, visa_passport_no, visa_profession,
            passport_number, passport_type, passport_issuing_country, passport_country_code, passport_full_name,
            passport_surname, passport_given_names, passport_nationality, passport_gender, passport_date_of_birth,
            passport_place_of_birth, passport_date_of_issue, passport_date_of_expiry, passport_place_of_issue,
            passport_authority, passport_mrz_line1, passport_mrz_line2,
            insurance_policy_no, insurance_provider, insurance_insured_name, insurance_coverage_type,
            insurance_passport_no, insurance_destination, insurance_issue_date, insurance_start_date, insurance_end_date,
            insurance_days, insurance_sum_insured, insurance_premium_amount, insurance_emergency_no,
            insurance_certificate_no, insurance_coverage_details, insurance_remarks,
            package_voucher_no, package_name, package_destinations, package_country, package_guest_names,
            package_start_date, package_end_date, package_days_count, package_nights_count, package_adults_count,
            package_children_count, package_infants_count, package_accommodation, package_room_type, package_meals,
            package_transportation, package_pickup_details, package_dropoff_details, package_confirmation_no,
            package_itinerary, package_inclusions, package_exclusions, package_details, package_terms,
            other_service_name, other_reference_no, other_service_date, other_end_date, other_country, other_city,
            other_from, other_to, other_details, adult_count, lpo_to_no
        ) VALUES (
            '{$it['serial_no']}', " . ($booking_date ? "'$booking_date'" : "NULL") . ", '{$it['passenger_name']}', '$customer_name', '$customer_type',
            '{$it['sector']}', '{$it['from_city']}', '{$it['to_city']}', " . ($it['departure_date'] ? "'{$it['departure_date']}'" : "NULL") . ", '{$it['departure_time']}',
            " . ($it['arrival_date'] ? "'{$it['arrival_date']}'" : "NULL") . ", '{$it['arrival_time']}', '{$it['pnr']}', '{$it['ticket_number']}',
            '{$it['flight_number']}', '{$it['airline_name']}', '{$it['flight_class']}', '{$it['terminal']}',
            '{$it['seat_number']}', '{$it['baggage']}', '{$it['booking_ref']}', '{$it['fare_basis']}',
            '{$it['service_type']}', '{$it['supplier_name']}', {$it['buying_cost']}, {$it['selling_cost']},
            {$it['profit']}, '{$it['payment_method']}', '$customer_payment_type', '$bank_payment_mode', '$bank_type', '$bank_reference_no',
            '$pos_type', '$pos_approval_code', '$pos_cc_number', '$pos_card_type', '$pos_reference_no', '{$it['staff_name']}', '$status', '$safe_tx_type', " . ($it['refund_of_booking_id'] > 0 ? $it['refund_of_booking_id'] : "NULL") . ", '{$it['remarks']}', " . ($it['ticket_path'] !== '' ? "'{$it['ticket_path']}'" : "NULL") . ",
            '$created_by', $booking_client_id_sql, $booking_created_uid_sql, " . ($customer_master_id > 0 ? $customer_master_id : "NULL") . ", '{$it['doc_type']}',
            '{$it['hotel_name']}', '{$it['hotel_country']}', '{$it['hotel_city']}', '{$it['hotel_address']}', " . ($it['hotel_check_in'] ? "'{$it['hotel_check_in']}'" : "NULL") . ", " . ($it['hotel_check_out'] ? "'{$it['hotel_check_out']}'" : "NULL") . ",
            '{$it['hotel_room_type']}', {$it['hotel_rooms_count']}, {$it['hotel_nights_count']}, '{$it['hotel_meal_plan']}', {$it['hotel_adults_count']},
            {$it['hotel_children_count']}, {$it['hotel_infants_count']}, '{$it['hotel_guest_names']}', '{$it['hotel_booking_details']}', '{$it['hotel_confirmation_no']}',
            '{$it['visa_type']}', '{$it['visa_country']}', '{$it['visa_app_no']}', " . ($it['visa_submission_date'] ? "'{$it['visa_submission_date']}'" : "NULL") . ", " . ($it['visa_delivery_date'] ? "'{$it['visa_delivery_date']}'" : "NULL") . ", '{$it['visa_entry_type']}',
            {$it['visa_duration_days']}, '{$it['visa_issue_place']}', '{$it['visa_uid_no']}', '{$it['visa_full_name']}', '{$it['visa_nationality']}',
            '{$it['visa_place_of_birth']}', " . ($it['visa_date_of_birth'] ? "'{$it['visa_date_of_birth']}'" : "NULL") . ", '{$it['visa_passport_type']}', '{$it['visa_passport_no']}', '{$it['visa_profession']}',
            '{$it['passport_number']}', '{$it['passport_type']}', '{$it['passport_issuing_country']}', '{$it['passport_country_code']}', '{$it['passport_full_name']}',
            '{$it['passport_surname']}', '{$it['passport_given_names']}', '{$it['passport_nationality']}', '{$it['passport_gender']}', " . ($it['passport_date_of_birth'] ? "'{$it['passport_date_of_birth']}'" : "NULL") . ",
            '{$it['passport_place_of_birth']}', " . ($it['passport_date_of_issue'] ? "'{$it['passport_date_of_issue']}'" : "NULL") . ", " . ($it['passport_date_of_expiry'] ? "'{$it['passport_date_of_expiry']}'" : "NULL") . ", '{$it['passport_place_of_issue']}',
            '{$it['passport_authority']}', '{$it['passport_mrz_line1']}', '{$it['passport_mrz_line2']}',
            '{$it['insurance_policy_no']}', '{$it['insurance_provider']}', '{$it['insurance_insured_name']}', '{$it['insurance_coverage_type']}',
            '{$it['insurance_passport_no']}', '{$it['insurance_destination']}', " . ($it['insurance_issue_date'] ? "'{$it['insurance_issue_date']}'" : "NULL") . ", " . ($it['insurance_start_date'] ? "'{$it['insurance_start_date']}'" : "NULL") . ", " . ($it['insurance_end_date'] ? "'{$it['insurance_end_date']}'" : "NULL") . ",
            {$it['insurance_days']}, {$it['insurance_sum_insured']}, {$it['insurance_premium_amount']}, '{$it['insurance_emergency_no']}',
            '{$it['insurance_certificate_no']}', '{$it['insurance_coverage_details']}', '{$it['insurance_remarks']}',
            '{$it['package_voucher_no']}', '{$it['package_name']}', '{$it['package_destinations']}', '{$it['package_country']}', '{$it['package_guest_names']}',
            " . ($it['package_start_date'] ? "'{$it['package_start_date']}'" : "NULL") . ", " . ($it['package_end_date'] ? "'{$it['package_end_date']}'" : "NULL") . ", {$it['package_days_count']}, {$it['package_nights_count']}, {$it['package_adults_count']},
            {$it['package_children_count']}, {$it['package_infants_count']}, '{$it['package_accommodation']}', '{$it['package_room_type']}', '{$it['package_meals']}',
            '{$it['package_transportation']}', '{$it['package_pickup_details']}', '{$it['package_dropoff_details']}', '{$it['package_confirmation_no']}',
            '{$it['package_itinerary']}', '{$it['package_inclusions']}', '{$it['package_exclusions']}', '{$it['package_details']}', '{$it['package_terms']}',
            '{$it['other_service_name']}', '{$it['other_reference_no']}', " . ($it['other_service_date'] ? "'{$it['other_service_date']}'" : "NULL") . ", " . ($it['other_end_date'] ? "'{$it['other_end_date']}'" : "NULL") . ", '{$it['other_country']}', '{$it['other_city']}',
            '{$it['other_from']}', '{$it['other_to']}', '{$it['other_details']}', {$it['adult_count']}, '{$it['lpo_to_no']}'
        )";

        if (!mysqli_query($db, $q)) {
            $err = mysqli_error($db);
            mysqli_rollback($db);
            error_log('Booking insert failed: ' . $err);
            return ['ok' => false, 'message' => 'The booking could not be saved: ' . $err];
        }

        $booking_id = mysqli_insert_id($db);
        $booking_ids[] = $booking_id;

        td_record_sale_cash_entry($db, $booking_id, $booking_date ?: date('Y-m-d'), $it['selling_cost'], $customer_payment_data['customer_payment_type'], $it['staff_name_raw'], $customer_name_raw, $created_by_raw, $transaction_type);

        if ($idx === 0 && $enquiry_id > 0) {
            $link_booking = mysqli_prepare($db, 'UPDATE bookings SET enquiry_id = ? WHERE id = ? AND enquiry_id IS NULL');
            mysqli_stmt_bind_param($link_booking, 'ii', $enquiry_id, $booking_id);
            $booking_linked = mysqli_stmt_execute($link_booking) && mysqli_stmt_affected_rows($link_booking) === 1;
            mysqli_stmt_close($link_booking);
            $new_status = 'Converted';
            $link_enquiry = mysqli_prepare($db, "UPDATE enquiries SET status = ?, booking_id = ?, next_follow_up_at = NULL, updated_at = NOW() WHERE id = ? AND status = 'Confirmed' AND booking_id IS NULL");
            mysqli_stmt_bind_param($link_enquiry, 'sii', $new_status, $booking_id, $enquiry_id);
            $enquiry_linked = mysqli_stmt_execute($link_enquiry) && mysqli_stmt_affected_rows($link_enquiry) === 1;
            mysqli_stmt_close($link_enquiry);
            if (!$booking_linked || !$enquiry_linked) {
                mysqli_rollback($db);
                return ['ok' => false, 'enquiry_redirect' => true, 'enquiry_id' => $enquiry_id, 'message' => 'The enquiry was not converted because its booking link could not be secured.'];
            }
        }

        if (!empty($it['ticket_path'])) {
            $att_name = "Uploaded " . $it['attachment_type'] . " (" . basename($it['ticket_path']) . ")";
            $db_ticket_path = $it['ticket_path'];
            mysqli_query($db, "INSERT INTO booking_attachments (booking_id, file_path, file_name, file_type) VALUES ($booking_id, '$db_ticket_path', '$att_name', '{$it['attachment_type']}')");
        }

        $user_for_log = mysqli_real_escape_string($db, $created_by_raw ?: 'System');
        $log_query = "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$user_for_log', 'Created Booking #$booking_id (Passenger: {$it['passenger_name']})', 'Booking', NOW())";
        mysqli_query($db, $log_query);

        $sup_esc = $it['supplier_name'];
        if ($sup_esc !== '') {
            $sup_uid_cond = $booking_client_id > 0 ? " AND user_id = $booking_client_id" : '';
            $sup_chk = mysqli_query($db, "SELECT id FROM suppliers WHERE LOWER(name) = LOWER('$sup_esc')$sup_uid_cond LIMIT 1");
            if ($sup_chk && mysqli_num_rows($sup_chk) === 0) {
                mysqli_query($db, "INSERT INTO suppliers (user_id, name, status, created_by) VALUES ($booking_client_id_sql, '$sup_esc', 'Active', '$created_by')");
            }
        }
    }

    if ($customer_master_id > 0 && ($customer_mobile !== '' || $customer_email !== '')) {
        $update_parts = [];
        if ($customer_mobile !== '') $update_parts[] = "mobile = '$customer_mobile'";
        if ($customer_email !== '') $update_parts[] = "email = '$customer_email'";
        mysqli_query($db, "UPDATE customer_master SET " . implode(", ", $update_parts) . " WHERE id = $customer_master_id");
    }

    if ($enquiry_id > 0) {
        enquiry_log($db, "Enquiry #$enquiry_id converted to booking #" . $booking_ids[0]);
    }
    mysqli_commit($db);

    $gsheets_status = 'synced';
    $gsheets_error = null;
    foreach ($booking_ids as $bid) {
        $gs_res = gsheets_sync_booking($db, $bid);
        if (empty($gs_res['ok'])) {
            $gsheets_status = $gs_res['status'] ?? 'failed';
            $gsheets_error = $gs_res['error'] ?? null;
        }
    }

    return [
        'ok' => true,
        'booking_id' => $booking_ids[0],
        'booking_ids' => $booking_ids,
        'count' => count($booking_ids),
        'enquiry_id' => $enquiry_id,
        'gsheets_status' => $gsheets_status,
        'gsheets_error' => $gsheets_error,
    ];
}

function td_is_valid_passenger_name($value) {
    $v = preg_replace('/\s+/', ' ', trim((string) $value));
    if ($v === '' || strlen($v) < 2 || strlen($v) > 90) {
        return false;
    }
    if (preg_match('/[\d@:=\\\\$^~{}\[\]<>*#%&_]/', $v)) {
        return false;
    }
    if (strpos($v, ' ') === false && strpos($v, '/') === false && strlen($v) > 16) {
        return false;
    }
    if (preg_match('/^(?:[A-Z]{1,3}[ \t]+){2,}[A-Z]{1,3}$/', $v) && !preg_match('/[A-Z]{4,}/', $v)) {
        return false;
    }
    if (!preg_match('/[a-zA-Z]{2,}/', $v)) {
        return false;
    }
    if (preg_match('/^(?:passenger(?:\s+name)?|pax(?:\s+name)?|booking\s*ref(?:erence)?|ticket\s*(?:no\.?|number)|e-?ticket(?:\s*number)?|issued\s*by|date\s*of\s*issue|issued|open|void|refund|exchange|cash|credit|card|text|live|keep|exists|data|filed|fare|tax|total|valid|rule|pseudo|fop|confirmed|ok|cancelled|economy|business|first|premium\s*economy|itinerary|electronic\s*ticket|carrier\s*code|flight\s*(?:no\.?|number)|airline(?:\s*name)?|sector|status|none|n\/?a)$/i', $v)) {
        return false;
    }
    if (preg_match('/\b(?:BAG|TKT\s*ST|DEP\s*TERMINAL|ARR\s*TERMINAL|TICKET\s*STATUS|FARE\s*BASIS|REZ\.?\s*CLASS|SEAT\s*NAME|NVB|NVA|CHECK[\s\-]*IN|HECK[\s\-]*IN|SELF|BARCODE|SCAN|RESERVATION|TRAVELS?|TOURS?|AGENCY|HOLIDAYS|AIRWAYS|AIRLINES|AIRPORT|INT[AE]RNATIONAL|TERMINAL|ABDULAZIZ|HAMAD|BRDOFF|F\/B|FLT\s+CLS|USE\s+CR|NON[\s\/\-]*ENDO|NON[\s\/\-]*REF|ENDO\/REF|ENDORSEMENT|NONREFUNDABLE|EQUIV|RLOC|ARPT|PLATING)\b/i', $v)) {
        return false;
    }
    if (preg_match('/^[A-Z]{3}\s*[\/\-]\s*[A-Z]{3}$/', $v)) {
        return false;
    }
    return true;
}

function td_is_valid_ticket_number($value) {
    $v = preg_replace('/\s+/', ' ', trim((string) $value));
    if ($v === '') {
        return false;
    }
    if (preg_match('/^(?=(?:.*[0-9]){2,})[A-Z0-9]{8,16}$/i', $v) && !preg_match('/^(?:CONFIRMED|CANCELLED|ECONOMY|BUSINESS|TERMINAL|BAGGAGE|PASSENGER|DEPARTURE|ARRIVAL)$/i', $v)) {
        return true;
    }
    if (preg_match('/[a-zA-Z]/', $v)) {
        return false;
    }
    $digits = preg_replace('/\D/', '', $v);
    if (strlen($digits) < 8 || strlen($digits) > 30) {
        return false;
    }
    return (bool) preg_match('/^[0-9][0-9\-\/\s,]{6,35}[0-9]$/', $v);
}

function td_extract_traveler_table_rows($text) {
    $text = (string) $text;
    if (!preg_match('/(?:Traveler\(s\)\s*Information|Passenger\(s\)\s*Information|Code\s+Name\s+Ticket\s*No\.?)/i', $text, $hm, PREG_OFFSET_CAPTURE)) {
        return [];
    }
    $tail = substr($text, (int) $hm[0][1]);
    $lines = preg_split('/\r?\n/', $tail);
    $pairs = [];
    $seen = [];
    $started = false;
    $pending_name = '';
    foreach ($lines as $line) {
        $t = preg_replace('/\s+/', ' ', trim($line));
        if ($t === '') {
            continue;
        }
        if (preg_match('/^(?:Baggage|Carry-?On|Baggage\s+Allowance|Base\s+Fare|Important\s+Note|Payment\/Fare)/i', $t)) {
            break;
        }
        if (preg_match('/^(?:Traveler\(s\)\s*Information|Passenger\(s\)\s*Information|ONWARD|RETURN|Code|Name|Ticket\s*No\.?|Code\s+Name\s+Ticket\s*No\.?)$/i', $t)) {
            $started = true;
            continue;
        }
        if (!$started) {
            continue;
        }
        if (preg_match('/^(?:(?:Mr|Mrs|Ms|Miss|Mstr)\.?\s+)?([A-Z][A-Z .\'\-\/]{2,}?)\s+([A-Z0-9]{8,16}|[0-9]{3}[\s\-]?[0-9]{8,13})$/i', $t, $m)) {
            $name = trim(preg_replace('/^(?:Mr|Mrs|Ms|Miss|Mstr)\.?\s+/i', '', $m[1]));
            $tkt = strtoupper(preg_replace('/\s+/', '', $m[2]));
            if ($name !== '' && td_is_valid_passenger_name($name) && td_is_valid_ticket_number($tkt)) {
                $key = strtolower($name) . '|' . $tkt;
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $pairs[] = ['name' => $name, 'ticket' => $tkt];
                }
                $pending_name = '';
                continue;
            }
        }
        if (td_is_valid_ticket_number($t)) {
            $tkt = strtoupper(preg_replace('/\s+/', '', $t));
            if ($pending_name !== '') {
                $key = strtolower($pending_name) . '|' . $tkt;
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $pairs[] = ['name' => $pending_name, 'ticket' => $tkt];
                }
                $pending_name = '';
            }
            continue;
        }
        $cand_name = trim(preg_replace('/^(?:Mr|Mrs|Ms|Miss|Mstr)\.?\s+/i', '', $t));
        if ($cand_name !== '' && !preg_match('/[0-9]/', $cand_name) && td_is_valid_passenger_name($cand_name)) {
            if ($pending_name !== '') {
                $key = strtolower($pending_name) . '|';
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $pairs[] = ['name' => $pending_name, 'ticket' => ''];
                }
            }
            $pending_name = $cand_name;
        }
    }
    if ($pending_name !== '') {
        $key = strtolower($pending_name) . '|';
        if (!isset($seen[$key])) {
            $pairs[] = ['name' => $pending_name, 'ticket' => ''];
        }
    }
    return $pairs;
}

function td_normalize_flight_class($raw) {
    $v = preg_replace('/\s+/', ' ', trim((string) $raw));
    if ($v === '') {
        return '';
    }
    if (preg_match('/\bpremium\s*economy\b|\bprem\.?\s*econ/i', $v)) {
        return 'Premium Economy';
    }
    if (preg_match('/\bfirst(?:\s*class)?\b/i', $v)) {
        return 'First';
    }
    if (preg_match('/\bbusiness(?:\s*class)?\b|\bupper\s*class\b|\bclub\s*world\b/i', $v)) {
        return 'Business';
    }
    if (preg_match('/\beconomy(?:\s*class)?\b|\beconomic\b|\bcoach\b|\bmain\s*cabin\b|\bbasic(?:\s*fare)?\b/i', $v)) {
        return 'Economy';
    }
    if (preg_match('/^([A-Z])$/i', $v, $m)) {
        $code = strtoupper($m[1]);
        if (in_array($code, ['F', 'A', 'P'], true)) return 'First';
        if (in_array($code, ['J', 'C', 'D', 'I', 'Z'], true)) return 'Business';
        if (in_array($code, ['W', 'R'], true)) return 'Premium Economy';
        if (in_array($code, ['Y', 'B', 'H', 'K', 'M', 'L', 'Q', 'V', 'S', 'N', 'T', 'O', 'E', 'U', 'G', 'X'], true)) return 'Economy';
    }
    return '';
}

function td_extract_galileo_ticket_list_pairs($text) {
    $text = (string) $text;
    if (trim($text) === '') {
        return [];
    }
    $clean_name = static function ($raw) {
        $s = str_replace('|', '/', (string) $raw);
        $s = str_replace(['0', '1'], ['O', 'I'], $s);
        $s = preg_replace('/\s*\/\s*/', '/', $s);
        $s = preg_replace('/[ \t]+/', ' ', trim($s));
        $s = preg_replace('/(?:\/-|-\/|[-.\s\/])+$/', '', $s);
        $s = preg_replace('/\s+(?:MR|MRS|MS|MISS|MSTR)$/i', '', $s);
        return trim($s);
    };

    $by_ticket = [];
    if (preg_match_all('/^[ \t]*([A-Z][A-Z01 \t.\-\'\/|]{2,}?)[ \t]*(?:-\/|-\s*\/|\/-\/|\/)[ \t]*([0-9]{10,16})[\/|]/m', $text, $m_list, PREG_SET_ORDER)) {
        foreach ($m_list as $m) {
            $tkt = preg_replace('/\D+/', '', $m[2]);
            $name = $clean_name($m[1]);
            if ($tkt !== '' && $name !== '' && !preg_match('/^[A-Z]{2,3}\/[A-Z]{2,3}$/i', $name) && td_is_valid_passenger_name($name)) {
                $by_ticket[$tkt] = ['name' => $name, 'ticket' => $tkt];
            }
        }
    }

    if (preg_match_all('/\bTKT\s*[:#-]?\s*([0-9][0-9 \t\-]{8,20}[0-9])\s+NAME\s*[:#-]?\s*([A-Z][A-Z01 \t.\-\'\/|]{2,}?)(?:\s+(?:MR|MRS|MS|MISS|MSTR))?(?=\s{2,}|\r?\n|$)/im', $text, $m_tkt, PREG_SET_ORDER)) {
        foreach ($m_tkt as $m) {
            $tkt = preg_replace('/\D+/', '', $m[1]);
            $name = $clean_name($m[2]);
            if ($tkt !== '' && $name !== '' && !preg_match('/^[A-Z]{2,3}\/[A-Z]{2,3}$/i', $name) && td_is_valid_passenger_name($name)) {
                $by_ticket[$tkt] = ['name' => $name, 'ticket' => $tkt];
            }
        }
    }

    return array_values($by_ticket);
}

function td_extract_stacked_ticket_header($text) {
    $result = ['passenger' => '', 'ticket' => '', 'pnr' => ''];
    if (trim((string) $text) === '') {
        return $result;
    }
    $lines = preg_split('/\r?\n/', (string) $text);
    $header_lines = array_slice($lines, 0, 16);
    $header_blob = implode("\n", $header_lines);
    if (preg_match_all('/^\s*(?:PASSENGER\s*NAME|PAX\s*NAME|BOOKING\s*REFERENCE|TICKET\s*NUMBER|ISSUED\s*BY)\b(?:\s{2,}|$)/im', $header_blob) < 2) {
        return $result;
    }

    $label_re = '/^(?:passenger\s*name|passenger|pax\s*name|pax|booking\s*reference|booking\s*ref|pnr(?:\s*code)?|ticket\s*(?:number|no\.?)|e-?ticket\s*(?:number|no\.?)|issued\s*by|date\s*of\s*issue)$/i';
    $stop_pnrs = ['SEARCH', 'NUMBER', 'STATUS', 'BOOKING', 'DETAILS', 'HISTORY', 'WINDOW', 'CONFIRM', 'CANCEL', 'ISSUED', 'TICKET', 'TOOLS', 'FLIGHT'];

    foreach ($header_lines as $line) {
        if (preg_match('/\b(?:FLIGHT\s*1|CARRIER\s*CODE|DEP\.?\s*TIME|ARR\.?\s*TIME|REZ\.?\s*CLASS)\b/i', $line)) {
            break;
        }
        $chunks = preg_split('/\s{2,}/', trim($line));
        foreach ($chunks as $chunk) {
            $chunk = preg_replace('/\s+/', ' ', trim((string) $chunk));
            if ($chunk === '') {
                continue;
            }
            $norm_chunk = preg_replace('/[:#]+$/', '', $chunk);
            if (preg_match($label_re, trim($norm_chunk))) {
                continue;
            }
            if ($result['ticket'] === '' && td_is_valid_ticket_number($chunk)) {
                $result['ticket'] = $chunk;
                continue;
            }
            if ($result['pnr'] === '' && preg_match('/^(?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*[0-9])[A-Z0-9]{5,8}$/i', $chunk) && !in_array(strtoupper($chunk), $stop_pnrs, true)) {
                $result['pnr'] = strtoupper($chunk);
                continue;
            }
            if ($result['passenger'] === ''
                && td_is_valid_passenger_name($chunk)
                && !preg_match('/\b(?:air\s*arabia|air\s*india|kam\s*air|emirates|etihad|qatar\s*airways|flydubai|indigo|oman\s*air|saudia|itinerary|receipt|electronic)\b/i', $chunk)
            ) {
                $result['passenger'] = $chunk;
            }
        }
    }
    return $result;
}

function td_extract_flight_class($text, array $layout_fields = []) {
    foreach (['rez. class', 'rez class', 'booking class', 'cabin class', 'travel class', 'class', 'cabin'] as $alias) {
        if (!empty($layout_fields[$alias])) {
            $norm = td_normalize_flight_class($layout_fields[$alias]);
            if ($norm !== '') {
                return $norm;
            }
        }
    }

    $lines = preg_split('/\r?\n/', (string) $text);
    for ($i = 0; $i < count($lines); $i++) {
        $line = $lines[$i];
        if (preg_match('/\b(REZ\.?\s*CLASS|BOOKING\s*CLASS|CABIN\s*CLASS|TRAVEL\s*CLASS|CLASS|CABIN)\b/i', $line, $hm, PREG_OFFSET_CAPTURE)) {
            $header_label = strtolower(trim($hm[1][0]));
            $col_start = (int) $hm[1][1];
            // Avoid matching word "class" in non-ticket prose unless qualified
            if ($header_label === 'class' && !preg_match('/\b(?:TICKET|STATUS|FARE|SEAT|BAG|DEP|ARR|FLIGHT|CABIN)\b/i', $line)) {
                continue;
            }
            for ($j = $i + 1; $j < min($i + 5, count($lines)); $j++) {
                $val_line = $lines[$j];
                if (trim($val_line) === '') {
                    continue;
                }
                $slice_from = max(0, $col_start - 4);
                $slice = substr($val_line, $slice_from, 30);
                if (preg_match('/^\s*(Premium\s*Economy|First\s*Class|First|Business\s*Class|Business|Economy\s*Class|Economy|Economic|Coach|[A-Z])\b/i', (string) $slice, $vm)) {
                    $norm = td_normalize_flight_class($vm[1]);
                    if ($norm !== '') {
                        return $norm;
                    }
                }
                break;
            }
        }
    }

    $itinerary_text = preg_replace('/\b(?:Terms\s*(?:&|and)\s*Conditions|Important\s+Information|At\s+the\s+Airport|Web\s+Check-in|Checked\s+Baggage|1\.\s*Visa)\b[\s\S]*$/i', '', (string) $text);
    if (trim($itinerary_text) === '') {
        $itinerary_text = (string) $text;
    }
    if (preg_match('/\bSelected\s+Fare\s*:\s*(?:Lite|Value|Xpress|Vista)\b/i', $itinerary_text)) {
        return 'Economy';
    }
    $patterns = [
        '/(?:Cabin|Travel|Booking|Service|Fare|Rez\.?)\s*Class\s*[:\-]\s*([A-Za-z]+(?:\s+[A-Za-z]+)?)/i',
        '/(?:^|\s)(?:Class|Cabin)\s*[:\-]\s*(Premium\s*Economy|First\s*Class|First|Business\s*Class|Business|Economy\s*Class|Economy|Economic|Coach|[A-Z])\b/im',
        '/\b(Premium\s*Economy|Business\s*Class|First\s*Class|Economy\s*Class)\b/i',
        '/\b[A-Z0-9]{2}\s*[0-9@]{2,4}\s+([A-Z])\s+[0-9]{1,2}(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)\s+[A-Z]{6}\b/i',
        '/\b(Business|Economy)\b/i',
    ];
    foreach ($patterns as $pat) {
        if (preg_match($pat, $itinerary_text, $pm)) {
            $norm = td_normalize_flight_class($pm[1]);
            if ($norm !== '') {
                return $norm;
            }
        }
    }
    return '';
}

function td_city_country_map() {
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $groups = [
        'India' => [
            'india', 'kerala', 'kochi', 'cochin', 'calicut', 'kozhikode', 'trivandrum', 'thiruvananthapuram',
            'thrissur', 'kannur', 'kollam', 'palakkad', 'malappuram', 'munnar', 'wayanad', 'alleppey',
            'alappuzha', 'kovalam', 'kasaragod', 'kottayam', 'idukki', 'pathanamthitta', 'mumbai', 'bombay',
            'delhi', 'new delhi', 'bangalore', 'bengaluru', 'chennai', 'madras', 'hyderabad', 'kolkata',
            'goa', 'jaipur', 'agra', 'udaipur', 'shimla', 'manali', 'kashmir', 'srinagar', 'amritsar',
            'pune', 'ahmedabad', 'surat', 'lucknow', 'mysore', 'ooty', 'kodaikanal', 'madurai',
            'coimbatore', 'mangalore', 'trichy', 'tiruchirappalli', 'tamil nadu', 'karnataka', 'maharashtra',
        ],
        'Qatar' => ['qatar', 'doha', 'al wakrah', 'wakrah', 'al khor', 'lusail', 'dukhan', 'mesaieed'],
        'United Arab Emirates' => ['uae', 'united arab emirates', 'dubai', 'abu dhabi', 'sharjah', 'ajman', 'ras al khaimah', 'fujairah', 'al ain', 'umm al quwain'],
        'Saudi Arabia' => ['saudi arabia', 'ksa', 'riyadh', 'jeddah', 'makkah', 'mecca', 'madinah', 'medina', 'dammam', 'khobar', 'al khobar', 'dhahran', 'taif', 'abha', 'tabuk', 'yanbu', 'jubail', 'alula'],
        'Oman' => ['oman', 'muscat', 'salalah', 'sohar', 'nizwa', 'sur', 'barka'],
        'Bahrain' => ['bahrain', 'manama', 'muharraq', 'riffa'],
        'Kuwait' => ['kuwait', 'kuwait city', 'hawalli', 'salmiya', 'ahmadi', 'farwaniya'],
        'Turkey' => ['turkey', 'turkiye', 'istanbul', 'antalya', 'ankara', 'izmir', 'trabzon', 'bodrum', 'cappadocia', 'bursa', 'konya', 'fethiye'],
        'United Kingdom' => ['uk', 'united kingdom', 'england', 'scotland', 'london', 'manchester', 'birmingham', 'edinburgh', 'glasgow', 'liverpool', 'leeds', 'oxford', 'cambridge'],
        'United States' => ['usa', 'united states', 'new york', 'los angeles', 'chicago', 'miami', 'houston', 'san francisco', 'las vegas', 'orlando', 'washington', 'boston', 'dallas', 'seattle', 'california', 'florida', 'texas'],
        'Thailand' => ['thailand', 'bangkok', 'phuket', 'pattaya', 'krabi', 'chiang mai', 'koh samui'],
        'Malaysia' => ['malaysia', 'kuala lumpur', 'penang', 'langkawi', 'malacca', 'johor bahru', 'sabah'],
        'Singapore' => ['singapore'],
        'Indonesia' => ['indonesia', 'bali', 'jakarta', 'ubud', 'denpasar', 'yogyakarta', 'lombok'],
        'Maldives' => ['maldives', 'male', 'maafushi', 'hulhumale'],
        'Sri Lanka' => ['sri lanka', 'colombo', 'kandy', 'galle', 'negombo', 'bentota', 'nuwara eliya'],
        'Nepal' => ['nepal', 'kathmandu', 'pokhara', 'chitwan'],
        'Egypt' => ['egypt', 'cairo', 'sharm el sheikh', 'hurghada', 'alexandria', 'luxor', 'aswan'],
        'Jordan' => ['jordan', 'amman', 'petra', 'aqaba', 'dead sea'],
        'Georgia' => ['georgia', 'tbilisi', 'batumi', 'gudauri', 'kazbegi'],
        'Azerbaijan' => ['azerbaijan', 'baku', 'gabala', 'quba'],
        'Armenia' => ['armenia', 'yerevan', 'dilijan'],
        'Uzbekistan' => ['uzbekistan', 'tashkent', 'samarkand', 'bukhara'],
        'Kazakhstan' => ['kazakhstan', 'almaty', 'astana', 'shymkent'],
        'France' => ['france', 'paris', 'nice', 'lyon', 'marseille', 'cannes'],
        'Italy' => ['italy', 'rome', 'milan', 'venice', 'florence', 'naples', 'como'],
        'Switzerland' => ['switzerland', 'zurich', 'geneva', 'interlaken', 'lucerne', 'zermatt', 'bern', 'grindelwald'],
        'Germany' => ['germany', 'berlin', 'munich', 'frankfurt', 'hamburg', 'cologne'],
        'Spain' => ['spain', 'madrid', 'barcelona', 'seville', 'malaga', 'ibiza', 'valencia'],
        'Austria' => ['austria', 'vienna', 'salzburg', 'innsbruck', 'hallstatt'],
        'Netherlands' => ['netherlands', 'amsterdam', 'rotterdam', 'the hague'],
        'Greece' => ['greece', 'athens', 'santorini', 'mykonos', 'crete', 'rhodes'],
        'Japan' => ['japan', 'tokyo', 'osaka', 'kyoto', 'sapporo', 'hiroshima'],
        'South Korea' => ['south korea', 'seoul', 'busan', 'jeju'],
        'China' => ['china', 'beijing', 'shanghai', 'guangzhou', 'shenzhen', 'yiwu'],
        'Canada' => ['canada', 'toronto', 'vancouver', 'montreal', 'calgary', 'ottawa'],
        'Australia' => ['australia', 'sydney', 'melbourne', 'brisbane', 'perth', 'gold coast'],
        'Philippines' => ['philippines', 'manila', 'cebu', 'boracay', 'davao'],
        'Pakistan' => ['pakistan', 'karachi', 'lahore', 'islamabad', 'peshawar', 'rawalpindi', 'multan'],
        'Bangladesh' => ['bangladesh', 'dhaka', 'chittagong', 'sylhet', "cox's bazar"],
        'Afghanistan' => ['afghanistan', 'kabul', 'herat', 'kandahar', 'mazar-i-sharif'],
    ];
    $map = [];
    foreach ($groups as $country => $places) {
        foreach ($places as $place) {
            $map[$place] = $country;
        }
    }
    return $map;
}

function td_infer_country_from_city($city) {
    $raw = trim((string) $city);
    if ($raw === '') {
        return '';
    }
    $map = td_city_country_map();
    $normalized = strtolower(preg_replace('/\s+/', ' ', str_replace(['(', ')'], ' ', $raw)));
    if (isset($map[$normalized])) {
        return $map[$normalized];
    }
    $parts = array_filter(array_map('trim', preg_split('/[,\/\-]+/', strtolower($raw))));
    foreach ($parts as $part) {
        if (isset($map[$part])) {
            return $map[$part];
        }
    }
    foreach ($map as $key => $country) {
        if (strlen($key) >= 4 && preg_match('/\b' . preg_quote($key, '/') . '\b/i', $raw)) {
            return $country;
        }
    }
    return '';
}

function td_airline_lookup_tables() {
    static $cache = [];
    $client_id = function_exists('td_effective_client_id') ? td_effective_client_id() : (int) ($_SESSION['user_id'] ?? 0);
    $role = function_exists('td_current_user_role') ? td_current_user_role() : strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
    $cache_key = $client_id . '|' . $role;
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    $db_chr = [];
    $db_num = [];
    $db_ac = [];
    $names = [];
    $db = $GLOBALS['db'] ?? null;
    if ($db instanceof mysqli) {
        $where = "status = 'Active'";
        if ($role !== 'admin' && $client_id > 0) {
            $where .= " AND user_id = " . (int) $client_id;
        }
        $res = @mysqli_query($db, "SELECT name, code, airline_code FROM airlines WHERE $where ORDER BY sort_order ASC, id ASC");
        if (!$res) {
            $res = @mysqli_query($db, "SELECT name, code, airline_code FROM airlines WHERE $where ORDER BY id ASC");
        }
        if (!$res) {
            $res = @mysqli_query($db, "SELECT name, code, '' AS airline_code FROM airlines WHERE $where ORDER BY id ASC");
        }
        if ($res) {
            while ($ar = mysqli_fetch_assoc($res)) {
                $aname = trim((string) ($ar['name'] ?? ''));
                if ($aname === '') {
                    continue;
                }
                $low_name = strtolower($aname);
                if (!isset($names[$low_name]) || ($aname === strtoupper($aname) && $names[$low_name] !== strtoupper($names[$low_name]))) {
                    $names[$low_name] = $aname;
                }
                $acode = strtoupper(preg_replace('/\s+/', '', trim((string) ($ar['airline_code'] ?? ''))));
                $ccode = strtoupper(preg_replace('/\s+/', '', trim((string) ($ar['code'] ?? ''))));
                if ($acode !== '') {
                    $db_chr[$acode] = $aname;
                    if (preg_match('/^\d{3}$/', $acode)) {
                        $db_num[$acode] = $aname;
                    }
                }
                if ($ccode !== '') {
                    $db_ac[$ccode] = $aname;
                    if (preg_match('/^[A-Z0-9]{2}(\d{3})$/', $ccode, $m)) {
                        $db_num[$m[1]] = $aname;
                    } elseif (preg_match('/^(\d{3})\d*$/', $ccode, $m)) {
                        $db_num[$m[1]] = $aname;
                    }
                }
            }
        }
    }

    $rows = [
        ['2K', '547', 'Aerolineas Galapagos S.A. Aerogal'],
        ['3L', '222', 'InterSky'],
        ['3T', '03T', 'Tarco Air'],
        ['3U', '876', 'Sichuan Airlines'],
        ['3V', '756', 'TNT Airways S.A.'],
        ['', '490', 'Air Senegal S.A'],
        ['4M', '469', 'Lan Argentina'],
        ['4O', '837', 'Interjet'],
        ['4Q', '741', 'Safi Airways'],
        ['4Z', '749', 'Airlink'],
        ['5C', '700', 'C.A.L. Cargo Airlines'],
        ['5K', '654', 'Hi Fly'],
        ['5N', '316', 'JSC Nordavia-RA'],
        ['5X', '406', 'UPS Airlines'],
        ['5Y', '369', 'Atlas Air'],
        ['6E', '312', 'IndiGo'],
        ['6H', '818', 'Israir'],
        ['6S', '571', 'Saudi Gulf Airlines'],
        ['8H', '366', 'BH AIR'],
        ['8M', '599', 'Myanmar Airways'],
        ['8Q', '066', 'Onur Air'],
        ['8U', '546', 'Afriqiyah Airways'],
        ['8Y', '804', 'China Postal Airlines'],
        ['9U', '572', 'Air Moldova'],
        ['9W', '589', 'Jet Airways'],
        ['A3', '390', 'Aegean Airlines'],
        ['A9', '606', 'Georgian Airways'],
        ['AA', '001', 'American Airlines'],
        ['AB', '745', 'Air Berlin'],
        ['AC', '014', 'Air Canada'],
        ['AD', '577', 'Azul Brazilian Airlines'],
        ['AF', '057', 'Air France'],
        ['AH', '124', 'Air Algérie'],
        ['AI', '098', 'Air India'],
        ['AM', '139', 'Aeromexico'],
        ['AR', '044', 'Aerolineas Argentinas'],
        ['AS', '027', 'Alaska Airlines'],
        ['AT', '147', 'Royal Air Maroc'],
        ['AU', '143', 'Austral'],
        ['AV', '134', 'AVIANCA'],
        ['AY', '105', 'Finnair'],
        ['AZ', '055', 'Alitalia'],
        ['B2', '628', 'Belavia - Belarusian Airlines'],
        ['B6', '279', 'JetBlue'],
        ['BA', '125', 'British Airways'],
        ['BE', '267', 'flybe'],
        ['BG', '997', 'Biman Bangladesh'],
        ['BI', '672', 'Royal Brunei'],
        ['BJ', '796', 'Nouvelair'],
        ['BM', '480', 'bmi Regional'],
        ['BP', '636', 'Air Botswana'],
        ['BR', '695', 'EVA Air'],
        ['BS', '779', 'US Bangla Airlines'],
        ['BT', '657', 'Air Baltic'],
        ['BV', '004', 'Blue Panorama'],
        ['BW', '106', 'Caribbean Airlines'],
        ['C6', '302', 'Centrum Air'],
        ['CA', '999', 'Air China Limited'],
        ['CI', '297', 'China Airlines'],
        ['CK', '112', 'China Cargo Airlines'],
        ['CL', '683', 'Lufthansa CityLine'],
        ['CM', '230', 'COPA Airlines'],
        ['CU', '136', 'Cubana'],
        ['CV', '172', 'Cargolux S.A.'],
        ['CX', '160', 'Cathay Pacific'],
        ['CY', '048', 'Cyprus Airways'],
        ['CZ', '784', 'China Southern Airlines'],
        ['D0', '936', 'DHL Air'],
        ['D6', '625', 'Interair'],
        ['D9', '733', 'Donavia'],
        ['DE', '881', 'Condor'],
        ['DL', '006', 'Delta Air Lines'],
        ['DT', '118', 'TAAG - Angola Airlines'],
        ['EI', '053', 'Aer Lingus'],
        ['EK', '176', 'Emirates'],
        ['EP', '815', 'Iran Aseman Airlines'],
        ['EQ', '269', 'TAME - Linea Aérea del Ecuador'],
        ['ER', '092', 'Serene Air'],
        ['ES', '155', 'DHL Aviation EEMEA B.S.C.(c)'],
        ['ET', '071', 'Ethiopian Airlines'],
        ['EW', '104', 'Eurowings'],
        ['EY', '607', 'Etihad Airways'],
        ['F3', '430', 'Flyadeal'],
        ['FA', '640', 'Safair'],
        ['FB', '623', 'Bulgaria Air'],
        ['FG', '225', 'Ariana Afghan Airlines'],
        ['FH', '772', 'Fly Jinnah'],
        ['FI', '108', 'Icelandair'],
        ['FJ', '260', 'Fiji Airways'],
        ['FM', '774', 'Shanghai Airlines'],
        ['FR', '', 'Ryanair'],
        ['FS', '393', 'Syphax Airlines'],
        ['FV', '195', 'Rossiya Airlines'],
        ['FX', '023', 'Federal Express'],
        ['FZ', '141', 'Flydubai'],
        ['G3', '127', 'VRG Linhas Aéreas S.A. - Grupo GOL'],
        ['G9', '514', 'Air Arabia'],
        ['GA', '126', 'Garuda'],
        ['GE', '170', 'TransAsia Airways'],
        ['GF', '072', 'Gulf Air'],
        ['GP', '275', 'APG Airlines'],
        ['GS', '826', 'Tianjin Airlines'],
        ['H2', '605', 'SKY Airline'],
        ['H9', '769', 'Himalaya Airlines'],
        ['HA', '173', 'Hawaiian Airlines'],
        ['HM', '061', 'Air Seychelles'],
        ['HO', '018', 'Juneyao Airlines'],
        ['HR', '169', 'Hahn Air'],
        ['HU', '880', 'Hainan Airlines'],
        ['HX', '851', 'Hong Kong Airlines'],
        ['HY', '250', 'Uzbekistan Airways'],
        ['IB', '075', 'Iberia'],
        ['IG', '191', 'Meridiana fly'],
        ['IR', '096', 'Iran Air'],
        ['IX', '982', 'Air India Express'],
        ['IY', '635', 'Yemenia'],
        ['IZ', '238', 'Arkia Israeli Airlines'],
        ['J2', '771', 'Azerbaijan Airlines'],
        ['J4', '367', 'Badr Airlines'],
        ['J9', '486', 'Jazeera Airways'],
        ['JA', '995', 'B&H Airlines'],
        ['JJ', '957', 'TAM Linhas Aéreas'],
        ['JL', '131', 'Japan Airlines'],
        ['JP', '165', 'Adria Airways'],
        ['JS', '120', 'Air Koryo'],
        ['JU', '115', 'Air SERBIA a.d. Beograd'],
        ['KA', '043', 'Dragonair'],
        ['KC', '465', 'Air Astana'],
        ['KE', '180', 'Korean Air'],
        ['KF', '142', 'Blue1'],
        ['KK', '610', 'Atlasjet Airlines'],
        ['KL', '074', 'KLM'],
        ['KM', '643', 'Air Malta'],
        ['KP', '032', 'ASKY Airlines'],
        ['KQ', '706', 'Kenya Airways'],
        ['KU', '229', 'Kuwait Airways'],
        ['KZ', '933', 'Nippon Cargo Airlines (NCA)'],
        ['LA', '045', 'Lan Airlines'],
        ['LG', '149', 'Luxair'],
        ['LH', '220', 'Lufthansa'],
        ['', '020', 'Lufthansa Cargo'],
        ['LI', '140', 'LIAT Airlines'],
        ['LO', '080', 'LOT Polish Airlines'],
        ['LP', '544', 'Lan Perú'],
        ['LR', '133', 'LACSA'],
        ['LX', '724', 'SWISS'],
        ['LY', '114', 'EL AL'],
        ['M7', '865', 'MAS AIR'],
        ['MD', '258', 'Air Madagascar'],
        ['ME', '076', 'MEA'],
        ['MF', '731', 'Xiamen Airlines'],
        ['MH', '232', 'Malaysia Airlines'],
        ['MI', '629', 'Silkair'],
        ['MK', '239', 'Air Mauritius'],
        ['MN', '161', 'Comair'],
        ['MP', '129', 'Martinair Cargo'],
        ['MS', '077', 'Egyptair'],
        ['MU', '781', 'China Eastern'],
        ['N4', '216', 'LLC "NORD WIND"'],
        ['NE', '477', 'Nesma Airlines'],
        ['NF', '218', 'Air Vanuatu'],
        ['NH', '205', 'All Nippon Airways'],
        ['NI', '685', 'PGA-Portugália Airlines'],
        ['NP', '325', 'Nile Air'],
        ['NT', '474', 'Binter Canarias'],
        ['NX', '675', 'Air Macau'],
        ['NZ', '086', 'Air New Zealand'],
        ['O6', '247', 'Avianca Brasil'],
        ['OA', '050', 'Olympic Air'],
        ['OB', '930', 'Boliviana de Aviación - BoA'],
        ['OD', '816', 'Batik Air Malaysia'],
        ['OK', '064', 'Czech Airlines j.s.c'],
        ['OM', '289', 'MIAT'],
        ['OS', '257', 'Austrian'],
        ['OU', '831', 'Croatia Airlines'],
        ['OV', '960', 'Salam Air'],
        ['OZ', '988', 'Asiana'],
        ['P5', '845', 'Aero República'],
        ['PA', '084', 'AirBlue'],
        ['PC', '624', 'Pegasus Airlines'],
        ['PG', '829', 'Bangkok Air'],
        ['PK', '214', 'PIA'],
        ['PR', '079', 'PAL'],
        ['PS', '566', 'Ukraine International Airlines'],
        ['PW', '031', 'Precision Air'],
        ['PX', '656', 'Air Niugini'],
        ['PY', '192', 'Surinam Airways'],
        ['PZ', '692', 'TAM - Transportes Aéreos del Mercosur Sociedad Anónima'],
        ['QF', '081', 'Qantas'],
        ['QP', '516', 'Akasa Air'],
        ['QR', '157', 'Qatar Airways'],
        ['QY', '615', 'European Air Transport'],
        ['R2', '291', 'Orenair'],
        ['R3', '849', 'JSC Aircompany Yakutia'],
        ['R5', '151', 'Jordan Aviation'],
        ['RA', '285', 'Royal Nepal Airlines'],
        ['RB', '070', 'Syrianair'],
        ['RJ', '512', 'Royal Jordanian'],
        ['RO', '281', 'TAROM'],
        ['RQ', '384', 'Kam Air'],
        ['RU', '580', 'AirBridgeCargo Airlines'],
        ['S2', '705', 'Jet Lite (India) Limited'],
        ['S3', '249', 'Santa Barbara'],
        ['S4', '331', 'SATA Internacional'],
        ['S7', '421', 'Siberia Airlines'],
        ['SA', '083', 'SAA'],
        ['SB', '063', 'Aircalin'],
        ['SC', '324', 'Shandong Airlines'],
        ['SD', '200', 'Sudan Airways'],
        ['SF', '515', 'Tassili Airlines'],
        ['SK', '117', 'SAS'],
        ['SN', '082', 'Brussels Airlines'],
        ['SP', '737', 'SATA Air Açores'],
        ['SQ', '618', 'Singapore Airlines'],
        ['SS', '923', 'Corsair International'],
        ['ST', '246', 'Germania'],
        ['SU', '555', 'Aeroflot'],
        ['SV', '065', 'Saudi Arabian Airlines'],
        ['SW', '186', 'Air Namibia'],
        ['T0', '530', 'TACA Peru'],
        ['T3', '467', 'Air Kilroe Ltd.'],
        ['TA', '202', 'TACA'],
        ['TF', '276', 'Malmö Aviation'],
        ['TG', '217', 'Thai Airways International'],
        ['TK', '235', 'THY - Turkish Airlines'],
        ['TM', '068', 'LAM'],
        ['TN', '244', 'Air Tahiti Nui'],
        ['TP', '047', 'TAP Portugal'],
        ['TR', '668', 'Flyscoot Airline'],
        ['TS', '649', 'Air Transat'],
        ['TU', '199', 'Tunisair'],
        ['TY', '190', 'Air Caledonie'],
        ['UA', '016', 'United Airlines'],
        ['UC', '145', 'Lan Cargo'],
        ['UJ', '110', 'AlMasria Universal Airlines'],
        ['UK', '228', 'Vistara'],
        ['', '286', 'Vistara'],
        ['UL', '603', 'SriLankan'],
        ['UN', '670', 'Transaero'],
        ['UO', '128', 'Hong Kong Express Airways'],
        ['US', '037', 'US Airways'],
        ['UT', '298', 'UTair'],
        ['UU', '760', 'Air Austral'],
        ['UX', '996', 'Air Europa'],
        ['V3', '021', 'Carpatair'],
        ['VA', '795', 'Virgin Australia'],
        ['VI', '412', 'Volga-Dnepr Airlines'],
        ['VN', '738', 'Vietnam Airlines'],
        ['VR', '696', 'TACV Cabo Verde Airlines'],
        ['VS', '932', 'Virgin Atlantic'],
        ['VT', '135', 'Air Tahiti'],
        ['VY', '030', 'Vueling Airlines'],
        ['W2', '365', 'FLEXFLIGHTS APS'],
        ['W3', '725', 'Arik Air'],
        ['W5', '537', 'Mahan Air'],
        ['W8', '489', 'Cargojet Airways'],
        ['WB', '459', 'RwandAir Ltd'],
        ['WF', '701', 'Wideroe'],
        ['WI', '097', 'White coloured by you'],
        ['WX', '689', 'CityJet'],
        ['WY', '910', 'Oman Air'],
        ['X3', '617', 'TUIfly'],
        ['XC', '395', 'Corendon Airlines'],
        ['XK', '146', 'Air Corsica'],
        ['XL', '462', 'LanEcuador'],
        ['XQ', '564', 'SunExpress'],
        ['XY', '593', 'NASAIR'],
        ['XZ', '029', 'South African Express Airways'],
        ['Y4', '036', 'Volaris'],
        ['Y9', '780', 'Kish Air'],
        ['YM', '409', 'Montenegro Airlines'],
        ['YU', '551', 'Euroatlantic Airways'],
        ['YW', '694', 'Air Nostrum'],
        ['ZH', '479', 'Shenzhen Airlines'],
        ['ZI', '439', 'Aigle Azur'],
        ['SG', '', 'SpiceJet'],
        ['XY', '', 'Flynas'],
    ];
    $chr = [];
    $num = [];
    $ac = [];
    $list = [];
    foreach ($rows as $row) {
        [$c, $n, $default_name] = $row;
        $resolved_name = ($c !== '' && isset($db_chr[$c]))
            ? $db_chr[$c]
            : (($n !== '' && isset($db_num[$n])) ? $db_num[$n] : $default_name);
        if ($c !== '' && !isset($chr[$c])) {
            $chr[$c] = $resolved_name;
        }
        if ($n !== '' && !isset($num[$n])) {
            $num[$n] = $resolved_name;
        }
        if ($c !== '' && $n !== '' && !isset($ac[$c . $n])) {
            $ac[$c . $n] = $resolved_name;
        }
    }
    foreach ($db_chr as $k => $v) {
        $chr[$k] = $v;
    }
    foreach ($db_num as $k => $v) {
        $num[$k] = $v;
    }
    $options = [];
    $seen_opt = [];
    foreach ($db_ac as $k => $v) {
        $ac[$k] = $v;
    }
    if (!empty($names)) {
        foreach ($names as $low => $v) {
            $seen_opt[$low] = true;
            $code_parts = [];
            foreach ($db_chr as $ck => $cv) {
                if (strcasecmp($cv, $v) === 0) {
                    $code_parts[] = $ck;
                    break;
                }
            }
            foreach ($db_ac as $ak => $av) {
                if (strcasecmp($av, $v) === 0) {
                    $code_parts[] = $ak;
                    break;
                }
            }
            $list[] = $v;
            $options[] = ['name' => $v, 'code' => implode(' · ', array_unique($code_parts))];
        }
    }
    foreach ($rows as $row) {
        [$c, $n, $default_name] = $row;
        $resolved_name = ($c !== '' && isset($db_chr[$c]))
            ? $db_chr[$c]
            : (($n !== '' && isset($db_num[$n])) ? $db_num[$n] : $default_name);
        $low = strtolower(trim($resolved_name));
        if ($low !== '' && !isset($seen_opt[$low])) {
            $seen_opt[$low] = true;
            $list[] = $resolved_name;
            $code_label = trim($c . ($n !== '' ? ($c !== '' ? ' · ' : '') . $n : ''));
            $options[] = ['name' => $resolved_name, 'code' => $code_label];
        }
    }
    $cache[$cache_key] = ['chr' => $chr, 'num' => $num, 'ac' => $ac, 'names' => $names, 'names_exact' => $names, 'list' => $list, 'options' => $options];
    $names_compact = [];
    foreach ($names as $nk => $nv) {
        $ck = preg_replace('/[^a-z0-9]+/', '', $nk);
        if ($ck !== '' && !isset($names_compact[$ck])) {
            $names_compact[$ck] = $nv;
        }
    }
    $cache[$cache_key]['names_compact'] = $names_compact;
    return $cache[$cache_key];
}

function td_normalize_saved_airline_name($raw) {
    $trimmed = trim((string) $raw);
    if ($trimmed === '') {
        return '';
    }
    $tables = td_airline_lookup_tables();
    $lower = strtolower($trimmed);
    if (isset($tables['names'][$lower])) {
        return $tables['names'][$lower];
    }
    $inferred = td_infer_airline_from_code($trimmed);
    return $inferred !== '' ? $inferred : $trimmed;
}

function td_infer_airline_from_code($ticket_or_code = '', $flight_no = '') {
    $tables = td_airline_lookup_tables();
    $raw_trimmed = trim((string) $ticket_or_code);
    if ($raw_trimmed !== '') {
        $lower = strtolower($raw_trimmed);
        if (isset($tables['names'][$lower])) {
            return $tables['names'][$lower];
        }
    }
    $code = strtoupper(preg_replace('/\s+/', '', $raw_trimmed));
    if ($code !== '') {
        if (isset($tables['ac'][$code])) {
            return $tables['ac'][$code];
        }
        if (isset($tables['num'][$code])) {
            return $tables['num'][$code];
        }
        if (isset($tables['chr'][$code])) {
            return $tables['chr'][$code];
        }
    }
    $digits = preg_replace('/\D+/', '', (string) $ticket_or_code);
    if (strlen($digits) >= 3) {
        $prefix3 = substr($digits, 0, 3);
        if (isset($tables['num'][$prefix3])) {
            return $tables['num'][$prefix3];
        }
    }
    $flt = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $flight_no));
    if (strlen($flt) >= 2) {
        $cc = substr($flt, 0, 2);
        if (isset($tables['chr'][$cc])) {
            return $tables['chr'][$cc];
        }
    }
    return '';
}

function td_resolve_airline_name($raw = '', $ticket_no = '', $flight_no = '', $client_id = null) {
    $tables = td_airline_lookup_tables($client_id);
    $rawTrim = trim((string) $raw);
    if ($rawTrim !== '') {
        $exactKey = strtolower($rawTrim);
        if (isset($tables['names_exact'][$exactKey])) {
            return $tables['names_exact'][$exactKey];
        }
        $compactKey = preg_replace('/[^a-z0-9]+/', '', $exactKey);
        if ($compactKey !== '' && isset($tables['names_compact'][$compactKey])) {
            return $tables['names_compact'][$compactKey];
        }
        $aliases = [
            'fludubai' => 'flydubai',
            'etihad' => 'etihadairways',
            'etihadairways' => 'etihad',
            'turkishairlines' => 'thyturkishairlines',
            'thyturkishairlines' => 'turkishairlines',
            'saudia' => 'saudiarabianairlines',
            'saudiarabianairlines' => 'saudia',
            'indigo' => 'indigoairlines',
            'indigoairlines' => 'indigo',
            'qatar' => 'qatarairways',
        ];
        if ($compactKey !== '' && isset($aliases[$compactKey]) && isset($tables['names_compact'][$aliases[$compactKey]])) {
            return $tables['names_compact'][$aliases[$compactKey]];
        }
        $code = strtoupper(preg_replace('/\s+/', '', $rawTrim));
        if (isset($tables['ac'][$code])) {
            return $tables['ac'][$code];
        }
        if (isset($tables['num'][$code])) {
            return $tables['num'][$code];
        }
        if (isset($tables['chr'][$code])) {
            return $tables['chr'][$code];
        }
        return $rawTrim;
    }
    return td_infer_airline_from_code($ticket_no, $flight_no, $client_id);
}

function td_read_zip_entries($filepath) {
    $data = @file_get_contents($filepath);
    if ($data === false || strlen($data) < 22) {
        return [];
    }
    $eocdPos = strrpos($data, "\x50\x4b\x05\x06");
    if ($eocdPos === false || strlen($data) < $eocdPos + 22) {
        return [];
    }
    $eocd = unpack('vtotal/VcdSize/VcdOffset', substr($data, $eocdPos + 10, 10));
    $total = (int) ($eocd['total'] ?? 0);
    $cdOffset = (int) ($eocd['cdOffset'] ?? 0);
    $entries = [];
    $pos = $cdOffset;

    for ($i = 0; $i < $total; $i++) {
        if (substr($data, $pos, 4) !== "\x50\x4b\x01\x02") {
            break;
        }
        $cd = unpack('vmethod/vmtime/vmdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOff', substr($data, $pos + 10, 36));
        $nameLen = (int) $cd['nameLen'];
        $extraLen = (int) $cd['extraLen'];
        $commentLen = (int) $cd['commentLen'];
        $name = substr($data, $pos + 46, $nameLen);
        $pos += 46 + $nameLen + $extraLen + $commentLen;

        $lo = (int) $cd['localOff'];
        if (substr($data, $lo, 4) !== "\x50\x4b\x03\x04") {
            continue;
        }
        $lf = unpack('vnameLen/vextraLen', substr($data, $lo + 26, 4));
        $dataStart = $lo + 30 + (int) $lf['nameLen'] + (int) $lf['extraLen'];
        $raw = substr($data, $dataStart, (int) $cd['comp']);
        $method = (int) $cd['method'];
        if ($method === 8) {
            $raw = @gzinflate($raw);
        } elseif ($method !== 0) {
            $raw = false;
        }
        if ($raw !== false) {
            $entries[$name] = $raw;
        }
    }
    return $entries;
}

function td_xlsx_col_index($cellRef) {
    if (!preg_match('/^([A-Z]+)/i', (string) $cellRef, $m)) {
        return -1;
    }
    $letters = strtoupper($m[1]);
    $idx = 0;
    for ($i = 0; $i < strlen($letters); $i++) {
        $idx = $idx * 26 + (ord($letters[$i]) - 64);
    }
    return $idx - 1;
}

function td_resolve_xlsx_sheet_path(array $entries, $preferredSheets = []) {
    $targets = [];
    if (is_string($preferredSheets) && trim($preferredSheets) !== '') {
        $targets[] = strtolower(trim($preferredSheets));
    } elseif (is_array($preferredSheets)) {
        foreach ($preferredSheets as $s) {
            $s = strtolower(trim((string) $s));
            if ($s !== '') {
                $targets[] = $s;
            }
        }
    }

    if (!empty($targets) && isset($entries['xl/workbook.xml'])) {
        $relMap = [];
        if (isset($entries['xl/_rels/workbook.xml.rels'])) {
            $relsXml = @simplexml_load_string($entries['xl/_rels/workbook.xml.rels']);
            if ($relsXml) {
                foreach ($relsXml->Relationship as $rel) {
                    $rid = (string) ($rel['Id'] ?? '');
                    $target = ltrim((string) ($rel['Target'] ?? ''), '/');
                    if ($rid !== '' && $target !== '') {
                        if (stripos($target, 'xl/') !== 0) {
                            $target = 'xl/' . $target;
                        }
                        $relMap[$rid] = $target;
                    }
                }
            }
        }

        $wbXml = @simplexml_load_string($entries['xl/workbook.xml']);
        if ($wbXml && isset($wbXml->sheets->sheet)) {
            $sheetIndex = 0;
            foreach ($wbXml->sheets->sheet as $sheet) {
                $sheetIndex++;
                $sheetName = strtolower(trim((string) ($sheet['name'] ?? '')));
                if ($sheetName !== '' && in_array($sheetName, $targets, true)) {
                    $attrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $rid = (string) ($attrs['id'] ?? '');
                    if ($rid !== '' && isset($relMap[$rid]) && isset($entries[$relMap[$rid]])) {
                        return $relMap[$rid];
                    }
                    $guess = 'xl/worksheets/sheet' . $sheetIndex . '.xml';
                    if (isset($entries[$guess])) {
                        return $guess;
                    }
                }
            }
        }
    }

    $sheetPath = 'xl/worksheets/sheet1.xml';
    if (!isset($entries[$sheetPath])) {
        foreach (array_keys($entries) as $ename) {
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $ename)) {
                return $ename;
            }
        }
    }
    return $sheetPath;
}

function td_read_xlsx_rows($filepath, $preferredSheets = []) {
    $entries = td_read_zip_entries($filepath);
    if (empty($entries)) {
        return [];
    }

    $sharedStrings = [];
    if (isset($entries['xl/sharedStrings.xml'])) {
        $ssXml = @simplexml_load_string($entries['xl/sharedStrings.xml']);
        if ($ssXml) {
            $ssXml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            foreach ($ssXml->si as $si) {
                $text = '';
                if (isset($si->t)) {
                    $text = (string) $si->t;
                } elseif (isset($si->r)) {
                    foreach ($si->r as $run) {
                        $text .= (string) ($run->t ?? '');
                    }
                }
                $sharedStrings[] = trim($text);
            }
        }
    }

    $sheetPath = td_resolve_xlsx_sheet_path($entries, $preferredSheets);
    if (!isset($entries[$sheetPath])) {
        return [];
    }

    $sheetXml = @simplexml_load_string($entries[$sheetPath]);
    if (!$sheetXml || !isset($sheetXml->sheetData)) {
        return [];
    }

    $rows = [];
    foreach ($sheetXml->sheetData->row as $rowNode) {
        $rowArr = [];
        $fallbackCol = 0;
        foreach ($rowNode->c as $cell) {
            $ref = (string) ($cell['r'] ?? '');
            $colIdx = $ref !== '' ? td_xlsx_col_index($ref) : $fallbackCol;
            if ($colIdx < 0) {
                $colIdx = $fallbackCol;
            }
            $fallbackCol = $colIdx + 1;

            $type = (string) ($cell['t'] ?? '');
            $val = '';
            if ($type === 's') {
                $sIdx = (int) ((string) ($cell->v ?? -1));
                $val = $sharedStrings[$sIdx] ?? '';
            } elseif ($type === 'inlineStr') {
                if (isset($cell->is->t)) {
                    $val = (string) $cell->is->t;
                } elseif (isset($cell->is->r)) {
                    foreach ($cell->is->r as $run) {
                        $val .= (string) ($run->t ?? '');
                    }
                }
            } else {
                $val = (string) ($cell->v ?? '');
            }
            while (count($rowArr) < $colIdx) {
                $rowArr[] = '';
            }
            $rowArr[$colIdx] = trim($val);
        }
        if (implode('', $rowArr) !== '') {
            $rows[] = $rowArr;
        }
    }
    return $rows;
}

function td_read_csv_rows($filepath) {
    $raw = @file_get_contents($filepath);
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    $firstLine = strtok($raw, "\r\n") ?: '';
    $delim = ',';
    $bestCount = substr_count($firstLine, ',');
    foreach ([';', "\t", '|'] as $cand) {
        $cnt = substr_count($firstLine, $cand);
        if ($cnt > $bestCount) {
            $bestCount = $cnt;
            $delim = $cand;
        }
    }

    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $raw);
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, 0, $delim)) !== false) {
        $clean = array_map(fn($v) => trim((string) $v), $row);
        if (implode('', $clean) !== '') {
            $rows[] = $clean;
        }
    }
    fclose($handle);
    return $rows;
}

function td_map_party_import_rows(array $rawRows) {
    if (empty($rawRows)) {
        return [];
    }
    $headerAliases = [
        'code' => 'code', 'supplier code' => 'code', 'customer code' => 'code', 'bank code' => 'code', 'pos code' => 'code', 'pos id' => 'code', 'party code' => 'code', 'account code' => 'code', 'a/c code' => 'code', 'ac code' => 'code',
        'airline code' => 'airline_code', 'air line code' => 'airline_code', 'chr code' => 'airline_code', 'iata' => 'airline_code', 'iata code' => 'airline_code',
        'numeric code' => 'numeric_code', 'num code' => 'numeric_code',
        'name' => 'name', 'supplier name' => 'name', 'customer name' => 'name', 'bank name' => 'name', 'airline name' => 'name', 'pos name' => 'name', 'party name' => 'name', 'company' => 'name', 'company name' => 'name', 'client' => 'name', 'client name' => 'name', 'account' => 'name', 'account name' => 'name', 'card name' => 'name', 'type' => 'name',
        'phone' => 'mobile', 'mobile' => 'mobile', 'phone number' => 'mobile', 'mobile number' => 'mobile', 'contact' => 'mobile', 'contact number' => 'mobile', 'tel' => 'mobile', 'whatsapp' => 'mobile',
        'email' => 'email', 'e-mail' => 'email', 'email address' => 'email', 'mail' => 'email',
        'location' => 'location', 'address' => 'location', 'city' => 'location', 'country' => 'location', 'place' => 'location', 'area' => 'location', 'branch' => 'location',
        'status' => 'status', 'state' => 'status',
    ];

    $detectHeaderMap = function (array $row) use ($headerAliases) {
        $candMap = [];
        foreach ($row as $idx => $cellVal) {
            $cellLabel = strtolower(trim((string) $cellVal));
            $norm = preg_replace('/\s+/', ' ', str_replace(['_', '-', '*', '.'], ' ', $cellLabel));
            $norm = trim($norm);
            if ($norm !== '' && isset($headerAliases[$norm])) {
                $field = $headerAliases[$norm];
                if (!isset($candMap[$field])) {
                    $candMap[$field] = $idx;
                }
            }
        }
        return $candMap;
    };

    $colMap = [];
    $headerRowIdx = -1;
    $scanLimit = min(10, count($rawRows));
    for ($rIdx = 0; $rIdx < $scanLimit; $rIdx++) {
        $candMap = $detectHeaderMap($rawRows[$rIdx]);
        // Prefer a row that has both code & name, or at least name + another mapped header
        if (isset($candMap['name']) && (isset($candMap['code']) || count($candMap) >= 2)) {
            $colMap = $candMap;
            $headerRowIdx = $rIdx;
            break;
        }
        if ($headerRowIdx === -1 && isset($candMap['name'])) {
            $colMap = $candMap;
            $headerRowIdx = $rIdx;
        }
    }

    $startIdx = 0;
    if ($headerRowIdx >= 0 && isset($colMap['name'])) {
        $startIdx = $headerRowIdx + 1;
    } else {
        $colMap = ['code' => 0, 'name' => 1, 'mobile' => 2, 'email' => 3, 'location' => 4, 'status' => 5];
    }

    $records = [];
    for ($i = $startIdx; $i < count($rawRows); $i++) {
        $r = $rawRows[$i];
        // Support multi-section sheets (e.g. POS sheet having a second header row like POS ID | POS NAME)
        if ($headerRowIdx >= 0) {
            $subHeader = $detectHeaderMap($r);
            if (isset($subHeader['name']) && (isset($subHeader['code']) || count($subHeader) >= 2)) {
                $colMap = $subHeader;
                continue;
            }
        }

        $code = isset($colMap['code']) ? trim((string) ($r[$colMap['code']] ?? '')) : '';
        $airlineCode = isset($colMap['airline_code']) ? trim((string) ($r[$colMap['airline_code']] ?? '')) : '';
        $numericCode = isset($colMap['numeric_code']) ? trim((string) ($r[$colMap['numeric_code']] ?? '')) : '';
        $name = trim((string) ($r[$colMap['name']] ?? ''));
        if ($name === '') {
            continue;
        }
        $mobile = isset($colMap['mobile']) ? trim((string) ($r[$colMap['mobile']] ?? '')) : '';
        $email = isset($colMap['email']) ? trim((string) ($r[$colMap['email']] ?? '')) : '';
        $location = isset($colMap['location']) ? trim((string) ($r[$colMap['location']] ?? '')) : '';
        $rawStatus = isset($colMap['status']) ? strtolower(trim((string) ($r[$colMap['status']] ?? ''))) : '';
        $status = in_array($rawStatus, ['inactive', 'disabled', '0', 'no'], true) ? 'Inactive' : 'Active';

        $records[] = [
            'code' => $code,
            'airline_code' => $airlineCode,
            'numeric_code' => $numericCode,
            'name' => $name,
            'mobile' => $mobile,
            'email' => $email,
            'location' => $location,
            'status' => $status,
        ];
    }
    return $records;
}

function td_duplicate_check_spec($db, array $it, array $raw_src) {
    $doc_type = (string) ($it['doc_type'] ?? 'other');
    $pax_raw = trim((string) ($raw_src['passenger_name'] ?? ''));
    $ref_raw = '';
    $date_raw = '';
    $where_parts = [];
    $suffix_cols = [];

    if ($doc_type === 'ticket') {
        $pnr_raw = trim((string) ($raw_src['pnr'] ?? ''));
        $tkt_raw = trim((string) ($raw_src['ticket_number'] ?? ''));
        $ref_raw = $pnr_raw !== '' ? $pnr_raw : $tkt_raw;
        $date_raw = (string) ($it['departure_date'] ?? '');
        $where_parts[] = "LOWER(TRIM(COALESCE(passenger_name, ''))) = LOWER('{$it['passenger_name']}')";
        $ref_conds = [];
        if ($pnr_raw !== '') {
            $ref_conds[] = "LOWER(TRIM(COALESCE(pnr, ''))) = LOWER('{$it['pnr']}')";
            $suffix_cols[] = ['col' => 'pnr', 'raw' => $pnr_raw];
        }
        if ($tkt_raw !== '') {
            $ref_conds[] = "LOWER(TRIM(COALESCE(ticket_number, ''))) = LOWER('{$it['ticket_number']}')";
            $suffix_cols[] = ['col' => 'ticket_number', 'raw' => $tkt_raw];
        }
        if ($ref_conds) {
            $where_parts[] = '(' . implode(' OR ', $ref_conds) . ')';
        } elseif ($date_raw !== '') {
            $where_parts[] = "departure_date = '$date_raw'";
            $suffix_cols[] = ['col' => 'passenger_name', 'raw' => $pax_raw];
        }
    } elseif ($doc_type === 'hotel') {
        $guest_raw = trim((string) ($raw_src['hotel_guest_names'] ?? '')) ?: $pax_raw;
        $pax_raw = $guest_raw;
        $conf_raw = trim((string) ($raw_src['hotel_confirmation_no'] ?? ''));
        $ref_raw = $conf_raw;
        $date_raw = (string) ($it['hotel_check_in'] ?? '');
        $pax_esc = $it['hotel_guest_names'] !== '' ? $it['hotel_guest_names'] : $it['passenger_name'];
        $where_parts[] = "LOWER(TRIM(COALESCE(NULLIF(hotel_guest_names, ''), passenger_name, ''))) = LOWER('$pax_esc')";
        if ($conf_raw !== '') {
            $where_parts[] = "LOWER(TRIM(COALESCE(hotel_confirmation_no, ''))) = LOWER('{$it['hotel_confirmation_no']}')";
            $suffix_cols[] = ['col' => 'hotel_confirmation_no', 'raw' => $conf_raw];
        }
    } elseif (in_array($doc_type, ['visa', 'hayya'], true)) {
        $v_pax_raw = trim((string) ($raw_src['visa_full_name'] ?? '')) ?: $pax_raw;
        $pax_raw = $v_pax_raw;
        $app_raw = trim((string) ($raw_src['visa_app_no'] ?? ''));
        $ref_raw = $app_raw;
        $date_raw = (string) ($it['visa_submission_date'] ?? '');
        $pax_esc = $it['visa_full_name'] !== '' ? $it['visa_full_name'] : $it['passenger_name'];
        $where_parts[] = "LOWER(TRIM(COALESCE(NULLIF(visa_full_name, ''), passenger_name, ''))) = LOWER('$pax_esc')";
        if ($app_raw !== '') {
            $where_parts[] = "LOWER(TRIM(COALESCE(visa_app_no, ''))) = LOWER('{$it['visa_app_no']}')";
            $suffix_cols[] = ['col' => 'visa_app_no', 'raw' => $app_raw];
        }
    } elseif ($doc_type === 'insurance') {
        $i_pax_raw = trim((string) ($raw_src['insurance_insured_name'] ?? '')) ?: $pax_raw;
        $pax_raw = $i_pax_raw;
        $pol_raw = trim((string) ($raw_src['insurance_policy_no'] ?? ''));
        $ref_raw = $pol_raw;
        $date_raw = (string) ($it['insurance_start_date'] ?? '');
        $pax_esc = $it['insurance_insured_name'] !== '' ? $it['insurance_insured_name'] : $it['passenger_name'];
        $where_parts[] = "LOWER(TRIM(COALESCE(NULLIF(insurance_insured_name, ''), passenger_name, ''))) = LOWER('$pax_esc')";
        if ($pol_raw !== '') {
            $where_parts[] = "LOWER(TRIM(COALESCE(insurance_policy_no, ''))) = LOWER('{$it['insurance_policy_no']}')";
            $suffix_cols[] = ['col' => 'insurance_policy_no', 'raw' => $pol_raw];
        }
    } elseif (in_array($doc_type, ['package', 'tour'], true)) {
        $p_pax_raw = trim((string) ($raw_src['package_guest_names'] ?? '')) ?: $pax_raw;
        $pax_raw = $p_pax_raw;
        $conf_raw = trim((string) ($raw_src['package_confirmation_no'] ?? ''));
        $vch_raw = trim((string) ($raw_src['package_voucher_no'] ?? ''));
        $ref_raw = $conf_raw !== '' ? $conf_raw : $vch_raw;
        $date_raw = (string) ($it['package_start_date'] ?? '');
        $pax_esc = $it['package_guest_names'] !== '' ? $it['package_guest_names'] : $it['passenger_name'];
        $where_parts[] = "LOWER(TRIM(COALESCE(NULLIF(package_guest_names, ''), passenger_name, ''))) = LOWER('$pax_esc')";
        if ($conf_raw !== '') {
            $where_parts[] = "LOWER(TRIM(COALESCE(package_confirmation_no, ''))) = LOWER('{$it['package_confirmation_no']}')";
            $suffix_cols[] = ['col' => 'package_confirmation_no', 'raw' => $conf_raw];
        } elseif ($vch_raw !== '') {
            $where_parts[] = "LOWER(TRIM(COALESCE(package_voucher_no, ''))) = LOWER('{$it['package_voucher_no']}')";
            $suffix_cols[] = ['col' => 'package_voucher_no', 'raw' => $vch_raw];
        }
    } else {
        $other_ref_raw = trim((string) ($raw_src['other_reference_no'] ?? ''));
        $ref_raw = $other_ref_raw !== '' ? $other_ref_raw : trim((string) ($raw_src['other_service_name'] ?? ''));
        $date_raw = (string) ($it['other_service_date'] ?? '');
        $where_parts[] = "LOWER(TRIM(COALESCE(passenger_name, ''))) = LOWER('{$it['passenger_name']}')";
        if ($other_ref_raw !== '') {
            $where_parts[] = "LOWER(TRIM(COALESCE(other_reference_no, ''))) = LOWER('{$it['other_reference_no']}')";
            $suffix_cols[] = ['col' => 'other_reference_no', 'raw' => $other_ref_raw];
        } else {
            $where_parts[] = "LOWER(TRIM(COALESCE(other_service_name, ''))) = LOWER('{$it['other_service_name']}')";
            if ($date_raw !== '') {
                $where_parts[] = "other_service_date = '$date_raw'";
            }
            $suffix_cols[] = ['col' => 'other_reference_no', 'raw' => trim((string) ($raw_src['other_service_name'] ?? $pax_raw))];
        }
    }

    $batch_key = ($pax_raw !== '' && $ref_raw !== '')
        ? strtolower($doc_type . '|' . $pax_raw . '|' . $ref_raw . '|' . $date_raw)
        : '';

    return [
        'doc_type' => $doc_type,
        'passenger_raw' => $pax_raw,
        'ref_raw' => $ref_raw,
        'date_raw' => $date_raw,
        'where_parts' => $where_parts,
        'suffix_cols' => $suffix_cols,
        'batch_key' => $batch_key,
    ];
}

function td_find_duplicate_booking($db, array $it, array $raw_src, $transaction_type, $booking_client_id) {
    $spec = td_duplicate_check_spec($db, $it, $raw_src);
    if (count($spec['where_parts']) < 2) {
        return null;
    }
    $scope_cond = $booking_client_id > 0 ? "client_id = " . (int) $booking_client_id : "client_id IS NULL";
    $tx_esc = mysqli_real_escape_string($db, $transaction_type);
    $tx_cond = "COALESCE(transaction_type, 'Sale') = '$tx_esc'";
    $doc_esc = mysqli_real_escape_string($db, $spec['doc_type']);
    $sql = "SELECT id, passenger_name, booking_date, departure_date, hotel_check_in, visa_submission_date, insurance_start_date, package_start_date, other_service_date
            FROM bookings
            WHERE $scope_cond AND $tx_cond AND COALESCE(document_type, '') = '$doc_esc' AND " . implode(' AND ', $spec['where_parts']) . "
            ORDER BY id DESC LIMIT 1";
    $res = mysqli_query($db, $sql);
    if (!$res || mysqli_num_rows($res) === 0) {
        return null;
    }
    $row = mysqli_fetch_assoc($res);
    $date_val = $spec['date_raw'] ?: (string) ($row['departure_date'] ?: ($row['hotel_check_in'] ?: ($row['visa_submission_date'] ?: ($row['insurance_start_date'] ?: ($row['package_start_date'] ?: ($row['other_service_date'] ?: $row['booking_date']))))));
    return [
        'booking_id' => (int) ($row['id'] ?? 0),
        'passenger_name' => $spec['passenger_raw'] !== '' ? $spec['passenger_raw'] : (string) ($row['passenger_name'] ?? ''),
        'reference' => $spec['ref_raw'],
        'date' => (string) $date_val,
    ];
}

function td_next_duplicate_suffix_value($db, $column, $raw_val, $scope_cond, $tx_cond, array &$used_in_batch) {
    $raw_val = trim((string) $raw_val);
    if ($raw_val === '') {
        return '';
    }
    $col = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
    $esc = mysqli_real_escape_string($db, $raw_val);
    $esc_like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $esc);
    $sql = "SELECT DISTINCT `$col` AS val FROM bookings WHERE $scope_cond AND $tx_cond AND (LOWER(TRIM(`$col`)) = LOWER('$esc') OR `$col` LIKE '$esc_like-%')";
    $res = mysqli_query($db, $sql);
    $max_num = 0;
    $pattern = '/^' . preg_quote($raw_val, '/') . '-(\d+)$/i';
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $existing = trim((string) ($row['val'] ?? ''));
            if (preg_match($pattern, $existing, $m)) {
                $max_num = max($max_num, (int) $m[1]);
            }
        }
    }
    $batch_key = strtolower($col . '|' . $raw_val);
    if (isset($used_in_batch[$batch_key])) {
        $max_num = max($max_num, (int) $used_in_batch[$batch_key]);
    }
    $next_num = $max_num + 1;
    $used_in_batch[$batch_key] = $next_num;
    return $raw_val . '-' . $next_num;
}

function td_apply_duplicate_suffix($db, array &$it, array $raw_src, $transaction_type, $booking_client_id, array &$used_in_batch) {
    $spec = td_duplicate_check_spec($db, $it, $raw_src);
    $scope_cond = $booking_client_id > 0 ? "client_id = " . (int) $booking_client_id : "client_id IS NULL";
    $tx_esc = mysqli_real_escape_string($db, $transaction_type);
    $tx_cond = "COALESCE(transaction_type, 'Sale') = '$tx_esc'";
    foreach ($spec['suffix_cols'] as $sc) {
        $col = $sc['col'];
        $raw_val = $sc['raw'];
        if ($raw_val === '') {
            continue;
        }
        $suffixed = td_next_duplicate_suffix_value($db, $col, $raw_val, $scope_cond, $tx_cond, $used_in_batch);
        if ($suffixed !== '') {
            $it[$col] = mysqli_real_escape_string($db, $suffixed);
        }
    }
}

function td_render_duplicate_confirm_modal() {
    ?>
    <div id="td-duplicate-modal" style="display:none;position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,0.5);backdrop-filter:blur(2px);align-items:center;justify-content:center;padding:16px;" role="dialog" aria-modal="true" aria-labelledby="td-dup-title">
        <div style="background:#fff;border-radius:16px;max-width:440px;width:100%;padding:24px;box-shadow:0 24px 48px -12px rgba(15,23,42,0.25);border:1px solid #e2e8f0;position:relative;">
            <button type="button" id="td-dup-close-btn" aria-label="Close" style="position:absolute;top:16px;right:16px;width:32px;height:32px;border-radius:999px;border:1px solid #e2e8f0;background:#fff;color:#64748b;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;font-size:18px;line-height:1;">&times;</button>
            <div style="margin-bottom:14px;padding-right:36px;">
                <h3 id="td-dup-title" style="margin:0;font-size:18px;font-weight:700;color:#0f172a;">Duplicate Entry Found</h3>
                <p style="margin:4px 0 0;font-size:13.5px;color:#64748b;">This data has already been created.</p>
            </div>
            <div id="td-dup-body" style="font-size:13.5px;color:#334155;line-height:1.55;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px;margin-bottom:16px;"></div>
            <p style="margin:0 0 20px;font-size:14px;color:#1e293b;line-height:1.45;">Do you want to save it again? If you tap <strong>Yes</strong>, it will be saved with <strong>-1, -2</strong>, etc.</p>
            <div style="display:flex;justify-content:center;gap:12px;">
                <button type="button" id="td-dup-no-btn" style="min-width:104px;height:40px;padding:0 20px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#334155;font-weight:600;font-size:14px;cursor:pointer;">No</button>
                <button type="button" id="td-dup-yes-btn" style="min-width:116px;height:40px;padding:0 22px;border-radius:999px;border:none;background:#dc2626;color:#fff;font-weight:600;font-size:14px;cursor:pointer;">Yes</button>
            </div>
        </div>
    </div>
    <script>
    window.tdShowDuplicateConfirmModal = function(data, onConfirm) {
        var modal = document.getElementById('td-duplicate-modal');
        var body = document.getElementById('td-dup-body');
        var yesBtn = document.getElementById('td-dup-yes-btn');
        var noBtn = document.getElementById('td-dup-no-btn');
        var closeBtn = document.getElementById('td-dup-close-btn');
        if (!modal || !body || !yesBtn || !noBtn) {
            if (window.confirm((data && data.message ? data.message : 'This entry already exists.') + '\n\nSave again with -1, -2?')) {
                onConfirm();
            }
            return;
        }
        var info = (data && data.duplicate_info) ? data.duplicate_info : {};
        var lines = [];
        if (info.passenger_name) lines.push('<div><strong>Passenger:</strong> ' + String(info.passenger_name).replace(/</g, '&lt;') + '</div>');
        if (info.reference) lines.push('<div><strong>Reference / Ticket:</strong> ' + String(info.reference).replace(/</g, '&lt;') + '</div>');
        if (info.date) lines.push('<div><strong>Date:</strong> ' + String(info.date).replace(/</g, '&lt;') + '</div>');
        body.innerHTML = lines.length ? lines.join('') : (data && data.message ? String(data.message).replace(/</g, '&lt;') : 'An identical booking already exists.');
        modal.style.display = 'flex';

        function close() {
            modal.style.display = 'none';
            yesBtn.removeEventListener('click', handleYes);
            noBtn.removeEventListener('click', handleNo);
            if (closeBtn) closeBtn.removeEventListener('click', handleNo);
            modal.removeEventListener('click', handleBackdrop);
        }
        function handleYes() {
            close();
            onConfirm();
        }
        function handleNo() {
            close();
        }
        function handleBackdrop(e) {
            if (e.target === modal) close();
        }
        yesBtn.addEventListener('click', handleYes);
        noBtn.addEventListener('click', handleNo);
        if (closeBtn) closeBtn.addEventListener('click', handleNo);
        modal.addEventListener('click', handleBackdrop);
    };
    </script>
    <?php
}

require_once __DIR__ . '/google_sheets_service.php';

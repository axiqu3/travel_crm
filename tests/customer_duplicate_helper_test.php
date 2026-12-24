<?php
require_once(__DIR__ . '/../includes/db.php');
require_once(__DIR__ . '/../includes/customer_duplicate_helper.php');

function assert_duplicate_test($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

mysqli_begin_transaction($db);

try {
    $seed_name = 'Duplicate Test Customer';
    $seed_mobile = '+91 (88800) 00713';
    $seed_email = 'Duplicate.Test.20260713@Example.test';
    $seed_type = 'Walk-in Customer';
    $seed_creator = 'Automated Test';

    $master_stmt = mysqli_prepare($db, 'INSERT INTO customer_master (customer_type, name, mobile, email, created_by) VALUES (?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($master_stmt, 'sssss', $seed_type, $seed_name, $seed_mobile, $seed_email, $seed_creator);
    mysqli_stmt_execute($master_stmt);
    $master_id = mysqli_insert_id($db);
    mysqli_stmt_close($master_stmt);

    $customer_stmt = mysqli_prepare($db, 'INSERT INTO customers (name, mobile, email) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($customer_stmt, 'sss', $seed_name, $seed_mobile, $seed_email);
    mysqli_stmt_execute($customer_stmt);
    mysqli_stmt_close($customer_stmt);

    $phone_match = search_duplicate_customers($db, 'customer_master', 'Different Name', '8880000713', '');
    assert_duplicate_test(customer_duplicate_match_type($phone_match) === 'exact', 'same normalized phone is an exact match');

    $formatted_phone_match = search_duplicate_customers($db, 'customer_master', 'Different Name', '0091-88800-00713', '');
    assert_duplicate_test(customer_duplicate_match_type($formatted_phone_match) === 'exact', 'country-code and punctuation differences are ignored');

    $email_match = search_duplicate_customers($db, 'customers', 'Different Name', '', 'duplicate.test.20260713@example.TEST');
    assert_duplicate_test(customer_duplicate_match_type($email_match) === 'exact', 'email matching is case-insensitive');

    $empty_match = search_duplicate_customers($db, 'customer_master', $seed_name, '', '');
    assert_duplicate_test($empty_match === [], 'empty phone and email do not create a duplicate match');

    $possible_match = search_duplicate_customers($db, 'customer_master', 'Duplicate Test Custmer', '7770000713', 'another.20260713@example.test');
    assert_duplicate_test(customer_duplicate_match_type($possible_match) === 'possible', 'similar name with populated identifiers is a possible match');


    mysqli_rollback($db);
    echo "All duplicate-customer tests passed; transaction rolled back.\n";
} catch (Throwable $error) {
    mysqli_rollback($db);
    fwrite(STDERR, "FAIL: " . $error->getMessage() . "\n");
    exit(1);
}

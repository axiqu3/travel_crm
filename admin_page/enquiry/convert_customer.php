<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
require_once(__DIR__ . "/../../includes/customer_duplicate_helper.php");
check_auth('admin');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id > 0) {
    // Fetch enquiry details
    $res = mysqli_query($db, "SELECT * FROM enquiries WHERE id = $id");
    $enquiry = mysqli_fetch_assoc($res);

    if ($enquiry) {
        $name = trim((string) $enquiry['customer_name']);
        $mobile = trim((string) $enquiry['mobile']);
        $email = trim((string) $enquiry['email']);
        $notes = trim((string) $enquiry['description']);

        // Check if customer already exists using helper
        $duplicates = search_duplicate_customers($db, 'customer_master', $name, $mobile, $email);
        $exists = false;
        $existing_id = 0;
        foreach ($duplicates as $dup) {
            if ($dup['match_type'] === 'exact') {
                $exists = true;
                $existing_id = $dup['id'];
                break;
            }
        }

        if ($exists) {
            // Log activity that duplicate creation was prevented
            customer_duplicate_log($db, $_SESSION['user_name'] ?? 'System', "Prevented duplicate creation during Enquiry Conversion; reused Customer #$existing_id ($name)", 'Customer Master');
        }

        if (!$exists) {
            // Insert into customer_master
            $created_by = $_SESSION['user_name'] ?? 'System';
            $customer_type = 'Walk-in Customer';
            $insert_stmt = mysqli_prepare($db, 'INSERT INTO customer_master (customer_type, name, mobile, email, address, created_by) VALUES (?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($insert_stmt, 'ssssss', $customer_type, $name, $mobile, $email, $notes, $created_by);
            mysqli_stmt_execute($insert_stmt);
            mysqli_stmt_close($insert_stmt);
        }

        // Update enquiry status to 'Converted'
        $converted_status = 'Converted';
        $update_stmt = mysqli_prepare($db, 'UPDATE enquiries SET status = ? WHERE id = ?');
        mysqli_stmt_bind_param($update_stmt, 'si', $converted_status, $id);
        mysqli_stmt_execute($update_stmt);
        mysqli_stmt_close($update_stmt);

        header("Location: list.php?customer_added=1");
        exit;
    }
}
header("Location: list.php");
exit;
?>

<?php
require_once(__DIR__ . "/../../includes/db.php");
require_once(__DIR__ . "/../../includes/auth.php");
require_once(__DIR__ . "/../../includes/customer_duplicate_helper.php");
check_auth();

$message = "";
$message_type = "";

if (isset($_POST["save_customer"])) {
    ensure_column_exists($db, 'customers', 'notes', 'TEXT NULL');
    $name = trim((string) ($_POST["name"] ?? ''));
    $mobile = trim((string) ($_POST["mobile"] ?? ''));
    $email = trim((string) ($_POST["email"] ?? ''));
    $address = trim((string) ($_POST["address"] ?? ''));
    $notes = trim((string) ($_POST["notes"] ?? ''));

    if (empty($name)) {
        $message = "Customer Name is required.";
        $message_type = "error";
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = "error";
    } else {
        $duplicates = search_duplicate_customers($db, 'customers', $name, $mobile, $email);
        $exact_duplicate = customer_duplicate_first_exact($duplicates);
        
        if ($exact_duplicate) {
            $duplicate_fields = [];
            if (in_array('mobile', $exact_duplicate['matched_by'] ?? [], true)) $duplicate_fields[] = 'mobile number';
            if (in_array('email', $exact_duplicate['matched_by'] ?? [], true)) $duplicate_fields[] = 'email address';
            $message = ucfirst(implode(' and ', $duplicate_fields) ?: 'Customer details') . ' already exists. Change the duplicate value before saving.';
            $message_type = "error";
            customer_duplicate_log(
                $db,
                $_SESSION['user_name'] ?? 'System',
                "Prevented duplicate customer creation for $name; matched Customer #{$exact_duplicate['id']}",
                'Customer Hub'
            );
        }

        if (empty($message)) {
            $insert_stmt = mysqli_prepare($db, 'INSERT INTO customers (name, mobile, email, address, notes) VALUES (?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($insert_stmt, 'sssss', $name, $mobile, $email, $address, $notes);
            if (mysqli_stmt_execute($insert_stmt)) {
                mysqli_stmt_close($insert_stmt);
                header("Location: list.php?success=1");
                exit;
            } else {
                $message = "Error creating customer: " . mysqli_stmt_error($insert_stmt);
                $message_type = "error";
                mysqli_stmt_close($insert_stmt);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Add Customer | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script>if(localStorage.getItem("sidebar-locked")==="true")document.documentElement.classList.add("sidebar-pref-locked");</script>
    <script src="../../assets/js/sidebar.js" defer></script>
    <script src="../../assets/js/customer-duplicate.js" defer></script>
</head>
<body>

<?php include(__DIR__ . "/../../includes/sidebar.php"); ?>

<div class="main">
    <div class="header">
        <input class="search" placeholder="Search...">
        <span class="notify">🔔</span>
        <a href="../profile/index.php" class="profile-widget">
            <span>👤 Profile</span>
        </a>
    </div>

    <div class="dashboard-title-row">
        <h1>Add New Customer</h1>
        <a href="list.php" class="btn btn-secondary">Back to List</a>
    </div>
    
    <hr>

    <?php if (!empty($message)): ?>
        <div style="padding: 12px 20px; border-radius: 12px; margin-bottom: 20px; font-weight: 600; 
            background: <?php echo $message_type == 'success' ? '#dcfce7' : '#fee2e2'; ?>; 
            color: <?php echo $message_type == 'success' ? '#166534' : '#991b1b'; ?>; 
            border: 1px solid <?php echo $message_type == 'success' ? '#bbf7d0' : '#fecaca'; ?>;">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="card" style="max-width: 600px; margin: 0 auto;">
        <form method="POST" action="" data-duplicate-check data-duplicate-simple-error="1" data-duplicate-table="customers" data-duplicate-endpoint="../../check_duplicate_customer.php">
            <!-- Duplicate Warning Panel -->
            <div id="duplicate-warning-panel" class="duplicate-customer-panel" data-duplicate-panel hidden>
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                    <h4 data-duplicate-title style="margin: 0; font-size: 14px; font-weight: 700; color: #0d283f; display: flex; align-items: center; gap: 8px;">
                        ⚠️ Duplicate Customer Detected
                    </h4>
                    <span id="duplicate-badge" class="duplicate-customer-badge" data-duplicate-badge></span>
                </div>
                <div id="duplicate-info" data-duplicate-results>
                </div>
            </div>
            <div class="form-group">
                <label for="name">Customer Name *</label>
                <input type="text" id="name" name="name" required placeholder="e.g. John Doe">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="mobile">Mobile Number</label>
                    <input type="text" id="mobile" name="mobile" placeholder="e.g. +1234567890">
                </div>
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" placeholder="e.g. john@example.com">
                </div>
            </div>

            <div class="form-group">
                <label for="address">Address</label>
                <textarea id="address" name="address" placeholder="Customer's physical address..."></textarea>
            </div>

            <div class="form-group">
                <label for="notes">Notes / Remarks</label>
                <textarea id="notes" name="notes" placeholder="Additional notes or references..."></textarea>
            </div>

            <div style="margin-top: 24px; text-align: right;">
                <button type="submit" name="save_customer" class="btn">Confirm & Save Customer</button>
            </div>
        </form>
    </div>
</div>

</body>
</html>

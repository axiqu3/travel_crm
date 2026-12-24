<?php
require_once(__DIR__ . "/../includes/db.php");
require_once(__DIR__ . "/../includes/auth.php");

check_auth();

$user_id = $_SESSION['user_id'];
$message = "";
$message_type = "";

// Fetch current user details
$user_q = mysqli_query($db, "SELECT * FROM users WHERE id = $user_id LIMIT 1");
$user = mysqli_fetch_assoc($user_q);

if (isset($_POST['complete_profile'])) {
    $name = mysqli_real_escape_string($db, trim($_POST['name'] ?? ''));
    $phone = mysqli_real_escape_string($db, trim($_POST['phone'] ?? ''));
    $dob = mysqli_real_escape_string($db, trim($_POST['dob'] ?? ''));
    $address = mysqli_real_escape_string($db, trim($_POST['address'] ?? ''));
    $city = mysqli_real_escape_string($db, trim($_POST['city'] ?? ''));
    $state = mysqli_real_escape_string($db, trim($_POST['state'] ?? ''));
    $country = mysqli_real_escape_string($db, trim($_POST['country'] ?? ''));
    $zip_code = mysqli_real_escape_string($db, trim($_POST['zip_code'] ?? ''));
    $new_password = $_POST['password'] ?? '';

    $errors = [];
    if (empty($name)) $errors[] = "Full Name is required.";
    if (empty($phone)) $errors[] = "Phone number is required.";

    if (empty($errors)) {
        $password_sql = "";
        if (!empty($new_password)) {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $password_sql = ", password = '$hashed'";
        }

        $update_sql = "UPDATE users SET 
            name = '$name', 
            phone = '$phone', 
            dob = " . ($dob ? "'$dob'" : "NULL") . ", 
            address = '$address', 
            city = '$city', 
            state = '$state', 
            country = '$country', 
            zip_code = '$zip_code', 
            profile_completed = 1 
            $password_sql 
            WHERE id = $user_id";

        if (mysqli_query($db, $update_sql)) {
            $_SESSION['user_name'] = $name;
            $_SESSION['profile_completed'] = 1;
            
            // Sync with customer_master (where email matches user email)
            $user_email = mysqli_real_escape_string($db, $_SESSION['user_email']);
            mysqli_query($db, "UPDATE customer_master SET 
                name = '$name', 
                mobile = '$phone', 
                address = '$address' 
                WHERE email = '$user_email'");

            header("Location: bookings/list.php");
            exit;
        } else {
            $message = "Database Error: " . mysqli_error($db);
            $message_type = "error";
        }
    } else {
        $message = implode(" ", $errors);
        $message_type = "error";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complete Profile | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .complete-profile-container {
            max-width: 600px;
            margin: 40px auto;
            padding: 0 20px;
        }
        .form-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }
        @media (max-width: 600px) {
            .form-grid-2 {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body style="background: var(--bg-primary);">

<div class="complete-profile-container">
    <div class="card" style="padding: 30px; border-radius: 12px; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1);">
        <div style="text-align: center; margin-bottom: 24px;">
            <span style="font-size: 40px;">👤</span>
            <h1 style="font-size: 22px; font-weight: 700; margin: 8px 0 4px; color: #0d283f;">Complete Your Profile</h1>
            <p style="color: var(--text-secondary); font-size: 13px; margin: 0;">Please complete your account details before accessing the workspace.</p>
        </div>

        <?php if (!empty($message)): ?>
            <div style="padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; font-size: 13px;
                background: <?php echo $message_type == 'success' ? '#dcfce7' : '#fee2e2'; ?>; 
                color: <?php echo $message_type == 'success' ? '#166534' : '#991b1b'; ?>;
                border: 1px solid <?php echo $message_type == 'success' ? '#bbf7d0' : '#fecaca'; ?>;">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <div class="form-grid-2">
                <div class="form-group">
                    <label for="name">Full Name <span style="color: red;">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($user['name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" disabled style="background: #f8fafc; color: var(--text-secondary);">
                </div>
            </div>

            <div class="form-grid-2" style="margin-top: 12px;">
                <div class="form-group">
                    <label for="phone">Phone / Mobile <span style="color: red;">*</span></label>
                    <input type="text" id="phone" name="phone" placeholder="e.g. +919999999999" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="dob">Date of Birth</label>
                    <input type="date" id="dob" name="dob" value="<?php echo htmlspecialchars($user['dob'] ?? ''); ?>">
                </div>
            </div>

            <div class="form-group" style="margin-top: 12px;">
                <label for="address">Address</label>
                <textarea id="address" name="address" rows="2" style="min-height: 60px;"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
            </div>

            <div class="form-grid-2" style="margin-top: 12px;">
                <div class="form-group">
                    <label for="city">City</label>
                    <input type="text" id="city" name="city" value="<?php echo htmlspecialchars($user['city'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="state">State</label>
                    <input type="text" id="state" name="state" value="<?php echo htmlspecialchars($user['state'] ?? ''); ?>">
                </div>
            </div>

            <div class="form-grid-2" style="margin-top: 12px;">
                <div class="form-group">
                    <label for="country">Country</label>
                    <input type="text" id="country" name="country" value="<?php echo htmlspecialchars($user['country'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="zip_code">Zip / Postal Code</label>
                    <input type="text" id="zip_code" name="zip_code" value="<?php echo htmlspecialchars($user['zip_code'] ?? ''); ?>">
                </div>
            </div>

            <hr style="border: 0; border-top: 1px solid var(--border-color); margin: 20px 0;">

            <div class="form-group">
                <label for="password">Change Password</label>
                <input type="password" id="password" name="password" placeholder="Leave blank to keep current password">
                <p style="color: var(--text-secondary); font-size: 11px; margin-top: 4px;">For security, we recommend setting a new secure password on your first login.</p>
            </div>

            <div style="margin-top: 24px; display: flex; gap: 12px;">
                <button type="submit" name="complete_profile" style="flex: 1; padding: 12px; background: #0d283f; color: white; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">Save & Continue to Workspace</button>
                <a href="../login.php?logout=1" style="padding: 12px 20px; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 8px; color: #475569; font-weight: 600; text-decoration: none; text-align: center;">Logout</a>
            </div>
        </form>
    </div>
</div>

</body>
</html>

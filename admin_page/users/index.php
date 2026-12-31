<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/company_branding.php';
require_once __DIR__ . '/../../includes/travel_desk_helper.php';
check_auth('admin');
td_ensure_schema($db);

if (empty($_SESSION['users_csrf_token'])) {
    $_SESSION['users_csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['users_csrf_token'];

$current_user_id = (int) ($_SESSION['user_id'] ?? 0);
$current_user_name = (string) ($_SESSION['user_name'] ?? 'Admin');

$flash_message = '';
$flash_type = '';

$form_name = '';
$form_email = '';
$form_role = 'agent';
$form_parent_user_id = 0;
$form_staff_code = '';
$form_phone = '';
$form_company_name = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $posted_token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf_token, $posted_token)) {
        $flash_message = 'Session token expired. Please try again.';
        $flash_type = 'error';
    } elseif (isset($_POST['create_user'])) {
        $form_name = trim((string) ($_POST['name'] ?? ''));
        $form_email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $raw_role = (string) ($_POST['role'] ?? 'agent');
        $form_role = in_array($raw_role, ['admin', 'agent', 'staff'], true) ? $raw_role : 'agent';
        $form_parent_user_id = $form_role === 'staff' ? (int) ($_POST['parent_user_id'] ?? 0) : 0;
        $form_staff_code = $form_role === 'staff' ? trim((string) ($_POST['staff_code'] ?? '')) : '';
        $form_phone = trim((string) ($_POST['phone'] ?? ''));
        $form_company_name = trim((string) ($_POST['company_name'] ?? ''));

        if ($form_name === '') {
            $flash_message = 'Please enter user name.';
            $flash_type = 'error';
        } elseif (!filter_var($form_email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = 'Please enter a valid email address.';
            $flash_type = 'error';
        } elseif (strlen($password) < 6) {
            $flash_message = 'Password must be at least 6 characters.';
            $flash_type = 'error';
        } elseif ($form_role === 'staff' && $form_parent_user_id <= 0) {
            $flash_message = 'Please select the Client for this staff member.';
            $flash_type = 'error';
        } else {
            $chk = mysqli_prepare($db, 'SELECT id FROM users WHERE email = ? LIMIT 1');
            mysqli_stmt_bind_param($chk, 's', $form_email);
            mysqli_stmt_execute($chk);
            $chk_res = mysqli_stmt_get_result($chk);
            $exists = $chk_res && mysqli_num_rows($chk_res) > 0;
            mysqli_stmt_close($chk);

            $code_exists = false;
            if (!$exists && $form_staff_code !== '') {
                $cchk = mysqli_prepare($db, 'SELECT id FROM users WHERE staff_code = ? LIMIT 1');
                mysqli_stmt_bind_param($cchk, 's', $form_staff_code);
                mysqli_stmt_execute($cchk);
                $cres = mysqli_stmt_get_result($cchk);
                $code_exists = $cres && mysqli_num_rows($cres) > 0;
                mysqli_stmt_close($cchk);
            }

            if ($exists) {
                $flash_message = 'A user with this email already exists.';
                $flash_type = 'error';
            } elseif ($code_exists) {
                $flash_message = 'A user with this Staff ID / Code already exists.';
                $flash_type = 'error';
            } else {
                $upload = td_upload_company_logo($_FILES['company_logo'] ?? []);
                if (empty($upload['ok'])) {
                    $flash_message = (string) ($upload['message'] ?? 'Failed to upload company logo.');
                    $flash_type = 'error';
                } else {
                    $logo_path = (string) ($upload['path'] ?? '');
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $db_parent = $form_role === 'staff' && $form_parent_user_id > 0 ? $form_parent_user_id : null;
                    $db_code = $form_staff_code !== '' ? $form_staff_code : null;
                    $db_company_name = $form_company_name !== '' ? $form_company_name : null;
                    $db_logo_path = $logo_path !== '' ? $logo_path : null;
                    $stmt = mysqli_prepare(
                        $db,
                        "INSERT INTO users (name, email, password, role, parent_user_id, staff_code, phone, company_name, company_logo, profile_completed, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)"
                    );
                    if ($stmt) {
                        mysqli_stmt_bind_param($stmt, 'ssssisssss', $form_name, $form_email, $hash, $form_role, $db_parent, $db_code, $form_phone, $db_company_name, $db_logo_path, $current_user_name);
                    }
                    if ($stmt && mysqli_stmt_execute($stmt)) {
                        $new_uid = (int) mysqli_insert_id($db);
                        mysqli_stmt_close($stmt);
                        if ($form_role === 'staff' && $form_parent_user_id > 0) {
                            $st_chk = mysqli_prepare($db, 'SELECT id FROM client_staff WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                            mysqli_stmt_bind_param($st_chk, 'is', $form_parent_user_id, $form_name);
                            mysqli_stmt_execute($st_chk);
                            $st_res = mysqli_stmt_get_result($st_chk);
                            $st_row = $st_res ? mysqli_fetch_assoc($st_res) : null;
                            mysqli_stmt_close($st_chk);
                            if ($st_row) {
                                $stid = (int) $st_row['id'];
                                $st_upd = mysqli_prepare($db, 'UPDATE client_staff SET staff_user_id = ?, code = IF(? <> "", ?, code), mobile = IF(? <> "", ?, mobile), email = IF(? <> "", ?, email) WHERE id = ?');
                                mysqli_stmt_bind_param($st_upd, 'issssssi', $new_uid, $form_staff_code, $form_staff_code, $form_phone, $form_phone, $form_email, $form_email, $stid);
                                mysqli_stmt_execute($st_upd);
                                mysqli_stmt_close($st_upd);
                            } else {
                                $st_ins = mysqli_prepare($db, 'INSERT INTO client_staff (user_id, staff_user_id, code, name, mobile, email, status, created_by) VALUES (?, ?, ?, ?, ?, ?, "Active", ?)');
                                mysqli_stmt_bind_param($st_ins, 'iisssss', $form_parent_user_id, $new_uid, $form_staff_code, $form_name, $form_phone, $form_email, $current_user_name);
                                mysqli_stmt_execute($st_ins);
                                mysqli_stmt_close($st_ins);
                            }
                        }
                        $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                        $safe_action = mysqli_real_escape_string($db, "Created user $form_name ($form_email, $form_role)");
                        mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Users', NOW())");
                        header('Location: index.php?msg=' . rawurlencode('User created successfully.'));
                        exit;
                    }
                    mysqli_stmt_close($stmt);
                    td_delete_company_logo_file($logo_path);
                    $flash_message = 'Failed to create user. Please try again.';
                    $flash_type = 'error';
                }
            }
        }
    } elseif (isset($_POST['update_user'])) {
        $edit_id = (int) ($_POST['edit_user_id'] ?? 0);
        $edit_name = trim((string) ($_POST['edit_name'] ?? ''));
        $edit_email = trim((string) ($_POST['edit_email'] ?? ''));
        $raw_edit_role = (string) ($_POST['edit_role'] ?? 'agent');
        $edit_role = in_array($raw_edit_role, ['admin', 'agent', 'staff'], true) ? $raw_edit_role : 'agent';
        $edit_parent_user_id = $edit_role === 'staff' ? (int) ($_POST['edit_parent_user_id'] ?? 0) : 0;
        $edit_staff_code = $edit_role === 'staff' ? trim((string) ($_POST['edit_staff_code'] ?? '')) : '';
        $edit_phone = trim((string) ($_POST['edit_phone'] ?? ''));
        $edit_company_name = trim((string) ($_POST['edit_company_name'] ?? ''));
        $remove_company_logo = !empty($_POST['remove_company_logo']);
        $edit_password = (string) ($_POST['edit_password'] ?? '');

        if ($edit_id < 1 || $edit_name === '' || !filter_var($edit_email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = 'Please enter valid user name and email.';
            $flash_type = 'error';
        } elseif ($edit_password !== '' && strlen($edit_password) < 6) {
            $flash_message = 'New password must be at least 6 characters.';
            $flash_type = 'error';
        } elseif ($edit_role === 'staff' && $edit_parent_user_id <= 0) {
            $flash_message = 'Please select the Client for this staff member.';
            $flash_type = 'error';
        } else {
            $chk = mysqli_prepare($db, 'SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($chk, 'si', $edit_email, $edit_id);
            mysqli_stmt_execute($chk);
            $chk_res = mysqli_stmt_get_result($chk);
            $exists = $chk_res && mysqli_num_rows($chk_res) > 0;
            mysqli_stmt_close($chk);

            $code_exists = false;
            if (!$exists && $edit_staff_code !== '') {
                $cchk = mysqli_prepare($db, 'SELECT id FROM users WHERE staff_code = ? AND id <> ? LIMIT 1');
                mysqli_stmt_bind_param($cchk, 'si', $edit_staff_code, $edit_id);
                mysqli_stmt_execute($cchk);
                $cres = mysqli_stmt_get_result($cchk);
                $code_exists = $cres && mysqli_num_rows($cres) > 0;
                mysqli_stmt_close($cchk);
            }

            if ($exists) {
                $flash_message = 'Another user already uses that email address.';
                $flash_type = 'error';
            } elseif ($code_exists) {
                $flash_message = 'Another user already uses that Staff ID / Code.';
                $flash_type = 'error';
            } else {
                $old_logo_path = '';
                $old_stmt = mysqli_prepare($db, 'SELECT company_logo FROM users WHERE id = ? LIMIT 1');
                if ($old_stmt) {
                    mysqli_stmt_bind_param($old_stmt, 'i', $edit_id);
                    if (mysqli_stmt_execute($old_stmt)) {
                        $old_row = mysqli_fetch_assoc(mysqli_stmt_get_result($old_stmt));
                        $old_logo_path = td_company_logo_public_path($old_row['company_logo'] ?? '');
                    }
                    mysqli_stmt_close($old_stmt);
                }

                $upload = td_upload_company_logo($_FILES['edit_company_logo'] ?? [], $edit_id);
                if (empty($upload['ok'])) {
                    $flash_message = (string) ($upload['message'] ?? 'Failed to upload company logo.');
                    $flash_type = 'error';
                } else {
                    $new_uploaded_logo = !empty($upload['uploaded']) ? (string) $upload['path'] : '';
                    if ($new_uploaded_logo !== '') {
                        $next_logo_path = $new_uploaded_logo;
                    } elseif ($remove_company_logo) {
                        $next_logo_path = '';
                    } else {
                        $next_logo_path = $old_logo_path;
                    }

                    $db_parent_id = ($edit_role === 'staff' && $edit_parent_user_id > 0) ? $edit_parent_user_id : null;
                    $db_staff_code = ($edit_role === 'staff' && $edit_staff_code !== '') ? $edit_staff_code : null;
                    $db_company_name = $edit_company_name !== '' ? $edit_company_name : null;
                    $db_logo_path = $next_logo_path !== '' ? $next_logo_path : null;
                    if ($edit_password !== '') {
                        $hash = password_hash($edit_password, PASSWORD_DEFAULT);
                        $stmt = mysqli_prepare(
                            $db,
                            "UPDATE users SET name = ?, email = ?, password = ?, role = ?, parent_user_id = ?, staff_code = ?, phone = ?, company_name = ?, company_logo = ?, updated_by = ? WHERE id = ?"
                        );
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, 'ssssisssssi', $edit_name, $edit_email, $hash, $edit_role, $db_parent_id, $db_staff_code, $edit_phone, $db_company_name, $db_logo_path, $current_user_name, $edit_id);
                        }
                    } else {
                        $stmt = mysqli_prepare(
                            $db,
                            "UPDATE users SET name = ?, email = ?, role = ?, parent_user_id = ?, staff_code = ?, phone = ?, company_name = ?, company_logo = ?, updated_by = ? WHERE id = ?"
                        );
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, 'sssisssssi', $edit_name, $edit_email, $edit_role, $db_parent_id, $db_staff_code, $edit_phone, $db_company_name, $db_logo_path, $current_user_name, $edit_id);
                        }
                    }
                    if ($stmt && mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        if ($edit_role === 'staff' && $edit_parent_user_id > 0) {
                            $st_chk = mysqli_prepare($db, 'SELECT id FROM client_staff WHERE staff_user_id = ? LIMIT 1');
                            mysqli_stmt_bind_param($st_chk, 'i', $edit_id);
                            mysqli_stmt_execute($st_chk);
                            $st_res = mysqli_stmt_get_result($st_chk);
                            $st_row = $st_res ? mysqli_fetch_assoc($st_res) : null;
                            mysqli_stmt_close($st_chk);
                            if ($st_row) {
                                $stid = (int) $st_row['id'];
                                $st_upd = mysqli_prepare($db, 'UPDATE client_staff SET user_id = ?, code = ?, name = ?, mobile = ?, email = ? WHERE id = ?');
                                mysqli_stmt_bind_param($st_upd, 'issssi', $edit_parent_user_id, $edit_staff_code, $edit_name, $edit_phone, $edit_email, $stid);
                                mysqli_stmt_execute($st_upd);
                                mysqli_stmt_close($st_upd);
                            } else {
                                $st_ins = mysqli_prepare($db, 'INSERT INTO client_staff (user_id, staff_user_id, code, name, mobile, email, status, created_by) VALUES (?, ?, ?, ?, ?, ?, "Active", ?)');
                                mysqli_stmt_bind_param($st_ins, 'iisssss', $edit_parent_user_id, $edit_id, $edit_staff_code, $edit_name, $edit_phone, $edit_email, $current_user_name);
                                mysqli_stmt_execute($st_ins);
                                mysqli_stmt_close($st_ins);
                            }
                        }
                        if (($new_uploaded_logo !== '' || $remove_company_logo) && $old_logo_path !== '' && $old_logo_path !== $next_logo_path) {
                            td_delete_company_logo_file($old_logo_path);
                        }
                        if ($edit_id === $current_user_id) {
                            $_SESSION['user_name'] = $edit_name;
                            $_SESSION['user_email'] = $edit_email;
                            $_SESSION['user_role'] = $edit_role;
                        }
                        $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                        $safe_action = mysqli_real_escape_string($db, "Updated user #$edit_id ($edit_email)");
                        mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Users', NOW())");
                        header('Location: index.php?msg=' . rawurlencode('User updated successfully.'));
                        exit;
                    }
                    $stmt_err = $stmt ? mysqli_stmt_error($stmt) : mysqli_error($db);
                    if ($stmt) {
                        mysqli_stmt_close($stmt);
                    }
                    if ($new_uploaded_logo !== '') {
                        td_delete_company_logo_file($new_uploaded_logo);
                    }
                    $flash_message = 'Failed to update user.' . ($stmt_err !== '' ? ' (' . $stmt_err . ')' : '');
                    $flash_type = 'error';
                }
            }
        }
    } elseif (isset($_POST['delete_user'])) {
        $del_id = (int) ($_POST['delete_user_id'] ?? 0);
        if ($del_id <= 0 || $del_id === $current_user_id) {
            $flash_message = 'You cannot delete the currently signed-in admin account.';
            $flash_type = 'error';
        } else {
            $del_logo_path = '';
            $del_sel = mysqli_prepare($db, 'SELECT company_logo FROM users WHERE id = ? LIMIT 1');
            if ($del_sel) {
                mysqli_stmt_bind_param($del_sel, 'i', $del_id);
                if (mysqli_stmt_execute($del_sel)) {
                    $del_row = mysqli_fetch_assoc(mysqli_stmt_get_result($del_sel));
                    $del_logo_path = td_company_logo_public_path($del_row['company_logo'] ?? '');
                }
                mysqli_stmt_close($del_sel);
            }

            $stmt = mysqli_prepare($db, 'DELETE FROM users WHERE id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $del_id);
            if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
                mysqli_stmt_close($stmt);
                td_delete_company_logo_file($del_logo_path);
                $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                $safe_action = mysqli_real_escape_string($db, "Deleted user #$del_id");
                mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Users', NOW())");
                header('Location: index.php?msg=' . rawurlencode('User deleted successfully.'));
                exit;
            }
            mysqli_stmt_close($stmt);
            $flash_message = 'User could not be deleted.';
            $flash_type = 'error';
        }
    }
}

if ($flash_message === '' && !empty($_GET['msg'])) {
    $flash_message = (string) $_GET['msg'];
    $flash_type = 'success';
}

$users_list = [];
$client_users = [];
$res = mysqli_query($db, 'SELECT u.id, u.name, u.email, u.role, u.parent_user_id, u.staff_code, u.phone, u.company_name, u.company_logo, u.created_at, p.name AS parent_name FROM users u LEFT JOIN users p ON p.id = u.parent_user_id ORDER BY u.id DESC');
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $users_list[] = $row;
        if (($row['role'] ?? '') === 'agent') {
            $client_users[] = $row;
        }
    }
}
usort($client_users, fn($a, $b) => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=td22">
    <script src="../../assets/js/sidebar.js" defer></script>
    <style>
        .td-users-form-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }
        .td-users-form-grid .td-field {
            flex: none;
            min-width: 0;
        }
        .td-modal {
            max-height: calc(100vh - 32px);
            overflow-y: auto;
        }
        .td-modal-form-stack {
            display: grid;
            grid-template-columns: 1fr;
            gap: 14px;
        }
        .td-modal-form-stack .td-field {
            flex: none;
            min-width: 0;
        }
        .td-pass-wrap {
            position: relative;
            width: 100%;
            display: flex;
            align-items: center;
        }
        @media (max-width: 1100px) {
            .td-users-form-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 600px) {
            .td-users-form-grid {
                grid-template-columns: 1fr;
            }
        }
        .td-pass-wrap input {
            padding-right: 44px !important;
        }
        .td-pass-toggle {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            padding: 4px 6px;
        }
        .td-pass-toggle:hover {
            color: #0d283f;
        }
        .td-role-pill {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }
        .td-role-pill.admin {
            background: #eff6ff;
            color: #1d4ed8;
        }
        .td-role-pill.agent {
            background: #f1f5f9;
            color: #334155;
        }
        .td-role-pill.staff {
            background: #ecfdf5;
            color: #047857;
        }
        .td-user-actions {
            display: inline-flex;
            gap: 8px;
            align-items: center;
        }
        .td-btn-sm {
            height: 32px !important;
            padding: 0 12px !important;
            font-size: 12.5px !important;
            border-radius: 8px !important;
        }
        .td-btn-danger-outline {
            height: 32px;
            padding: 0 12px;
            border-radius: 8px;
            border: 1px solid #fecaca;
            background: #fff5f5;
            color: #b91c1c;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .td-btn-danger-outline:hover {
            background: #fee2e2;
            border-color: #f87171;
        }
        .td-file-input {
            padding: 8px 10px !important;
            height: 42px;
            font-size: 13px !important;
            background: #ffffff;
            cursor: pointer;
        }
        .td-user-company-cell {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .td-user-logo-thumb {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            object-fit: contain;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            padding: 2px;
            flex-shrink: 0;
        }
        .td-logo-preview-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 8px;
            padding: 8px 10px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #f8fafc;
        }
        .td-logo-preview-wrap img {
            width: 40px;
            height: 40px;
            object-fit: contain;
            border-radius: 6px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            padding: 2px;
        }
        .td-logo-remove-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12.5px;
            color: #64748b;
            cursor: pointer;
            margin: 0 !important;
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../../includes/sidebar.php'; ?>

<div class="main">
    <div class="td-page-header">
        <h1 class="td-page-title">Users</h1>
    </div>

    <?php if ($flash_message !== ''): ?>
        <div class="td-alert <?= htmlspecialchars($flash_type) ?>"><?= htmlspecialchars($flash_message) ?></div>
    <?php endif; ?>

    <div class="td-card">
        <h2 class="td-card-title">Add user</h2>
        <form method="POST" action="" enctype="multipart/form-data" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <div class="td-users-form-grid">
                <div class="td-field">
                    <label for="addName">Name</label>
                    <input type="text" id="addName" name="name" placeholder="Full Name" value="<?= htmlspecialchars($form_name) ?>" required>
                </div>
                <div class="td-field">
                    <label for="addEmail">Email</label>
                    <input type="email" id="addEmail" name="email" placeholder="user@example.com" value="<?= htmlspecialchars($form_email) ?>" required>
                </div>
                <div class="td-field">
                    <label for="addPassword">Password</label>
                    <div class="td-pass-wrap">
                        <input type="password" id="addPassword" name="password" placeholder="Min. 6 characters" minlength="6" required>
                        <button type="button" class="td-pass-toggle" data-toggle-pass="addPassword">Show</button>
                    </div>
                </div>
                <div class="td-field">
                    <label for="addRole">Role</label>
                    <select id="addRole" name="role">
                        <option value="agent" <?= $form_role === 'agent' ? 'selected' : '' ?>>Client / User</option>
                        <option value="staff" <?= $form_role === 'staff' ? 'selected' : '' ?>>Staff (under Client)</option>
                        <option value="admin" <?= $form_role === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                </div>
                <div class="td-field" id="addParentClientWrap" style="<?= $form_role === 'staff' ? '' : 'display:none;' ?>">
                    <label for="addParentClient">Client *</label>
                    <select id="addParentClient" name="parent_user_id">
                        <option value="0">Select Client</option>
                        <?php foreach ($client_users as $cu): ?>
                            <option value="<?= (int) $cu['id'] ?>" <?= $form_parent_user_id === (int) $cu['id'] ? 'selected' : '' ?>><?= htmlspecialchars($cu['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="td-field" id="addStaffCodeWrap" style="<?= $form_role === 'staff' ? '' : 'display:none;' ?>">
                    <label for="addStaffCode">Staff ID / Code</label>
                    <input type="text" id="addStaffCode" name="staff_code" placeholder="e.g. ST001 (optional)" value="<?= htmlspecialchars($form_staff_code) ?>">
                </div>
                <div class="td-field">
                    <label for="addPhone">Phone</label>
                    <input type="text" id="addPhone" name="phone" placeholder="Phone (optional)" value="<?= htmlspecialchars($form_phone) ?>">
                </div>
                <div class="td-field">
                    <label for="addCompanyName">Company name</label>
                    <input type="text" id="addCompanyName" name="company_name" placeholder="Company name (optional)" value="<?= htmlspecialchars($form_company_name) ?>" maxlength="255">
                </div>
                <div class="td-field">
                    <label for="addCompanyLogo">Company logo</label>
                    <input type="file" id="addCompanyLogo" name="company_logo" class="td-file-input" accept="image/png,image/jpeg,image/webp,image/gif">
                </div>
            </div>
            <button type="submit" name="create_user" value="1" class="td-btn-primary">Add user</button>
        </form>
    </div>

    <div class="td-card">
        <h2 class="td-card-title">All users</h2>
        <div class="td-table-wrap">
            <table class="td-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Company</th>
                        <th>Phone</th>
                        <th>Created</th>
                        <th class="num">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($users_list)): ?>
                        <?php foreach ($users_list as $u):
                            $uid = (int) $u['id'];
                            $urole = in_array(($u['role'] ?? ''), ['admin', 'agent', 'staff'], true) ? $u['role'] : 'agent';
                            $u_parent_id = (int) ($u['parent_user_id'] ?? 0);
                            $u_parent_name = trim((string) ($u['parent_name'] ?? ''));
                            $u_staff_code = trim((string) ($u['staff_code'] ?? ''));
                            $u_company_name = trim((string) ($u['company_name'] ?? ''));
                            $u_company_logo = td_company_logo_public_path($u['company_logo'] ?? '');
                            if ($u_company_logo !== '' && !is_file(__DIR__ . '/../../' . $u_company_logo)) {
                                $u_company_logo = '';
                            }
                            $role_label = $urole === 'admin' ? 'Admin' : ($urole === 'staff' ? ('Staff' . ($u_parent_name !== '' ? ' (' . $u_parent_name . ')' : '')) : 'Client / User');
                            ?>
                            <tr>
                                <td style="font-weight: 600;"><?= htmlspecialchars($u['name']) ?></td>
                                <td>
                                    <?= htmlspecialchars($u['email']) ?>
                                    <?php if ($u_staff_code !== ''): ?>
                                        <div style="font-size:12px;color:#64748b;">ID: <?= htmlspecialchars($u_staff_code) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="td-role-pill <?= htmlspecialchars($urole) ?>">
                                        <?= htmlspecialchars($role_label) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($u_company_logo !== '' || $u_company_name !== ''): ?>
                                        <span class="td-user-company-cell">
                                            <?php if ($u_company_logo !== ''): ?>
                                                <img src="../../<?= htmlspecialchars($u_company_logo) ?>" alt="<?= htmlspecialchars($u_company_name !== '' ? $u_company_name : 'Logo') ?>" class="td-user-logo-thumb">
                                            <?php endif; ?>
                                            <span><?= htmlspecialchars($u_company_name !== '' ? $u_company_name : '-') ?></span>
                                        </span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($u['phone'] ?: '-') ?></td>
                                <td><?= !empty($u['created_at']) ? htmlspecialchars(date('d M Y', strtotime($u['created_at']))) : '-' ?></td>
                                <td class="num">
                                    <div class="td-user-actions">
                                        <button
                                            type="button"
                                            class="td-btn-outline td-btn-sm edit-user-btn"
                                            data-id="<?= $uid ?>"
                                            data-name="<?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-role="<?= htmlspecialchars($urole, ENT_QUOTES, 'UTF-8') ?>"
                                            data-parent-id="<?= $u_parent_id ?>"
                                            data-staff-code="<?= htmlspecialchars($u_staff_code, ENT_QUOTES, 'UTF-8') ?>"
                                            data-phone="<?= htmlspecialchars((string) ($u['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-company-name="<?= htmlspecialchars($u_company_name, ENT_QUOTES, 'UTF-8') ?>"
                                            data-company-logo="<?= htmlspecialchars($u_company_logo, ENT_QUOTES, 'UTF-8') ?>"
                                        >Edit / Password</button>
                                        <?php if ($uid !== $current_user_id): ?>
                                            <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this user?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                <input type="hidden" name="delete_user_id" value="<?= $uid ?>">
                                                <button type="submit" name="delete_user" value="1" class="td-btn-danger-outline">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="td-empty">No users found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="td-modal-overlay" id="editUserModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="editUserModalTitle">
        <div class="td-modal-header">
            <h3 id="editUserModalTitle">Edit user / Set password</h3>
            <button type="button" class="td-modal-close" id="closeEditUserModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="edit_user_id" id="editUserId" value="">
            <div class="td-modal-form-stack">
                <div class="td-field">
                    <label for="editName">Name</label>
                    <input type="text" id="editName" name="edit_name" required>
                </div>
                <div class="td-field">
                    <label for="editEmail">Email</label>
                    <input type="email" id="editEmail" name="edit_email" required>
                </div>
                <div class="td-field">
                    <label for="editPassword">New password</label>
                    <div class="td-pass-wrap">
                        <input type="password" id="editPassword" name="edit_password" placeholder="Leave blank to keep current password" minlength="6">
                        <button type="button" class="td-pass-toggle" data-toggle-pass="editPassword">Show</button>
                    </div>
                </div>
                <div class="td-field">
                    <label for="editRole">Role</label>
                    <select id="editRole" name="edit_role">
                        <option value="agent">Client / User</option>
                        <option value="staff">Staff (under Client)</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div class="td-field" id="editParentClientWrap" style="display:none;">
                    <label for="editParentClient">Client *</label>
                    <select id="editParentClient" name="edit_parent_user_id">
                        <option value="0">Select Client</option>
                        <?php foreach ($client_users as $cu): ?>
                            <option value="<?= (int) $cu['id'] ?>"><?= htmlspecialchars($cu['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="td-field" id="editStaffCodeWrap" style="display:none;">
                    <label for="editStaffCode">Staff ID / Code</label>
                    <input type="text" id="editStaffCode" name="edit_staff_code" placeholder="e.g. ST001 (optional)">
                </div>
                <div class="td-field">
                    <label for="editPhone">Phone</label>
                    <input type="text" id="editPhone" name="edit_phone" placeholder="Phone (optional)">
                </div>
                <div class="td-field">
                    <label for="editCompanyName">Company name</label>
                    <input type="text" id="editCompanyName" name="edit_company_name" placeholder="Company name (optional)" maxlength="255">
                </div>
                <div class="td-field">
                    <label for="editCompanyLogo">Company logo</label>
                    <input type="file" id="editCompanyLogo" name="edit_company_logo" class="td-file-input" accept="image/png,image/jpeg,image/webp,image/gif">
                    <div class="td-logo-preview-wrap" id="editCompanyLogoPreviewWrap" style="display: none;">
                        <img id="editCompanyLogoPreview" src="" alt="Company logo preview">
                        <label class="td-logo-remove-label" id="removeCompanyLogoWrap">
                            <input type="checkbox" id="removeCompanyLogo" name="remove_company_logo" value="1">
                            <span>Remove current logo</span>
                        </label>
                    </div>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 6px;">
                    <button type="button" class="td-btn-outline" id="cancelEditUserModal">Cancel</button>
                    <button type="submit" name="update_user" value="1" class="td-btn-primary">Save changes</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-toggle-pass]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.getElementById(btn.getAttribute('data-toggle-pass'));
            if (!target) return;
            const show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            btn.textContent = show ? 'Hide' : 'Show';
        });
    });

    const modal = document.getElementById('editUserModal');
    const closeBtn = document.getElementById('closeEditUserModal');
    const cancelBtn = document.getElementById('cancelEditUserModal');

    function closeModal() {
        if (modal) {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }
    }

    const logoFileInput = document.getElementById('editCompanyLogo');
    const logoPreviewWrap = document.getElementById('editCompanyLogoPreviewWrap');
    const logoPreviewImg = document.getElementById('editCompanyLogoPreview');
    const removeLogoCheckbox = document.getElementById('removeCompanyLogo');
    const removeLogoWrap = document.getElementById('removeCompanyLogoWrap');

    function setModalLogoPreview(logoRelPath) {
        if (!logoPreviewWrap || !logoPreviewImg) return;
        if (logoRelPath) {
            logoPreviewImg.src = '../../' + logoRelPath;
            logoPreviewWrap.style.display = 'flex';
            if (removeLogoWrap) removeLogoWrap.style.display = 'inline-flex';
        } else {
            logoPreviewImg.src = '';
            logoPreviewWrap.style.display = 'none';
        }
        if (removeLogoCheckbox) removeLogoCheckbox.checked = false;
    }

    logoFileInput?.addEventListener('change', function () {
        const file = logoFileInput.files && logoFileInput.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = function (ev) {
            if (logoPreviewImg && ev.target && ev.target.result) {
                logoPreviewImg.src = ev.target.result;
                if (logoPreviewWrap) logoPreviewWrap.style.display = 'flex';
                if (removeLogoWrap) removeLogoWrap.style.display = 'none';
                if (removeLogoCheckbox) removeLogoCheckbox.checked = false;
            }
        };
        reader.readAsDataURL(file);
    });

    function syncRoleFields(roleEl, parentWrap, codeWrap) {
        const isStaff = roleEl && roleEl.value === 'staff';
        if (parentWrap) parentWrap.style.display = isStaff ? '' : 'none';
        if (codeWrap) codeWrap.style.display = isStaff ? '' : 'none';
    }
    const addRoleEl = document.getElementById('addRole');
    const addParentWrap = document.getElementById('addParentClientWrap');
    const addCodeWrap = document.getElementById('addStaffCodeWrap');
    addRoleEl?.addEventListener('change', function () {
        syncRoleFields(addRoleEl, addParentWrap, addCodeWrap);
    });
    syncRoleFields(addRoleEl, addParentWrap, addCodeWrap);

    const editRoleEl = document.getElementById('editRole');
    const editParentWrap = document.getElementById('editParentClientWrap');
    const editCodeWrap = document.getElementById('editStaffCodeWrap');
    editRoleEl?.addEventListener('change', function () {
        syncRoleFields(editRoleEl, editParentWrap, editCodeWrap);
    });

    document.querySelectorAll('.edit-user-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('editUserId').value = btn.getAttribute('data-id') || '';
            document.getElementById('editName').value = btn.getAttribute('data-name') || '';
            document.getElementById('editEmail').value = btn.getAttribute('data-email') || '';
            document.getElementById('editRole').value = btn.getAttribute('data-role') || 'agent';
            document.getElementById('editParentClient').value = btn.getAttribute('data-parent-id') || '0';
            document.getElementById('editStaffCode').value = btn.getAttribute('data-staff-code') || '';
            syncRoleFields(editRoleEl, editParentWrap, editCodeWrap);
            document.getElementById('editPhone').value = btn.getAttribute('data-phone') || '';
            document.getElementById('editCompanyName').value = btn.getAttribute('data-company-name') || '';
            if (logoFileInput) logoFileInput.value = '';
            setModalLogoPreview(btn.getAttribute('data-company-logo') || '');
            const passInput = document.getElementById('editPassword');
            passInput.value = '';
            passInput.type = 'password';
            const toggleBtn = document.querySelector('[data-toggle-pass="editPassword"]');
            if (toggleBtn) toggleBtn.textContent = 'Show';
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
        });
    });

    closeBtn?.addEventListener('click', closeModal);
    cancelBtn?.addEventListener('click', closeModal);
    modal?.addEventListener('click', function (e) {
        if (e.target === modal) closeModal();
    });
});
</script>
</body>
</html>

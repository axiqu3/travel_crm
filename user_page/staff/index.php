<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/travel_desk_helper.php';
check_auth();
td_ensure_schema($db);

$user_role = strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
if ($user_role !== 'agent') {
    header('Location: ../bookings/list.php');
    exit;
}

$client_id = (int) ($_SESSION['user_id'] ?? 0);
$current_user_name = (string) ($_SESSION['user_name'] ?? 'Client');

if (empty($_SESSION['client_staff_csrf_token'])) {
    $_SESSION['client_staff_csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['client_staff_csrf_token'];

$flash_message = '';
$flash_type = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $posted_token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf_token, $posted_token)) {
        $flash_message = 'Session token expired. Please try again.';
        $flash_type = 'error';
    } elseif (isset($_POST['save_staff'])) {
        $st_id = (int) ($_POST['staff_id'] ?? 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $mobile = trim((string) ($_POST['mobile'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        $login_password = (string) ($_POST['login_password'] ?? '');

        $existing_staff_user_id = 0;
        if ($st_id > 0) {
            $su_q = mysqli_prepare($db, 'SELECT staff_user_id FROM client_staff WHERE id = ? AND user_id = ? LIMIT 1');
            if ($su_q) {
                mysqli_stmt_bind_param($su_q, 'ii', $st_id, $client_id);
                mysqli_stmt_execute($su_q);
                $su_res = mysqli_stmt_get_result($su_q);
                $su_row = $su_res ? mysqli_fetch_assoc($su_res) : null;
                $existing_staff_user_id = (int) ($su_row['staff_user_id'] ?? 0);
                mysqli_stmt_close($su_q);
            }
        }

        $wants_login = ($login_password !== '' || $existing_staff_user_id > 0);
        $login_email = $email !== '' ? $email : ($code !== '' ? strtolower(preg_replace('/[^a-zA-Z0-9._-]/', '', $code)) . '@staff.local' : '');

        if ($name === '') {
            $flash_message = 'Please enter staff name.';
            $flash_type = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = 'Please enter a valid email address.';
            $flash_type = 'error';
        } elseif ($login_password !== '' && strlen($login_password) < 6) {
            $flash_message = 'Login password must be at least 6 characters.';
            $flash_type = 'error';
        } elseif ($wants_login && $login_email === '') {
            $flash_message = 'Please enter a Staff ID / Code or Email to enable login.';
            $flash_type = 'error';
        } else {
            $chk = mysqli_prepare($db, 'SELECT id FROM client_staff WHERE user_id = ? AND LOWER(name) = LOWER(?) AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($chk, 'isi', $client_id, $name, $st_id);
            mysqli_stmt_execute($chk);
            $chk_res = mysqli_stmt_get_result($chk);
            $exists = $chk_res && mysqli_num_rows($chk_res) > 0;
            mysqli_stmt_close($chk);

            $login_conflict = '';
            if (!$exists && $wants_login) {
                $uchk = mysqli_prepare($db, 'SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                mysqli_stmt_bind_param($uchk, 'si', $login_email, $existing_staff_user_id);
                mysqli_stmt_execute($uchk);
                $ures = mysqli_stmt_get_result($uchk);
                if ($ures && mysqli_num_rows($ures) > 0) {
                    $login_conflict = 'A login account with this email/ID already exists.';
                }
                mysqli_stmt_close($uchk);

                if ($login_conflict === '' && $code !== '') {
                    $cchk = mysqli_prepare($db, 'SELECT id FROM users WHERE LOWER(staff_code) = LOWER(?) AND id <> ? LIMIT 1');
                    mysqli_stmt_bind_param($cchk, 'si', $code, $existing_staff_user_id);
                    mysqli_stmt_execute($cchk);
                    $cres = mysqli_stmt_get_result($cchk);
                    if ($cres && mysqli_num_rows($cres) > 0) {
                        $login_conflict = 'A login account with this Staff ID / Code already exists.';
                    }
                    mysqli_stmt_close($cchk);
                }
            }

            if ($exists) {
                $flash_message = 'A staff member with this name already exists.';
                $flash_type = 'error';
            } elseif ($login_conflict !== '') {
                $flash_message = $login_conflict;
                $flash_type = 'error';
            } elseif ($st_id > 0) {
                $stmt = mysqli_prepare($db, 'UPDATE client_staff SET code = ?, name = ?, mobile = ?, email = ?, location = ?, status = ? WHERE id = ? AND user_id = ?');
                mysqli_stmt_bind_param($stmt, 'ssssssii', $code, $name, $mobile, $email, $location, $status, $st_id, $client_id);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    if ($wants_login) {
                        $staff_role = 'staff';
                        $db_code = $code !== '' ? $code : null;
                        if ($existing_staff_user_id > 0) {
                            if ($login_password !== '') {
                                $hash = password_hash($login_password, PASSWORD_DEFAULT);
                                $ustmt = mysqli_prepare($db, 'UPDATE users SET name = ?, email = ?, password = ?, role = ?, phone = ?, parent_user_id = ?, staff_code = ?, updated_by = ? WHERE id = ?');
                                mysqli_stmt_bind_param($ustmt, 'sssssissi', $name, $login_email, $hash, $staff_role, $mobile, $client_id, $db_code, $current_user_name, $existing_staff_user_id);
                            } else {
                                $ustmt = mysqli_prepare($db, 'UPDATE users SET name = ?, email = ?, role = ?, phone = ?, parent_user_id = ?, staff_code = ?, updated_by = ? WHERE id = ?');
                                mysqli_stmt_bind_param($ustmt, 'ssssissi', $name, $login_email, $staff_role, $mobile, $client_id, $db_code, $current_user_name, $existing_staff_user_id);
                            }
                            if ($ustmt) {
                                mysqli_stmt_execute($ustmt);
                                mysqli_stmt_close($ustmt);
                            }
                        } elseif ($login_password !== '') {
                            $hash = password_hash($login_password, PASSWORD_DEFAULT);
                            $ustmt = mysqli_prepare($db, 'INSERT INTO users (name, email, password, role, phone, parent_user_id, staff_code, profile_completed, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)');
                            if ($ustmt) {
                                mysqli_stmt_bind_param($ustmt, 'sssssiss', $name, $login_email, $hash, $staff_role, $mobile, $client_id, $db_code, $current_user_name);
                                if (mysqli_stmt_execute($ustmt)) {
                                    $new_su_id = (int) mysqli_insert_id($db);
                                    mysqli_query($db, "UPDATE client_staff SET staff_user_id = $new_su_id WHERE id = $st_id AND user_id = $client_id");
                                }
                                mysqli_stmt_close($ustmt);
                            }
                        }
                    }
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Updated staff #$st_id ($name)");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Staff', NOW())");
                    header('Location: index.php?msg=' . rawurlencode('Staff updated successfully.'));
                    exit;
                }
                mysqli_stmt_close($stmt);
                $flash_message = 'Could not update staff.';
                $flash_type = 'error';
            } else {
                $new_su_id = null;
                if ($login_password !== '') {
                    $hash = password_hash($login_password, PASSWORD_DEFAULT);
                    $staff_role = 'staff';
                    $db_code = $code !== '' ? $code : null;
                    $ustmt = mysqli_prepare($db, 'INSERT INTO users (name, email, password, role, phone, parent_user_id, staff_code, profile_completed, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)');
                    if ($ustmt) {
                        mysqli_stmt_bind_param($ustmt, 'sssssiss', $name, $login_email, $hash, $staff_role, $mobile, $client_id, $db_code, $current_user_name);
                        if (mysqli_stmt_execute($ustmt)) {
                            $new_su_id = (int) mysqli_insert_id($db);
                        }
                        mysqli_stmt_close($ustmt);
                    }
                }
                $stmt = mysqli_prepare($db, 'INSERT INTO client_staff (user_id, staff_user_id, code, name, mobile, email, location, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'iisssssss', $client_id, $new_su_id, $code, $name, $mobile, $email, $location, $status, $current_user_name);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    $safe_actor = mysqli_real_escape_string($db, $current_user_name);
                    $safe_action = mysqli_real_escape_string($db, "Created staff $name");
                    mysqli_query($db, "INSERT INTO activity_log (username, action, module, activity_date) VALUES ('$safe_actor', '$safe_action', 'Staff', NOW())");
                    header('Location: index.php?msg=' . rawurlencode('Staff added successfully.'));
                    exit;
                }
                mysqli_stmt_close($stmt);
                if ($new_su_id) {
                    mysqli_query($db, "DELETE FROM users WHERE id = " . (int) $new_su_id . " AND role = 'staff' LIMIT 1");
                }
                $flash_message = 'Could not add staff.';
                $flash_type = 'error';
            }
        }
    } elseif (isset($_POST['toggle_staff'])) {
        $st_id = (int) ($_POST['staff_id'] ?? 0);
        $next_status = ($_POST['next_status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($st_id > 0) {
            $stmt = mysqli_prepare($db, 'UPDATE client_staff SET status = ? WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $next_status, $st_id, $client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            header('Location: index.php?msg=' . rawurlencode('Staff status updated.'));
            exit;
        }
    } elseif (isset($_POST['delete_staff'])) {
        $st_id = (int) ($_POST['staff_id'] ?? 0);
        if ($st_id > 0) {
            $su_q = mysqli_prepare($db, 'SELECT staff_user_id FROM client_staff WHERE id = ? AND user_id = ? LIMIT 1');
            $del_su_id = 0;
            if ($su_q) {
                mysqli_stmt_bind_param($su_q, 'ii', $st_id, $client_id);
                mysqli_stmt_execute($su_q);
                $su_res = mysqli_stmt_get_result($su_q);
                $su_row = $su_res ? mysqli_fetch_assoc($su_res) : null;
                $del_su_id = (int) ($su_row['staff_user_id'] ?? 0);
                mysqli_stmt_close($su_q);
            }
            $stmt = mysqli_prepare($db, 'DELETE FROM client_staff WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'ii', $st_id, $client_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            if ($del_su_id > 0) {
                mysqli_query($db, "DELETE FROM users WHERE id = $del_su_id AND role = 'staff' AND parent_user_id = $client_id LIMIT 1");
            }
            header('Location: index.php?msg=' . rawurlencode('Staff deleted.'));
            exit;
        }
    }
}

if ($flash_message === '' && !empty($_GET['msg'])) {
    $flash_message = (string) $_GET['msg'];
    $flash_type = 'success';
}

$staff_list = [];
$st_res = mysqli_query($db, "SELECT cs.*, u.email AS login_email, u.staff_code AS login_code FROM client_staff cs LEFT JOIN users u ON u.id = cs.staff_user_id WHERE cs.user_id = $client_id ORDER BY (CASE WHEN cs.sort_order > 0 THEN 0 ELSE 1 END) ASC, cs.sort_order ASC, cs.name ASC, cs.id DESC");
if ($st_res) {
    while ($row = mysqli_fetch_assoc($st_res)) {
        $staff_list[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff | <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=td22">
    <script src="../../assets/js/sidebar.js" defer></script>
    <style>
        .td-directory-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }
        .td-directory-title-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .td-directory-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 22px;
            padding: 0 8px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }
        .td-directory-toolbar {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .td-search-input-wrap {
            position: relative;
            flex: 1 1 320px;
        }
        .td-search-input-wrap input {
            width: 100%;
            height: 40px;
            padding: 0 14px 0 36px;
            border: 1px solid #d7e2ec;
            border-radius: 10px;
            font-size: 13.5px;
            color: #0d283f;
        }
        .td-search-input-wrap svg {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
        }
        .td-status-select {
            height: 40px;
            min-width: 140px;
            padding: 0 12px;
            border: 1px solid #d7e2ec;
            border-radius: 10px;
            font-size: 13.5px;
            color: #0d283f;
            background: #fff;
        }
        .td-code-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 6px;
            background: #f1f5f9;
            color: #0f172a;
            font-size: 12px;
            font-weight: 600;
        }
        .td-status-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }
        .td-status-badge.active {
            background: #dcfce7;
            color: #166534;
        }
        .td-status-badge.inactive {
            background: #fee2e2;
            color: #991b1b;
        }
        .td-party-sub {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }
        .td-dir-actions {
            display: inline-flex;
            gap: 6px;
            align-items: center;
        }
        .td-btn-sm {
            height: 30px !important;
            padding: 0 10px !important;
            font-size: 12px !important;
            border-radius: 7px !important;
        }
        .td-btn-danger-outline {
            height: 30px;
            padding: 0 10px;
            border-radius: 7px;
            border: 1px solid #fecaca;
            background: #fff5f5;
            color: #b91c1c;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .td-modal {
            max-height: calc(100vh - 32px);
            overflow-y: auto;
        }
        .td-modal-form-stack {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
        }
        .td-modal-form-stack .td-field {
            flex: none;
            min-width: 0;
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../../includes/sidebar.php'; ?>

<div class="main">
    <div class="td-page-header">
        <h1 class="td-page-title">Staff</h1>
    </div>

    <?php if ($flash_message !== ''): ?>
        <div class="td-alert <?= htmlspecialchars($flash_type) ?>"><?= htmlspecialchars($flash_message) ?></div>
    <?php endif; ?>

    <div class="td-card">
        <div class="td-directory-head">
            <div class="td-directory-title-group">
                <h2 class="td-card-title" style="margin:0;">Staff</h2>
                <span class="td-directory-count" id="staffCountPill"><?= count($staff_list) ?></span>
            </div>
            <button type="button" class="td-btn-primary" id="openAddStaffBtn">+ Add Staff</button>
        </div>

        <div class="td-directory-toolbar">
            <div class="td-search-input-wrap">
                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z" /></svg>
                <input type="text" id="staffSearchInput" placeholder="Search by staff ID, name, phone, email or location...">
            </div>
            <select id="staffStatusFilter" class="td-status-select">
                <option value="All">All status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
        </div>

        <div class="td-table-wrap">
            <table class="td-table" id="staffTable">
                <thead>
                    <tr>
                        <th>Staff ID / Code</th>
                        <th>Staff Name &amp; Login</th>
                        <th>Phone</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($staff_list)): ?>
                        <?php foreach ($staff_list as $st):
                            $stid = (int) $st['id'];
                            $stcode = trim((string) ($st['code'] ?? ''));
                            $ststatus = ($st['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                            $search_blob = strtolower(trim($stcode . ' ' . ($st['name'] ?? '') . ' ' . ($st['mobile'] ?? '') . ' ' . ($st['email'] ?? '') . ' ' . ($st['login_email'] ?? '') . ' ' . ($st['location'] ?? '')));
                            ?>
                            <tr data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($ststatus) ?>">
                                <td>
                                    <?php if ($stcode !== ''): ?>
                                        <span class="td-code-badge"><?= htmlspecialchars($stcode) ?></span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #0d283f;"><?= htmlspecialchars($st['name']) ?></div>
                                    <?php if (!empty($st['staff_user_id'])): ?>
                                        <div class="td-party-sub" style="color:#0f766e;">Login: <?= htmlspecialchars($st['login_email'] ?: ($st['email'] ?: $stcode)) ?><?= !empty($st['login_code']) ? ' (ID: ' . htmlspecialchars($st['login_code']) . ')' : '' ?></div>
                                    <?php else: ?>
                                        <div class="td-party-sub">No login set</div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($st['mobile'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($st['location'] ?: '-') ?></td>
                                <td>
                                    <span class="td-status-badge <?= $ststatus === 'Active' ? 'active' : 'inactive' ?>"><?= htmlspecialchars($ststatus) ?></span>
                                </td>
                                <td class="num">
                                    <div class="td-dir-actions">
                                        <button
                                            type="button"
                                            class="td-btn-outline td-btn-sm edit-staff-btn"
                                            data-id="<?= $stid ?>"
                                            data-code="<?= htmlspecialchars($stcode, ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars((string) $st['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-mobile="<?= htmlspecialchars((string) ($st['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars((string) ($st['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-location="<?= htmlspecialchars((string) ($st['location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($ststatus, ENT_QUOTES, 'UTF-8') ?>"
                                            data-has-login="<?= !empty($st['staff_user_id']) ? '1' : '0' ?>"
                                        >Edit / Password</button>
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="staff_id" value="<?= $stid ?>">
                                            <input type="hidden" name="next_status" value="<?= $ststatus === 'Active' ? 'Inactive' : 'Active' ?>">
                                            <button type="submit" name="toggle_staff" value="1" class="td-btn-outline td-btn-sm"><?= $ststatus === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Delete this staff member and their login?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="staff_id" value="<?= $stid ?>">
                                            <button type="submit" name="delete_staff" value="1" class="td-btn-danger-outline">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr id="staffEmptyRow" style="<?= empty($staff_list) ? '' : 'display:none;' ?>">
                        <td colspan="6" class="td-empty">No staff found.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="td-modal-overlay" id="staffModal" aria-hidden="true">
    <div class="td-modal" role="dialog" aria-modal="true" aria-labelledby="staffModalTitle">
        <div class="td-modal-header">
            <h3 id="staffModalTitle">Add Staff</h3>
            <button type="button" class="td-modal-close" id="closeStaffModal" aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="staff_id" id="staffIdInput" value="0">
            <div class="td-modal-form-stack">
                <div class="td-field">
                    <label for="staffCodeInput">Staff ID / Code (Login ID)</label>
                    <input type="text" id="staffCodeInput" name="code" placeholder="e.g. ST001 or firoz01">
                </div>
                <div class="td-field">
                    <label for="staffNameInput">Staff name *</label>
                    <input type="text" id="staffNameInput" name="name" placeholder="Staff Name" required>
                </div>
                <div class="td-field">
                    <label for="staffEmailInput">Email (optional if Staff ID is set)</label>
                    <input type="email" id="staffEmailInput" name="email" placeholder="staff@example.com">
                </div>
                <div class="td-field">
                    <label for="staffPasswordInput">Login password <span style="font-weight:400;color:#64748b;" id="staffPasswordHint">(min 6 chars to enable login)</span></label>
                    <input type="password" id="staffPasswordInput" name="login_password" minlength="6" placeholder="Set password for staff login">
                </div>
                <div class="td-field">
                    <label for="staffMobileInput">Phone</label>
                    <input type="text" id="staffMobileInput" name="mobile" placeholder="Phone Number">
                </div>
                <div class="td-field">
                    <label for="staffLocationInput">Location</label>
                    <input type="text" id="staffLocationInput" name="location" placeholder="Branch / City">
                </div>
                <div class="td-field">
                    <label for="staffStatusInput">Status</label>
                    <select id="staffStatusInput" name="status">
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 4px;">
                    <button type="button" class="td-btn-outline" id="cancelStaffModal">Cancel</button>
                    <button type="submit" name="save_staff" value="1" class="td-btn-primary">Save Staff</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('staffModal');
    function openModal() {
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
    }
    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
    }

    document.getElementById('openAddStaffBtn')?.addEventListener('click', function () {
        document.getElementById('staffModalTitle').textContent = 'Add Staff';
        document.getElementById('staffIdInput').value = '0';
        document.getElementById('staffCodeInput').value = '';
        document.getElementById('staffNameInput').value = '';
        document.getElementById('staffMobileInput').value = '';
        document.getElementById('staffEmailInput').value = '';
        document.getElementById('staffLocationInput').value = '';
        document.getElementById('staffPasswordInput').value = '';
        document.getElementById('staffPasswordHint').textContent = '(min 6 chars to enable login)';
        document.getElementById('staffStatusInput').value = 'Active';
        openModal();
        document.getElementById('staffNameInput').focus();
    });

    document.querySelectorAll('.edit-staff-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('staffModalTitle').textContent = 'Edit Staff / Set Password';
            document.getElementById('staffIdInput').value = btn.getAttribute('data-id') || '0';
            document.getElementById('staffCodeInput').value = btn.getAttribute('data-code') || '';
            document.getElementById('staffNameInput').value = btn.getAttribute('data-name') || '';
            document.getElementById('staffMobileInput').value = btn.getAttribute('data-mobile') || '';
            document.getElementById('staffEmailInput').value = btn.getAttribute('data-email') || '';
            document.getElementById('staffLocationInput').value = btn.getAttribute('data-location') || '';
            document.getElementById('staffPasswordInput').value = '';
            document.getElementById('staffPasswordHint').textContent = btn.getAttribute('data-has-login') === '1'
                ? '(leave blank to keep current password)'
                : '(min 6 chars to enable login)';
            document.getElementById('staffStatusInput').value = btn.getAttribute('data-status') || 'Active';
            openModal();
        });
    });

    document.getElementById('closeStaffModal')?.addEventListener('click', closeModal);
    document.getElementById('cancelStaffModal')?.addEventListener('click', closeModal);
    modal?.addEventListener('click', function (e) {
        if (e.target === modal) closeModal();
    });

    const searchInput = document.getElementById('staffSearchInput');
    const statusFilter = document.getElementById('staffStatusFilter');
    const rows = Array.from(document.querySelectorAll('#staffTable tbody tr[data-search]'));
    const emptyRow = document.getElementById('staffEmptyRow');
    const countPill = document.getElementById('staffCountPill');

    function filterStaff() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const st = statusFilter?.value || 'All';
        let visible = 0;
        rows.forEach(function (tr) {
            const matchesQ = q === '' || (tr.getAttribute('data-search') || '').includes(q);
            const matchesS = st === 'All' || (tr.getAttribute('data-status') || '') === st;
            const show = matchesQ && matchesS;
            tr.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        if (emptyRow) emptyRow.style.display = visible === 0 ? '' : 'none';
        if (countPill) countPill.textContent = String(visible);
    }

    searchInput?.addEventListener('input', filterStaff);
    statusFilter?.addEventListener('change', filterStaff);
});
</script>
</body>
</html>

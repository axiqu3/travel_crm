<?php
require_once __DIR__ . '/includes/session_bootstrap.php';
td_start_session();

require_once __DIR__ . '/includes/db.php';
if (function_exists('ensure_column_exists')) {
    ensure_column_exists($db, 'users', 'parent_user_id', 'INT NULL DEFAULT NULL');
    ensure_column_exists($db, 'users', 'staff_code', 'VARCHAR(100) NULL DEFAULT NULL');
}
if (function_exists('ensure_index_exists')) {
    ensure_index_exists($db, 'users', 'idx_users_parent_user_id', 'parent_user_id');
    ensure_index_exists($db, 'users', 'idx_users_staff_code', 'staff_code');
}

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

if (isset($_SESSION['user_id'], $_SESSION['user_role'])) {
    $destination = $_SESSION['user_role'] === 'admin'
        ? 'admin_page/dashboard.php'
        : 'user_page/bookings/list.php';
    header('Location: ' . $destination);
    exit;
}

$message = '';
$email = trim($_POST['email'] ?? '');

if (isset($_POST['login'])) {
    $password = $_POST['password'] ?? '';
    $statement = mysqli_prepare(
        $db,
        'SELECT id, name, email, password, role, profile_completed, parent_user_id, staff_code FROM users WHERE email = ? OR (staff_code IS NOT NULL AND staff_code <> "" AND LOWER(staff_code) = LOWER(?)) LIMIT 1'
    );

    if ($statement) {
        mysqli_stmt_bind_param($statement, 'ss', $email, $email);
        mysqli_stmt_execute($statement);
        $result = mysqli_stmt_get_result($statement);
        $user = $result ? mysqli_fetch_assoc($result) : null;

        if ($user) {
            $password_info = password_get_info((string) $user['password']);
            $password_is_hashed = !empty($password_info['algo']);
            $password_is_valid = $password_is_hashed
                ? password_verify($password, $user['password'])
                : hash_equals((string) $user['password'], $password);

            if ($password_is_valid) {
                $status = 'Active';
                if (($user['role'] ?? '') === 'staff') {
                    $st_stmt = mysqli_prepare($db, 'SELECT status FROM client_staff WHERE staff_user_id = ? LIMIT 1');
                    if ($st_stmt) {
                        $uid_val = (int) $user['id'];
                        mysqli_stmt_bind_param($st_stmt, 'i', $uid_val);
                        mysqli_stmt_execute($st_stmt);
                        $st_res = mysqli_stmt_get_result($st_stmt);
                        $st_row = $st_res ? mysqli_fetch_assoc($st_res) : null;
                        if ($st_row && !empty($st_row['status'])) {
                            $status = $st_row['status'];
                        }
                        mysqli_stmt_close($st_stmt);
                    }
                } else {
                    $status_statement = mysqli_prepare(
                        $db,
                        'SELECT status FROM customer_master WHERE email = ? LIMIT 1'
                    );

                    if ($status_statement) {
                        mysqli_stmt_bind_param($status_statement, 's', $user['email']);
                        mysqli_stmt_execute($status_statement);
                        $status_result = mysqli_stmt_get_result($status_statement);
                        $customer = $status_result ? mysqli_fetch_assoc($status_result) : null;
                        $status = $customer['status'] ?? 'Active';
                        mysqli_stmt_close($status_statement);
                    }
                }

                if ($status === 'Inactive') {
                    $message = 'Your login account is deactivated. Please contact the administrator.';
                } else {
                    if (!$password_is_hashed) {
                        $password_hash = password_hash($password, PASSWORD_DEFAULT);
                        $password_statement = mysqli_prepare($db, 'UPDATE users SET password = ? WHERE id = ?');
                        if ($password_statement) {
                            mysqli_stmt_bind_param($password_statement, 'si', $password_hash, $user['id']);
                            mysqli_stmt_execute($password_statement);
                        }
                    }

                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['profile_completed'] = (int) ($user['profile_completed'] ?? 0);
                    $_SESSION['staff_code'] = (string) ($user['staff_code'] ?? '');
                    $_SESSION['client_user_id'] = 0;
                    $_SESSION['client_name'] = '';

                    if ($user['role'] === 'staff') {
                        $parent_id = (int) ($user['parent_user_id'] ?? 0);
                        $_SESSION['client_user_id'] = $parent_id;
                        if ($parent_id > 0) {
                            $p_stmt = mysqli_prepare($db, 'SELECT name FROM users WHERE id = ? LIMIT 1');
                            if ($p_stmt) {
                                mysqli_stmt_bind_param($p_stmt, 'i', $parent_id);
                                mysqli_stmt_execute($p_stmt);
                                $p_res = mysqli_stmt_get_result($p_stmt);
                                $p_row = $p_res ? mysqli_fetch_assoc($p_res) : null;
                                if ($p_row) {
                                    $_SESSION['client_name'] = (string) ($p_row['name'] ?? '');
                                }
                                mysqli_stmt_close($p_stmt);
                            }
                        }
                    } elseif ($user['role'] === 'agent') {
                        $_SESSION['client_user_id'] = (int) $user['id'];
                        $_SESSION['client_name'] = (string) $user['name'];
                    }

                    $destination = $user['role'] === 'admin'
                        ? 'admin_page/dashboard.php'
                        : 'user_page/bookings/list.php';
                    header('Location: ' . $destination);
                    exit;
                }
            }
        }
    }

    if ($message === '') {
        $message = 'Invalid email address or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#071b2d">
    <meta name="description" content="Travel CRM workspace for managing customer records, enquiries, bookings, collections, and travel operations.">
    <title>Sign In | <?= htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8') ?></title>
    <script type="application/ld+json"><?= json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'WebApplication',
        'name' => COMPANY_NAME,
        'url' => 'https://travelcrm.skyops.in/',
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web',
        'description' => 'Travel agency CRM workspace for managing customers, enquiries, bookings, collections, and reports.',
        'provider' => [
            '@type' => 'Organization',
            'name' => COMPANY_NAME,
            'url' => 'https://travelcrm.skyops.in/',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
    <style>
        * { box-sizing: border-box; }
        html, body, * { caret-color: transparent; }
        input, textarea, select, [contenteditable]:not([contenteditable="false"]), [contenteditable]:not([contenteditable="false"]) * { caret-color: auto; }
        html, body { min-height: 100%; margin: 0; }
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            color: #172635;
            background:
                linear-gradient(110deg, rgba(5, 22, 36, .88), rgba(7, 35, 52, .62)),
                url('assets/images/login-travel-bg.png') center / cover fixed;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        .login-shell {
            display: grid;
            grid-template-columns: minmax(280px, 1fr) minmax(360px, 440px);
            align-items: center;
            gap: clamp(40px, 8vw, 110px);
            width: min(1120px, 100%);
        }
        .brand { color: #fff; }
        .brand-mark { display: flex; align-items: center; gap: 12px; font-weight: 800; }
        .brand-icon { display: grid; place-items: center; width: 44px; height: 44px; border: 1px solid rgba(255,255,255,.3); border-radius: 13px; background: rgba(255,255,255,.12); }
        .brand h1 { max-width: 620px; margin: 80px 0 18px; font-size: clamp(40px, 5vw, 64px); line-height: 1.05; letter-spacing: -.055em; }
        .brand p { max-width: 510px; margin: 0; color: rgba(255,255,255,.76); font-size: 17px; line-height: 1.7; }
        .login-card { padding: 42px; border: 1px solid rgba(255,255,255,.75); border-radius: 23px; background: rgba(255,255,255,.97); box-shadow: 0 30px 80px rgba(2,17,29,.32); }
        .eyebrow { margin: 0 0 9px; color: #087f8c; font-size: 11px; font-weight: 800; letter-spacing: .13em; text-transform: uppercase; }
        h2 { margin: 0; color: #061522; font-size: 32px; letter-spacing: -.035em; }
        .intro { margin: 10px 0 28px; color: #667583; font-size: 14px; }
        .alert { margin-bottom: 20px; padding: 12px 14px; border: 1px solid #f3c8c8; border-radius: 10px; background: #fff1f1; color: #a02f2f; font-size: 13px; font-weight: 650; }
        label { display: block; margin: 0 0 8px; color: #344250; font-size: 13px; font-weight: 700; }
        .field { margin-bottom: 19px; }
        .label-row { display: flex; justify-content: space-between; align-items: center; }
        .label-row a { color: #087f8c; font-size: 12px; font-weight: 700; text-decoration: none; }
        input { width: 100%; min-height: 50px; padding: 0 15px; border: 1px solid #dce3e8; border-radius: 11px; outline: none; color: #17212b; font: inherit; }
        input:focus { border-color: #0d9daa; box-shadow: 0 0 0 4px rgba(13,157,170,.12); }
        .password-wrap { position: relative; }
        .password-wrap input { padding-right: 66px; }
        .password-toggle { position: absolute; top: 50%; right: 9px; transform: translateY(-50%); padding: 7px; border: 0; border-radius: 7px; background: transparent; color: #60707e; font-weight: 750; cursor: pointer; }
        .submit { width: 100%; min-height: 52px; border: 0; border-radius: 11px; background: linear-gradient(135deg, #0a2235, #123a53); color: #fff; font: inherit; font-weight: 750; cursor: pointer; box-shadow: 0 12px 24px rgba(10,34,53,.2); }
        .security { margin: 19px 0 0; color: #7b8791; font-size: 11px; text-align: center; }
        @media (max-width: 850px) { .login-shell { grid-template-columns: 1fr; max-width: 460px; } .brand { text-align: center; } .brand-mark { justify-content: center; } .brand h1 { margin: 28px 0 12px; font-size: 38px; } .brand p { display: none; } }
        @media (max-width: 480px) { body { padding: 12px; } .login-card { padding: 29px 22px; } }
    </style>
</head>
<body>
<main class="login-shell">
    <section class="brand" aria-label="<?= htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8') ?> introduction">
        <div class="brand-mark"><span class="brand-icon" aria-hidden="true">&#9992;</span><span><?= htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8') ?></span></div>
        <h1>Every journey, managed in one place.</h1>
        <p>Keep enquiries, customers, bookings and daily follow-ups organised in one simple CRM workspace.</p>
    </section>
    <section class="login-card" aria-labelledby="login-title">
        <p class="eyebrow">Secure workspace</p>
        <h2 id="login-title">Welcome back</h2>
        <p class="intro">Sign in with your work account to continue.</p>
        <?php if ($message !== ''): ?><div class="alert" role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
        <form method="post">
            <div class="field">
                <label for="email">Email or Staff ID</label>
                <input id="email" type="text" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" placeholder="name@company.com or Staff ID" autocomplete="username" required autofocus>
            </div>
            <div class="field">
                <div class="label-row"><label for="password">Password</label><a href="forgot_password.php">Forgot password?</a></div>
                <div class="password-wrap">
                    <input id="password" type="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                    <button id="togglePassword" class="password-toggle" type="button" aria-label="Show password" aria-pressed="false">Show</button>
                </div>
            </div>
            <button class="submit" type="submit" name="login">Sign in to your account</button>
        </form>
        <p class="security">Protected account access</p>
    </section>
</main>
<script>
const toggle = document.getElementById('togglePassword');
const password = document.getElementById('password');
toggle.addEventListener('click', () => {
    const hidden = password.type === 'password';
    password.type = hidden ? 'text' : 'password';
    toggle.textContent = hidden ? 'Hide' : 'Show';
    toggle.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
    toggle.setAttribute('aria-pressed', String(hidden));
});
</script>
</body>
</html>

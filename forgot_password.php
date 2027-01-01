<?php
require_once __DIR__ . '/includes/session_bootstrap.php';
td_start_session();
require_once("includes/db.php");

$message = "";
$step = 1;
$email = "";
$phone = "";

if (isset($_POST["verify"])) {
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");

    $statement = mysqli_prepare($db, "SELECT id, email FROM users WHERE email = ? AND phone = ? LIMIT 1");
    mysqli_stmt_bind_param($statement, "ss", $email, $phone);
    mysqli_stmt_execute($statement);
    $result = mysqli_stmt_get_result($statement);

    if ($result && mysqli_num_rows($result) > 0) {
        $user = mysqli_fetch_assoc($result);
        $_SESSION['reset_user_id'] = $user['id'];
        $_SESSION['reset_email'] = $user['email'];
        $step = 2;
    } else {
        $message = "We couldn't match that email and phone number. Please check and try again.";
    }
}

if (isset($_POST["reset"])) {
    if (!isset($_SESSION['reset_user_id'])) {
        $message = "Your verification session expired. Please start again.";
    } else {
        $new_password = $_POST["new_password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        if (strlen($new_password) < 6) {
            $message = "Password must be at least 6 characters.";
            $step = 2;
        } elseif ($new_password !== $confirm_password) {
            $message = "Passwords do not match. Please try again.";
            $step = 2;
        } else {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $user_id = (int) $_SESSION['reset_user_id'];
            $statement = mysqli_prepare($db, "UPDATE users SET password = ? WHERE id = ?");
            mysqli_stmt_bind_param($statement, "si", $hashed, $user_id);
            mysqli_stmt_execute($statement);

            unset($_SESSION['reset_user_id'], $_SESSION['reset_email']);
            header("Location: login.php?reset=success");
            exit;
        }
    }
}

if ($step === 1 && isset($_SESSION['reset_user_id']) && !isset($_POST["verify"])) {
    $step = 2;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#071b2d">
<title>Reset Password | <?= htmlspecialchars(COMPANY_NAME) ?></title>
<style>
  :root { --navy-950:#061522; --navy-900:#0a2235; --navy-800:#123a53; --teal-600:#087f8c; --teal-500:#0d9daa; --slate-900:#17212b; --slate-600:#5f6b76; --slate-400:#98a2ad; --line:#dce3e8; --danger-bg:#fff1f1; --danger-border:#f3c8c8; --danger-text:#a02f2f; }
  * { box-sizing:border-box; }
  html, body, * { caret-color: transparent; }
  input, textarea, select, [contenteditable]:not([contenteditable="false"]), [contenteditable]:not([contenteditable="false"]) * { caret-color: auto; }
  html, body { min-height:100%; margin:0; }
  body { min-height:100vh; font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; color:var(--slate-900); background:linear-gradient(90deg,rgba(4,18,30,.82) 0%,rgba(4,22,35,.54) 48%,rgba(4,18,30,.42) 100%),url("assets/images/login-travel-bg.png") center/cover no-repeat fixed; }
  .reset-page { min-height:100vh; display:grid; grid-template-columns:minmax(0,1fr) minmax(390px,500px); gap:clamp(32px,6vw,96px); align-items:center; width:min(1240px,calc(100% - 64px)); margin:0 auto; padding:48px 0; }
  .brand-content { max-width:610px; color:#fff; text-shadow:0 2px 20px rgba(0,0,0,.18); }
  .brand { display:inline-flex; align-items:center; gap:12px; margin-bottom:clamp(52px,12vh,120px); font-size:16px; font-weight:750; }
  .brand-icon { width:42px; height:42px; display:grid; place-items:center; border:1px solid rgba(255,255,255,.3); border-radius:13px; background:rgba(255,255,255,.12); backdrop-filter:blur(10px); font-size:19px; }
  .brand-kicker { display:inline-flex; align-items:center; gap:9px; margin:0 0 18px; color:rgba(255,255,255,.78); font-size:12px; font-weight:700; letter-spacing:.13em; text-transform:uppercase; }
  .brand-kicker::before { content:""; width:28px; height:2px; border-radius:99px; background:#4dd4dd; }
  .brand-content h1 { max-width:580px; margin:0; font-size:clamp(40px,5vw,66px); line-height:1.05; letter-spacing:-.055em; font-weight:750; }
  .brand-description { max-width:520px; margin:24px 0 0; color:rgba(255,255,255,.76); font-size:clamp(15px,1.4vw,18px); line-height:1.7; }
  .steps { display:flex; flex-wrap:wrap; gap:10px; margin-top:34px; }
  .step { padding:8px 12px; border:1px solid rgba(255,255,255,.18); border-radius:99px; background:rgba(6,21,34,.24); color:rgba(255,255,255,.6); font-size:12px; font-weight:650; backdrop-filter:blur(8px); }
  .step.active { border-color:rgba(77,212,221,.65); background:rgba(13,157,170,.25); color:#fff; }
  .reset-card { width:100%; padding:clamp(32px,4vw,48px); border:1px solid rgba(255,255,255,.7); border-radius:24px; background:rgba(255,255,255,.97); box-shadow:0 30px 80px rgba(2,17,29,.32); backdrop-filter:blur(18px); }
  .card-label { margin:0 0 10px; color:var(--teal-600); font-size:11px; font-weight:800; letter-spacing:.13em; text-transform:uppercase; }
  .reset-card h2 { margin:0; color:var(--navy-950); font-size:clamp(27px,3vw,34px); line-height:1.15; letter-spacing:-.035em; }
  .card-intro { margin:10px 0 30px; color:var(--slate-600); font-size:14px; line-height:1.6; }
  .alert { margin:0 0 22px; padding:12px 14px; border:1px solid var(--danger-border); border-radius:10px; background:var(--danger-bg); color:var(--danger-text); font-size:13px; font-weight:650; line-height:1.45; }
  .field { margin-bottom:19px; }
  .field label { display:block; margin-bottom:8px; color:#344250; font-size:13px; font-weight:700; }
  .field input { width:100%; min-height:50px; padding:0 15px; border:1px solid var(--line); border-radius:11px; outline:none; background:#fff; color:var(--slate-900); font:inherit; font-size:14px; transition:border-color .18s ease,box-shadow .18s ease; }
  .field input::placeholder { color:var(--slate-400); }
  .field input:focus { border-color:var(--teal-500); box-shadow:0 0 0 4px rgba(13,157,170,.12); }
  .password-wrap { position:relative; }
  .password-wrap input { padding-right:64px; }
  .password-toggle { position:absolute; top:50%; right:10px; min-width:44px; padding:7px 6px; transform:translateY(-50%); border:0; border-radius:7px; background:transparent; color:var(--slate-600); font:inherit; font-size:11px; font-weight:750; cursor:pointer; }
  .password-toggle:hover,.password-toggle:focus-visible { background:#edf4f5; color:var(--navy-900); outline:none; }
  .submit-button { width:100%; min-height:52px; display:flex; align-items:center; justify-content:center; gap:10px; margin-top:7px; border:0; border-radius:11px; background:linear-gradient(135deg,var(--navy-900),var(--navy-800)); color:#fff; font:inherit; font-size:14px; font-weight:750; cursor:pointer; box-shadow:0 12px 24px rgba(10,34,53,.2); transition:transform .18s ease,box-shadow .18s ease; }
  .submit-button span { font-size:18px; transition:transform .18s ease; }
  .submit-button:hover { transform:translateY(-1px); box-shadow:0 16px 30px rgba(10,34,53,.26); }
  .submit-button:hover span { transform:translateX(3px); }
  .back-link { display:block; margin-top:20px; color:var(--teal-600); font-size:12px; font-weight:700; text-align:center; text-decoration:none; }
  .back-link:hover { text-decoration:underline; text-underline-offset:3px; }
  @media (max-width:900px) { body{background-position:42% center}.reset-page{grid-template-columns:1fr;width:min(500px,calc(100% - 36px));gap:28px;padding:28px 0}.brand-content{text-align:center}.brand{justify-content:center;margin-bottom:34px}.brand-kicker{justify-content:center}.brand-content h1{font-size:clamp(34px,9vw,48px)}.brand-description{margin:16px auto 0}.steps{justify-content:center;margin-top:22px} }
  @media (max-width:520px) { body{background-attachment:scroll}.reset-page{width:min(100% - 24px,440px);padding:20px 0}.brand{margin-bottom:22px}.brand-description{display:none}.reset-card{padding:28px 22px;border-radius:19px} }
  @media (prefers-reduced-motion:reduce) { *,*::before,*::after{transition:none!important} }
</style>
</head>
<body>
<main class="reset-page">
  <section class="brand-content" aria-label="<?= htmlspecialchars(COMPANY_NAME) ?> password recovery">
    <div class="brand"><span class="brand-icon" aria-hidden="true">&#9992;</span><span><?= htmlspecialchars(COMPANY_NAME) ?></span></div>
    <p class="brand-kicker">Secure account recovery</p>
    <h1>Let&rsquo;s get you back on course.</h1>
    <p class="brand-description">Verify your account details, choose a new password, and return to your travel workspace.</p>
    <div class="steps" aria-label="Password reset progress">
      <span class="step <?= $step === 1 ? 'active' : '' ?>">1. Verify identity</span>
      <span class="step <?= $step === 2 ? 'active' : '' ?>">2. New password</span>
    </div>
  </section>

  <section class="reset-card" aria-labelledby="reset-title">
    <?php if ($step === 1): ?>
      <p class="card-label">Step 1 of 2</p>
      <h2 id="reset-title">Forgot your password?</h2>
      <p class="card-intro">Enter the email and phone number linked to your account.</p>
      <?php if ($message): ?><div class="alert" role="alert" aria-live="polite"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
      <form method="POST">
        <div class="field"><label for="email">Email address</label><input type="email" id="email" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" placeholder="name@company.com" required autocomplete="email" autofocus></div>
        <div class="field"><label for="phone">Phone number</label><input type="tel" id="phone" name="phone" value="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>" placeholder="Enter your registered phone number" required autocomplete="tel"></div>
        <button type="submit" name="verify" class="submit-button">Verify and continue <span aria-hidden="true">&rarr;</span></button>
      </form>
      <a href="login.php" class="back-link">&larr; Back to sign in</a>
    <?php else: ?>
      <p class="card-label">Step 2 of 2</p>
      <h2 id="reset-title">Create a new password</h2>
      <p class="card-intro">Account verified for <strong><?= htmlspecialchars($_SESSION['reset_email'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>. Use at least 6 characters.</p>
      <?php if ($message): ?><div class="alert" role="alert" aria-live="polite"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
      <form method="POST">
        <div class="field"><label for="new_password">New password</label><div class="password-wrap"><input type="password" id="new_password" name="new_password" placeholder="Enter your new password" required minlength="6" autocomplete="new-password"><button type="button" class="password-toggle" data-target="new_password" aria-label="Show password" aria-pressed="false">Show</button></div></div>
        <div class="field"><label for="confirm_password">Confirm new password</label><div class="password-wrap"><input type="password" id="confirm_password" name="confirm_password" placeholder="Enter the password again" required minlength="6" autocomplete="new-password"><button type="button" class="password-toggle" data-target="confirm_password" aria-label="Show password" aria-pressed="false">Show</button></div></div>
        <button type="submit" name="reset" class="submit-button">Update password <span aria-hidden="true">&rarr;</span></button>
      </form>
      <a href="forgot_password.php" class="back-link">&larr; Start over</a>
    <?php endif; ?>
  </section>
</main>
<script>
  document.querySelectorAll('.password-toggle').forEach((toggle) => {
    toggle.addEventListener('click', () => {
      const input = document.getElementById(toggle.dataset.target);
      const isHidden = input.type === 'password';
      input.type = isHidden ? 'text' : 'password';
      toggle.textContent = isHidden ? 'Hide' : 'Show';
      toggle.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
      toggle.setAttribute('aria-pressed', String(isHidden));
    });
  });
</script>
</body>
</html>

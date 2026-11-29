<?php
/**
 * Arusha Dream Football Centre - Applicant Sign In
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
send_applicant_security_headers();

if (current_applicant()) {
    header('Location: dashboard.php');
    exit;
}

$flash = get_applicant_flash();
$error = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_applicant_csrf('login.php');

    $emailValue = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password   = (string) ($_POST['password'] ?? '');
    $captcha    = adfc_verify_recaptcha_v3((string) ($_POST['recaptcha_token'] ?? ''), 'applicant_login');

    if (!$captcha['ok']) {
        $error = $captcha['error'];
    } elseif (!filter_var($emailValue, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Please enter a valid email address and your password.';
    } else {
        $lockout = applicant_login_lockout_seconds($emailValue);
        if ($lockout > 0) {
            $mins = (int) ceil($lockout / 60);
            $error = 'Too many failed sign-in attempts. Please wait ' . $mins . ' minute(s) and try again.';
        } else {
            try {
                $pdo  = getDB();
                purge_expired_rejected_applicants($pdo);
                $stmt = $pdo->prepare('SELECT * FROM applicant_accounts WHERE LOWER(TRIM(email)) = :email LIMIT 1');
                $stmt->execute([':email' => $emailValue]);
                $acc = $stmt->fetch();

                if ($acc && (int) $acc['is_active'] === 1 && password_verify($password, $acc['password_hash'])) {
                    applicant_login_clear_failures($emailValue);
                    session_regenerate_id(true);
                    rotate_applicant_csrf();
                    $_SESSION['adfc_applicant'] = [
                        'id'        => (int) $acc['id'],
                        'full_name' => $acc['full_name'],
                        'email'     => $acc['email'],
                        'phone'     => $acc['phone'],
                    ];
                    $pdo->prepare('UPDATE applicant_accounts SET last_login = NOW() WHERE id = :id')->execute([':id' => $acc['id']]);
                    set_applicant_flash('success', 'Welcome back, ' . $acc['full_name'] . '!');
                    header('Location: dashboard.php');
                    exit;
                }

                applicant_login_record_failure($emailValue);
                $error = 'Incorrect email address or password.';
            } catch (Throwable $e) {
                $error = 'Sign-in service is temporarily unavailable. Please try again shortly.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In — Arusha Dream Football Centre</title>
  <link rel="shortcut icon" href="../../images/logo.png" type="image/x-icon">
  <link rel="stylesheet" href="../../css/font-awesome.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" media="print" onload="this.media='all'">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100vh;
      font-family: 'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
      background: linear-gradient(135deg, #0b1220 0%, #0f172a 55%, #14532d 100%);
      color: #0f172a;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 16px;
    }
    .auth-card {
      width: 100%;
      max-width: 420px;
      background: #ffffff;
      border-radius: 12px;
      border-top: 4px solid #16a34a;
      padding: 32px 30px 26px;
      box-shadow: 0 22px 55px rgba(0, 0, 0, 0.35);
    }
    .card-brand {
      text-align: center;
      margin-bottom: 22px;
    }
    .card-brand img {
      width: 64px;
      height: 64px;
      object-fit: contain;
      display: block;
      margin: 0 auto 10px;
    }
    .card-brand h1 {
      margin: 0;
      font-size: 21px;
      font-weight: 800;
      color: #0f172a;
    }
    .card-brand p {
      margin: 4px 0 0;
      font-size: 12.5px;
      color: #64748b;
    }
    .alert {
      padding: 10px 12px;
      border-radius: 8px;
      font-size: 13px;
      margin-bottom: 15px;
      display: flex;
      align-items: center;
      gap: 8px;
      line-height: 1.4;
    }
    .alert-danger { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
    .alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
    .alert-warning { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
    .form-group { margin-bottom: 15px; }
    .form-group label {
      display: block;
      font-size: 12.5px;
      font-weight: 700;
      color: #334155;
      margin-bottom: 5px;
    }
    .input-wrap { position: relative; }
    .form-control {
      width: 100%;
      height: 43px;
      padding: 9px 13px;
      border: 1.5px solid #cbd5e1;
      border-radius: 8px;
      font-size: 14px;
      font-family: inherit;
      color: #0f172a;
      background: #ffffff;
      transition: border-color 0.2s, box-shadow 0.2s;
    }
    .form-control:focus {
      outline: none;
      border-color: #16a34a;
      box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.14);
    }
    .toggle-pw {
      position: absolute;
      right: 8px;
      top: 50%;
      transform: translateY(-50%);
      background: transparent;
      border: none;
      color: #64748b;
      cursor: pointer;
      padding: 6px;
      font-size: 14px;
    }
    .toggle-pw:hover { color: #0f172a; }
    .btn-submit {
      width: 100%;
      height: 45px;
      border: none;
      border-radius: 8px;
      background: #16a34a;
      color: #ffffff;
      font-size: 14px;
      font-weight: 700;
      font-family: inherit;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      transition: background 0.2s;
      margin-top: 4px;
    }
    .btn-submit:hover { background: #15803d; }
    .card-footer {
      margin-top: 20px;
      padding-top: 16px;
      border-top: 1px solid #e2e8f0;
      text-align: center;
      font-size: 13px;
      color: #475569;
    }
    .card-footer a {
      color: #16a34a;
      font-weight: 700;
      text-decoration: none;
    }
    .card-footer a:hover { text-decoration: underline; }
    .back-link {
      display: inline-block;
      margin-top: 10px;
      font-size: 12.5px;
      color: #64748b !important;
      font-weight: 500 !important;
    }
    .back-link:hover { color: #0f172a !important; }
  </style>
</head>
<body>
  <div class="auth-card">
    <div class="card-brand">
      <img src="../../images/logo.png" alt="Arusha Dream Football Centre">
      <h1>Sign In</h1>
      <p>Arusha Dream Football Centre</p>
    </div>

    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>">
        <i class="fa fa-info-circle"></i>
        <span><?= e($flash['message']) ?></span>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert alert-danger">
        <i class="fa fa-exclamation-circle"></i>
        <span><?= e($error) ?></span>
      </div>
    <?php endif; ?>

    <form method="post" autocomplete="on" novalidate data-recaptcha-action="applicant_login">
      <?= csrf_field() ?>
      <?= recaptcha_field() ?>
      <div class="form-group">
        <label for="email">Email Address</label>
        <input type="email" id="email" name="email" class="form-control" required autofocus
               autocomplete="email" placeholder="you@example.com" value="<?= e($emailValue) ?>">
      </div>

      <div class="form-group">
        <label for="password">Password</label>
        <div class="input-wrap">
          <input type="password" id="password" name="password" class="form-control" required
                 autocomplete="current-password" placeholder="Enter your password" style="padding-right:40px;">
          <button type="button" class="toggle-pw" aria-label="Show password" data-toggle-target="password">
            <i class="fa fa-eye"></i>
          </button>
        </div>
      </div>

      <button type="submit" class="btn-submit">
        <i class="fa fa-sign-in"></i> Sign In
      </button>
    </form>

    <div class="card-footer">
      <div>Don't have an account? <a href="register.php">Create Account &amp; Apply</a></div>
      <a href="../../index.html" class="back-link"><i class="fa fa-arrow-left"></i> Back to Website</a>
    </div>
  </div>

  <script>
    document.querySelectorAll('[data-toggle-target]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var inp = document.getElementById(btn.getAttribute('data-toggle-target'));
        if (!inp) return;
        var isPwd = inp.type === 'password';
        inp.type = isPwd ? 'text' : 'password';
        btn.innerHTML = isPwd ? '<i class="fa fa-eye-slash"></i>' : '<i class="fa fa-eye"></i>';
      });
    });
  </script>
  <?php render_recaptcha_v3_scripts(); ?>
</body>
</html>

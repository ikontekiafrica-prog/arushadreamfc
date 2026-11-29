<?php
/**
 * Arusha Dream Football Centre - Create Applicant Account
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
$form  = [
    'first_name'  => '',
    'middle_name' => '',
    'last_name'   => '',
    'email'       => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_applicant_csrf('register.php');

    if (trim((string) ($_POST['website_url'] ?? '')) !== '') {
        http_response_code(400);
        exit('Invalid request.');
    }

    $form['first_name']  = adfc_upper((string) ($_POST['first_name'] ?? ''));
    $form['middle_name'] = adfc_upper((string) ($_POST['middle_name'] ?? ''));
    $form['last_name']   = adfc_upper((string) ($_POST['last_name'] ?? ''));
    $form['email']       = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password            = (string) ($_POST['password'] ?? '');
    $confirm             = (string) ($_POST['confirm_password'] ?? '');

    $fullName = adfc_join_name($form['first_name'], $form['middle_name'], $form['last_name']);
    $pwError  = applicant_validate_password($password);
    $captcha  = adfc_verify_recaptcha_v3((string) ($_POST['recaptcha_token'] ?? ''), 'applicant_register');

    if (!$captcha['ok']) {
        $error = $captcha['error'];
    } elseif ($form['first_name'] === '' || $form['last_name'] === '') {
        $error = 'Please enter both your First Name and Last Name.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($pwError !== null) {
        $error = $pwError;
    } elseif ($password !== $confirm) {
        $error = 'Password and confirmation password do not match.';
    } else {
        try {
            $pdo = getDB();
            ensure_applicant_name_columns($pdo);
            purge_expired_rejected_applicants($pdo);

            $nameCheck = $pdo->prepare('SELECT id FROM applicant_accounts WHERE UPPER(TRIM(full_name)) = :name LIMIT 1');
            $nameCheck->execute([':name' => $fullName]);

            if (adfc_email_exists($pdo, $form['email'])) {
                $error = 'An account with this email already exists. Each email can only be used for one account. Please sign in instead.';
            } elseif ($nameCheck->fetch()) {
                $error = 'An account under this full name already exists. One person cannot create multiple accounts. Please sign in instead.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO applicant_accounts (first_name, middle_name, last_name, full_name, email, phone, password_hash, is_active, last_login)
                     VALUES (:fn, :mn, :ln, :name, :email, "", :hash, 1, NOW())'
                );
                $stmt->execute([
                    ':fn'    => mb_substr($form['first_name'], 0, 60),
                    ':mn'    => mb_substr($form['middle_name'], 0, 60),
                    ':ln'    => mb_substr($form['last_name'], 0, 60),
                    ':name'  => mb_substr($fullName, 0, 140),
                    ':email' => mb_substr($form['email'], 0, 160),
                    ':hash'  => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newId = (int) $pdo->lastInsertId();

                session_regenerate_id(true);
                rotate_applicant_csrf();
                $_SESSION['adfc_applicant'] = [
                    'id'          => $newId,
                    'first_name'  => $form['first_name'],
                    'middle_name' => $form['middle_name'],
                    'last_name'   => $form['last_name'],
                    'full_name'   => $fullName,
                    'email'       => $form['email'],
                    'phone'       => '',
                ];

                set_applicant_flash('success', 'Account created! Complete your player enrollment application below.');
                header('Location: apply.php');
                exit;
            }
        } catch (Throwable $e) {
            $error = 'We could not create your account right now. Please try again shortly.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Create Account — Arusha Dream Football Centre</title>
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
      max-width: 500px;
      background: #ffffff;
      border-radius: 12px;
      border-top: 4px solid #16a34a;
      padding: 30px 30px 24px;
      box-shadow: 0 22px 55px rgba(0, 0, 0, 0.35);
    }
    .card-brand { text-align: center; margin-bottom: 20px; }
    .card-brand img { width: 62px; height: 62px; object-fit: contain; display: block; margin: 0 auto 10px; }
    .card-brand h1 { margin: 0; font-size: 21px; font-weight: 800; color: #0f172a; }
    .card-brand p { margin: 4px 0 0; font-size: 12.5px; color: #64748b; }
    .alert {
      padding: 10px 12px; border-radius: 8px; font-size: 13px; margin-bottom: 14px;
      display: flex; align-items: center; gap: 8px; line-height: 1.4;
    }
    .alert-danger { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
    .alert-warning { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
    .form-group { margin-bottom: 13px; }
    .form-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .form-row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }
    .form-group label { display: block; font-size: 12.5px; font-weight: 700; color: #334155; margin-bottom: 5px; }
    .input-wrap { position: relative; }
    .form-control {
      width: 100%; height: 42px; padding: 9px 12px;
      border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13.5px;
      font-family: inherit; color: #0f172a; background: #ffffff;
      transition: border-color 0.2s, box-shadow 0.2s;
    }
    .form-control:focus { outline: none; border-color: #16a34a; box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.14); }
    .toggle-pw {
      position: absolute; right: 6px; top: 50%; transform: translateY(-50%);
      background: transparent; border: none; color: #64748b; cursor: pointer; padding: 6px; font-size: 14px;
    }
    .toggle-pw:hover { color: #0f172a; }
    .pw-hint { font-size: 11.5px; color: #64748b; margin-top: 4px; display: flex; align-items: center; justify-content: space-between; }
    .pw-bar { height: 4px; border-radius: 4px; background: #e2e8f0; margin-top: 4px; overflow: hidden; }
    .pw-bar-fill { height: 100%; width: 0%; transition: width 0.2s, background 0.2s; }
    .hp-field { position: absolute; left: -9999px; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
    .btn-submit {
      width: 100%; height: 45px; border: none; border-radius: 8px;
      background: #16a34a; color: #ffffff; font-size: 14px; font-weight: 700;
      font-family: inherit; cursor: pointer; display: inline-flex; align-items: center;
      justify-content: center; gap: 8px; transition: background 0.2s; margin-top: 14px;
    }
    .btn-submit:hover { background: #15803d; }
    .card-footer {
      margin-top: 18px; padding-top: 15px; border-top: 1px solid #e2e8f0;
      text-align: center; font-size: 13px; color: #475569;
    }
    .card-footer a { color: #16a34a; font-weight: 700; text-decoration: none; }
    .card-footer a:hover { text-decoration: underline; }
    .back-link { display: inline-block; margin-top: 9px; font-size: 12.5px; color: #64748b !important; font-weight: 500 !important; }
    .back-link:hover { color: #0f172a !important; }
    @media (max-width: 540px) {
      .auth-card { padding: 26px 20px 22px; }
      .form-row-2, .form-row-3 { grid-template-columns: 1fr; gap: 0; }
    }
  </style>
</head>
<body>
  <div class="auth-card">
    <div class="card-brand">
      <img src="../../images/logo.png" alt="Arusha Dream Football Centre">
      <h1>Create Account</h1>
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

    <form method="post" autocomplete="on" data-recaptcha-action="applicant_register">
      <?= csrf_field() ?>
      <?= recaptcha_field() ?>
      <div class="hp-field" aria-hidden="true">
        <label for="website_url">Website</label>
        <input type="text" id="website_url" name="website_url" tabindex="-1" autocomplete="off">
      </div>

      <div class="form-row-3">
        <div class="form-group">
          <label for="first_name">First Name *</label>
          <input type="text" id="first_name" name="first_name" class="form-control" required autofocus
                 autocomplete="given-name" placeholder="FIRST" data-upper style="text-transform:uppercase;" value="<?= e($form['first_name']) ?>">
        </div>
        <div class="form-group">
          <label for="middle_name">Middle Name</label>
          <input type="text" id="middle_name" name="middle_name" class="form-control"
                 autocomplete="additional-name" placeholder="MIDDLE" data-upper style="text-transform:uppercase;" value="<?= e($form['middle_name']) ?>">
        </div>
        <div class="form-group">
          <label for="last_name">Last Name *</label>
          <input type="text" id="last_name" name="last_name" class="form-control" required
                 autocomplete="family-name" placeholder="LAST" data-upper style="text-transform:uppercase;" value="<?= e($form['last_name']) ?>">
        </div>
      </div>

      <div class="form-group">
        <label for="email">Email Address *</label>
        <input type="email" id="email" name="email" class="form-control" required
               autocomplete="email" placeholder="you@example.com" style="text-transform:lowercase;" value="<?= e($form['email']) ?>">
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label for="password">Password *</label>
          <div class="input-wrap">
            <input type="password" id="password" name="password" class="form-control" required minlength="8"
                   autocomplete="new-password" placeholder="Min 8 chars" style="padding-right:36px;">
            <button type="button" class="toggle-pw" aria-label="Show password" data-toggle-target="password">
              <i class="fa fa-eye"></i>
            </button>
          </div>
        </div>
        <div class="form-group">
          <label for="confirm_password">Confirm Password *</label>
          <div class="input-wrap">
            <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="8"
                   autocomplete="new-password" placeholder="Repeat password" style="padding-right:36px;">
            <button type="button" class="toggle-pw" aria-label="Show password" data-toggle-target="confirm_password">
              <i class="fa fa-eye"></i>
            </button>
          </div>
        </div>
      </div>

      <div class="pw-bar"><div class="pw-bar-fill" id="pw-bar-fill"></div></div>
      <div class="pw-hint">
        <span>8+ characters with a letter and a number</span>
        <strong id="pw-strength-label"></strong>
      </div>

      <button type="submit" class="btn-submit">
        <i class="fa fa-user-plus"></i> Create Account &amp; Apply
      </button>
    </form>

    <div class="card-footer">
      <div>Already have an account? <a href="login.php">Sign In</a></div>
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

    document.querySelectorAll('[data-upper]').forEach(function (inp) {
      inp.addEventListener('blur', function () {
        inp.value = inp.value.toUpperCase();
      });
    });

    var pwInput = document.getElementById('password');
    var barFill = document.getElementById('pw-bar-fill');
    var pwLabel = document.getElementById('pw-strength-label');
    if (pwInput && barFill && pwLabel) {
      pwInput.addEventListener('input', function () {
        var v = pwInput.value;
        var score = 0;
        if (v.length >= 8) score++;
        if (/[A-Za-z]/.test(v) && /[0-9]/.test(v)) score++;
        if (v.length >= 12 || /[^A-Za-z0-9]/.test(v)) score++;
        if (!v) {
          barFill.style.width = '0%';
          pwLabel.textContent = '';
        } else if (score <= 1) {
          barFill.style.width = '33%';
          barFill.style.background = '#dc2626';
          pwLabel.style.color = '#dc2626';
          pwLabel.textContent = 'Weak';
        } else if (score === 2) {
          barFill.style.width = '68%';
          barFill.style.background = '#d97706';
          pwLabel.style.color = '#d97706';
          pwLabel.textContent = 'Good';
        } else {
          barFill.style.width = '100%';
          barFill.style.background = '#16a34a';
          pwLabel.style.color = '#16a34a';
          pwLabel.textContent = 'Strong';
        }
      });
    }
  </script>
  <?php render_recaptcha_v3_scripts(); ?>
</body>
</html>

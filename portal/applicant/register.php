<?php
/**
 * Arusha Dream Football Centre - Create Applicant Account (Email & Password)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (current_applicant()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['from_join_page'])) {
        verify_applicant_csrf('register.php');
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter your full name and a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm) {
        $error = 'Password and confirmation do not match.';
    } else {
        try {
            $pdo = getDB();
            $check = $pdo->prepare('SELECT id FROM applicant_accounts WHERE email = :email LIMIT 1');
            $check->execute([':email' => $email]);
            if ($check->fetch()) {
                $error = 'An account with this email already exists. Please sign in instead.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO applicant_accounts (full_name, email, phone, password_hash, is_active, last_login)
                     VALUES (:name, :email, :phone, :hash, 1, NOW())'
                );
                $stmt->execute([
                    ':name'  => mb_substr($fullName, 0, 140),
                    ':email' => mb_substr($email, 0, 160),
                    ':phone' => mb_substr($phone, 0, 60),
                    ':hash'  => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newId = (int) $pdo->lastInsertId();

                session_regenerate_id(true);
                $_SESSION['adfc_applicant'] = [
                    'id'        => $newId,
                    'full_name' => $fullName,
                    'email'     => $email,
                    'phone'     => $phone,
                ];

                set_applicant_flash('success', 'Account created! Please complete your official player enrollment application.');
                header('Location: apply.php');
                exit;
            }
        } catch (Throwable $e) {
            $error = 'Could not create account right now: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Create Applicant Account — Arusha Dream Football Centre</title>
  <link rel="shortcut icon" href="../../images/logo.png" type="image/x-icon">
  <link rel="stylesheet" href="../../css/font-awesome.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/portal.css">
</head>
<body class="auth-body">
  <div class="auth-card" style="max-width:490px;">
    <div class="auth-brand">
      <img src="../../images/logo.png" alt="Arusha Dream FC">
      <div>
        <h1>Create Account</h1>
        <p>Arusha Dream FC • Player Registration Portal</p>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="full_name">Applicant or Parent Full Name *</label>
        <input type="text" id="full_name" name="full_name" class="form-control" required
               placeholder="e.g. Mary Joseph / Kelvin Juma" value="<?= e($_POST['full_name'] ?? '') ?>">
      </div>
      <div class="form-row-2">
        <div class="form-group">
          <label for="email">Email Address *</label>
          <input type="email" id="email" name="email" class="form-control" required
                 placeholder="you@example.com" value="<?= e($_POST['email'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label for="phone">Phone / WhatsApp *</label>
          <input type="text" id="phone" name="phone" class="form-control" required
                 placeholder="+255 7XX XXX XXX" value="<?= e($_POST['phone'] ?? '') ?>">
        </div>
      </div>
      <div class="form-row-2">
        <div class="form-group">
          <label for="password">Password (min 6 chars) *</label>
          <input type="password" id="password" name="password" class="form-control" required minlength="6">
        </div>
        <div class="form-group">
          <label for="confirm_password">Confirm Password *</label>
          <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="6">
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-block">
        <i class="fa fa-user-plus"></i> Create Account &amp; Continue to Application
      </button>
    </form>

    <div style="text-align:center; margin-top:18px; padding-top:16px; border-top:1px solid #e2e8f0; font-size:13px;">
      Already have an account? <a href="login.php"><strong>Sign In Here</strong></a>
    </div>
    <div style="text-align:center; margin-top:10px; font-size:12.5px; color:#64748b;">
      <a href="../../join.html"><i class="fa fa-arrow-left"></i> Back to Join Free Info</a>
    </div>
  </div>
</body>
</html>

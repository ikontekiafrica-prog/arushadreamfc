<?php
/**
 * Arusha Dream Football Centre - Applicant Login (Email & Password)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (current_applicant()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Allow direct POST from join.html or login.php; validate CSRF when originating from login.php
    if (!isset($_POST['from_join_page'])) {
        verify_applicant_csrf('login.php');
    }

    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Please enter a valid email address and your password.';
    } else {
        try {
            $pdo  = getDB();
            $stmt = $pdo->prepare('SELECT * FROM applicant_accounts WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
            $acc = $stmt->fetch();

            if ($acc && (int) $acc['is_active'] === 1 && password_verify($password, $acc['password_hash'])) {
                session_regenerate_id(true);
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
            $error = 'Incorrect email address or password.';
        } catch (Throwable $e) {
            $error = 'Database is not ready yet. Please contact the Centre administrator.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Applicant Sign In — Arusha Dream Football Centre</title>
  <link rel="shortcut icon" href="../../images/logo.png" type="image/x-icon">
  <link rel="stylesheet" href="../../css/font-awesome.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/portal.css">
</head>
<body class="auth-body">
  <div class="auth-card" style="max-width:450px;">
    <div class="auth-brand">
      <img src="../../images/logo.png" alt="Arusha Dream FC">
      <div>
        <h1>Applicant Portal</h1>
        <p>Sign in to register, view details &amp; download your PDF</p>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="email">Email Address *</label>
        <input type="email" id="email" name="email" class="form-control" required autofocus
               placeholder="parent.or.player@example.com" value="<?= e($_POST['email'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label for="password">Password *</label>
        <input type="password" id="password" name="password" class="form-control" required placeholder="Your account password">
      </div>
      <button type="submit" class="btn btn-primary btn-block">
        <i class="fa fa-sign-in"></i> Sign In to My Account
      </button>
    </form>

    <div style="text-align:center; margin-top:18px; padding-top:16px; border-top:1px solid #e2e8f0; font-size:13px;">
      New to Arusha Dream FC? <a href="register.php"><strong>Create an Applicant Account</strong></a>
    </div>
    <div style="text-align:center; margin-top:10px; font-size:12.5px; color:#64748b;">
      <a href="../../join.html"><i class="fa fa-arrow-left"></i> Back to Enrollment Page</a>
    </div>
  </div>
</body>
</html>

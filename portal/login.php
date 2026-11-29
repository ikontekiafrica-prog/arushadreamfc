<?php
/**
 * Arusha Dream Football Centre - Admin Portal Login
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (current_admin()) {
    redirect('index.php');
}

$error = '';
$dbError = '';

try {
    $pdo = getDB();
} catch (Throwable $e) {
    $pdo = null;
    $msg = $e->getMessage();
    if (stripos($msg, 'Access denied') !== false) {
        $dbError = 'Database access denied for user <code>' . e(ADFC_DB_USER) . '</code> on <code>' . e(ADFC_DB_NAME) . '</code>. Verify credentials and privileges in cPanel → Manage My Databases.<br><small style="opacity:0.85;">MySQL detail: ' . e($msg) . '</small>';
    } else {
        $dbError = 'Unable to connect to database <code>' . e(ADFC_DB_NAME) . '</code> (' . e($msg) . ').';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    verify_csrf();

    $identity = trim($_POST['identity'] ?? '');
    $password = $_POST['password'] ?? '';
    $captcha  = adfc_verify_recaptcha_v3((string) ($_POST['recaptcha_token'] ?? ''), 'admin_login');

    if (!$captcha['ok']) {
        $error = $captcha['error'];
    } elseif ($identity === '' || $password === '') {
        $error = 'Please enter both username/email and password.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'SELECT id, username, full_name, email, role, password_hash, is_active
                 FROM admin_users
                 WHERE (username = :id1 OR email = :id2)
                 LIMIT 1'
            );
            $stmt->execute([':id1' => $identity, ':id2' => $identity]);
            $user = $stmt->fetch();

            if ($user && (int) $user['is_active'] === 1 && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['adfc_admin'] = [
                    'id'        => (int) $user['id'],
                    'username'  => $user['username'],
                    'full_name' => $user['full_name'],
                    'email'     => $user['email'],
                    'role'      => $user['role'],
                ];

                $upd = $pdo->prepare('UPDATE admin_users SET last_login = NOW() WHERE id = :id');
                $upd->execute([':id' => $user['id']]);

                set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
                redirect('index.php');
            } else {
                $error = 'Invalid credentials or account disabled.';
            }
        } catch (Throwable $e) {
            $error = 'Database error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0f172a">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="ADFC Portal">
  <title>Admin Login — Arusha Dream Football Centre</title>
  <link rel="manifest" href="manifest.json">
  <link rel="shortcut icon" href="../images/logo.png" type="image/x-icon">
  <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
  <link rel="stylesheet" href="../css/font-awesome.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" media="print" onload="this.media='all'"><noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"></noscript>
  <link rel="stylesheet" href="assets/portal.css?v=2.3">
</head>
<body class="auth-body">
  <div class="auth-card">
    <div class="auth-brand">
      <img src="../images/logo.png" alt="Arusha Dream FC">
      <div>
        <h1>ADFC Admin Portal</h1>
        <p>Arusha Dream Football Centre • Content &amp; Data Manager</p>
      </div>
    </div>

    <?php if ($dbError !== ''): ?>
      <div class="alert alert-danger">
        <span><?= $dbError ?></span>
      </div>
    <?php else: ?>
      <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" autocomplete="on" data-recaptcha-action="admin_login">
        <?= csrf_field() ?>
        <?= recaptcha_field() ?>
        <div class="form-group">
          <label for="identity">Username or Email</label>
          <input type="text" id="identity" name="identity" class="form-control" placeholder="admin or info@arushadreamfc.com" required autofocus
                 value="<?= e($_POST['identity'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-sign-in"></i> Sign In to Portal
        </button>
      </form>
    <?php endif; ?>

    <div style="text-align:center; margin-top:16px; font-size:12.5px; color:#64748b;">
      <a href="/"><i class="fa fa-arrow-left"></i> Back to Arusha Dream FC Website</a>
    </div>
  </div>
  <script src="assets/portal.js?v=2.3"></script>
  <?php render_recaptcha_v3_scripts(); ?>
</body>
</html>

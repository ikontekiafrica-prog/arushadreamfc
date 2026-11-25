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
$needsInstall = false;

try {
    $pdo = getDB();
    $adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    if ($adminCount === 0) {
        $needsInstall = true;
    }
} catch (Throwable $e) {
    $needsInstall = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$needsInstall) {
    verify_csrf();

    $identity = trim($_POST['identity'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($identity === '' || $password === '') {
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
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin Login — Arusha Dream Football Centre</title>
  <link rel="shortcut icon" href="../images/logo.png" type="image/x-icon">
  <link rel="stylesheet" href="../css/font-awesome.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/portal.css">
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

    <?php if ($needsInstall): ?>
      <div class="alert alert-warning">
        <span>The MySQL database has not been initialized yet. Run the one-click installer first.</span>
      </div>
      <a href="install.php" class="btn btn-primary btn-block">Open Portal Installer</a>
    <?php else: ?>
      <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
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

    <div style="text-align:center; margin-top:18px; font-size:12.5px; color:#64748b;">
      <a href="../index.html"><i class="fa fa-arrow-left"></i> Back to Arusha Dream FC Website</a>
    </div>
  </div>
</body>
</html>

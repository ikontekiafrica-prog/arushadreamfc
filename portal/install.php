<?php
/**
 * Arusha Dream Football Centre - One-Click Portal Installer
 *
 * Creates the MySQL database, imports arushadreamfc.sql + seed data, and sets up
 * the initial Super Admin account. Automatically locks once an admin exists.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$errors = [];
$success = '';
$alreadyInstalled = false;

// Check if database and at least one admin already exist
try {
    $pdoCheck = getDB();
    $count = (int) $pdoCheck->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    if ($count > 0) {
        $alreadyInstalled = true;
    }
} catch (Throwable $e) {
    // Database or table not created yet — installer can proceed
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyInstalled) {
    $username = trim($_POST['username'] ?? 'admin');
    $fullName = trim($_POST['full_name'] ?? 'Eng. Matokeo Owden');
    $email    = trim($_POST['email'] ?? 'info@arushadreamfc.com');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if ($username === '' || !preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
        $errors[] = 'Username must be 3-50 characters (letters, numbers, dots, dashes, underscores).';
    }
    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    } elseif ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        try {
            $serverPdo = getServerDB();
            $schemaFile = __DIR__ . '/database/arushadreamfc.sql';
            if (!is_file($schemaFile)) {
                throw new RuntimeException('Schema file not found at portal/database/arushadreamfc.sql');
            }

            $sql = file_get_contents($schemaFile);
            if ($sql === false) {
                throw new RuntimeException('Unable to read arushadreamfc.sql');
            }

            // Replace default DB name if user configured a custom ADFC_DB_NAME
            if (ADFC_DB_NAME !== 'arushadreamfc') {
                $sql = str_replace('`arushadreamfc`', '`' . str_replace('`', '', ADFC_DB_NAME) . '`', $sql);
            }

            // Execute SQL statements cleanly
            $serverPdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
            $serverPdo->exec($sql);

            // Insert initial Super Admin user
            $pdo = getDB();
            $stmt = $pdo->prepare(
                'INSERT INTO admin_users (username, full_name, email, role, password_hash, is_active)
                 VALUES (:username, :full_name, :email, "super_admin", :password_hash, 1)'
            );
            $stmt->execute([
                ':username'      => $username,
                ':full_name'     => $fullName,
                ':email'         => $email,
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);

            // Ensure uploads directory exists
            if (!is_dir(ADFC_UPLOAD_DIR)) {
                @mkdir(ADFC_UPLOAD_DIR, 0755, true);
            }

            $alreadyInstalled = true;
            $success = 'Database, tables, seed content, and your Super Admin account were created successfully!';
        } catch (Throwable $e) {
            $errors[] = 'Installation failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Portal Setup - Arusha Dream FC</title>
  <link rel="shortcut icon" href="../images/logo.png" type="image/x-icon">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/portal.css">
</head>
<body class="auth-body">
  <div class="auth-card" style="max-width: 520px;">
    <div class="auth-brand">
      <img src="../images/logo.png" alt="Arusha Dream FC">
      <div>
        <h1>Portal Installer</h1>
        <p>Arusha Dream Football Centre • PHP + MySQL Setup</p>
      </div>
    </div>

    <div class="info-box" style="margin-bottom: 18px;">
      <strong>Database Target:</strong>
      <code><?= htmlspecialchars(ADFC_DB_HOST . ':' . ADFC_DB_PORT . ' / ' . ADFC_DB_NAME, ENT_QUOTES, 'UTF-8') ?></code>
      (User: <code><?= htmlspecialchars(ADFC_DB_USER, ENT_QUOTES, 'UTF-8') ?></code>)
    </div>

    <?php if ($errors): ?>
      <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?>
          <div><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="alert alert-success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($alreadyInstalled): ?>
      <div class="alert alert-info">
        The portal database is initialized and an admin account already exists. For security, re-installation is locked.
      </div>
      <div style="display:flex; gap:10px; margin-top:16px;">
        <a href="login.php" class="btn btn-primary" style="flex:1; text-align:center;">Go to Admin Login</a>
        <a href="../index.html" class="btn btn-outline">View Website</a>
      </div>
    <?php else: ?>
      <form method="post" autocomplete="off">
        <div class="form-group">
          <label for="full_name">Admin Full Name</label>
          <input type="text" id="full_name" name="full_name" class="form-control" required
                 value="<?= htmlspecialchars($_POST['full_name'] ?? 'Eng. Matokeo Owden', ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label for="username">Admin Username</label>
            <input type="text" id="username" name="username" class="form-control" required
                   value="<?= htmlspecialchars($_POST['username'] ?? 'admin', ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <div class="form-group">
            <label for="email">Admin Email</label>
            <input type="email" id="email" name="email" class="form-control" required
                   value="<?= htmlspecialchars($_POST['email'] ?? 'info@arushadreamfc.com', ENT_QUOTES, 'UTF-8') ?>">
          </div>
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label for="password">Password (min 8 chars)</label>
            <input type="password" id="password" name="password" class="form-control" required minlength="8">
          </div>
          <div class="form-group">
            <label for="confirm_password">Confirm Password</label>
            <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="8">
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Create Database &amp; Super Admin</button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>

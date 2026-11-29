<?php
/**
 * Arusha Dream Football Centre - Site Settings & Admin Account Management
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$admin = require_auth();
$pdo   = getDB();

$settingFields = [
    'site_title'             => 'Site Name',
    'site_motto'             => 'Centre Motto',
    'enrolled_players_count' => 'Enrolled Players Stat (e.g. 65+)',
    'age_categories_count'   => 'Age Categories Stat (e.g. 8)',
    'primary_phone'          => 'Primary Phone (CEO / Manager)',
    'secondary_phone'        => 'Secondary Phone (President)',
    'whatsapp_number'        => 'WhatsApp Number (digits only, e.g. 255752553876)',
    'primary_email'          => 'Primary Email',
    'address'                => 'Centre Physical Address',
    'next_match_title'       => 'Next Featured Match Title',
    'next_match_venue'       => 'Next Featured Match Venue',
    'next_match_datetime'    => 'Next Featured Match Date/Time (YYYY-MM-DD HH:MM:SS)',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_settings') {
            $stmt = $pdo->prepare(
                'INSERT INTO site_settings (setting_key, setting_value)
                 VALUES (:k, :v)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
            );
            foreach (array_keys($settingFields) as $key) {
                $val = trim($_POST['settings'][$key] ?? '');
                $stmt->execute([':k' => $key, ':v' => $val]);
            }
            set_flash('success', 'Global site settings saved.');
            redirect('settings.php');
        }

        if ($action === 'change_password') {
            $current = $_POST['current_password'] ?? '';
            $newPass = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';

            if (strlen($newPass) < 8) {
                throw new RuntimeException('New password must be at least 8 characters.');
            }
            if ($newPass !== $confirm) {
                throw new RuntimeException('New password and confirmation do not match.');
            }

            $stmt = $pdo->prepare('SELECT password_hash FROM admin_users WHERE id = :id');
            $stmt->execute([':id' => $admin['id']]);
            $hash = (string) $stmt->fetchColumn();

            if (!password_verify($current, $hash)) {
                throw new RuntimeException('Current password is incorrect.');
            }

            $upd = $pdo->prepare('UPDATE admin_users SET password_hash = :hash WHERE id = :id');
            $upd->execute([':hash' => password_hash($newPass, PASSWORD_DEFAULT), ':id' => $admin['id']]);
            set_flash('success', 'Your admin password has been updated.');
            redirect('settings.php');
        }

        if ($action === 'add_admin') {
            if (($admin['role'] ?? '') !== 'super_admin') {
                throw new RuntimeException('Only Super Admins can create new admin users.');
            }
            $uName = trim($_POST['username'] ?? '');
            $fName = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $role  = $_POST['role'] ?? 'editor';
            $pass  = $_POST['password'] ?? '';

            if (!in_array($role, ['super_admin', 'editor', 'coach'], true)) {
                $role = 'editor';
            }
            if ($uName === '' || $fName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
                throw new RuntimeException('Provide a valid username, full name, email, and 8+ character password.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO admin_users (username, full_name, email, role, password_hash, is_active)
                 VALUES (:u, :f, :e, :r, :p, 1)'
            );
            $stmt->execute([
                ':u' => $uName,
                ':f' => $fName,
                ':e' => $email,
                ':r' => $role,
                ':p' => password_hash($pass, PASSWORD_DEFAULT),
            ]);
            set_flash('success', 'New portal user created.');
            redirect('settings.php');
        }

        if ($action === 'delete_admin' || $action === 'toggle_admin') {
            if (($admin['role'] ?? '') !== 'super_admin') {
                throw new RuntimeException('Only Super Admins can manage portal users.');
            }
            $targetId = (int) ($_POST['target_id'] ?? 0);
            $tStmt = $pdo->prepare('SELECT id, role, is_active FROM admin_users WHERE id = :id LIMIT 1');
            $tStmt->execute([':id' => $targetId]);
            $target = $tStmt->fetch();
            if (!$target) {
                throw new RuntimeException('Admin account not found.');
            }
            // Permanent protection: Super Admin can NEVER be deleted or deactivated
            if (($target['role'] ?? '') === 'super_admin') {
                throw new RuntimeException('Super Admin accounts are permanent and can never be deleted or deactivated.');
            }
            if ($action === 'delete_admin') {
                $pdo->prepare('DELETE FROM admin_users WHERE id = :id AND role != "super_admin"')
                    ->execute([':id' => $targetId]);
                set_flash('success', 'Portal user removed.');
            } else {
                $pdo->prepare('UPDATE admin_users SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id AND role != "super_admin"')
                    ->execute([':id' => $targetId]);
                set_flash('success', 'Portal user status updated.');
            }
            redirect('settings.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('settings.php');
    }
}

$settings = [];
foreach ($pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll() as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$adminUsers = $pdo->query('SELECT id, username, full_name, email, role, is_active, last_login FROM admin_users ORDER BY id ASC')->fetchAll();

render_portal_header('Site Settings & Admin Users', 'settings', $pdo);
?>

<div class="portal-grid-equal">
  <div class="card">
    <div class="card-header">
      <h2>Global Dynamic Site Settings</h2>
    </div>
    <div class="card-body">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_settings">
        <?php foreach ($settingFields as $key => $label): ?>
          <div class="form-group">
            <label for="setting_<?= e($key) ?>"><?= e($label) ?></label>
            <input type="text" id="setting_<?= e($key) ?>" name="settings[<?= e($key) ?>]" class="form-control"
                   value="<?= e($settings[$key] ?? '') ?>">
          </div>
        <?php endforeach; ?>
        <button type="submit" class="btn btn-primary btn-block"><i class="fa fa-save"></i> Save Site Settings</button>
      </form>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header">
        <h2>Change My Password</h2>
      </div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="change_password">
          <div class="form-group">
            <label for="current_password">Current Password</label>
            <input type="password" id="current_password" name="current_password" class="form-control" required>
          </div>
          <div class="form-row-2">
            <div class="form-group">
              <label for="new_password">New Password (min 8 chars)</label>
              <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8">
            </div>
            <div class="form-group">
              <label for="confirm_password">Confirm New Password</label>
              <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="8">
            </div>
          </div>
          <button type="submit" class="btn btn-dark"><i class="fa fa-lock"></i> Update Password</button>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h2>Portal Admin Accounts (<?= count($adminUsers) ?>)</h2>
      </div>
      <div class="table-wrap">
        <table class="portal-table">
          <thead>
            <tr>
              <th>User</th>
              <th>Role</th>
              <th>Last Login</th>
              <?php if (($admin['role'] ?? '') === 'super_admin'): ?>
                <th>Status / Action</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($adminUsers as $u): ?>
              <?php $isSuper = (($u['role'] ?? '') === 'super_admin'); ?>
              <tr>
                <td><strong><?= e($u['full_name']) ?></strong><br><small style="color:#64748b;"><?= e($u['username']) ?> • <?= e($u['email']) ?></small></td>
                <td><span class="badge <?= $isSuper ? 'badge-success' : 'badge-info' ?>"><?= e(str_replace('_', ' ', $u['role'])) ?></span></td>
                <td><small><?= $u['last_login'] ? e(date('d M Y, H:i', strtotime($u['last_login']))) : 'Never' ?></small></td>
                <?php if (($admin['role'] ?? '') === 'super_admin'): ?>
                  <td>
                    <?php if ($isSuper): ?>
                      <span class="badge badge-success"><i class="fa fa-lock"></i> Permanent</span>
                    <?php else: ?>
                      <div class="actions-cell">
                        <form method="post" style="display:inline;">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_admin">
                          <input type="hidden" name="target_id" value="<?= (int) $u['id'] ?>">
                          <button type="submit" class="btn btn-sm btn-outline"><?= (int) $u['is_active'] === 1 ? 'Disable' : 'Enable' ?></button>
                        </form>
                        <form method="post" style="display:inline;" data-confirm="Remove this portal user?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_admin">
                          <input type="hidden" name="target_id" value="<?= (int) $u['id'] ?>">
                          <button type="submit" class="btn btn-sm btn-danger" title="Delete user"><i class="fa fa-trash"></i></button>
                        </form>
                      </div>
                    <?php endif; ?>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if (($admin['role'] ?? '') === 'super_admin'): ?>
        <div class="card-body" style="border-top:1px solid #e2e8f0;">
          <h3 style="margin:0 0 12px; font-size:14px;">Add Portal User</h3>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_admin">
            <div class="form-row-2">
              <div class="form-group">
                <label>Full Name</label>
                <input type="text" name="full_name" class="form-control" required>
              </div>
              <div class="form-group">
                <label>Username</label>
                <input type="text" name="username" class="form-control" required>
              </div>
            </div>
            <div class="form-row-2">
              <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" class="form-control" required>
              </div>
              <div class="form-group">
                <label>Role</label>
                <select name="role" class="form-control">
                  <option value="editor">Editor</option>
                  <option value="coach">Coach</option>
                  <option value="super_admin">Super Admin</option>
                </select>
              </div>
            </div>
            <div class="form-group">
              <label>Initial Password (min 8 chars)</label>
              <input type="password" name="password" class="form-control" required minlength="8">
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa fa-user-plus"></i> Create User</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php render_portal_footer(); ?>

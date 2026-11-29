<?php
/**
 * Arusha Dream Football Centre - Leadership, Technical Bench & Volunteers Manager
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

require_auth();
$pdo = getDB();

$sections = [
    'leadership'      => 'Executive Leadership',
    'technical_bench' => 'Technical Bench',
    'coaches'         => 'Coaches & Management',
    'volunteers'      => 'Volunteers',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $delId = (int) ($_POST['id'] ?? 0);
            $oldStmt = $pdo->prepare('SELECT photo_url FROM team_staff WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $delId]);
            $oldPhoto = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare('DELETE FROM team_staff WHERE id = :id');
            $stmt->execute([':id' => $delId]);
            adfc_delete_uploaded_file($pdo, $oldPhoto);
            set_flash('success', 'Team member and uploaded photo removed.');
            redirect('team.php');
        }

        $id        = (int) ($_POST['id'] ?? 0);
        $fullName  = trim($_POST['full_name'] ?? '');
        $roleTitle = trim($_POST['role_title'] ?? '');
        $section   = $_POST['section'] ?? 'leadership';
        $bio       = trim($_POST['bio'] ?? '');
        $phone     = trim($_POST['phone'] ?? '');
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $isActive  = isset($_POST['is_active']) ? 1 : 0;
        $photoUrl  = trim($_POST['photo_url'] ?? '') ?: 'images/client/ceo-matokeo-owden.jpg';

        if (!isset($sections[$section])) {
            $section = 'leadership';
        }
        if ($fullName === '' || $roleTitle === '') {
            throw new RuntimeException('Full name and role title are required.');
        }

        $uploaded = handle_image_upload('photo_file', 'staff');
        if ($uploaded !== null) {
            $photoUrl = $uploaded;
        }

        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT photo_url FROM team_staff WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $id]);
            $prevPhoto = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare(
                'UPDATE team_staff
                 SET full_name = :name, role_title = :role, section = :section, bio = :bio,
                     phone = :phone, photo_url = :photo, sort_order = :sort_order, is_active = :active
                 WHERE id = :id'
            );
            $stmt->execute([
                ':name'       => $fullName,
                ':role'       => $roleTitle,
                ':section'    => $section,
                ':bio'        => $bio,
                ':phone'      => $phone,
                ':photo'      => $photoUrl,
                ':sort_order' => $sortOrder,
                ':active'     => $isActive,
                ':id'         => $id,
            ]);
            if ($prevPhoto !== '' && $prevPhoto !== $photoUrl) {
                adfc_delete_uploaded_file($pdo, $prevPhoto);
            }
            set_flash('success', 'Team member updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO team_staff (full_name, role_title, section, bio, phone, photo_url, sort_order, is_active)
                 VALUES (:name, :role, :section, :bio, :phone, :photo, :sort_order, :active)'
            );
            $stmt->execute([
                ':name'       => $fullName,
                ':role'       => $roleTitle,
                ':section'    => $section,
                ':bio'        => $bio,
                ':phone'      => $phone,
                ':photo'      => $photoUrl,
                ':sort_order' => $sortOrder,
                ':active'     => $isActive,
            ]);
            set_flash('success', 'Team member added.');
        }
        redirect('team.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('team.php');
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM team_staff WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$staff = $pdo->query('SELECT * FROM team_staff ORDER BY sort_order ASC, id ASC')->fetchAll();

render_portal_header('Team, Technical Bench & Volunteers', 'team', $pdo);
?>

<div class="portal-grid-2">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Member #' . (int) $editing['id'] : 'Add Staff / Volunteer' ?></h2>
      <?php if ($editing): ?><a href="team.php" class="btn btn-sm btn-outline">Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-group">
          <label for="full_name">Full Name *</label>
          <input type="text" id="full_name" name="full_name" class="form-control" required value="<?= e($editing['full_name'] ?? '') ?>">
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="role_title">Role / Position Title *</label>
            <input type="text" id="role_title" name="role_title" class="form-control" required value="<?= e($editing['role_title'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="section">Section</label>
            <select id="section" name="section" class="form-control">
              <?php foreach ($sections as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= ($editing['section'] ?? 'leadership') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="phone">Phone / WhatsApp</label>
            <input type="text" id="phone" name="phone" class="form-control" placeholder="+255 7XX XXX XXX" value="<?= e($editing['phone'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="sort_order">Display Order</label>
            <input type="number" id="sort_order" name="sort_order" class="form-control" value="<?= (int) ($editing['sort_order'] ?? 0) ?>">
          </div>
        </div>

        <div class="form-group">
          <label for="bio">Short Bio / Responsibilities</label>
          <textarea id="bio" name="bio" class="form-control"><?= e($editing['bio'] ?? '') ?></textarea>
        </div>

        <?php
          render_image_picker(
            'photo_file',
            'photo_url',
            'Portrait Photo',
            $editing['photo_url'] ?? '',
            false,
            'Upload portrait photo from computer or phone (Max 5 MB)'
          );
        ?>

        <div class="form-group">
          <label class="form-check">
            <input type="checkbox" name="is_active" value="1" <?= !isset($editing) || (int) $editing['is_active'] === 1 ? 'checked' : '' ?>>
            <span>Active on website</span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-save"></i> <?= $editing ? 'Update Member' : 'Save Member' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Team &amp; Staff Directory (<?= count($staff) ?>)</h2>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Photo</th>
            <th>Name &amp; Role</th>
            <th>Section</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$staff): ?>
            <tr><td colspan="4" style="text-align:center; padding:24px; color:#64748b;">No staff members listed.</td></tr>
          <?php else: ?>
            <?php foreach ($staff as $st): ?>
              <tr>
                <td><img src="<?= e(portal_img_src($st['photo_url'])) ?>" alt="" class="thumb-img"></td>
                <td>
                  <strong><?= e($st['full_name']) ?></strong><br>
                  <small style="color:#64748b;"><?= e($st['role_title']) ?></small>
                  <?php if ($st['phone'] !== ''): ?><br><small style="color:#16a34a;"><?= e($st['phone']) ?></small><?php endif; ?>
                </td>
                <td><span class="badge badge-info"><?= e($sections[$st['section']] ?? $st['section']) ?></span></td>
                <td>
                  <div class="actions-cell">
                    <a href="team.php?edit=<?= (int) $st['id'] ?>" class="btn btn-sm btn-outline"><i class="fa fa-pencil"></i></a>
                    <form method="post" style="display:inline;" data-confirm="Remove this team member?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $st['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-danger"><i class="fa fa-trash"></i></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php render_portal_footer(); ?>

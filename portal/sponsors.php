<?php
/**
 * Arusha Dream Football Centre - Sponsors & Incoming Pledges Manager
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

require_auth();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save_sponsor';

    try {
        if ($action === 'delete_sponsor') {
            $delId = (int) ($_POST['id'] ?? 0);
            $oldStmt = $pdo->prepare('SELECT logo_url FROM sponsors WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $delId]);
            $oldLogo = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare('DELETE FROM sponsors WHERE id = :id');
            $stmt->execute([':id' => $delId]);
            adfc_delete_uploaded_file($pdo, $oldLogo);
            set_flash('success', 'Sponsor and its uploaded image deleted.');
            redirect('sponsors.php');
        }

        if ($action === 'pledge_status') {
            $pid = (int) ($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? 'contacted';
            if (in_array($status, ['new', 'contacted', 'confirmed', 'archived'], true)) {
                $stmt = $pdo->prepare('UPDATE sponsor_pledges SET status = :status WHERE id = :id');
                $stmt->execute([':status' => $status, ':id' => $pid]);
                set_flash('success', 'Pledge status updated.');
            }
            redirect('sponsors.php#pledges');
        }

        if ($action === 'delete_pledge') {
            $stmt = $pdo->prepare('DELETE FROM sponsor_pledges WHERE id = :id');
            $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            set_flash('success', 'Pledge entry deleted.');
            redirect('sponsors.php#pledges');
        }

        $id           = (int) ($_POST['id'] ?? 0);
        $name         = trim($_POST['name'] ?? '');
        $tier         = trim($_POST['tier'] ?? 'Official Partner');
        $description  = trim($_POST['description'] ?? '');
        $contribution = trim($_POST['contribution_summary'] ?? '');
        $websiteUrl   = trim($_POST['website_url'] ?? '');
        $logoUrl      = trim($_POST['logo_url'] ?? '') ?: 'images/client/sponsorship-group.jpg';
        $isFeatured   = isset($_POST['is_featured']) ? 1 : 0;
        $isActive     = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            throw new RuntimeException('Sponsor name is required.');
        }

        $uploaded = handle_image_upload('logo_file', 'sponsor');
        if ($uploaded !== null) {
            $logoUrl = $uploaded;
        }

        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT logo_url FROM sponsors WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $id]);
            $prevLogo = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare(
                'UPDATE sponsors
                 SET name = :name, tier = :tier, description = :description, contribution_summary = :contrib,
                     logo_url = :logo_url, website_url = :website_url, is_featured = :is_featured, is_active = :is_active
                 WHERE id = :id'
            );
            $stmt->execute([
                ':name'        => $name,
                ':tier'        => $tier,
                ':description' => $description,
                ':contrib'     => $contribution,
                ':logo_url'    => $logoUrl,
                ':website_url' => $websiteUrl,
                ':is_featured' => $isFeatured,
                ':is_active'   => $isActive,
                ':id'          => $id,
            ]);
            if ($prevLogo !== '' && $prevLogo !== $logoUrl) {
                adfc_delete_uploaded_file($pdo, $prevLogo);
            }
            set_flash('success', 'Sponsor updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO sponsors (name, tier, description, contribution_summary, logo_url, website_url, is_featured, is_active)
                 VALUES (:name, :tier, :description, :contrib, :logo_url, :website_url, :is_featured, :is_active)'
            );
            $stmt->execute([
                ':name'        => $name,
                ':tier'        => $tier,
                ':description' => $description,
                ':contrib'     => $contribution,
                ':logo_url'    => $logoUrl,
                ':website_url' => $websiteUrl,
                ':is_featured' => $isFeatured,
                ':is_active'   => $isActive,
            ]);
            set_flash('success', 'Sponsor added.');
        }
        redirect('sponsors.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('sponsors.php');
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM sponsors WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$sponsors = $pdo->query('SELECT * FROM sponsors ORDER BY is_featured DESC, id DESC')->fetchAll();
$pledges  = $pdo->query('SELECT * FROM sponsor_pledges ORDER BY created_at DESC')->fetchAll();

render_portal_header('Sponsors & Donation Pledges', 'sponsors', $pdo);
?>

<div class="portal-grid-2">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Sponsor #' . (int) $editing['id'] : 'Add Official Sponsor' ?></h2>
      <?php if ($editing): ?><a href="sponsors.php" class="btn btn-sm btn-outline">Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_sponsor">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-group">
          <label for="name">Sponsor / Organization Name *</label>
          <input type="text" id="name" name="name" class="form-control" required value="<?= e($editing['name'] ?? '') ?>">
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="tier">Sponsorship Tier</label>
            <input type="text" id="tier" name="tier" class="form-control" value="<?= e($editing['tier'] ?? 'Official Partner') ?>">
          </div>
          <div class="form-group">
            <label for="website_url">Website URL (Optional)</label>
            <input type="url" id="website_url" name="website_url" class="form-control" value="<?= e($editing['website_url'] ?? '') ?>">
          </div>
        </div>

        <div class="form-group">
          <label for="description">About Sponsor</label>
          <textarea id="description" name="description" class="form-control"><?= e($editing['description'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
          <label for="contribution_summary">Items / Support Contributed</label>
          <textarea id="contribution_summary" name="contribution_summary" class="form-control"><?= e($editing['contribution_summary'] ?? '') ?></textarea>
        </div>

        <?php
          render_image_picker(
            'logo_file',
            'logo_url',
            'Sponsor Photo / Logo',
            $editing['logo_url'] ?? '',
            false,
            'Upload sponsor logo or handover photo from computer or phone'
          );
        ?>

        <div class="form-row-2" style="margin-bottom:14px;">
          <label class="form-check">
            <input type="checkbox" name="is_featured" value="1" <?= !empty($editing['is_featured']) ? 'checked' : '' ?>>
            <span>Headline / Featured</span>
          </label>
          <label class="form-check">
            <input type="checkbox" name="is_active" value="1" <?= !isset($editing) || (int) $editing['is_active'] === 1 ? 'checked' : '' ?>>
            <span>Active on site</span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-save"></i> <?= $editing ? 'Update Sponsor' : 'Save Sponsor' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Official Sponsors (<?= count($sponsors) ?>)</h2>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Logo/Photo</th>
            <th>Sponsor &amp; Tier</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$sponsors): ?>
            <tr><td colspan="4" style="text-align:center; padding:24px; color:#64748b;">No sponsors added yet.</td></tr>
          <?php else: ?>
            <?php foreach ($sponsors as $s): ?>
              <tr>
                <td><img src="<?= e(portal_img_src($s['logo_url'])) ?>" alt="" class="thumb-img"></td>
                <td>
                  <strong><?= e($s['name']) ?></strong>
                  <?php if ((int) $s['is_featured'] === 1): ?><span class="badge badge-warning">Headline</span><?php endif; ?>
                  <br><small style="color:#64748b;"><?= e($s['tier']) ?></small>
                </td>
                <td><span class="badge badge-<?= (int) $s['is_active'] === 1 ? 'success' : 'muted' ?>"><?= (int) $s['is_active'] === 1 ? 'Active' : 'Hidden' ?></span></td>
                <td>
                  <div class="actions-cell">
                    <a href="sponsors.php?edit=<?= (int) $s['id'] ?>" class="btn btn-sm btn-outline"><i class="fa fa-pencil"></i></a>
                    <form method="post" style="display:inline;" data-confirm="Delete this sponsor?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_sponsor">
                      <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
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

<div class="card" id="pledges">
  <div class="card-header">
    <h2><i class="fa fa-handshake-o"></i> Incoming Sponsorship &amp; Donation Pledges (<?= count($pledges) ?>)</h2>
  </div>
  <div class="table-wrap">
    <table class="portal-table">
      <thead>
        <tr>
          <th>Date</th>
          <th>Sponsor / Partner</th>
          <th>Contact</th>
          <th>Tier</th>
          <th>Message</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$pledges): ?>
          <tr><td colspan="7" style="text-align:center; padding:24px; color:#64748b;">No sponsorship pledges submitted from the website yet.</td></tr>
        <?php else: ?>
          <?php foreach ($pledges as $p): ?>
            <tr>
              <td style="white-space:nowrap;"><?= e(date('d M Y', strtotime($p['created_at']))) ?></td>
              <td><strong><?= e($p['sponsor_name']) ?></strong></td>
              <td><?= e($p['phone']) ?><br><small><?= e($p['email']) ?></small></td>
              <td><?= e($p['tier']) ?></td>
              <td><?= e($p['message']) ?></td>
              <td>
                <form method="post" style="display:flex; gap:4px;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="pledge_status">
                  <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                  <select name="status" class="form-control" style="padding:4px 8px; font-size:12px;" onchange="this.form.submit()">
                    <?php foreach (['new', 'contacted', 'confirmed', 'archived'] as $st): ?>
                      <option value="<?= $st ?>" <?= $p['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td>
                <form method="post" style="display:inline;" data-confirm="Delete this pledge?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_pledge">
                  <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-danger"><i class="fa fa-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php render_portal_footer(); ?>

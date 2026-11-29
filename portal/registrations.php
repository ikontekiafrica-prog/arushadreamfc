<?php
/**
 * Arusha Dream Football Centre - Player Applications & Stored PDF Manager
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/applicant/auth.php';

require_auth();
$pdo = getDB();
purge_expired_rejected_applicants($pdo);
purge_expired_rejected_applicants($pdo);

// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="adfc-player-applications-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Ref', 'Player Name', 'DOB/Age', 'Gender', 'Category', 'Position', 'Foot', 'School & Grade', 'Parent Name', 'Parent Phone', 'Account Email', 'Location', 'Medical Notes', 'Status', 'Submitted At']);
    $rows = $pdo->query(
        'SELECT r.*, a.email AS account_email
         FROM player_registrations r
         LEFT JOIN applicant_accounts a ON a.id = r.applicant_id
         ORDER BY r.created_at DESC'
    )->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['application_ref'], $r['player_name'], $r['dob_or_age'], $r['gender'], $r['age_category'],
            $r['preferred_position'], $r['preferred_foot'], $r['school_grade'], $r['parent_name'],
            $r['parent_phone'], $r['account_email'] ?: $r['parent_email'], $r['location'],
            $r['medical_notes'], $r['status'], $r['created_at']
        ]);
    }
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id     = (int) ($_POST['id'] ?? 0);

    try {
        if ($action === 'status') {
            $status = $_POST['status'] ?? 'pending';
            if (in_array($status, ['pending', 'accepted', 'rejected'], true)) {
                if ($status === 'rejected') {
                    $stmt = $pdo->prepare('UPDATE player_registrations SET status = :status, rejected_at = COALESCE(rejected_at, NOW()) WHERE id = :id');
                } else {
                    $stmt = $pdo->prepare('UPDATE player_registrations SET status = :status, rejected_at = NULL WHERE id = :id');
                }
                $stmt->execute([':status' => $status, ':id' => $id]);
                save_application_pdf($pdo, $id);
                set_flash('success', $status === 'rejected'
                    ? 'Application marked Rejected (account will auto-delete 1 month after rejection) and official PDF regenerated.'
                    : 'Application status updated and official PDF regenerated.');
            }
        } elseif ($action === 'admin_note') {
            $note = trim($_POST['admin_notes'] ?? '');
            $stmt = $pdo->prepare('UPDATE player_registrations SET admin_notes = :note WHERE id = :id');
            $stmt->execute([':note' => $note, ':id' => $id]);
            set_flash('success', 'Coach/Admin note saved (visible to the applicant in their account).');
        } elseif ($action === 'delete') {
            $oldStmt = $pdo->prepare('SELECT passport_photo_url, guardian_photo_url, pdf_path FROM player_registrations WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $id]);
            $oldRow = $oldStmt->fetch() ?: [];

            $stmt = $pdo->prepare('DELETE FROM player_registrations WHERE id = :id');
            $stmt->execute([':id' => $id]);
            adfc_delete_uploaded_files($pdo, [
                $oldRow['passport_photo_url'] ?? '',
                $oldRow['guardian_photo_url'] ?? '',
                $oldRow['pdf_path'] ?? '',
            ]);
            set_flash('success', 'Application record, photos, and PDF deleted.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('registrations.php');
}

$filter = $_GET['status'] ?? '';
if (in_array($filter, ['pending', 'accepted', 'rejected'], true)) {
    $stmt = $pdo->prepare(
        'SELECT r.id, r.applicant_id, r.application_ref, r.player_name, r.dob_or_age, r.gender,
                r.age_category, r.preferred_position, r.preferred_foot, r.school_grade,
                r.parent_name, r.parent_phone, r.parent_email, r.location, r.medical_notes,
                r.passport_photo_url, r.guardian_photo_url, r.pdf_filename, r.admin_notes, r.status, r.rejected_at, r.created_at, r.updated_at,
                a.email AS account_email
         FROM player_registrations r
         LEFT JOIN applicant_accounts a ON a.id = r.applicant_id
         WHERE r.status = :st
         ORDER BY r.created_at DESC'
    );
    $stmt->execute([':st' => $filter]);
    $regs = $stmt->fetchAll();
} else {
    $regs = $pdo->query(
        'SELECT r.id, r.applicant_id, r.application_ref, r.player_name, r.dob_or_age, r.gender,
                r.age_category, r.preferred_position, r.preferred_foot, r.school_grade,
                r.parent_name, r.parent_phone, r.parent_email, r.location, r.medical_notes,
                r.passport_photo_url, r.guardian_photo_url, r.pdf_filename, r.admin_notes, r.status, r.rejected_at, r.created_at, r.updated_at,
                a.email AS account_email
         FROM player_registrations r
         LEFT JOIN applicant_accounts a ON a.id = r.applicant_id
         ORDER BY r.created_at DESC'
    )->fetchAll();
}

render_portal_header('Player Applications & PDFs', 'registrations', $pdo);
?>

<div class="card">
  <div class="card-header">
    <h2>Submitted Player Applications (<?= count($regs) ?>)</h2>
    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
      <div class="filter-tabs">
        <a href="registrations.php" class="filter-tab <?= $filter === '' ? 'active' : '' ?>">All</a>
        <a href="registrations.php?status=pending" class="filter-tab <?= $filter === 'pending' ? 'active' : '' ?>">Pending</a>
        <a href="registrations.php?status=accepted" class="filter-tab <?= $filter === 'accepted' ? 'active' : '' ?>">Accepted</a>
        <a href="registrations.php?status=rejected" class="filter-tab <?= $filter === 'rejected' ? 'active' : '' ?>">Rejected</a>
      </div>
      <a href="registrations.php?export=csv" class="btn btn-sm btn-dark"><i class="fa fa-download"></i> Export CSV</a>
    </div>
  </div>
  <div class="table-wrap">
    <table class="portal-table">
      <thead>
        <tr>
          <th>Ref &amp; Date</th>
          <th>Player &amp; Region</th>
          <th>Application Group</th>
          <th>Guardian</th>
          <th>Coach Feedback Note</th>
          <th>Status</th>
          <th>PDF &amp; Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$regs): ?>
          <tr><td colspan="7" style="text-align:center; padding:28px; color:#64748b;">No player applications submitted yet.</td></tr>
        <?php else: ?>
          <?php foreach ($regs as $r): ?>
            <?php
              $cleanPhone = preg_replace('/[^0-9]/', '', $r['parent_phone']);
              if (str_starts_with($cleanPhone, '0')) {
                  $cleanPhone = '255' . substr($cleanPhone, 1);
              }
              $waText = rawurlencode('Hello ' . $r['parent_name'] . ', we received application ' . ($r['application_ref'] ?: '') . ' for ' . $r['player_name'] . ' at Arusha Dream Football Centre.');
            ?>
            <tr>
              <td style="white-space:nowrap;">
                <strong style="color:#16a34a;"><?= e($r['application_ref'] ?: ('ADFC-' . $r['id'])) ?></strong><br>
                <small style="color:#64748b;"><?= e(date('d M Y', strtotime($r['created_at']))) ?></small>
              </td>
              <td>
                <div style="display:flex; align-items:center; gap:8px;">
                  <?php if (!empty($r['passport_photo_url'])): ?>
                    <img src="<?= e(portal_img_src($r['passport_photo_url'])) ?>" alt="Player" title="Player Passport Photo" class="thumb-img" style="width:40px; height:40px;">
                  <?php endif; ?>
                  <div>
                    <strong><?= e($r['player_name']) ?></strong> (<?= e($r['gender']) ?>)<br>
                    <small style="color:#64748b;"><?= e($r['dob_or_age']) ?> • <?= e($r['location']) ?></small>
                  </div>
                </div>
              </td>
              <td>
                <strong><?= e($r['age_category']) ?></strong>
              </td>
              <td>
                <div style="display:flex; align-items:center; gap:8px;">
                  <?php if (!empty($r['guardian_photo_url'])): ?>
                    <img src="<?= e(portal_img_src($r['guardian_photo_url'])) ?>" alt="Guardian" title="Parent / Guardian Passport Photo" class="thumb-img" style="width:40px; height:40px;">
                  <?php endif; ?>
                  <div>
                    <strong><?= e($r['parent_name']) ?></strong><br>
                    <small><?= e($r['parent_phone']) ?></small>
                    <?php if (!empty($r['account_email'] ?: $r['parent_email'])): ?>
                      <br><small style="color:#2563eb;"><?= e($r['account_email'] ?: $r['parent_email']) ?></small>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td style="min-width:190px;">
                <form method="post" style="display:flex; gap:4px;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="admin_note">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <input type="text" name="admin_notes" class="form-control" style="padding:4px 7px; font-size:12px;" placeholder="Message for applicant..." value="<?= e($r['admin_notes'] ?? '') ?>">
                  <button type="submit" class="btn btn-sm btn-outline" title="Save note"><i class="fa fa-check"></i></button>
                </form>
              </td>
              <td>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <select name="status" class="form-control" style="padding:4px 8px; font-size:12px;" onchange="this.form.submit()">
                    <?php foreach (['pending', 'accepted', 'rejected'] as $st): ?>
                      <option value="<?= $st ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
                <?php if ($r['status'] === 'rejected'): ?>
                  <?php
                    $rejBase = !empty($r['rejected_at']) ? $r['rejected_at'] : ($r['updated_at'] ?: $r['created_at']);
                    $delDate = date('d M Y', strtotime($rejBase . ' +1 month'));
                  ?>
                  <small style="display:block; margin-top:4px; color:#b91c1c; font-size:11px;">Auto-deletes <?= e($delDate) ?></small>
                <?php endif; ?>
              </td>
              <td>
                <div class="actions-cell">
                  <a href="applicant/pdf.php?id=<?= (int) $r['id'] ?>" target="_blank" class="btn btn-sm btn-dark" title="Preview PDF from Database">
                    <i class="fa fa-file-pdf-o"></i> View PDF
                  </a>
                  <a href="applicant/pdf.php?id=<?= (int) $r['id'] ?>&download=1" class="btn btn-sm btn-primary" title="Download PDF">
                    <i class="fa fa-download"></i>
                  </a>
                  <?php if ($cleanPhone !== ''): ?>
                    <a href="https://wa.me/<?= e($cleanPhone) ?>?text=<?= $waText ?>" target="_blank" class="btn btn-sm btn-whatsapp" title="WhatsApp Parent">
                      <i class="fa fa-whatsapp"></i>
                    </a>
                  <?php endif; ?>
                  <form method="post" style="display:inline;" data-confirm="Delete this application and its PDF permanently?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="fa fa-trash"></i></button>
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

<?php render_portal_footer(); ?>

<?php
/**
 * Arusha Dream Football Centre - Contact Messages Inbox
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

require_auth();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id     = (int) ($_POST['id'] ?? 0);

    try {
        if ($action === 'status') {
            $status = $_POST['status'] ?? 'read';
            if (in_array($status, ['unread', 'read', 'replied', 'archived'], true)) {
                $stmt = $pdo->prepare('UPDATE contact_messages SET status = :status WHERE id = :id');
                $stmt->execute([':status' => $status, ':id' => $id]);
                set_flash('success', 'Message status updated.');
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM contact_messages WHERE id = :id');
            $stmt->execute([':id' => $id]);
            set_flash('success', 'Message deleted.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('messages.php');
}

$filter = $_GET['status'] ?? '';
if (in_array($filter, ['unread', 'read', 'replied', 'archived'], true)) {
    $stmt = $pdo->prepare('SELECT * FROM contact_messages WHERE status = :st ORDER BY created_at DESC');
    $stmt->execute([':st' => $filter]);
    $messages = $stmt->fetchAll();
} else {
    $messages = $pdo->query('SELECT * FROM contact_messages ORDER BY created_at DESC')->fetchAll();
}

render_portal_header('Contact Messages Inbox', 'messages', $pdo);
?>

<div class="card">
  <div class="card-header">
    <h2>Website Inquiries (<?= count($messages) ?>)</h2>
    <div class="filter-tabs">
      <a href="messages.php" class="filter-tab <?= $filter === '' ? 'active' : '' ?>">All</a>
      <a href="messages.php?status=unread" class="filter-tab <?= $filter === 'unread' ? 'active' : '' ?>">Unread</a>
      <a href="messages.php?status=read" class="filter-tab <?= $filter === 'read' ? 'active' : '' ?>">Read</a>
      <a href="messages.php?status=replied" class="filter-tab <?= $filter === 'replied' ? 'active' : '' ?>">Replied</a>
      <a href="messages.php?status=archived" class="filter-tab <?= $filter === 'archived' ? 'active' : '' ?>">Archived</a>
    </div>
  </div>
  <div class="table-wrap">
    <table class="portal-table">
      <thead>
        <tr>
          <th>Date</th>
          <th>Sender</th>
          <th>Location / Org</th>
          <th>Message</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$messages): ?>
          <tr><td colspan="6" style="text-align:center; padding:28px; color:#64748b;">No contact messages found.</td></tr>
        <?php else: ?>
          <?php foreach ($messages as $m): ?>
            <tr>
              <td style="white-space:nowrap;"><?= e(date('d M Y, H:i', strtotime($m['created_at']))) ?></td>
              <td>
                <strong><?= e($m['name']) ?></strong><br>
                <small><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a></small>
                <?php if ($m['phone'] !== ''): ?><br><small><?= e($m['phone']) ?></small><?php endif; ?>
              </td>
              <td><?= e($m['location_org']) ?></td>
              <td style="max-width:360px; white-space:pre-line;"><?= e($m['message']) ?></td>
              <td>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                  <select name="status" class="form-control" style="padding:4px 8px; font-size:12px;" onchange="this.form.submit()">
                    <?php foreach (['unread', 'read', 'replied', 'archived'] as $st): ?>
                      <option value="<?= $st ?>" <?= $m['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td>
                <div class="actions-cell">
                  <a href="mailto:<?= e($m['email']) ?>?subject=Re:%20Arusha%20Dream%20FC%20Inquiry" class="btn btn-sm btn-outline" title="Reply via Email"><i class="fa fa-reply"></i></a>
                  <form method="post" style="display:inline;" data-confirm="Delete this message permanently?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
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

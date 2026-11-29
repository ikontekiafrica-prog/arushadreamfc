<?php
/**
 * Arusha Dream Football Centre - Tools, Equipment & Uniforms Inventory
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

require_auth();
$pdo = getDB();

$statusLabels = [
    'owned'    => 'Owned to Date',
    'required' => 'Required (Missing)',
    'uniform'  => 'Travelling Uniform',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $delId = (int) ($_POST['id'] ?? 0);
            $oldStmt = $pdo->prepare('SELECT image_url FROM equipment_items WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $delId]);
            $oldImg = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare('DELETE FROM equipment_items WHERE id = :id');
            $stmt->execute([':id' => $delId]);
            adfc_delete_uploaded_file($pdo, $oldImg);
            set_flash('success', 'Equipment item and its uploaded image deleted.');
            redirect('equipment.php');
        }

        $id          = (int) ($_POST['id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $status      = $_POST['status'] ?? 'owned';
        $qtyLabel    = trim($_POST['quantity_label'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $priority    = $_POST['priority'] ?? 'medium';
        $imageUrl    = trim($_POST['image_url'] ?? '') ?: 'images/client/gear-match-football.jpg';

        if (!isset($statusLabels[$status])) {
            $status = 'owned';
        }
        if (!in_array($priority, ['low', 'medium', 'high'], true)) {
            $priority = 'medium';
        }
        if ($name === '') {
            throw new RuntimeException('Equipment name is required.');
        }

        $uploaded = handle_image_upload('image_file', 'equip');
        if ($uploaded !== null) {
            $imageUrl = $uploaded;
        }

        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT image_url FROM equipment_items WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $id]);
            $prevImg = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare(
                'UPDATE equipment_items
                 SET name = :name, status = :status, quantity_label = :qty, description = :desc,
                     image_url = :img, priority = :priority
                 WHERE id = :id'
            );
            $stmt->execute([
                ':name'     => $name,
                ':status'   => $status,
                ':qty'      => $qtyLabel,
                ':desc'     => $description,
                ':img'      => $imageUrl,
                ':priority' => $priority,
                ':id'       => $id,
            ]);
            if ($prevImg !== '' && $prevImg !== $imageUrl) {
                adfc_delete_uploaded_file($pdo, $prevImg);
            }
            set_flash('success', 'Equipment item updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO equipment_items (name, status, quantity_label, description, image_url, priority)
                 VALUES (:name, :status, :qty, :desc, :img, :priority)'
            );
            $stmt->execute([
                ':name'     => $name,
                ':status'   => $status,
                ':qty'      => $qtyLabel,
                ':desc'     => $description,
                ':img'      => $imageUrl,
                ':priority' => $priority,
            ]);
            set_flash('success', 'Equipment item added.');
        }
        redirect('equipment.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('equipment.php');
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM equipment_items WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$filter = $_GET['status'] ?? '';
if (isset($statusLabels[$filter])) {
    $stmt = $pdo->prepare('SELECT * FROM equipment_items WHERE status = :st ORDER BY id DESC');
    $stmt->execute([':st' => $filter]);
    $items = $stmt->fetchAll();
} else {
    $items = $pdo->query('SELECT * FROM equipment_items ORDER BY status ASC, id DESC')->fetchAll();
}

render_portal_header('Tools, Equipment & Uniforms', 'equipment', $pdo);
?>

<div class="portal-grid-2">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Item #' . (int) $editing['id'] : 'Add Equipment / Uniform' ?></h2>
      <?php if ($editing): ?><a href="equipment.php" class="btn btn-sm btn-outline">Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-group">
          <label for="name">Item Name *</label>
          <input type="text" id="name" name="name" class="form-control" required value="<?= e($editing['name'] ?? '') ?>">
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="status">Inventory Section</label>
            <select id="status" name="status" class="form-control">
              <?php foreach ($statusLabels as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= ($editing['status'] ?? 'owned') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="priority">Priority (for Missing Needs)</label>
            <select id="priority" name="priority" class="form-control">
              <option value="high" <?= ($editing['priority'] ?? '') === 'high' ? 'selected' : '' ?>>High</option>
              <option value="medium" <?= ($editing['priority'] ?? 'medium') === 'medium' ? 'selected' : '' ?>>Medium</option>
              <option value="low" <?= ($editing['priority'] ?? '') === 'low' ? 'selected' : '' ?>>Low</option>
            </select>
          </div>
        </div>

        <div class="form-group">
          <label for="quantity_label">Quantity Label</label>
          <input type="text" id="quantity_label" name="quantity_label" class="form-control" placeholder="e.g. 90+ Footballs or 4 Units Needed" value="<?= e($editing['quantity_label'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label for="description">Description</label>
          <textarea id="description" name="description" class="form-control"><?= e($editing['description'] ?? '') ?></textarea>
        </div>

        <?php
          render_image_picker(
            'image_file',
            'image_url',
            'Equipment Photo',
            $editing['image_url'] ?? '',
            false,
            'Upload equipment photo from computer or phone (Max 5 MB)'
          );
        ?>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-save"></i> <?= $editing ? 'Update Item' : 'Save Item' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Equipment List (<?= count($items) ?>)</h2>
      <div class="filter-tabs">
        <a href="equipment.php" class="filter-tab <?= $filter === '' ? 'active' : '' ?>">All</a>
        <a href="equipment.php?status=owned" class="filter-tab <?= $filter === 'owned' ? 'active' : '' ?>">Owned</a>
        <a href="equipment.php?status=required" class="filter-tab <?= $filter === 'required' ? 'active' : '' ?>">Missing</a>
        <a href="equipment.php?status=uniform" class="filter-tab <?= $filter === 'uniform' ? 'active' : '' ?>">Uniforms</a>
      </div>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Photo</th>
            <th>Item &amp; Quantity</th>
            <th>Section</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$items): ?>
            <tr><td colspan="4" style="text-align:center; padding:24px; color:#64748b;">No equipment items found.</td></tr>
          <?php else: ?>
            <?php foreach ($items as $it): ?>
              <tr>
                <td><img src="<?= e(portal_img_src($it['image_url'])) ?>" alt="" class="thumb-img"></td>
                <td>
                  <strong><?= e($it['name']) ?></strong><br>
                  <small style="color:#64748b;"><?= e($it['quantity_label']) ?></small>
                </td>
                <td>
                  <span class="badge badge-<?= $it['status'] === 'owned' ? 'success' : ($it['status'] === 'required' ? 'warning' : 'info') ?>">
                    <?= e($statusLabels[$it['status']] ?? $it['status']) ?>
                  </span>
                </td>
                <td>
                  <div class="actions-cell">
                    <a href="equipment.php?edit=<?= (int) $it['id'] ?>" class="btn btn-sm btn-outline"><i class="fa fa-pencil"></i></a>
                    <form method="post" style="display:inline;" data-confirm="Delete this equipment item?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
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

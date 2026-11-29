<?php
/**
 * Arusha Dream Football Centre - Photo Gallery Manager
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

require_auth();
$pdo = getDB();

$categories = [
    'cat-grassroots' => 'Under 5 & Under 7',
    'cat-youth'      => 'Under 9, 11 & 13',
    'cat-elite'      => 'Under 15, 17 & 20+Above',
    'cat-womens'     => 'Girls & Women',
    'cat-community'  => 'Community & Events',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $delId = (int) ($_POST['id'] ?? 0);
            $oldStmt = $pdo->prepare('SELECT image_url FROM gallery_items WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $delId]);
            $oldImg = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare('DELETE FROM gallery_items WHERE id = :id');
            $stmt->execute([':id' => $delId]);
            adfc_delete_uploaded_file($pdo, $oldImg);
            set_flash('success', 'Gallery photo and its uploaded file removed.');
            redirect('gallery.php');
        }

        $id          = (int) ($_POST['id'] ?? 0);
        $title       = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category    = $_POST['category'] ?? 'cat-elite';
        $badgeLabel  = trim($_POST['badge_label'] ?? 'Academy');
        $sortOrder   = (int) ($_POST['sort_order'] ?? 0);
        $isVisible   = isset($_POST['is_visible']) ? 1 : 0;
        $imageUrl    = trim($_POST['image_url'] ?? '');

        if (!isset($categories[$category])) {
            $category = 'cat-elite';
        }
        if ($title === '') {
            throw new RuntimeException('Photo title is required.');
        }

        $uploaded = handle_image_upload('image_file', 'gallery');
        if ($uploaded !== null) {
            $imageUrl = $uploaded;
        }
        if ($imageUrl === '') {
            throw new RuntimeException('Please choose a photo from your computer or phone.');
        }

        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT image_url FROM gallery_items WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $id]);
            $prevImg = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare(
                'UPDATE gallery_items
                 SET title = :title, description = :description, category = :category,
                     badge_label = :badge_label, image_url = :image_url, sort_order = :sort_order, is_visible = :is_visible
                 WHERE id = :id'
            );
            $stmt->execute([
                ':title'       => $title,
                ':description' => $description,
                ':category'    => $category,
                ':badge_label' => $badgeLabel,
                ':image_url'   => $imageUrl,
                ':sort_order'  => $sortOrder,
                ':is_visible'  => $isVisible,
                ':id'          => $id,
            ]);
            if ($prevImg !== '' && $prevImg !== $imageUrl) {
                adfc_delete_uploaded_file($pdo, $prevImg);
            }
            set_flash('success', 'Gallery item updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO gallery_items (title, description, category, badge_label, image_url, sort_order, is_visible)
                 VALUES (:title, :description, :category, :badge_label, :image_url, :sort_order, :is_visible)'
            );
            $stmt->execute([
                ':title'       => $title,
                ':description' => $description,
                ':category'    => $category,
                ':badge_label' => $badgeLabel,
                ':image_url'   => $imageUrl,
                ':sort_order'  => $sortOrder,
                ':is_visible'  => $isVisible,
            ]);
            set_flash('success', 'Gallery photo added.');
        }
        redirect('gallery.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('gallery.php' . (!empty($_POST['id']) ? '?edit=' . (int) $_POST['id'] : ''));
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM gallery_items WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$items = $pdo->query('SELECT * FROM gallery_items ORDER BY sort_order ASC, id DESC')->fetchAll();

render_portal_header('Photo Gallery', 'gallery', $pdo);
?>

<div class="portal-grid-2">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Photo #' . (int) $editing['id'] : 'Add Gallery Photo' ?></h2>
      <?php if ($editing): ?><a href="gallery.php" class="btn btn-sm btn-outline">Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-group">
          <label for="title">Photo Title *</label>
          <input type="text" id="title" name="title" class="form-control" required value="<?= e($editing['title'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label for="description">Caption / Subtitle</label>
          <input type="text" id="description" name="description" class="form-control" value="<?= e($editing['description'] ?? '') ?>">
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="category">Filter Category</label>
            <select id="category" name="category" class="form-control">
              <?php foreach ($categories as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= ($editing['category'] ?? 'cat-elite') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="badge_label">Overlay Badge</label>
            <input type="text" id="badge_label" name="badge_label" class="form-control" value="<?= e($editing['badge_label'] ?? 'Academy') ?>">
          </div>
        </div>

        <?php
          render_image_picker(
            'image_file',
            'image_url',
            'Gallery Photo',
            $editing['image_url'] ?? '',
            !$editing,
            'Choose photo from computer or phone (JPG, PNG, WEBP, GIF • Max 5 MB)'
          );
        ?>

        <div class="form-group">
          <label for="sort_order">Sort Order</label>
          <input type="number" id="sort_order" name="sort_order" class="form-control" value="<?= (int) ($editing['sort_order'] ?? 0) ?>">
        </div>

        <div class="form-group">
          <label class="form-check">
            <input type="checkbox" name="is_visible" value="1" <?= !isset($editing) || (int) $editing['is_visible'] === 1 ? 'checked' : '' ?>>
            <span>Visible in public gallery</span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-upload"></i> <?= $editing ? 'Update Photo' : 'Add to Gallery' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Gallery Items (<?= count($items) ?>)</h2>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Preview</th>
            <th>Title &amp; Caption</th>
            <th>Category</th>
            <th>Visible</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$items): ?>
            <tr><td colspan="5" style="text-align:center; padding:24px; color:#64748b;">No gallery photos yet.</td></tr>
          <?php else: ?>
            <?php foreach ($items as $item): ?>
              <tr>
                <td><img src="<?= e(portal_img_src($item['image_url'])) ?>" alt="" class="thumb-img"></td>
                <td>
                  <strong><?= e($item['title']) ?></strong><br>
                  <small style="color:#64748b;"><?= e($item['description']) ?></small>
                </td>
                <td><span class="badge badge-info"><?= e($categories[$item['category']] ?? $item['category']) ?></span></td>
                <td><span class="badge badge-<?= (int) $item['is_visible'] === 1 ? 'success' : 'muted' ?>"><?= (int) $item['is_visible'] === 1 ? 'Yes' : 'Hidden' ?></span></td>
                <td>
                  <div class="actions-cell">
                    <a href="gallery.php?edit=<?= (int) $item['id'] ?>" class="btn btn-sm btn-outline"><i class="fa fa-pencil"></i></a>
                    <form method="post" style="display:inline;" data-confirm="Remove this photo from gallery?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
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

<?php
/**
 * Arusha Dream Football Centre - News & Updates Manager
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

require_auth();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $oldStmt = $pdo->prepare('SELECT image_url FROM news_articles WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $id]);
            $oldImg = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare('DELETE FROM news_articles WHERE id = :id');
            $stmt->execute([':id' => $id]);
            adfc_delete_uploaded_file($pdo, $oldImg);
            set_flash('success', 'News article and its uploaded image deleted.');
            redirect('news.php');
        }

        if ($action === 'toggle') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('UPDATE news_articles SET is_published = IF(is_published = 1, 0, 1) WHERE id = :id');
            $stmt->execute([':id' => $id]);
            set_flash('success', 'Article publish status updated.');
            redirect('news.php');
        }

        $id            = (int) ($_POST['id'] ?? 0);
        $title         = trim($_POST['title'] ?? '');
        $category      = trim($_POST['category'] ?? 'Centre Update');
        $summary       = trim($_POST['summary'] ?? '');
        $content       = trim($_POST['content'] ?? '');
        $publishedDate = trim($_POST['published_date'] ?? date('Y-m-d'));
        $isPublished   = isset($_POST['is_published']) ? 1 : 0;
        $imageUrl      = trim($_POST['image_url'] ?? '') ?: 'images/client/stadium-coaches-lineup.jpg';

        if ($title === '' || $summary === '') {
            throw new RuntimeException('Title and summary are required.');
        }

        $uploaded = handle_image_upload('image_file', 'news');
        if ($uploaded !== null) {
            $imageUrl = $uploaded;
        }

        $slugBase = slugify($title);

        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT image_url FROM news_articles WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $id]);
            $prevImg = (string) ($oldStmt->fetchColumn() ?: '');

            $stmt = $pdo->prepare(
                'UPDATE news_articles
                 SET title = :title, category = :category, summary = :summary, content = :content,
                     image_url = :image_url, published_date = :published_date, is_published = :is_published
                 WHERE id = :id'
            );
            $stmt->execute([
                ':title'          => $title,
                ':category'       => $category,
                ':summary'        => $summary,
                ':content'        => $content !== '' ? $content : $summary,
                ':image_url'      => $imageUrl,
                ':published_date' => $publishedDate,
                ':is_published'   => $isPublished,
                ':id'             => $id,
            ]);
            if ($prevImg !== '' && $prevImg !== $imageUrl) {
                adfc_delete_uploaded_file($pdo, $prevImg);
            }
            set_flash('success', 'News article updated successfully.');
        } else {
            // Ensure unique slug
            $slug = $slugBase;
            $check = $pdo->prepare('SELECT COUNT(*) FROM news_articles WHERE slug = :slug');
            $check->execute([':slug' => $slug]);
            if ((int) $check->fetchColumn() > 0) {
                $slug .= '-' . time();
            }

            $stmt = $pdo->prepare(
                'INSERT INTO news_articles (title, slug, category, summary, content, image_url, published_date, is_published)
                 VALUES (:title, :slug, :category, :summary, :content, :image_url, :published_date, :is_published)'
            );
            $stmt->execute([
                ':title'          => $title,
                ':slug'           => $slug,
                ':category'       => $category,
                ':summary'        => $summary,
                ':content'        => $content !== '' ? $content : $summary,
                ':image_url'      => $imageUrl,
                ':published_date' => $publishedDate,
                ':is_published'   => $isPublished,
            ]);
            set_flash('success', 'News article published successfully.');
        }

        redirect('news.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('news.php' . (!empty($_POST['id']) ? '?edit=' . (int) $_POST['id'] : ''));
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM news_articles WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$articles = $pdo->query('SELECT * FROM news_articles ORDER BY published_date DESC, id DESC')->fetchAll();

render_portal_header('News & Updates', 'news', $pdo);
?>

<div class="portal-grid-2">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Article #' . (int) $editing['id'] : 'Add News Article' ?></h2>
      <?php if ($editing): ?><a href="news.php" class="btn btn-sm btn-outline">Cancel Edit</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-group">
          <label for="title">Headline / Title *</label>
          <input type="text" id="title" name="title" class="form-control" required value="<?= e($editing['title'] ?? '') ?>">
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="category">Category</label>
            <input type="text" id="category" name="category" class="form-control" placeholder="e.g. Milestone, Match Report" value="<?= e($editing['category'] ?? 'Centre Update') ?>">
          </div>
          <div class="form-group">
            <label for="published_date">Publish Date *</label>
            <input type="date" id="published_date" name="published_date" class="form-control" required value="<?= e($editing['published_date'] ?? date('Y-m-d')) ?>">
          </div>
        </div>

        <div class="form-group">
          <label for="summary">Short Summary *</label>
          <textarea id="summary" name="summary" class="form-control" required><?= e($editing['summary'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
          <label for="content">Full Article Body</label>
          <textarea id="content" name="content" class="form-control" style="min-height:130px;"><?= e($editing['content'] ?? '') ?></textarea>
        </div>

        <?php
          render_image_picker(
            'image_file',
            'image_url',
            'Cover Photo',
            $editing['image_url'] ?? '',
            false,
            'Upload from computer or phone (JPG, PNG, WEBP, GIF • Max 5 MB)'
          );
        ?>

        <div class="form-group">
          <label class="form-check">
            <input type="checkbox" name="is_published" value="1" <?= !isset($editing) || (int) $editing['is_published'] === 1 ? 'checked' : '' ?>>
            <span>Published (visible on website &amp; public API)</span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-save"></i> <?= $editing ? 'Update Article' : 'Save Article' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>All News Articles (<?= count($articles) ?>)</h2>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Image</th>
            <th>Title &amp; Category</th>
            <th>Date</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$articles): ?>
            <tr><td colspan="5" style="text-align:center; padding:24px; color:#64748b;">No news articles yet.</td></tr>
          <?php else: ?>
            <?php foreach ($articles as $a): ?>
              <tr>
                <td><img src="<?= e(portal_img_src($a['image_url'])) ?>" alt="" class="thumb-img"></td>
                <td>
                  <strong><?= e($a['title']) ?></strong><br>
                  <small style="color:#64748b;"><?= e($a['category']) ?></small>
                </td>
                <td style="white-space:nowrap;"><?= e($a['published_date']) ?></td>
                <td>
                  <span class="badge badge-<?= (int) $a['is_published'] === 1 ? 'success' : 'muted' ?>">
                    <?= (int) $a['is_published'] === 1 ? 'Published' : 'Draft' ?>
                  </span>
                </td>
                <td>
                  <div class="actions-cell">
                    <a href="news.php?edit=<?= (int) $a['id'] ?>" class="btn btn-sm btn-outline" title="Edit"><i class="fa fa-pencil"></i></a>
                    <form method="post" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline" title="Toggle publish"><i class="fa fa-eye"></i></button>
                    </form>
                    <form method="post" style="display:inline;" data-confirm="Delete this news article?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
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
</div>

<?php render_portal_footer(); ?>

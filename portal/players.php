<?php
/**
 * Arusha Dream Football Centre - Individual Key Players & Videos Manager
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

require_auth();
$pdo = getDB();

$catLabels = [
    'u20'   => 'Under-20 Squad (17-20 Yrs)',
    'u5-15' => 'Ages 5 to 15 Years',
    'women' => 'Girls & Women\'s Squad',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM players WHERE id = :id');
            $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            set_flash('success', 'Player profile deleted.');
            redirect('players.php');
        }

        $id            = (int) ($_POST['id'] ?? 0);
        $fullName      = trim($_POST['full_name'] ?? '');
        $jersey        = trim($_POST['jersey_number'] ?? '');
        $category      = $_POST['category'] ?? 'u20';
        $position      = trim($_POST['position'] ?? '');
        $preferredFoot = trim($_POST['preferred_foot'] ?? 'Right');
        $strengths     = trim($_POST['strengths'] ?? '');
        $bio           = trim($_POST['bio'] ?? '');
        $photoUrl      = trim($_POST['photo_url'] ?? '') ?: 'images/client/player-star-green.jpg';
        $videoUrl      = trim($_POST['video_url'] ?? '');
        $isFeatured    = isset($_POST['is_featured']) ? 1 : 0;

        if (!isset($catLabels[$category])) {
            $category = 'u20';
        }
        if ($fullName === '' || $position === '') {
            throw new RuntimeException('Player name/title and position are required.');
        }

        $uploaded = handle_image_upload('photo_file', 'player');
        if ($uploaded !== null) {
            $photoUrl = $uploaded;
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE players
                 SET full_name = :full_name, jersey_number = :jersey, category = :category, position = :position,
                     preferred_foot = :foot, strengths = :strengths, bio = :bio, photo_url = :photo_url,
                     video_url = :video_url, is_featured = :is_featured
                 WHERE id = :id'
            );
            $stmt->execute([
                ':full_name'   => $fullName,
                ':jersey'      => $jersey,
                ':category'    => $category,
                ':position'    => $position,
                ':foot'        => $preferredFoot,
                ':strengths'   => $strengths,
                ':bio'         => $bio,
                ':photo_url'   => $photoUrl,
                ':video_url'   => $videoUrl,
                ':is_featured' => $isFeatured,
                ':id'          => $id,
            ]);
            set_flash('success', 'Player profile updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO players (full_name, jersey_number, category, position, preferred_foot, strengths, bio, photo_url, video_url, is_featured)
                 VALUES (:full_name, :jersey, :category, :position, :foot, :strengths, :bio, :photo_url, :video_url, :is_featured)'
            );
            $stmt->execute([
                ':full_name'   => $fullName,
                ':jersey'      => $jersey,
                ':category'    => $category,
                ':position'    => $position,
                ':foot'        => $preferredFoot,
                ':strengths'   => $strengths,
                ':bio'         => $bio,
                ':photo_url'   => $photoUrl,
                ':video_url'   => $videoUrl,
                ':is_featured' => $isFeatured,
            ]);
            set_flash('success', 'New player profile added.');
        }
        redirect('players.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('players.php' . (!empty($_POST['id']) ? '?edit=' . (int) $_POST['id'] : ''));
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM players WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$filterCat = $_GET['cat'] ?? '';
if (isset($catLabels[$filterCat])) {
    $stmt = $pdo->prepare('SELECT * FROM players WHERE category = :cat ORDER BY id DESC');
    $stmt->execute([':cat' => $filterCat]);
    $players = $stmt->fetchAll();
} else {
    $players = $pdo->query('SELECT * FROM players ORDER BY id DESC')->fetchAll();
}

render_portal_header('Individual Key Players & Videos', 'players', $pdo);
?>

<div class="portal-grid-2">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Player #' . (int) $editing['id'] : 'Add Key Player' ?></h2>
      <?php if ($editing): ?><a href="players.php" class="btn btn-sm btn-outline">Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-row-2">
          <div class="form-group">
            <label for="full_name">Player Name / Profile Title *</label>
            <input type="text" id="full_name" name="full_name" class="form-control" required value="<?= e($editing['full_name'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="jersey_number">Jersey #</label>
            <input type="text" id="jersey_number" name="jersey_number" class="form-control" placeholder="e.g. 10" value="<?= e($editing['jersey_number'] ?? '') ?>">
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="category">Squad Category *</label>
            <select id="category" name="category" class="form-control">
              <?php foreach ($catLabels as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= ($editing['category'] ?? 'u20') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="position">Position *</label>
            <input type="text" id="position" name="position" class="form-control" placeholder="e.g. Attacking Midfield" required value="<?= e($editing['position'] ?? '') ?>">
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="preferred_foot">Preferred Foot</label>
            <input type="text" id="preferred_foot" name="preferred_foot" class="form-control" value="<?= e($editing['preferred_foot'] ?? 'Right') ?>">
          </div>
          <div class="form-group">
            <label for="strengths">Key Strengths</label>
            <input type="text" id="strengths" name="strengths" class="form-control" placeholder="Vision, Pace, Finishing" value="<?= e($editing['strengths'] ?? '') ?>">
          </div>
        </div>

        <div class="form-group">
          <label for="bio">Scouting Bio / Notes</label>
          <textarea id="bio" name="bio" class="form-control"><?= e($editing['bio'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
          <label for="video_url">Highlight Video URL (YouTube / Vimeo / MP4)</label>
          <input type="url" id="video_url" name="video_url" class="form-control" placeholder="https://youtube.com/watch?v=..." value="<?= e($editing['video_url'] ?? '') ?>">
        </div>

        <?php
          render_image_picker(
            'photo_file',
            'photo_url',
            'Player Photo',
            $editing['photo_url'] ?? '',
            false,
            'Upload from computer or phone (JPG, PNG, WEBP, GIF • Max 5 MB)'
          );
        ?>

        <div class="form-group">
          <label class="form-check">
            <input type="checkbox" name="is_featured" value="1" <?= !isset($editing) || (int) $editing['is_featured'] === 1 ? 'checked' : '' ?>>
            <span>Featured on Key Players Showcase</span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-save"></i> <?= $editing ? 'Update Player' : 'Add Player' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Key Players (<?= count($players) ?>)</h2>
      <div class="filter-tabs">
        <a href="players.php" class="filter-tab <?= $filterCat === '' ? 'active' : '' ?>">All</a>
        <?php foreach ($catLabels as $k => $lbl): ?>
          <a href="players.php?cat=<?= e($k) ?>" class="filter-tab <?= $filterCat === $k ? 'active' : '' ?>"><?= e(strtoupper($k)) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Photo</th>
            <th>Player</th>
            <th>Category</th>
            <th>Position</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$players): ?>
            <tr><td colspan="5" style="text-align:center; padding:24px; color:#64748b;">No players found.</td></tr>
          <?php else: ?>
            <?php foreach ($players as $p): ?>
              <tr>
                <td><img src="<?= e(portal_img_src($p['photo_url'])) ?>" alt="" class="thumb-img"></td>
                <td>
                  <strong><?= e($p['full_name']) ?></strong>
                  <?php if ($p['jersey_number'] !== ''): ?><span class="badge badge-info">#<?= e($p['jersey_number']) ?></span><?php endif; ?>
                  <?php if ($p['video_url'] !== ''): ?><br><small><a href="<?= e($p['video_url']) ?>" target="_blank"><i class="fa fa-play-circle"></i> Video Link</a></small><?php endif; ?>
                </td>
                <td><span class="badge badge-success"><?= e($catLabels[$p['category']] ?? $p['category']) ?></span></td>
                <td><?= e($p['position']) ?></td>
                <td>
                  <div class="actions-cell">
                    <a href="players.php?edit=<?= (int) $p['id'] ?>" class="btn btn-sm btn-outline"><i class="fa fa-pencil"></i></a>
                    <form method="post" style="display:inline;" data-confirm="Delete this player profile?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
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

<?php
/**
 * Arusha Dream Football Centre - Friendly Matches & Fixture Calendar Manager
 *
 * The earliest upcoming match automatically powers the "Next Match Fixture"
 * countdown banner on index.html!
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
            $stmt = $pdo->prepare('DELETE FROM matches WHERE id = :id');
            $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            set_flash('success', 'Match fixture removed.');
            redirect('matches.php');
        }

        $id            = (int) ($_POST['id'] ?? 0);
        $title         = trim($_POST['title'] ?? '');
        $homeTeam      = trim($_POST['home_team'] ?? 'Arusha Dream FC');
        $opponent      = trim($_POST['opponent'] ?? '');
        $homeCrest     = trim($_POST['home_crest'] ?? '') ?: 'images/client/logo-official.png';
        $opponentCrest = trim($_POST['opponent_crest'] ?? '') ?: 'images/client/opponent-crest.svg';
        $matchDate     = str_replace('T', ' ', trim($_POST['match_date'] ?? date('Y-m-d 16:00:00')));
        if (strlen($matchDate) === 16) {
            $matchDate .= ':00';
        }
        $venue      = trim($_POST['venue'] ?? 'Aga Khan Ground, Arusha');
        $category   = trim($_POST['category'] ?? 'Adults League');
        $score      = trim($_POST['score'] ?? '');
        $status     = $_POST['status'] ?? 'upcoming';
        $caption    = trim($_POST['caption'] ?? '');
        $imageUrl   = trim($_POST['image_url'] ?? '') ?: 'images/client/friendly-geita-gold-agakhan.jpg';
        $isFeatured = isset($_POST['is_featured']) ? 1 : 0;

        if (!in_array($status, ['upcoming', 'completed', 'cancelled'], true)) {
            $status = 'upcoming';
        }
        if ($opponent === '') {
            throw new RuntimeException('Opponent name is required.');
        }
        if ($title === '') {
            $title = $homeTeam . ' vs ' . $opponent;
        }

        $uploaded = handle_image_upload('image_file', 'match');
        if ($uploaded !== null) {
            $imageUrl = $uploaded;
        }
        $uploadedOppCrest = handle_image_upload('opponent_crest_file', 'crest');
        if ($uploadedOppCrest !== null) {
            $opponentCrest = $uploadedOppCrest;
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE matches
                 SET title = :title, home_team = :home_team, opponent = :opponent,
                     home_crest = :home_crest, opponent_crest = :opp_crest,
                     match_date = :match_date, venue = :venue, category = :category,
                     score = :score, status = :status, caption = :caption,
                     image_url = :image_url, is_featured = :is_featured
                 WHERE id = :id'
            );
            $stmt->execute([
                ':title'       => $title,
                ':home_team'   => $homeTeam,
                ':opponent'    => $opponent,
                ':home_crest'  => $homeCrest,
                ':opp_crest'   => $opponentCrest,
                ':match_date'  => $matchDate,
                ':venue'       => $venue,
                ':category'    => $category,
                ':score'       => $score,
                ':status'      => $status,
                ':caption'     => $caption,
                ':image_url'   => $imageUrl,
                ':is_featured' => $isFeatured,
                ':id'          => $id,
            ]);
            set_flash('success', 'Match updated successfully.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO matches (title, home_team, opponent, home_crest, opponent_crest, match_date, venue, category, score, status, caption, image_url, is_featured)
                 VALUES (:title, :home_team, :opponent, :home_crest, :opp_crest, :match_date, :venue, :category, :score, :status, :caption, :image_url, :is_featured)'
            );
            $stmt->execute([
                ':title'       => $title,
                ':home_team'   => $homeTeam,
                ':opponent'    => $opponent,
                ':home_crest'  => $homeCrest,
                ':opp_crest'   => $opponentCrest,
                ':match_date'  => $matchDate,
                ':venue'       => $venue,
                ':category'    => $category,
                ':score'       => $score,
                ':status'      => $status,
                ':caption'     => $caption,
                ':image_url'   => $imageUrl,
                ':is_featured' => $isFeatured,
            ]);
            set_flash('success', 'Match fixture added to calendar.');
        }
        redirect('matches.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('matches.php' . (!empty($_POST['id']) ? '?edit=' . (int) $_POST['id'] : ''));
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM matches WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$nextAutoMatch = $pdo->query(
    "SELECT * FROM matches WHERE status = 'upcoming' AND match_date >= NOW() ORDER BY match_date ASC LIMIT 1"
)->fetch();

$matches = $pdo->query('SELECT * FROM matches ORDER BY match_date DESC, id DESC')->fetchAll();

render_portal_header('Matches & Fixture Calendar', 'matches', $pdo);
?>

<div class="info-box" style="margin-bottom:18px;">
  <i class="fa fa-clock-o" style="color:#16a34a;"></i>
  <strong>Automatic "Next Match Fixture" Sync:</strong>
  <?php if ($nextAutoMatch): ?>
    The homepage countdown is currently locked onto <strong><?= e($nextAutoMatch['home_team']) ?> vs <?= e($nextAutoMatch['opponent']) ?></strong>
    on <strong><?= e(date('d M Y, H:i', strtotime($nextAutoMatch['match_date']))) ?></strong> at <strong><?= e($nextAutoMatch['venue']) ?></strong>.
  <?php else: ?>
    Add an <strong>Upcoming</strong> match with a future date/time below and the homepage "Next Match Fixture" countdown will update automatically!
  <?php endif; ?>
</div>

<div class="portal-grid-2">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Match #' . (int) $editing['id'] : 'Schedule / Record Match' ?></h2>
      <?php if ($editing): ?><a href="matches.php" class="btn btn-sm btn-outline">Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-row-2">
          <div class="form-group">
            <label for="home_team">Our Team / Home Label *</label>
            <input type="text" id="home_team" name="home_team" class="form-control" required value="<?= e($editing['home_team'] ?? 'Arusha Dream FC') ?>">
          </div>
          <div class="form-group">
            <label for="opponent">Opponent *</label>
            <input type="text" id="opponent" name="opponent" class="form-control" required placeholder="e.g. Sakina Stars FC" value="<?= e($editing['opponent'] ?? '') ?>">
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="title">Fixture Headline (auto if blank)</label>
            <input type="text" id="title" name="title" class="form-control" placeholder="e.g. ADFC Senior vs Sakina Stars FC" value="<?= e($editing['title'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="category">Competition / Squad</label>
            <input type="text" id="category" name="category" class="form-control" value="<?= e($editing['category'] ?? 'Adults League') ?>">
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="match_date">Date &amp; Kickoff *</label>
            <input type="datetime-local" id="match_date" name="match_date" class="form-control" required
                   value="<?= e($editing ? date('Y-m-d\TH:i', strtotime($editing['match_date'])) : date('Y-m-d\T16:00', strtotime('+3 days'))) ?>">
          </div>
          <div class="form-group">
            <label for="status">Status</label>
            <select id="status" name="status" class="form-control">
              <option value="upcoming" <?= ($editing['status'] ?? 'upcoming') === 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
              <option value="completed" <?= ($editing['status'] ?? '') === 'completed' ? 'selected' : '' ?>>Completed</option>
              <option value="cancelled" <?= ($editing['status'] ?? '') === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
            </select>
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="venue">Venue</label>
            <input type="text" id="venue" name="venue" class="form-control" value="<?= e($editing['venue'] ?? 'Aga Khan Ground, Arusha') ?>">
          </div>
          <div class="form-group">
            <label for="score">Score / Result (if played)</label>
            <input type="text" id="score" name="score" class="form-control" placeholder="e.g. 2 - 1" value="<?= e($editing['score'] ?? '') ?>">
          </div>
        </div>

        <input type="hidden" name="home_crest" value="<?= e($editing['home_crest'] ?? 'images/client/logo-official.png') ?>">

        <?php
          render_image_picker(
            'opponent_crest_file',
            'opponent_crest',
            'Opponent Club Crest (Optional)',
            $editing['opponent_crest'] ?? '',
            false,
            'Upload opponent badge/crest from computer or phone'
          );
        ?>

        <div class="form-group">
          <label for="caption">Match Summary / Photo Caption</label>
          <textarea id="caption" name="caption" class="form-control"><?= e($editing['caption'] ?? '') ?></textarea>
        </div>

        <?php
          render_image_picker(
            'image_file',
            'image_url',
            'Match Photo',
            $editing['image_url'] ?? '',
            false,
            'Upload matchday photo from computer or phone (Max 5 MB)'
          );
        ?>

        <div class="form-group">
          <label class="form-check">
            <input type="checkbox" name="is_featured" value="1" <?= !empty($editing['is_featured']) ? 'checked' : '' ?>>
            <span>Feature this fixture on Matches page</span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-save"></i> <?= $editing ? 'Update Match' : 'Save Match' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Calendar Fixtures &amp; Results (<?= count($matches) ?>)</h2>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Photo</th>
            <th>Fixture</th>
            <th>Date &amp; Venue</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$matches): ?>
            <tr><td colspan="5" style="text-align:center; padding:24px; color:#64748b;">No matches recorded yet.</td></tr>
          <?php else: ?>
            <?php foreach ($matches as $m): ?>
              <tr>
                <td><img src="<?= e(portal_img_src($m['image_url'])) ?>" alt="" class="thumb-img"></td>
                <td>
                  <strong><?= e($m['home_team']) ?> vs <?= e($m['opponent']) ?></strong>
                  <?php if ($nextAutoMatch && (int) $nextAutoMatch['id'] === (int) $m['id']): ?>
                    <span class="badge badge-warning">Next Countdown</span>
                  <?php endif; ?>
                  <br>
                  <small style="color:#64748b;"><?= e($m['category']) ?><?= $m['score'] !== '' ? ' • Result: ' . e($m['score']) : '' ?></small>
                </td>
                <td>
                  <?= e(date('d M Y, H:i', strtotime($m['match_date']))) ?><br>
                  <small style="color:#64748b;"><?= e($m['venue']) ?></small>
                </td>
                <td>
                  <span class="badge badge-<?= $m['status'] === 'upcoming' ? 'info' : ($m['status'] === 'completed' ? 'success' : 'danger') ?>">
                    <?= e($m['status']) ?>
                  </span>
                </td>
                <td>
                  <div class="actions-cell">
                    <a href="matches.php?edit=<?= (int) $m['id'] ?>" class="btn btn-sm btn-outline"><i class="fa fa-pencil"></i></a>
                    <form method="post" style="display:inline;" data-confirm="Delete this match fixture?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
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

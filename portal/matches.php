<?php
/**
 * Arusha Dream Football Centre - Automatic Matches, Live Status & Results Board
 *
 * Lifecycle is 100% automatic based on match kickoff datetime (EAT / UTC+3):
 *   - Before kickoff              -> Upcoming (countdown ticks to closest fixture)
 *   - Kickoff to Kickoff + 90 min -> LIVE NOW
 *   - After 90 min, no score      -> Completed (moves off upcoming calendar to Admin Results Board, hidden from public)
 *   - After 90 min, score filled  -> Published Result (visible on public pages)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/match_lifecycle.php';
require_once __DIR__ . '/includes/layout.php';

require_auth();
$pdo = getDB();
sync_match_statuses($pdo);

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

        if ($action === 'publish_result') {
            $id    = (int) ($_POST['id'] ?? 0);
            $score = trim($_POST['score'] ?? '');
            if ($score === '') {
                throw new RuntimeException('Please enter the final score before publishing (e.g. 2 - 1).');
            }
            $stmt = $pdo->prepare("UPDATE matches SET score = :score, status = 'completed' WHERE id = :id");
            $stmt->execute([':score' => $score, ':id' => $id]);
            set_flash('success', 'Match result (' . $score . ') published to public pages!');
            redirect('matches.php');
        }

        if ($action === 'toggle_cancel') {
            $id = (int) ($_POST['id'] ?? 0);
            $cur = $pdo->prepare('SELECT status, match_date FROM matches WHERE id = :id');
            $cur->execute([':id' => $id]);
            $row = $cur->fetch();
            if ($row) {
                if ($row['status'] === 'cancelled') {
                    $kickoff = strtotime((string) $row['match_date']);
                    $restored = ($kickoff !== false && time() >= $kickoff + ADFC_MATCH_DURATION_SECONDS) ? 'completed' : 'upcoming';
                    $pdo->prepare('UPDATE matches SET status = :st WHERE id = :id')->execute([':st' => $restored, ':id' => $id]);
                    set_flash('success', 'Fixture restored to calendar.');
                } else {
                    $pdo->prepare("UPDATE matches SET status = 'cancelled' WHERE id = :id")->execute([':id' => $id]);
                    set_flash('success', 'Fixture marked as cancelled.');
                }
            }
            redirect('matches.php');
        }

        $id            = (int) ($_POST['id'] ?? 0);
        $homeTeam      = trim($_POST['home_team'] ?? 'Arusha Dream FC') ?: 'Arusha Dream FC';
        $opponent      = trim($_POST['opponent'] ?? '');
        $title         = $homeTeam . ' vs ' . $opponent;
        $homeCrest     = trim($_POST['home_crest'] ?? '') ?: 'images/client/logo-official.png';
        $opponentCrest = trim($_POST['opponent_crest'] ?? '') ?: 'images/client/opponent-crest.svg';
        $matchDate     = str_replace('T', ' ', trim($_POST['match_date'] ?? date('Y-m-d 16:00:00')));
        if (strlen($matchDate) === 16) {
            $matchDate .= ':00';
        }
        $venue      = trim($_POST['venue'] ?? 'Aga Khan Ground, Arusha');
        $category   = trim($_POST['category'] ?? 'Adults League');
        $score      = trim($_POST['score'] ?? '');
        $caption    = trim($_POST['caption'] ?? '');
        $imageUrl   = trim($_POST['image_url'] ?? '') ?: 'images/client/friendly-geita-gold-agakhan.jpg';
        $isFeatured = isset($_POST['is_featured']) ? 1 : 0;

        if ($opponent === '') {
            throw new RuntimeException('Opponent name is required.');
        }

        // Automatically derive status from kickoff time + 90 minutes (never manual!)
        $kickoffTs = strtotime($matchDate);
        $autoStatus = ($kickoffTs !== false && time() >= ($kickoffTs + ADFC_MATCH_DURATION_SECONDS))
            ? 'completed'
            : 'upcoming';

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
                ':status'      => $autoStatus,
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
                ':status'      => $autoStatus,
                ':caption'     => $caption,
                ':image_url'   => $imageUrl,
                ':is_featured' => $isFeatured,
            ]);
            set_flash('success', 'Match fixture scheduled on the calendar.');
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

$allMatches = $pdo->query('SELECT * FROM matches ORDER BY match_date ASC, id ASC')->fetchAll();

$liveAndUpcoming = [];
$awaitingResults = [];
$publishedResults = [];
$cancelledMatches = [];

foreach ($allMatches as $m) {
    $m = decorate_match_row($m);
    switch ($m['live_state']) {
        case 'live':
        case 'upcoming':
            $liveAndUpcoming[] = $m;
            break;
        case 'awaiting_result':
            $awaitingResults[] = $m;
            break;
        case 'completed':
            $publishedResults[] = $m;
            break;
        case 'cancelled':
            $cancelledMatches[] = $m;
            break;
    }
}

// Published results newest first
$publishedResults = array_reverse($publishedResults);
$nextActiveMatch  = $liveAndUpcoming[0] ?? null;

render_portal_header('Matches, Calendar & Results Board', 'matches', $pdo);
?>

<div class="info-box" style="margin-bottom:18px;">
  <i class="fa fa-clock-o" style="color:#16a34a;"></i>
  <strong>Automatic Match Lifecycle (EAT / UTC+3):</strong>
  <?php if ($nextActiveMatch): ?>
    <?php if ($nextActiveMatch['live_state'] === 'live'): ?>
      <span class="badge badge-danger">LIVE NOW</span>
      <strong><?= e($nextActiveMatch['home_team']) ?> vs <?= e($nextActiveMatch['opponent']) ?></strong> (<?= (int) $nextActiveMatch['elapsed_min'] ?>' min at <?= e($nextActiveMatch['venue']) ?>).
    <?php else: ?>
      Next countdown fixture: <strong><?= e($nextActiveMatch['home_team']) ?> vs <?= e($nextActiveMatch['opponent']) ?></strong>
      on <strong><?= e(date('d M Y, H:i', strtotime($nextActiveMatch['match_date']))) ?></strong> at <strong><?= e($nextActiveMatch['venue']) ?></strong>.
    <?php endif; ?>
  <?php else: ?>
    No upcoming match scheduled — the homepage cleanly displays <strong>No Scheduled Match</strong> until you add one below.
  <?php endif; ?>
</div>

<?php if ($awaitingResults): ?>
<div class="card" style="border:2px solid #f59e0b; border-left:6px solid #d97706;">
  <div class="card-header" style="background:#fffbeb;">
    <h2 style="color:#92400e;"><i class="fa fa-clipboard"></i> Results Board — Completed Matches Awaiting Score (<?= count($awaitingResults) ?>)</h2>
    <span class="badge badge-warning">Hidden from Public Until Score Filled</span>
  </div>
  <div class="table-wrap">
    <table class="portal-table">
      <thead>
        <tr>
          <th>Completed Match</th>
          <th>Kickoff &amp; Venue</th>
          <th>Status</th>
          <th>Enter Final Score &amp; Publish</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($awaitingResults as $m): ?>
          <tr>
            <td>
              <strong><?= e($m['home_team']) ?> vs <?= e($m['opponent']) ?></strong><br>
              <small style="color:#64748b;"><?= e($m['category']) ?></small>
            </td>
            <td>
              <?= e(date('d M Y, H:i', strtotime($m['match_date']))) ?><br>
              <small style="color:#64748b;"><?= e($m['venue']) ?></small>
            </td>
            <td><span class="badge badge-warning">Match Completed • Needs Result</span></td>
            <td>
              <form method="post" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="publish_result">
                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                <input type="text" name="score" class="form-control" style="max-width:130px; padding:6px 10px;" placeholder="e.g. 2 - 1" required>
                <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-check-circle"></i> Publish Result</button>
                <a href="matches.php?edit=<?= (int) $m['id'] ?>" class="btn btn-sm btn-outline" title="Edit details"><i class="fa fa-pencil"></i></a>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="portal-grid-2">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Match #' . (int) $editing['id'] : 'Schedule New Match' ?></h2>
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
            <label for="category">Competition / Squad</label>
            <input type="text" id="category" name="category" class="form-control" value="<?= e($editing['category'] ?? 'Adults League') ?>">
          </div>
          <div class="form-group">
            <label for="match_date">Match Date &amp; Kickoff (EAT) *</label>
            <input type="datetime-local" id="match_date" name="match_date" class="form-control" required
                   value="<?= e($editing ? date('Y-m-d\TH:i', strtotime($editing['match_date'])) : date('Y-m-d\T16:00', strtotime('+3 days'))) ?>">
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="venue">Venue</label>
            <input type="text" id="venue" name="venue" class="form-control" value="<?= e($editing['venue'] ?? 'Aga Khan Ground, Arusha') ?>">
          </div>
          <div class="form-group">
            <label for="score">Final Score (fill after full time)</label>
            <input type="text" id="score" name="score" class="form-control" placeholder="Leave blank if upcoming" value="<?= e($editing['score'] ?? '') ?>">
          </div>
        </div>

        <div class="help-text" style="margin:-6px 0 14px;">
          Status updates automatically: <strong>Upcoming</strong> before kickoff &rarr; <strong>Live Now</strong> for 90 minutes &rarr; <strong>Results Board</strong> after 90 minutes until score is entered.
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
          <i class="fa fa-save"></i> <?= $editing ? 'Update Match' : 'Save to Match Calendar' ?>
        </button>
      </form>
    </div>
  </div>

  <div>
    <!-- Upcoming & Live Fixtures Calendar -->
    <div class="card">
      <div class="card-header">
        <h2>Upcoming &amp; Live Calendar (<?= count($liveAndUpcoming) ?>)</h2>
      </div>
      <div class="table-wrap">
        <table class="portal-table">
          <thead>
            <tr>
              <th>Photo</th>
              <th>Fixture</th>
              <th>Kickoff &amp; Venue</th>
              <th>Auto Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$liveAndUpcoming): ?>
              <tr><td colspan="5" style="text-align:center; padding:24px; color:#64748b;">No upcoming matches scheduled.</td></tr>
            <?php else: ?>
              <?php foreach ($liveAndUpcoming as $idx => $m): ?>
                <tr>
                  <td><img src="<?= e(portal_img_src($m['image_url'])) ?>" alt="" class="thumb-img"></td>
                  <td>
                    <strong><?= e($m['home_team']) ?> vs <?= e($m['opponent']) ?></strong>
                    <?php if ($idx === 0 && $m['live_state'] === 'upcoming'): ?>
                      <span class="badge badge-warning">Next Countdown</span>
                    <?php endif; ?>
                    <br><small style="color:#64748b;"><?= e($m['category']) ?></small>
                  </td>
                  <td>
                    <?= e(date('d M Y, H:i', strtotime($m['match_date']))) ?><br>
                    <small style="color:#64748b;"><?= e($m['venue']) ?></small>
                  </td>
                  <td>
                    <?php if ($m['live_state'] === 'live'): ?>
                      <span class="badge badge-danger"><i class="fa fa-circle"></i> LIVE NOW (<?= (int) $m['elapsed_min'] ?>')</span>
                    <?php else: ?>
                      <span class="badge badge-info">Upcoming</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="actions-cell">
                      <a href="matches.php?edit=<?= (int) $m['id'] ?>" class="btn btn-sm btn-outline" title="Edit"><i class="fa fa-pencil"></i></a>
                      <form method="post" style="display:inline;" data-confirm="Cancel this fixture?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_cancel">
                        <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline" title="Cancel match"><i class="fa fa-ban"></i></button>
                      </form>
                      <form method="post" style="display:inline;" data-confirm="Delete this match fixture?">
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

    <!-- Published Results Archive -->
    <div class="card">
      <div class="card-header">
        <h2>Published Match Results (<?= count($publishedResults) ?>)</h2>
        <span class="badge badge-success">Live on Public Site</span>
      </div>
      <div class="table-wrap">
        <table class="portal-table">
          <thead>
            <tr>
              <th>Fixture &amp; Score</th>
              <th>Date &amp; Venue</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$publishedResults): ?>
              <tr><td colspan="3" style="text-align:center; padding:22px; color:#64748b;">No published match results yet.</td></tr>
            <?php else: ?>
              <?php foreach ($publishedResults as $m): ?>
                <tr>
                  <td>
                    <strong><?= e($m['home_team']) ?> vs <?= e($m['opponent']) ?></strong>
                    <span class="badge badge-success" style="margin-left:6px;"><?= e($m['score']) ?></span>
                    <br><small style="color:#64748b;"><?= e($m['category']) ?></small>
                  </td>
                  <td>
                    <?= e(date('d M Y, H:i', strtotime($m['match_date']))) ?><br>
                    <small style="color:#64748b;"><?= e($m['venue']) ?></small>
                  </td>
                  <td>
                    <div class="actions-cell">
                      <a href="matches.php?edit=<?= (int) $m['id'] ?>" class="btn btn-sm btn-outline"><i class="fa fa-pencil"></i></a>
                      <form method="post" style="display:inline;" data-confirm="Delete this result?">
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

    <?php if ($cancelledMatches): ?>
    <div class="card">
      <div class="card-header">
        <h2>Cancelled Fixtures (<?= count($cancelledMatches) ?>)</h2>
      </div>
      <div class="table-wrap">
        <table class="portal-table">
          <tbody>
            <?php foreach ($cancelledMatches as $m): ?>
              <tr>
                <td><strong><?= e($m['home_team']) ?> vs <?= e($m['opponent']) ?></strong><br><small style="color:#64748b;"><?= e(date('d M Y, H:i', strtotime($m['match_date']))) ?></small></td>
                <td><span class="badge badge-danger">Cancelled</span></td>
                <td>
                  <div class="actions-cell">
                    <form method="post" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle_cancel">
                      <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline">Restore</button>
                    </form>
                    <form method="post" style="display:inline;" data-confirm="Delete permanently?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-danger"><i class="fa fa-trash"></i></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php render_portal_footer(); ?>

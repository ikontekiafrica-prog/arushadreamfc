<?php
/**
 * Arusha Dream Football Centre - Automatic Matches, Live Status & Post-Match Report Card
 *
 * Lifecycle is 100% automatic based on kickoff datetime (EAT / UTC+3):
 *   - Before kickoff              -> Upcoming (only team, opponent, date, venue & crest needed)
 *   - Kickoff to Kickoff + 90 min -> LIVE NOW
 *   - After 90 min, no result     -> Automatically leaves upcoming calendar & reveals the
 *                                    Post-Match Results Card (Score + Caption + Match Photo)
 *   - After Admin publishes       -> Appears live on public results pages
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
            $delId = (int) ($_POST['id'] ?? 0);
            $oldStmt = $pdo->prepare('SELECT home_crest, opponent_crest, image_url FROM matches WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $delId]);
            $oldRow = $oldStmt->fetch() ?: [];

            $stmt = $pdo->prepare('DELETE FROM matches WHERE id = :id');
            $stmt->execute([':id' => $delId]);
            adfc_delete_uploaded_files($pdo, [
                $oldRow['home_crest'] ?? '',
                $oldRow['opponent_crest'] ?? '',
                $oldRow['image_url'] ?? '',
            ]);
            set_flash('success', 'Match fixture and its uploaded images removed.');
            redirect('matches.php');
        }

        if ($action === 'publish_result') {
            $id       = (int) ($_POST['id'] ?? 0);
            $score    = trim($_POST['score'] ?? '');
            $caption  = trim($_POST['caption'] ?? '');
            $imageUrl = trim($_POST['image_url'] ?? '');

            if ($score === '') {
                throw new RuntimeException('Please enter the final score before publishing (e.g. 2 - 1).');
            }

            $oldStmt = $pdo->prepare('SELECT image_url FROM matches WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $id]);
            $prevImg = (string) ($oldStmt->fetchColumn() ?: '');

            $uploaded = handle_image_upload('image_file', 'match');
            if ($uploaded !== null) {
                $imageUrl = $uploaded;
            }
            if ($imageUrl === '') {
                $imageUrl = 'images/client/match-live-action.jpg';
            }

            $stmt = $pdo->prepare(
                "UPDATE matches
                 SET score = :score, caption = :caption, image_url = :image_url, status = 'completed'
                 WHERE id = :id"
            );
            $stmt->execute([
                ':score'     => $score,
                ':caption'   => $caption,
                ':image_url' => $imageUrl,
                ':id'        => $id,
            ]);
            if ($prevImg !== '' && $prevImg !== $imageUrl) {
                adfc_delete_uploaded_file($pdo, $prevImg);
            }
            set_flash('success', 'Match result (' . $score . '), caption, and photo published to the public site!');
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

        // Schedule or edit upcoming fixture (pre-match fields only — no photo, score, or caption needed!)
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
        $validGroups = adfc_squad_groups();
        $category   = trim($_POST['category'] ?? '20+Above');
        if (!isset($validGroups[$category])) {
            $category = '20+Above';
        }
        $isFeatured = isset($_POST['is_featured']) ? 1 : 0;

        if ($opponent === '') {
            throw new RuntimeException('Opponent name is required.');
        }

        $kickoffTs  = strtotime($matchDate);
        $autoStatus = ($kickoffTs !== false && time() >= ($kickoffTs + ADFC_MATCH_DURATION_SECONDS))
            ? 'completed'
            : 'upcoming';

        $uploadedOppCrest = handle_image_upload('opponent_crest_file', 'crest');
        if ($uploadedOppCrest !== null) {
            $opponentCrest = $uploadedOppCrest;
        }

        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT home_crest, opponent_crest FROM matches WHERE id = :id LIMIT 1');
            $oldStmt->execute([':id' => $id]);
            $prevRow = $oldStmt->fetch() ?: [];

            $stmt = $pdo->prepare(
                'UPDATE matches
                 SET title = :title, home_team = :home_team, opponent = :opponent,
                     home_crest = :home_crest, opponent_crest = :opp_crest,
                     match_date = :match_date, venue = :venue, category = :category,
                     status = :status, is_featured = :is_featured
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
                ':status'      => $autoStatus,
                ':is_featured' => $isFeatured,
                ':id'          => $id,
            ]);
            if (!empty($prevRow['home_crest']) && $prevRow['home_crest'] !== $homeCrest) {
                adfc_delete_uploaded_file($pdo, (string) $prevRow['home_crest']);
            }
            if (!empty($prevRow['opponent_crest']) && $prevRow['opponent_crest'] !== $opponentCrest) {
                adfc_delete_uploaded_file($pdo, (string) $prevRow['opponent_crest']);
            }
            set_flash('success', 'Fixture updated successfully.');
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO matches (title, home_team, opponent, home_crest, opponent_crest, match_date, venue, category, score, status, caption, image_url, is_featured)
                 VALUES (:title, :home_team, :opponent, :home_crest, :opp_crest, :match_date, :venue, :category, '', :status, '', '', :is_featured)"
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
                ':status'      => $autoStatus,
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

// Optional: open the special post-match card for editing an already-published result
$editingReport = null;
if (isset($_GET['report'])) {
    $stmt = $pdo->prepare('SELECT * FROM matches WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['report']]);
    $row = $stmt->fetch();
    if ($row) {
        $editingReport = decorate_match_row($row);
    }
}

$allMatches = $pdo->query('SELECT * FROM matches ORDER BY match_date ASC, id ASC')->fetchAll();

$liveAndUpcoming  = [];
$awaitingResults  = [];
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

$publishedResults = array_reverse($publishedResults);
$nextActiveMatch  = $liveAndUpcoming[0] ?? null;

// Cards to display in the hidden Post-Match Results & Report panel
$postMatchCards = $awaitingResults;
if ($editingReport) {
    $existsInList = false;
    foreach ($postMatchCards as $pm) {
        if ((int) $pm['id'] === (int) $editingReport['id']) {
            $existsInList = true;
            break;
        }
    }
    if (!$existsInList) {
        array_unshift($postMatchCards, $editingReport);
    }
}

render_portal_header('Matches & Results', 'matches', $pdo);
?>

<?php
if ($postMatchCards):
?>
  <?php foreach ($postMatchCards as $pm): ?>
    <?php $isEditPublished = ($pm['live_state'] === 'completed'); ?>
    <div class="postmatch-card" id="postmatch-<?= (int) $pm['id'] ?>">
      <div class="postmatch-banner">
        <div class="postmatch-matchup">
          <div class="postmatch-team">
            <img src="<?= e(portal_img_src($pm['home_crest'] ?: 'images/client/logo-official.png')) ?>" alt="">
            <span><?= e($pm['home_team']) ?></span>
          </div>
          <span class="postmatch-vs">VS</span>
          <div class="postmatch-team">
            <img src="<?= e(portal_img_src($pm['opponent_crest'] ?: 'images/client/opponent-crest.svg')) ?>" alt="">
            <span><?= e($pm['opponent']) ?></span>
          </div>
        </div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
          <span style="font-size:12px; color:#cbd5e1;">
            <i class="fa fa-calendar"></i> <?= e(date('d M Y, H:i', strtotime($pm['match_date']))) ?> &nbsp;•&nbsp;
            <i class="fa fa-map-marker"></i> <?= e($pm['venue']) ?>
          </span>
          <span class="postmatch-badge">
            <i class="fa fa-flag-checkered"></i> <?= $isEditPublished ? 'Edit Published Result' : 'Match Completed • Fill Result & Report' ?>
          </span>
        </div>
      </div>

      <div class="postmatch-body">
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="publish_result">
          <input type="hidden" name="id" value="<?= (int) $pm['id'] ?>">

          <div class="postmatch-grid">
            <div>
              <div class="form-group">
                <label for="score_<?= (int) $pm['id'] ?>">Final Match Score *</label>
                <input type="text" id="score_<?= (int) $pm['id'] ?>" name="score" class="form-control"
                       placeholder="e.g. 2 - 1" required value="<?= e($pm['score'] ?? '') ?>"
                       style="font-size:16px; font-weight:700;">
              </div>
              <div class="form-group" style="margin-bottom:0;">
                <label for="caption_<?= (int) $pm['id'] ?>">Short Match Caption / Summary *</label>
                <textarea id="caption_<?= (int) $pm['id'] ?>" name="caption" class="form-control" required
                          placeholder="Briefly describe the match highlights, goal scorers, or key moments..."><?= e($pm['caption'] ?? '') ?></textarea>
              </div>
            </div>

            <div>
              <?php
                render_image_picker(
                  'image_file',
                  'image_url',
                  'Matchday Photo',
                  $pm['image_url'] ?? '',
                  false,
                  ''
                );
              ?>
              <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:8px;">
                <button type="submit" class="btn btn-primary" style="flex:1;">
                  <i class="fa fa-check-circle"></i> <?= $isEditPublished ? 'Update Result' : 'Publish Result' ?>
                </button>
                <?php if ($isEditPublished): ?>
                  <a href="matches.php" class="btn btn-outline">Close</a>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<div class="portal-grid-2">
  <!-- Clean Pre-Match Scheduling Form (NO match photo, score, or caption clutter) -->
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Scheduled Fixture #' . (int) $editing['id'] : 'Schedule New Match' ?></h2>
      <?php if ($editing): ?><a href="matches.php" class="btn btn-sm btn-outline">Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
        <input type="hidden" name="home_crest" value="<?= e($editing['home_crest'] ?? 'images/client/logo-official.png') ?>">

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
            <label for="category">Squad Group / Category *</label>
            <select id="category" name="category" class="form-control" required>
              <?php
                $squadGroups = adfc_squad_groups();
                $curGroup = $editing['category'] ?? '20+Above';
                foreach ($squadGroups as $gKey => $gLabel):
              ?>
                <option value="<?= e($gKey) ?>" <?= $curGroup === $gKey ? 'selected' : '' ?>><?= e($gLabel) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="match_date">Match Date &amp; Kickoff (EAT) *</label>
            <input type="datetime-local" id="match_date" name="match_date" class="form-control" required
                   value="<?= e($editing ? date('Y-m-d\TH:i', strtotime($editing['match_date'])) : date('Y-m-d\T16:00', strtotime('+3 days'))) ?>">
          </div>
        </div>

        <div class="form-group">
          <label for="venue">Venue</label>
          <input type="text" id="venue" name="venue" class="form-control" value="<?= e($editing['venue'] ?? 'Aga Khan Ground, Arusha') ?>">
        </div>

        <?php
          render_image_picker(
            'opponent_crest_file',
            'opponent_crest',
            'Opponent Logo (Optional)',
            $editing['opponent_crest'] ?? '',
            false,
            ''
          );
        ?>

        <div class="form-group">
          <label class="form-check">
            <input type="checkbox" name="is_featured" value="1" <?= !empty($editing['is_featured']) ? 'checked' : '' ?>>
            <span>Feature this fixture on Matches page</span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-calendar-plus-o"></i> <?= $editing ? 'Update Fixture' : 'Schedule Fixture' ?>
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
              <th>Logos</th>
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
                  <td>
                    <div class="crest-pair">
                      <img src="<?= e(portal_img_src($m['home_crest'] ?: 'images/client/logo-official.png')) ?>" alt="" class="crest-fixed-sm">
                      <span class="vs-pill">VS</span>
                      <img src="<?= e(portal_img_src($m['opponent_crest'] ?: 'images/client/opponent-crest.svg')) ?>" alt="" class="crest-fixed-sm">
                    </div>
                  </td>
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
                      <a href="matches.php?edit=<?= (int) $m['id'] ?>" class="btn btn-sm btn-outline" title="Edit fixture"><i class="fa fa-pencil"></i></a>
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
              <th>Photo</th>
              <th>Fixture &amp; Score</th>
              <th>Date &amp; Venue</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$publishedResults): ?>
              <tr><td colspan="4" style="text-align:center; padding:22px; color:#64748b;">No published match results yet.</td></tr>
            <?php else: ?>
              <?php foreach ($publishedResults as $m): ?>
                <tr>
                  <td><img src="<?= e(portal_img_src($m['image_url'] ?: 'images/client/match-live-action.jpg')) ?>" alt="" class="thumb-img"></td>
                  <td>
                    <strong><?= e($m['home_team']) ?> vs <?= e($m['opponent']) ?></strong>
                    <span class="badge badge-success" style="margin-left:6px;"><?= e($m['score']) ?></span>
                    <br><small style="color:#64748b;"><?= e(mb_strimwidth((string) $m['caption'], 0, 75, '...')) ?></small>
                  </td>
                  <td>
                    <?= e(date('d M Y, H:i', strtotime($m['match_date']))) ?><br>
                    <small style="color:#64748b;"><?= e($m['venue']) ?></small>
                  </td>
                  <td>
                    <div class="actions-cell">
                      <a href="matches.php?report=<?= (int) $m['id'] ?>#postmatch-<?= (int) $m['id'] ?>" class="btn btn-sm btn-outline" title="Edit Result, Caption & Photo"><i class="fa fa-pencil"></i></a>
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

<?php
/**
 * Arusha Dream Football Centre - Adults League Standings Manager
 * (Replaces Youth League Standings on the homepage)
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
            $stmt = $pdo->prepare('DELETE FROM adults_league_standings WHERE id = :id');
            $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            set_flash('success', 'Team removed from Adults League Standings.');
            redirect('standings.php');
        }

        $id           = (int) ($_POST['id'] ?? 0);
        $teamName     = trim($_POST['team_name'] ?? '');
        $played       = max(0, (int) ($_POST['played'] ?? 0));
        $won          = max(0, (int) ($_POST['won'] ?? 0));
        $drawn        = max(0, (int) ($_POST['drawn'] ?? 0));
        $lost         = max(0, (int) ($_POST['lost'] ?? 0));
        $goalsFor     = max(0, (int) ($_POST['goals_for'] ?? 0));
        $goalsAgainst = max(0, (int) ($_POST['goals_against'] ?? 0));
        $pointsInput  = trim($_POST['points'] ?? '');
        $points       = $pointsInput === '' ? ($won * 3 + $drawn) : max(0, (int) $pointsInput);
        $isAdfc       = isset($_POST['is_adfc']) ? 1 : 0;
        $sortOrder    = (int) ($_POST['sort_order'] ?? 0);
        $crestUrl     = trim($_POST['crest_url'] ?? '') ?: ($isAdfc ? 'images/client/logo-official.png' : 'images/client/opponent-crest.svg');

        if ($teamName === '') {
            throw new RuntimeException('Team name is required.');
        }

        $uploaded = handle_image_upload('crest_file', 'crest');
        if ($uploaded !== null) {
            $crestUrl = $uploaded;
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE adults_league_standings
                 SET team_name = :name, crest_url = :crest, played = :p, won = :w, drawn = :d, lost = :l,
                     goals_for = :gf, goals_against = :ga, points = :pts, is_adfc = :adfc, sort_order = :so
                 WHERE id = :id'
            );
            $stmt->execute([
                ':name'  => $teamName,
                ':crest' => $crestUrl,
                ':p'     => $played,
                ':w'     => $won,
                ':d'     => $drawn,
                ':l'     => $lost,
                ':gf'    => $goalsFor,
                ':ga'    => $goalsAgainst,
                ':pts'   => $points,
                ':adfc'  => $isAdfc,
                ':so'    => $sortOrder,
                ':id'    => $id,
            ]);
            set_flash('success', 'Standings row updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO adults_league_standings
                   (team_name, crest_url, played, won, drawn, lost, goals_for, goals_against, points, is_adfc, sort_order)
                 VALUES (:name, :crest, :p, :w, :d, :l, :gf, :ga, :pts, :adfc, :so)'
            );
            $stmt->execute([
                ':name'  => $teamName,
                ':crest' => $crestUrl,
                ':p'     => $played,
                ':w'     => $won,
                ':d'     => $drawn,
                ':l'     => $lost,
                ':gf'    => $goalsFor,
                ':ga'    => $goalsAgainst,
                ':pts'   => $points,
                ':adfc'  => $isAdfc,
                ':so'    => $sortOrder,
            ]);
            set_flash('success', 'Team added to Adults League Standings.');
        }
        redirect('standings.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('standings.php');
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM adults_league_standings WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$rows = $pdo->query(
    'SELECT *, (CAST(goals_for AS SIGNED) - CAST(goals_against AS SIGNED)) AS gd
     FROM adults_league_standings
     ORDER BY points DESC, gd DESC, goals_for DESC, sort_order ASC, id ASC'
)->fetchAll();

render_portal_header('Adults League Standings', 'standings', $pdo);
?>

<div class="info-box" style="margin-bottom:18px;">
  <i class="fa fa-trophy" style="color:#16a34a;"></i>
  <strong>Live Homepage Table:</strong> Rows saved here automatically rank by <strong>Points &rarr; Goal Difference &rarr; Goals For</strong> and power the <strong>Adults League Standings</strong> table on the homepage. Leave Points blank to auto-calculate (<code>3×W + D</code>).
</div>

<div class="portal-grid-2">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Team #' . (int) $editing['id'] : 'Add League Team' ?></h2>
      <?php if ($editing): ?><a href="standings.php" class="btn btn-sm btn-outline">Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-group">
          <label for="team_name">Team Name *</label>
          <input type="text" id="team_name" name="team_name" class="form-control" required placeholder="e.g. Arusha Dream FC" value="<?= e($editing['team_name'] ?? '') ?>">
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="played">Played (P)</label>
            <input type="number" min="0" id="played" name="played" class="form-control" value="<?= (int) ($editing['played'] ?? 0) ?>">
          </div>
          <div class="form-group">
            <label for="won">Won (W)</label>
            <input type="number" min="0" id="won" name="won" class="form-control" value="<?= (int) ($editing['won'] ?? 0) ?>">
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="drawn">Drawn (D)</label>
            <input type="number" min="0" id="drawn" name="drawn" class="form-control" value="<?= (int) ($editing['drawn'] ?? 0) ?>">
          </div>
          <div class="form-group">
            <label for="lost">Lost (L)</label>
            <input type="number" min="0" id="lost" name="lost" class="form-control" value="<?= (int) ($editing['lost'] ?? 0) ?>">
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="goals_for">Goals For (GF)</label>
            <input type="number" min="0" id="goals_for" name="goals_for" class="form-control" value="<?= (int) ($editing['goals_for'] ?? 0) ?>">
          </div>
          <div class="form-group">
            <label for="goals_against">Goals Against (GA)</label>
            <input type="number" min="0" id="goals_against" name="goals_against" class="form-control" value="<?= (int) ($editing['goals_against'] ?? 0) ?>">
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="points">Points (blank = auto 3W+D)</label>
            <input type="number" min="0" id="points" name="points" class="form-control" placeholder="Auto" value="<?= isset($editing) ? (int) $editing['points'] : '' ?>">
          </div>
          <div class="form-group">
            <label for="sort_order">Tie-break Order</label>
            <input type="number" id="sort_order" name="sort_order" class="form-control" value="<?= (int) ($editing['sort_order'] ?? 0) ?>">
          </div>
        </div>

        <?php
          render_image_picker(
            'crest_file',
            'crest_url',
            'Club Crest (Optional)',
            $editing['crest_url'] ?? '',
            false,
            'Upload team crest from computer or phone (Max 5 MB)'
          );
        ?>

        <div class="form-group">
          <label class="form-check">
            <input type="checkbox" name="is_adfc" value="1" <?= !empty($editing['is_adfc']) ? 'checked' : '' ?>>
            <span>Highlight as Arusha Dream FC row</span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-save"></i> <?= $editing ? 'Update Team Standing' : 'Add Team to Standings' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Adults League Table (<?= count($rows) ?> Teams)</h2>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Team</th>
            <th>P</th>
            <th>W</th>
            <th>D</th>
            <th>L</th>
            <th>GD</th>
            <th>Pts</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="9" style="text-align:center; padding:24px; color:#64748b;">No league teams entered yet.</td></tr>
          <?php else: ?>
            <?php $pos = 1; foreach ($rows as $r): ?>
              <tr style="<?= (int) $r['is_adfc'] === 1 ? 'background:#f0fdf4;' : '' ?>">
                <td><strong><?= $pos++ ?></strong></td>
                <td style="display:flex; align-items:center; gap:8px;">
                  <img src="<?= e(portal_img_src($r['crest_url'])) ?>" alt="" style="width:26px; height:26px; object-fit:contain;">
                  <strong><?= e($r['team_name']) ?></strong>
                </td>
                <td><?= (int) $r['played'] ?></td>
                <td><?= (int) $r['won'] ?></td>
                <td><?= (int) $r['drawn'] ?></td>
                <td><?= (int) $r['lost'] ?></td>
                <td><?= (int) $r['gd'] >= 0 ? '+' . (int) $r['gd'] : (int) $r['gd'] ?></td>
                <td><span class="badge badge-success"><?= (int) $r['points'] ?></span></td>
                <td>
                  <div class="actions-cell">
                    <a href="standings.php?edit=<?= (int) $r['id'] ?>" class="btn btn-sm btn-outline"><i class="fa fa-pencil"></i></a>
                    <form method="post" style="display:inline;" data-confirm="Remove this team from standings?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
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

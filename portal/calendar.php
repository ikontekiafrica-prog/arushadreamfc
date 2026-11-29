<?php
/**
 * Arusha Dream Football Centre - Admin Centre Calendar
 *
 * Interactive monthly calendar displaying:
 *   - Match Fixtures auto-synced from Matches & Results (carrying full time, venue & squad details)
 *   - Custom Centre Events (simple Heading + Date + optional Short Description)
 *
 * Automatically retains past events for up to 14 days.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/match_lifecycle.php';
require_once __DIR__ . '/includes/layout.php';

require_auth();
$pdo = getDB();
sync_match_statuses($pdo);
sync_calendar_events($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM calendar_events WHERE id = :id');
            $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            set_flash('success', 'Calendar event removed.');
            redirect('calendar.php');
        }

        $id          = (int) ($_POST['id'] ?? 0);
        $title       = trim($_POST['title'] ?? '');
        $eventDate   = trim($_POST['event_date'] ?? date('Y-m-d'));
        $description = trim($_POST['description'] ?? '');

        if ($title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $eventDate)) {
            throw new RuntimeException('Event heading and a valid date are required.');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                "UPDATE calendar_events
                 SET title = :title, event_date = :dt, description = :desc
                 WHERE id = :id"
            );
            $stmt->execute([
                ':title' => $title,
                ':dt'    => $eventDate,
                ':desc'  => $description,
                ':id'    => $id,
            ]);
            set_flash('success', 'Calendar event updated.');
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO calendar_events (title, event_type, event_date, start_time, end_time, location, audience, description)
                 VALUES (:title, 'other', :dt, NULL, NULL, '', '', :desc)"
            );
            $stmt->execute([
                ':title' => $title,
                ':dt'    => $eventDate,
                ':desc'  => $description,
            ]);
            set_flash('success', 'Event added to calendar on ' . date('d M Y', strtotime($eventDate)) . '.');
        }
        redirect('calendar.php?ym=' . substr($eventDate, 0, 7));
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('calendar.php');
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM calendar_events WHERE id = :id');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$ym = $_GET['ym'] ?? ($editing ? substr((string) $editing['event_date'], 0, 7) : date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
    $ym = date('Y-m');
}
$monthStartTs = strtotime($ym . '-01');
$prevYm       = date('Y-m', strtotime('-1 month', $monthStartTs));
$nextYm       = date('Y-m', strtotime('+1 month', $monthStartTs));
$monthLabel   = date('F Y', $monthStartTs);
$daysInMonth  = (int) date('t', $monthStartTs);
$firstWeekday = (int) date('w', $monthStartTs);
$todayStr     = date('Y-m-d');

$unifiedItems = get_unified_calendar_items($pdo, false);

$byDate = [];
foreach ($unifiedItems as $it) {
    $byDate[$it['date']][] = $it;
}

render_portal_header('Centre Calendar & Events', 'calendar', $pdo);
?>

<!-- Interactive Monthly Calendar Card -->
<div class="card">
  <div class="card-header">
    <h2><i class="fa fa-calendar-o"></i> <?= e($monthLabel) ?></h2>
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <a href="calendar.php?ym=<?= e($prevYm) ?>" class="btn btn-sm btn-outline"><i class="fa fa-chevron-left"></i> Prev</a>
      <a href="calendar.php?ym=<?= e(date('Y-m')) ?>" class="btn btn-sm btn-dark">Today</a>
      <a href="calendar.php?ym=<?= e($nextYm) ?>" class="btn btn-sm btn-outline">Next <i class="fa fa-chevron-right"></i></a>
    </div>
  </div>
  <div class="card-body" style="padding:14px;">
    <div class="cal-legend">
      <span><i class="cal-dot match"></i> Match</span>
      <span><i class="cal-dot live_match"></i> Live</span>
      <span><i class="cal-dot training"></i> Event</span>
    </div>
    <div class="admin-cal-grid">
      <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd): ?>
        <div class="admin-cal-head"><?= $wd ?></div>
      <?php endforeach; ?>

      <?php for ($blank = 0; $blank < $firstWeekday; $blank++): ?>
        <div class="admin-cal-cell empty"></div>
      <?php endfor; ?>

      <?php for ($day = 1; $day <= $daysInMonth; $day++):
        $cellDate = sprintf('%s-%02d', $ym, $day);
        $isToday  = ($cellDate === $todayStr);
        $cellItems = $byDate[$cellDate] ?? [];
      ?>
        <div class="admin-cal-cell <?= $isToday ? 'is-today' : '' ?>" onclick="pickCalendarDate('<?= e($cellDate) ?>')" title="Click to add an event on <?= e($cellDate) ?>">
          <div class="admin-cal-daynum">
            <span><?= $day ?></span>
            <?php if ($isToday): ?><small class="today-pill">Today</small><?php endif; ?>
          </div>
          <div class="admin-cal-events">
            <?php foreach (array_slice($cellItems, 0, 3) as $ev): ?>
              <?php
                $href = $ev['source'] === 'match'
                  ? ('matches.php?edit=' . (int) $ev['id'])
                  : ('calendar.php?ym=' . urlencode($ym) . '&edit=' . (int) $ev['id'] . '#event-form');
              ?>
              <a href="<?= e($href) ?>"
                 class="admin-cal-pill type-<?= e($ev['source'] === 'match' ? $ev['event_type'] : 'training') ?>"
                 onclick="event.stopPropagation();"
                 title="<?= e(($ev['start_time'] ? $ev['start_time'] . ' • ' : '') . $ev['title']) ?>">
                <?= $ev['source'] === 'match' ? '<i class="fa fa-futbol-o"></i> ' : '' ?><?= e($ev['title']) ?>
              </a>
            <?php endforeach; ?>
            <?php if (count($cellItems) > 3): ?>
              <div class="admin-cal-more">+<?= count($cellItems) - 3 ?> more</div>
            <?php endif; ?>
          </div>
        </div>
      <?php endfor; ?>
    </div>
  </div>
</div>

<div class="portal-grid-2" id="event-form">
  <div class="card">
    <div class="card-header">
      <h2><?= $editing ? 'Edit Event #' . (int) $editing['id'] : 'Add Calendar Event' ?></h2>
      <?php if ($editing): ?><a href="calendar.php?ym=<?= e($ym) ?>" class="btn btn-sm btn-outline">Cancel</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-row-2">
          <div class="form-group">
            <label for="title">Event Heading *</label>
            <input type="text" id="title" name="title" class="form-control" required
                   placeholder="e.g. Saturday Training Clinic / Parents Meeting"
                   value="<?= e($editing['title'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="event_date">Date *</label>
            <input type="date" id="event_date" name="event_date" class="form-control" required
                   value="<?= e($editing['event_date'] ?? date('Y-m-d')) ?>">
          </div>
        </div>

        <div class="form-group">
          <label for="description">Short Description (Optional)</label>
          <textarea id="description" name="description" class="form-control"
                    placeholder="Optional short note shown when visitors click this date..."><?= e($editing['description'] ?? '') ?></textarea>
        </div>

        <button type="submit" class="btn btn-primary btn-block">
          <i class="fa fa-calendar-plus-o"></i> <?= $editing ? 'Update Event' : 'Add to Centre Calendar' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Scheduled Events &amp; Matches (<?= count($unifiedItems) ?>)</h2>
      <a href="matches.php" class="btn btn-sm btn-outline"><i class="fa fa-futbol-o"></i> Schedule Match</a>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Heading &amp; Details</th>
            <th>Source</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$unifiedItems): ?>
            <tr><td colspan="4" style="text-align:center; padding:24px; color:#64748b;">No calendar events or fixtures in the active window yet.</td></tr>
          <?php else: ?>
            <?php foreach ($unifiedItems as $it): ?>
              <tr style="<?= !empty($it['is_past']) ? 'opacity:0.78;' : '' ?>">
                <td style="white-space:nowrap;">
                  <strong><?= e(date('d M Y', strtotime($it['date']))) ?></strong>
                  <?php if ($it['start_time']): ?><br><small style="color:#64748b;"><?= e($it['start_time']) ?></small><?php endif; ?>
                </td>
                <td>
                  <strong><?= e($it['title']) ?></strong>
                  <?php if ($it['score'] !== ''): ?><span class="badge badge-success"><?= e($it['score']) ?></span><?php endif; ?>
                  <?php if ($it['source'] === 'match'): ?>
                    <br><small style="color:#64748b;"><?= e($it['audience']) ?> • <?= e($it['location']) ?></small>
                  <?php elseif ($it['description'] !== ''): ?>
                    <br><small style="color:#64748b;"><?= e(mb_strimwidth($it['description'], 0, 80, '...')) ?></small>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($it['source'] === 'match'): ?>
                    <span class="badge badge-<?= $it['live_state'] === 'live' ? 'danger' : 'success' ?>">
                      <?= $it['live_state'] === 'live' ? 'LIVE' : 'Match' ?>
                    </span>
                  <?php else: ?>
                    <span class="badge badge-info">Event</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="actions-cell">
                    <?php if ($it['source'] === 'match'): ?>
                      <a href="matches.php?edit=<?= (int) $it['id'] ?>" class="btn btn-sm btn-outline" title="Manage in Matches"><i class="fa fa-futbol-o"></i></a>
                    <?php else: ?>
                      <a href="calendar.php?ym=<?= e(substr($it['date'], 0, 7)) ?>&edit=<?= (int) $it['id'] ?>#event-form" class="btn btn-sm btn-outline" title="Edit"><i class="fa fa-pencil"></i></a>
                      <form method="post" style="display:inline;" data-confirm="Delete this calendar event?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="fa fa-trash"></i></button>
                      </form>
                    <?php endif; ?>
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

<script>
  function pickCalendarDate(dateStr) {
    var input = document.getElementById('event_date');
    var title = document.getElementById('title');
    if (input) {
      input.value = dateStr;
      input.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (title) setTimeout(function () { title.focus(); }, 300);
    }
  }
</script>

<?php render_portal_footer(); ?>

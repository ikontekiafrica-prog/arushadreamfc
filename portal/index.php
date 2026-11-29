<?php
/**
 * Arusha Dream Football Centre - Admin Portal Dashboard
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/match_lifecycle.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/applicant/auth.php';

require_auth();
$pdo = getDB();
purge_expired_rejected_applicants($pdo);
sync_match_statuses($pdo);
sync_calendar_events($pdo);

$stats = [
    'news'          => (int) $pdo->query('SELECT COUNT(*) FROM news_articles')->fetchColumn(),
    'calendar'      => (int) $pdo->query('SELECT COUNT(*) FROM calendar_events')->fetchColumn(),
    'matches'       => (int) $pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn(),
    'gallery'       => (int) $pdo->query('SELECT COUNT(*) FROM gallery_items')->fetchColumn(),
    'sponsors'      => (int) $pdo->query('SELECT COUNT(*) FROM sponsors')->fetchColumn(),
    'equipment'     => (int) $pdo->query('SELECT COUNT(*) FROM equipment_items')->fetchColumn(),
    'registrations' => (int) $pdo->query("SELECT COUNT(*) FROM player_registrations WHERE status = 'pending'")->fetchColumn(),
    'messages'      => (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn(),
    'pledges'       => (int) $pdo->query("SELECT COUNT(*) FROM sponsor_pledges WHERE status = 'new'")->fetchColumn(),
];

$recentRegs = $pdo->query('SELECT * FROM player_registrations ORDER BY created_at DESC LIMIT 6')->fetchAll();
$recentMsgs = $pdo->query('SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 6')->fetchAll();
$upcomingMatches = $pdo->query("SELECT * FROM matches WHERE status != 'cancelled' AND DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW() ORDER BY match_date ASC LIMIT 4")->fetchAll();

render_portal_header('Dashboard Overview', 'dashboard', $pdo);
?>

<div class="kpi-grid">
  <a href="registrations.php" class="kpi-card">
    <div class="kpi-icon green"><i class="fa fa-user-plus"></i></div>
    <div>
      <div class="kpi-value"><?= $stats['registrations'] ?></div>
      <div class="kpi-label">Pending Player Applications</div>
    </div>
  </a>
  <a href="messages.php" class="kpi-card">
    <div class="kpi-icon blue"><i class="fa fa-envelope"></i></div>
    <div>
      <div class="kpi-value"><?= $stats['messages'] ?></div>
      <div class="kpi-label">Unread Contact Messages</div>
    </div>
  </a>
  <a href="sponsors.php#pledges" class="kpi-card">
    <div class="kpi-icon pink"><i class="fa fa-heart"></i></div>
    <div>
      <div class="kpi-value"><?= $stats['pledges'] ?></div>
      <div class="kpi-label">New Sponsor Pledges</div>
    </div>
  </a>
  <a href="news.php" class="kpi-card">
    <div class="kpi-icon navy"><i class="fa fa-newspaper-o"></i></div>
    <div>
      <div class="kpi-value"><?= $stats['news'] ?></div>
      <div class="kpi-label">News Articles</div>
    </div>
  </a>
  <a href="calendar.php" class="kpi-card">
    <div class="kpi-icon gold"><i class="fa fa-calendar"></i></div>
    <div>
      <div class="kpi-value"><?= $stats['calendar'] ?></div>
      <div class="kpi-label">Calendar Events</div>
    </div>
  </a>
  <a href="matches.php" class="kpi-card">
    <div class="kpi-icon orange"><i class="fa fa-futbol-o"></i></div>
    <div>
      <div class="kpi-value"><?= $stats['matches'] ?></div>
      <div class="kpi-label">Matches &amp; Fixtures</div>
    </div>
  </a>
</div>

<div class="card">
  <div class="card-header">
    <h2><i class="fa fa-bolt"></i> Quick Actions</h2>
  </div>
  <div class="card-body" style="display:flex; gap:10px; flex-wrap:wrap;">
    <a href="news.php" class="btn btn-primary"><i class="fa fa-plus"></i> Post News Article</a>
    <a href="matches.php" class="btn btn-dark"><i class="fa fa-calendar-plus-o"></i> Schedule Match</a>
    <a href="standings.php" class="btn btn-outline"><i class="fa fa-trophy"></i> League Standings</a>
    <a href="gallery.php" class="btn btn-outline"><i class="fa fa-upload"></i> Upload Gallery Photo</a>
    <a href="registrations.php" class="btn btn-outline"><i class="fa fa-file-pdf-o"></i> Applications &amp; PDFs</a>
  </div>
</div>

<div class="portal-grid-equal">
  <div class="card">
    <div class="card-header">
      <h2>Recent Player Registrations</h2>
      <a href="registrations.php" class="btn btn-sm btn-outline">View All</a>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Player</th>
            <th>Category</th>
            <th>Parent Phone</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$recentRegs): ?>
            <tr><td colspan="4" style="text-align:center; color:#64748b; padding:24px;">No free player registrations submitted yet.</td></tr>
          <?php else: ?>
            <?php foreach ($recentRegs as $reg): ?>
              <tr>
                <td><strong><?= e($reg['player_name']) ?></strong><br><small style="color:#64748b;"><?= e($reg['dob_or_age']) ?></small></td>
                <td><?= e($reg['age_category']) ?></td>
                <td><?= e($reg['parent_phone']) ?></td>
                <td><span class="badge badge-<?= $reg['status'] === 'accepted' ? 'success' : ($reg['status'] === 'rejected' ? 'danger' : 'warning') ?>"><?= e(ucfirst($reg['status'])) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>Recent Contact Messages</h2>
      <a href="messages.php" class="btn btn-sm btn-outline">View Inbox</a>
    </div>
    <div class="table-wrap">
      <table class="portal-table">
        <thead>
          <tr>
            <th>Sender</th>
            <th>Message</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$recentMsgs): ?>
            <tr><td colspan="3" style="text-align:center; color:#64748b; padding:24px;">No contact messages received yet.</td></tr>
          <?php else: ?>
            <?php foreach ($recentMsgs as $msg): ?>
              <tr>
                <td><strong><?= e($msg['name']) ?></strong><br><small style="color:#64748b;"><?= e($msg['email']) ?></small></td>
                <td><?= e(mb_strimwidth($msg['message'], 0, 70, '...')) ?></td>
                <td><span class="badge badge-<?= $msg['status'] === 'unread' ? 'danger' : ($msg['status'] === 'replied' ? 'success' : 'muted') ?>"><?= e($msg['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2>Upcoming Matches</h2>
    <a href="matches.php" class="btn btn-sm btn-outline">Manage Matches</a>
  </div>
  <div class="table-wrap">
    <table class="portal-table">
      <thead>
        <tr>
          <th>Fixture</th>
          <th>Opponent</th>
          <th>Category</th>
          <th>Date &amp; Time</th>
          <th>Venue</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$upcomingMatches): ?>
          <tr><td colspan="5" style="text-align:center; color:#64748b; padding:20px;">No upcoming fixtures scheduled.</td></tr>
        <?php else: ?>
          <?php foreach ($upcomingMatches as $m): ?>
            <tr>
              <td><strong><?= e($m['title']) ?></strong></td>
              <td><?= e($m['opponent']) ?></td>
              <td><?= e($m['category']) ?></td>
              <td><?= e(date('d M Y, H:i', strtotime($m['match_date']))) ?></td>
              <td><?= e($m['venue']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php render_portal_footer(); ?>

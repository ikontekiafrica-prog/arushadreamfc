<?php
/**
 * Arusha Dream Football Centre - Shared Admin Layout Renderer (PWA + Mobile-App Shell)
 */

declare(strict_types=1);

function render_portal_header(string $pageTitle, string $activeNav, PDO $pdo): void
{
    $admin  = current_admin();
    $badges = get_portal_badges($pdo);
    $flash  = get_flash();
    $totalAlerts = (int) $badges['awaiting_results']
        + (int) $badges['registrations']
        + (int) $badges['messages']
        + (int) $badges['pledges'];

    $navGroups = [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'index.php', 'icon' => 'fa-dashboard'],
        ],
        'Website Content' => [
            ['key' => 'news',      'label' => 'News & Updates',    'href' => 'news.php',      'icon' => 'fa-newspaper-o'],
            ['key' => 'matches',   'label' => 'Matches & Results', 'href' => 'matches.php',   'icon' => 'fa-futbol-o', 'badge' => $badges['awaiting_results']],
            ['key' => 'calendar',  'label' => 'Centre Calendar',   'href' => 'calendar.php',  'icon' => 'fa-calendar'],
            ['key' => 'standings', 'label' => 'League Standings',  'href' => 'standings.php', 'icon' => 'fa-trophy'],
            ['key' => 'gallery',   'label' => 'Photo Gallery',     'href' => 'gallery.php',   'icon' => 'fa-picture-o'],
            ['key' => 'sponsors',  'label' => 'Sponsors & Pledges','href' => 'sponsors.php',  'icon' => 'fa-heart', 'badge' => $badges['pledges']],
            ['key' => 'equipment', 'label' => 'Tools & Equipment', 'href' => 'equipment.php', 'icon' => 'fa-wrench'],
            ['key' => 'team',      'label' => 'Team & Staff',      'href' => 'team.php',      'icon' => 'fa-users'],
        ],
        'Submissions & Inbox' => [
            ['key' => 'registrations', 'label' => 'Applications & PDFs', 'href' => 'registrations.php', 'icon' => 'fa-file-pdf-o', 'badge' => $badges['registrations']],
            ['key' => 'messages',      'label' => 'Contact Messages',    'href' => 'messages.php',      'icon' => 'fa-envelope',   'badge' => $badges['messages']],
        ],
        'System' => [
            ['key' => 'settings', 'label' => 'Site Settings & Admin', 'href' => 'settings.php', 'icon' => 'fa-cog'],
        ],
    ];

    $GLOBALS['adfc_portal_active_nav'] = $activeNav;
    $GLOBALS['adfc_portal_badges']     = $badges;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0f172a">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="ADFC Portal">
  <title><?= e($pageTitle) ?> — ADFC Portal</title>
  <link rel="manifest" href="manifest.json">
  <link rel="shortcut icon" href="../images/logo.png" type="image/x-icon">
  <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
  <link rel="stylesheet" href="../css/font-awesome.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" media="print" onload="this.media='all'"><noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"></noscript>
  <link rel="stylesheet" href="assets/portal.css?v=2.3">
</head>
<body class="portal-body" data-portal-auth="1">
  <div class="portal-shell">
    <aside class="portal-sidebar" id="portalSidebar" aria-label="Portal Navigation">
      <div class="sidebar-brand">
        <img src="../images/logo.png" alt="Arusha Dream FC">
        <div>
          <div class="brand-title">Arusha Dream FC</div>
          <div class="brand-sub">Admin Portal</div>
        </div>
        <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Close menu">&times;</button>
      </div>

      <nav class="sidebar-nav">
        <?php foreach ($navGroups as $groupLabel => $items): ?>
          <div class="nav-group-label"><?= e($groupLabel) ?></div>
          <?php foreach ($items as $item): ?>
            <a href="<?= e($item['href']) ?>" class="nav-link <?= $activeNav === $item['key'] ? 'active' : '' ?>">
              <i class="fa <?= e($item['icon']) ?>"></i>
              <span><?= e($item['label']) ?></span>
              <?php if (!empty($item['badge'])): ?>
                <span class="nav-badge" data-badge-key="<?= e($item['key']) ?>"><?= (int) $item['badge'] ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </nav>

      <div class="sidebar-footer">
        <button type="button" class="sidebar-footer-link sidebar-install-btn" data-pwa-install hidden>
          <i class="fa fa-mobile"></i> Install Phone App
        </button>
        <a href="../index.html" target="_blank" class="sidebar-footer-link">
          <i class="fa fa-external-link"></i> View Live Website
        </a>
        <a href="logout.php" class="sidebar-footer-link logout">
          <i class="fa fa-sign-out"></i> Sign Out
        </a>
      </div>
    </aside>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="portal-main">
      <header class="portal-topbar">
        <div class="topbar-left">
          <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu">
            <i class="fa fa-bars"></i>
          </button>
          <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
        </div>
        <div class="topbar-right">
          <button type="button" class="btn btn-sm btn-install-app" data-pwa-install hidden title="Install ADFC Portal on your phone">
            <i class="fa fa-download"></i> <span>Install App</span>
          </button>

          <div class="notif-wrap">
            <button type="button" class="icon-pill-btn" id="portalNotifBtn" aria-label="Notifications" aria-expanded="false" title="Match Alerts & Notifications">
              <i class="fa fa-bell-o"></i>
              <span class="notif-dot" id="portalNotifBadge" <?= $totalAlerts > 0 ? '' : 'hidden' ?>><?= $totalAlerts > 99 ? '99+' : $totalAlerts ?></span>
            </button>
            <div class="notif-panel" id="portalNotifPanel" hidden>
              <div class="notif-panel-head">
                <strong>Alerts &amp; Match Updates</strong>
                <button type="button" class="notif-enable-btn" id="enablePushBtn">
                  <i class="fa fa-bell"></i> Enable Alerts
                </button>
              </div>
              <div class="notif-panel-body" id="portalNotifBody">
                <div class="notif-empty">Checking live match updates...</div>
              </div>
            </div>
          </div>

          <a href="../index.html" target="_blank" class="btn btn-sm btn-outline hide-xs">
            <i class="fa fa-globe"></i> Live Site
          </a>
          <div class="admin-chip">
            <span class="admin-avatar"><?= e(strtoupper(substr($admin['full_name'] ?? 'A', 0, 1))) ?></span>
            <div class="admin-meta">
              <div class="admin-name"><?= e($admin['full_name'] ?? 'Admin') ?></div>
              <div class="admin-role"><?= e(str_replace('_', ' ', $admin['role'] ?? 'super_admin')) ?></div>
            </div>
          </div>
        </div>
      </header>

      <div class="match-alert-toast-host" id="matchAlertToastHost" aria-live="polite"></div>

      <main class="portal-content">
        <?php if ($flash): ?>
          <div class="alert alert-<?= e($flash['type']) ?> flash-dismiss">
            <span><?= e($flash['message']) ?></span>
            <button type="button" class="alert-close" onclick="this.parentElement.remove()">&times;</button>
          </div>
        <?php endif; ?>
    <?php
}

function render_portal_footer(): void
{
    $activeNav = (string) ($GLOBALS['adfc_portal_active_nav'] ?? '');
    $badges    = (array) ($GLOBALS['adfc_portal_badges'] ?? []);
    $awaiting  = (int) ($badges['awaiting_results'] ?? 0);
    $pendingApps = (int) ($badges['registrations'] ?? 0);
    $moreActive = !in_array($activeNav, ['dashboard', 'matches', 'registrations', 'news'], true);
    ?>
      </main>
      <footer class="portal-footer">
        <span>&copy; <?= date('Y') ?> Arusha Dream Football Centre — Portal v<?= e(ADFC_PORTAL_VERSION) ?></span>
        <span>“Dream • Develop • Believe • Achieve”</span>
      </footer>
    </div>
  </div>

  <!-- Native Mobile App Bottom Navigation -->
  <nav class="mobile-bottom-nav" aria-label="Primary Mobile Navigation">
    <a href="index.php" class="bottom-nav-item <?= $activeNav === 'dashboard' ? 'active' : '' ?>">
      <span class="bottom-nav-icon"><i class="fa fa-home"></i></span>
      <span class="bottom-nav-label">Home</span>
    </a>
    <a href="matches.php" class="bottom-nav-item <?= $activeNav === 'matches' ? 'active' : '' ?>">
      <span class="bottom-nav-icon">
        <i class="fa fa-futbol-o"></i>
        <span class="bottom-nav-badge" data-bottom-badge="matches" <?= $awaiting > 0 ? '' : 'hidden' ?>><?= $awaiting ?></span>
      </span>
      <span class="bottom-nav-label">Matches</span>
    </a>
    <a href="registrations.php" class="bottom-nav-item <?= $activeNav === 'registrations' ? 'active' : '' ?>">
      <span class="bottom-nav-icon">
        <i class="fa fa-id-card-o"></i>
        <span class="bottom-nav-badge" data-bottom-badge="registrations" <?= $pendingApps > 0 ? '' : 'hidden' ?>><?= $pendingApps ?></span>
      </span>
      <span class="bottom-nav-label">Apps</span>
    </a>
    <a href="news.php" class="bottom-nav-item <?= $activeNav === 'news' ? 'active' : '' ?>">
      <span class="bottom-nav-icon"><i class="fa fa-newspaper-o"></i></span>
      <span class="bottom-nav-label">News</span>
    </a>
    <button type="button" class="bottom-nav-item <?= $moreActive ? 'active' : '' ?>" id="mobileMoreBtn">
      <span class="bottom-nav-icon"><i class="fa fa-th-large"></i></span>
      <span class="bottom-nav-label">More</span>
    </button>
  </nav>

  <!-- Subtle iOS Add-to-Home-Screen Helper Modal (only opens on iOS tap) -->
  <div class="ios-install-modal" id="iosInstallModal" hidden>
    <div class="ios-install-sheet">
      <button type="button" class="ios-install-close" id="iosInstallClose" aria-label="Close">&times;</button>
      <img src="assets/icons/apple-touch-icon.png" alt="ADFC Portal" class="ios-install-icon">
      <h3>Install ADFC Portal App</h3>
      <p>Install on your iPhone or iPad for one-tap access and full-time match score notifications:</p>
      <ol>
        <li>Tap the <strong>Share</strong> icon <i class="fa fa-share-square-o"></i> in Safari.</li>
        <li>Scroll down and tap <strong>Add to Home Screen</strong>.</li>
        <li>Open <strong>ADFC Portal</strong> from your Home Screen and tap the bell to allow notifications.</li>
      </ol>
      <button type="button" class="btn btn-primary btn-block" id="iosInstallDone">Got It</button>
    </div>
  </div>

  <script src="assets/portal.js?v=2.3"></script>
</body>
</html>
    <?php
}

/**
 * Renders a styled local-device image uploader (computer & phone friendly)
 * with live thumbnail preview and hidden existing-path preservation on edit.
 */
function render_image_picker(
    string $fileInputName,
    string $hiddenFieldName,
    string $label,
    string $existingPath = '',
    bool $required = false,
    string $hint = 'Auto-optimized to ≤ 350 KB before upload (JPG, PNG, WEBP, GIF)'
): void {
    static $pickerSeq = 0;
    $pickerSeq++;
    $inputId   = 'picker_' . preg_replace('/[^a-z0-9_]/i', '_', $fileInputName) . '_' . $pickerSeq;
    $hasImg    = trim($existingPath) !== '';
    $previewSrc = $hasImg ? portal_img_src($existingPath) : '';
    $fileLabel = $hasImg ? basename($existingPath) : 'No file selected';
    ?>
    <div class="form-group">
      <label for="<?= e($inputId) ?>"><?= e($label) ?><?= $required ? ' *' : '' ?></label>
      <input type="hidden" name="<?= e($hiddenFieldName) ?>" value="<?= e($existingPath) ?>">
      <div class="img-upload-zone" data-upload-zone>
        <input type="file"
               id="<?= e($inputId) ?>"
               name="<?= e($fileInputName) ?>"
               class="img-upload-input"
               accept="image/jpeg,image/png,image/webp,image/gif,image/*"
               <?= $required ? 'required' : '' ?>>
        <div class="img-upload-preview <?= $hasImg ? 'has-image' : '' ?>" data-upload-preview>
          <img src="<?= e($previewSrc) ?>" alt="Preview" data-upload-img>
        </div>
        <div class="img-upload-body">
          <div class="img-upload-btn-row">
            <span class="img-upload-cta"><i class="fa fa-cloud-upload"></i> Choose Photo</span>
            <span class="img-upload-filename" data-upload-name><?= e($fileLabel) ?></span>
          </div>
          <div class="img-upload-hint"><?= e($hint) ?></div>
        </div>
      </div>
    </div>
    <?php
}

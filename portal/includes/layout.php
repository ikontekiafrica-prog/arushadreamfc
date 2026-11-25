<?php
/**
 * Arusha Dream Football Centre - Shared Admin Layout Renderer
 */

declare(strict_types=1);

function render_portal_header(string $pageTitle, string $activeNav, PDO $pdo): void
{
    $admin  = current_admin();
    $badges = get_portal_badges($pdo);
    $flash  = get_flash();

    $navGroups = [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'index.php', 'icon' => 'fa-dashboard'],
        ],
        'Website Content' => [
            ['key' => 'news',      'label' => 'News & Updates',   'href' => 'news.php',      'icon' => 'fa-newspaper-o'],
            ['key' => 'matches',   'label' => 'Matches & Calendar','href' => 'matches.php',  'icon' => 'fa-futbol-o', 'badge' => $badges['awaiting_results']],
            ['key' => 'standings', 'label' => 'Adults Standings', 'href' => 'standings.php', 'icon' => 'fa-trophy'],
            ['key' => 'gallery',   'label' => 'Photo Gallery',    'href' => 'gallery.php',   'icon' => 'fa-picture-o'],
            ['key' => 'players',   'label' => 'Key Players',      'href' => 'players.php',   'icon' => 'fa-star'],
            ['key' => 'sponsors',  'label' => 'Sponsors & Pledges','href' => 'sponsors.php', 'icon' => 'fa-heart', 'badge' => $badges['pledges']],
            ['key' => 'equipment', 'label' => 'Tools & Equipment','href' => 'equipment.php', 'icon' => 'fa-wrench'],
            ['key' => 'team',      'label' => 'Team & Staff',     'href' => 'team.php',      'icon' => 'fa-users'],
        ],
        'Submissions & Inbox' => [
            ['key' => 'registrations', 'label' => 'Applications & PDFs','href' => 'registrations.php', 'icon' => 'fa-file-pdf-o', 'badge' => $badges['registrations']],
            ['key' => 'messages',      'label' => 'Contact Messages',   'href' => 'messages.php',      'icon' => 'fa-envelope',  'badge' => $badges['messages']],
        ],
        'System' => [
            ['key' => 'settings', 'label' => 'Site Settings & Admin', 'href' => 'settings.php', 'icon' => 'fa-cog'],
        ],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> — ADFC Admin Portal</title>
  <link rel="shortcut icon" href="../images/logo.png" type="image/x-icon">
  <link rel="stylesheet" href="../css/font-awesome.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/portal.css">
</head>
<body class="portal-body">
  <div class="portal-shell">
    <aside class="portal-sidebar" id="portalSidebar">
      <div class="sidebar-brand">
        <img src="../images/logo.png" alt="Arusha Dream FC">
        <div>
          <div class="brand-title">Arusha Dream FC</div>
          <div class="brand-sub">Admin Portal</div>
        </div>
      </div>

      <nav class="sidebar-nav">
        <?php foreach ($navGroups as $groupLabel => $items): ?>
          <div class="nav-group-label"><?= e($groupLabel) ?></div>
          <?php foreach ($items as $item): ?>
            <a href="<?= e($item['href']) ?>" class="nav-link <?= $activeNav === $item['key'] ? 'active' : '' ?>">
              <i class="fa <?= e($item['icon']) ?>"></i>
              <span><?= e($item['label']) ?></span>
              <?php if (!empty($item['badge'])): ?>
                <span class="nav-badge"><?= (int) $item['badge'] ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </nav>

      <div class="sidebar-footer">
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
          <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle sidebar">
            <i class="fa fa-bars"></i>
          </button>
          <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
        </div>
        <div class="topbar-right">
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
    ?>
      </main>
      <footer class="portal-footer">
        <span>&copy; <?= date('Y') ?> Arusha Dream Football Centre — Admin Portal v<?= e(ADFC_PORTAL_VERSION) ?></span>
        <span>“Dream • Develop • Believe • Achieve”</span>
      </footer>
    </div>
  </div>
  <script src="assets/portal.js"></script>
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
    string $hint = 'Select from computer or phone (JPG, PNG, WEBP, GIF • Max 5 MB)'
): void {
    $inputId   = 'picker_' . preg_replace('/[^a-z0-9_]/i', '_', $fileInputName);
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

<?php
/**
 * Arusha Dream Football Centre - Applicant Account Dashboard
 *
 * Allows signed-in applicants to view their account profile, track application
 * status, view all submitted details, edit their application, and view/download
 * their official auto-generated PDF saved in MySQL.
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$applicant = require_applicant();
$pdo       = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_applicant_csrf('dashboard.php');
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'update_profile') {
            $fullName = trim($_POST['full_name'] ?? '');
            $phone    = trim($_POST['phone'] ?? '');
            if ($fullName === '') {
                throw new RuntimeException('Full name cannot be empty.');
            }
            $pdo->prepare('UPDATE applicant_accounts SET full_name = :n, phone = :p WHERE id = :id')
                ->execute([':n' => $fullName, ':p' => $phone, ':id' => $applicant['id']]);
            $_SESSION['adfc_applicant']['full_name'] = $fullName;
            $_SESSION['adfc_applicant']['phone']     = $phone;
            set_applicant_flash('success', 'Account details updated.');
        } elseif ($action === 'change_password') {
            $curr = $_POST['current_password'] ?? '';
            $next = $_POST['new_password'] ?? '';
            $conf = $_POST['confirm_password'] ?? '';
            if (strlen($next) < 6 || $next !== $conf) {
                throw new RuntimeException('New password must be at least 6 characters and match confirmation.');
            }
            $stmt = $pdo->prepare('SELECT password_hash FROM applicant_accounts WHERE id = :id');
            $stmt->execute([':id' => $applicant['id']]);
            if (!password_verify($curr, (string) $stmt->fetchColumn())) {
                throw new RuntimeException('Current password is incorrect.');
            }
            $pdo->prepare('UPDATE applicant_accounts SET password_hash = :h WHERE id = :id')
                ->execute([':h' => password_hash($next, PASSWORD_DEFAULT), ':id' => $applicant['id']]);
            set_applicant_flash('success', 'Password changed successfully.');
        }
    } catch (Throwable $e) {
        set_applicant_flash('danger', $e->getMessage());
    }
    header('Location: dashboard.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT id, application_ref, player_name, dob_or_age, gender, nationality, age_category,
            preferred_position, preferred_foot, previous_club, jersey_size, boot_size,
            school_grade, academic_notes, parent_name, parent_relationship, parent_phone,
            parent_email, emergency_contact_name, emergency_contact_phone, location,
            medical_notes, passport_photo_url, pdf_filename, admin_notes, status, created_at, updated_at
     FROM player_registrations
     WHERE applicant_id = :aid
     ORDER BY created_at DESC'
);
$stmt->execute([':aid' => $applicant['id']]);
$applications = $stmt->fetchAll();
$flash = get_applicant_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Applicant Account — Arusha Dream Football Centre</title>
  <link rel="shortcut icon" href="../../images/logo.png" type="image/x-icon">
  <link rel="stylesheet" href="../../css/font-awesome.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/portal.css">
  <style>
    .app-topbar { background:#0f172a; color:#fff; border-bottom:4px solid #16a34a; padding:14px 24px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; }
    .app-topbar-brand { display:flex; align-items:center; gap:12px; color:#fff; }
    .app-topbar-brand img { width:40px; height:40px; background:#fff; border-radius:8px; padding:3px; object-fit:contain; }
    .app-wrap { max-width:1120px; margin:28px auto; padding:0 18px 40px; }
    .detail-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px; margin-top:14px; }
    .detail-box { background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; }
    .detail-box small { display:block; font-size:11px; text-transform:uppercase; color:#64748b; font-weight:700; }
    .detail-box strong { font-size:13.5px; color:#0f172a; }
  </style>
</head>
<body>
  <header class="app-topbar">
    <div class="app-topbar-brand">
      <img src="../../images/logo.png" alt="Arusha Dream FC">
      <div>
        <div style="font-weight:800; font-size:16px;">Arusha Dream Football Centre</div>
        <div style="font-size:11.5px; color:#ffcb05;">Official Player Enrollment Portal</div>
      </div>
    </div>
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
      <a href="../../index.html" class="btn btn-sm btn-outline"><i class="fa fa-globe"></i> Website</a>
      <a href="apply.php" class="btn btn-sm btn-primary"><i class="fa fa-file-text-o"></i> <?= $applications ? 'New / Additional Application' : 'Fill Application Form' ?></a>
      <a href="logout.php" class="btn btn-sm btn-danger"><i class="fa fa-sign-out"></i> Sign Out</a>
    </div>
  </header>

  <main class="app-wrap">
    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>">
        <span><?= e($flash['message']) ?></span>
        <button type="button" class="alert-close" onclick="this.parentElement.remove()">&times;</button>
      </div>
    <?php endif; ?>

    <!-- Welcome Hero -->
    <div class="card" style="border-top:4px solid #16a34a;">
      <div class="card-body" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
          <h2 style="margin:0 0 4px; font-size:20px;">Welcome, <?= e($applicant['full_name']) ?>!</h2>
          <p style="margin:0; color:#64748b; font-size:13.5px;">
            <i class="fa fa-envelope"></i> <?= e($applicant['email']) ?>
            <?php if (!empty($applicant['phone'])): ?> &nbsp;|&nbsp; <i class="fa fa-phone"></i> <?= e($applicant['phone']) ?><?php endif; ?>
          </p>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
          <a href="apply.php" class="btn btn-primary"><i class="fa fa-pencil-square-o"></i> <?= $applications ? 'Submit Another Player' : 'Start Official Application Form' ?></a>
        </div>
      </div>
    </div>

    <!-- Submitted Applications -->
    <div class="card">
      <div class="card-header">
        <h2><i class="fa fa-id-card"></i> My Football Application(s) &amp; Official PDF</h2>
        <span class="badge badge-success"><?= count($applications) ?> Submitted</span>
      </div>
      <div class="card-body">
        <?php if (!$applications): ?>
          <div style="text-align:center; padding:32px 16px;">
            <i class="fa fa-file-pdf-o" style="font-size:42px; color:#16a34a; margin-bottom:12px;"></i>
            <h3 style="margin:0 0 8px;">No Application Submitted Yet</h3>
            <p style="color:#64748b; max-width:540px; margin:0 auto 20px;">
              Complete our official player enrollment form. Upon submission, your application is automatically converted into an official PDF, saved to our database for our coaching staff, and available for you to download anytime.
            </p>
            <a href="apply.php" class="btn btn-primary"><i class="fa fa-plus-circle"></i> Complete Player Application Form</a>
          </div>
        <?php else: ?>
          <?php foreach ($applications as $app): ?>
            <div style="border:1px solid #e2e8f0; border-left:4px solid #16a34a; border-radius:10px; padding:18px; margin-bottom:18px; background:#ffffff;">
              <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; border-bottom:1px solid #f1f5f9; padding-bottom:12px;">
                <div style="display:flex; align-items:center; gap:14px;">
                  <?php if (!empty($app['passport_photo_url'])): ?>
                    <img src="../../<?= e(ltrim($app['passport_photo_url'], './')) ?>" alt="" style="width:58px; height:58px; border-radius:8px; object-fit:cover; border:2px solid #16a34a;">
                  <?php endif; ?>
                  <div>
                    <div style="font-size:11.5px; font-weight:700; color:#16a34a; text-transform:uppercase;">
                      Ref: <?= e($app['application_ref'] ?: ('ADFC-' . $app['id'])) ?>
                    </div>
                    <h3 style="margin:2px 0; font-size:17px;"><?= e($app['player_name']) ?></h3>
                    <span class="badge badge-<?= $app['status'] === 'enrolled' ? 'success' : ($app['status'] === 'contacted' ? 'info' : 'warning') ?>">
                      Status: <?= e(ucfirst($app['status'])) ?>
                    </span>
                    <small style="color:#64748b; margin-left:8px;">Submitted <?= e(date('d M Y, H:i', strtotime($app['created_at']))) ?></small>
                  </div>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                  <a href="pdf.php?id=<?= (int) $app['id'] ?>" target="_blank" class="btn btn-sm btn-dark">
                    <i class="fa fa-eye"></i> Preview PDF
                  </a>
                  <a href="pdf.php?id=<?= (int) $app['id'] ?>&download=1" class="btn btn-sm btn-primary">
                    <i class="fa fa-file-pdf-o"></i> Download PDF
                  </a>
                  <a href="apply.php?edit=<?= (int) $app['id'] ?>" class="btn btn-sm btn-outline">
                    <i class="fa fa-pencil"></i> Edit Details
                  </a>
                </div>
              </div>

              <?php if (!empty($app['admin_notes'])): ?>
                <div class="alert alert-info" style="margin:12px 0 0;">
                  <span><strong><i class="fa fa-commenting"></i> Coach / Admin Note:</strong> <?= e($app['admin_notes']) ?></span>
                </div>
              <?php endif; ?>

              <div class="detail-grid">
                <div class="detail-box"><small>Date of Birth / Age</small><strong><?= e($app['dob_or_age']) ?> (<?= e($app['gender']) ?>)</strong></div>
                <div class="detail-box"><small>Target Squad</small><strong><?= e($app['age_category']) ?></strong></div>
                <div class="detail-box"><small>Position &amp; Foot</small><strong><?= e($app['preferred_position']) ?> (<?= e($app['preferred_foot']) ?>)</strong></div>
                <div class="detail-box"><small>School &amp; Class</small><strong><?= e($app['school_grade']) ?></strong></div>
                <div class="detail-box"><small>Parent / Guardian</small><strong><?= e($app['parent_name']) ?> (<?= e($app['parent_phone']) ?>)</strong></div>
                <div class="detail-box"><small>Location</small><strong><?= e($app['location']) ?></strong></div>
                <div class="detail-box"><small>Kit / Boot Size</small><strong>Jersey: <?= e($app['jersey_size'] ?: '-') ?> | Boot: <?= e($app['boot_size'] ?: '-') ?></strong></div>
                <div class="detail-box"><small>Medical Notes</small><strong><?= e($app['medical_notes'] ?: 'None declared') ?></strong></div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Account Settings -->
    <div class="portal-grid-equal">
      <div class="card">
        <div class="card-header"><h2><i class="fa fa-user"></i> My Account Details</h2></div>
        <div class="card-body">
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">
            <div class="form-group">
              <label>Email Address (Login ID)</label>
              <input type="email" class="form-control" value="<?= e($applicant['email']) ?>" disabled>
            </div>
            <div class="form-group">
              <label for="full_name">Full Name</label>
              <input type="text" id="full_name" name="full_name" class="form-control" required value="<?= e($applicant['full_name']) ?>">
            </div>
            <div class="form-group">
              <label for="phone">Phone / WhatsApp</label>
              <input type="text" id="phone" name="phone" class="form-control" value="<?= e($applicant['phone']) ?>">
            </div>
            <button type="submit" class="btn btn-dark"><i class="fa fa-save"></i> Update Account</button>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><h2><i class="fa fa-lock"></i> Change Password</h2></div>
        <div class="card-body">
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">
            <div class="form-group">
              <label>Current Password</label>
              <input type="password" name="current_password" class="form-control" required>
            </div>
            <div class="form-row-2">
              <div class="form-group">
                <label>New Password (min 6)</label>
                <input type="password" name="new_password" class="form-control" required minlength="6">
              </div>
              <div class="form-group">
                <label>Confirm Password</label>
                <input type="password" name="confirm_password" class="form-control" required minlength="6">
              </div>
            </div>
            <button type="submit" class="btn btn-outline"><i class="fa fa-key"></i> Change Password</button>
          </form>
        </div>
      </div>
    </div>
  </main>
</body>
</html>

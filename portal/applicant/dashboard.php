<?php
/**
 * Arusha Dream Football Centre - Applicant Account Dashboard
 *
 * Title remains "Official Player Enrollment Application" until an application
 * is submitted and accepted (status = 'accepted'), when it upgrades to
 * "Official Player Account".
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$applicant = require_applicant();
$pdo       = getDB();
ensure_applicant_name_columns($pdo);
purge_expired_rejected_applicants($pdo);

// Load latest primary account record (sign out cleanly if account was auto-deleted after rejection)
$accStmt = $pdo->prepare('SELECT id, first_name, middle_name, last_name, full_name, email, phone FROM applicant_accounts WHERE id = :id LIMIT 1');
$accStmt->execute([':id' => $applicant['id']]);
$accountRow = $accStmt->fetch();
if (!$accountRow) {
    unset($_SESSION['adfc_applicant']);
    set_applicant_flash('warning', 'This account is no longer active.');
    header('Location: login.php');
    exit;
}
$accParts = (!empty($accountRow['first_name']) || !empty($accountRow['last_name']))
    ? [
        'first_name'  => adfc_upper((string) ($accountRow['first_name'] ?? '')),
        'middle_name' => adfc_upper((string) ($accountRow['middle_name'] ?? '')),
        'last_name'   => adfc_upper((string) ($accountRow['last_name'] ?? '')),
    ]
    : adfc_split_name((string) ($accountRow['full_name'] ?? ''));

$accFullName = adfc_join_name($accParts['first_name'], $accParts['middle_name'], $accParts['last_name']);
$_SESSION['adfc_applicant']['first_name']  = $accParts['first_name'];
$_SESSION['adfc_applicant']['middle_name'] = $accParts['middle_name'];
$_SESSION['adfc_applicant']['last_name']   = $accParts['last_name'];
$_SESSION['adfc_applicant']['full_name']   = $accFullName;
$_SESSION['adfc_applicant']['email']       = strtolower(trim((string) ($accountRow['email'] ?? '')));
$_SESSION['adfc_applicant']['phone']       = adfc_clean_phone((string) ($accountRow['phone'] ?? ''));
$applicant = $_SESSION['adfc_applicant'];

$isAccepted   = applicant_is_accepted($pdo, (int) $applicant['id']);
$accountTitle = $isAccepted ? 'Official Player Account' : 'Official Player Enrollment Application';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_applicant_csrf('dashboard.php');
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'update_profile') {
            $firstName  = adfc_upper((string) ($_POST['first_name'] ?? ''));
            $middleName = adfc_upper((string) ($_POST['middle_name'] ?? ''));
            $lastName   = adfc_upper((string) ($_POST['last_name'] ?? ''));
            $fullName   = adfc_join_name($firstName, $middleName, $lastName);
            $email      = strtolower(trim((string) ($_POST['email'] ?? $applicant['email'])));
            $phone      = adfc_clean_phone((string) ($_POST['phone'] ?? ''));

            if ($firstName === '' || $lastName === '') {
                throw new RuntimeException('First Name and Last Name are required.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Please enter a valid email address.');
            }
            if ($phone !== '' && !adfc_is_valid_phone($phone)) {
                throw new RuntimeException('Phone number must contain digits only.');
            }
            if (adfc_email_exists_elsewhere($pdo, $email, (int) $applicant['id'])) {
                throw new RuntimeException('That email address is already registered to another account.');
            }

            $pdo->prepare(
                'UPDATE applicant_accounts
                 SET first_name = :fn, middle_name = :mn, last_name = :ln, full_name = :n, email = :em, phone = :p
                 WHERE id = :id'
            )->execute([
                ':fn' => mb_substr($firstName, 0, 60),
                ':mn' => mb_substr($middleName, 0, 60),
                ':ln' => mb_substr($lastName, 0, 60),
                ':n'  => mb_substr($fullName, 0, 140),
                ':em' => mb_substr($email, 0, 160),
                ':p'  => mb_substr($phone, 0, 60),
                ':id' => $applicant['id'],
            ]);
            $_SESSION['adfc_applicant']['first_name']  = $firstName;
            $_SESSION['adfc_applicant']['middle_name'] = $middleName;
            $_SESSION['adfc_applicant']['last_name']   = $lastName;
            $_SESSION['adfc_applicant']['full_name']   = $fullName;
            $_SESSION['adfc_applicant']['email']       = $email;
            $_SESSION['adfc_applicant']['phone']       = $phone;
            set_applicant_flash('success', 'Account details updated.');
        } elseif ($action === 'change_password') {
            $curr = (string) ($_POST['current_password'] ?? '');
            $next = (string) ($_POST['new_password'] ?? '');
            $conf = (string) ($_POST['confirm_password'] ?? '');
            $pwErr = applicant_validate_password($next);
            if ($pwErr !== null) {
                throw new RuntimeException($pwErr);
            }
            if ($next !== $conf) {
                throw new RuntimeException('New password and confirmation do not match.');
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
            medical_notes, passport_photo_url, guardian_photo_url, pdf_filename, admin_notes, status, rejected_at, created_at, updated_at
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
  <title><?= e($accountTitle) ?> — Arusha Dream Football Centre</title>
  <link rel="shortcut icon" href="../../images/logo.png" type="image/x-icon">
  <link rel="stylesheet" href="../../css/font-awesome.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" media="print" onload="this.media='all'">
  <link rel="stylesheet" href="../assets/portal.css?v=2.3">
  <style>
    .app-topbar { background:#0f172a; color:#fff; border-bottom:4px solid #16a34a; padding:14px 24px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; }
    .app-topbar-brand { display:flex; align-items:center; gap:12px; color:#fff; }
    .app-topbar-brand img { width:40px; height:40px; background:#fff; border-radius:8px; padding:3px; object-fit:contain; }
    .app-wrap { max-width:1120px; margin:28px auto; padding:0 18px 40px; }
    .detail-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px; margin-top:14px; }
    .detail-box { background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; }
    .detail-box small { display:block; font-size:11px; text-transform:uppercase; color:#64748b; font-weight:700; }
    .detail-box strong { font-size:13.5px; color:#0f172a; }
    .name-row-3 { display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; }
    @media (max-width: 720px) {
      .app-topbar { padding:12px 14px; }
      .app-wrap { margin:16px auto; padding:0 12px 36px; }
      .name-row-3 { grid-template-columns:1fr; gap:0; }
    }
  </style>
</head>
<body>
  <header class="app-topbar">
    <div class="app-topbar-brand">
      <img src="../../images/logo.png" alt="Arusha Dream FC">
      <div>
        <div style="font-weight:800; font-size:16px;"><?= e($accountTitle) ?></div>
        <div style="font-size:11.5px; color:#ffcb05;">Signed in as <?= e($applicant['full_name']) ?> (<?= e($applicant['email']) ?>)</div>
      </div>
    </div>
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
      <a href="../../index.html" class="btn btn-sm btn-outline"><i class="fa fa-globe"></i> Website</a>
      <?php if (!$applications): ?>
        <a href="apply.php" class="btn btn-sm btn-primary"><i class="fa fa-file-text-o"></i> Fill Application Form</a>
      <?php endif; ?>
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

    <div class="card" style="border-top:4px solid #16a34a;">
      <div class="card-body" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
          <h2 style="margin:0 0 4px; font-size:20px;">Welcome, <?= e($applicant['full_name']) ?></h2>
          <p style="margin:0; color:#64748b; font-size:13.5px;">
            <i class="fa fa-envelope"></i> <?= e($applicant['email']) ?>
            <?php if (!empty($applicant['phone'])): ?> &nbsp;|&nbsp; <i class="fa fa-phone"></i> <?= e($applicant['phone']) ?><?php endif; ?>
          </p>
        </div>
        <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
          <?php if ($isAccepted): ?>
            <span class="badge badge-success" style="padding:7px 14px; font-size:12px;"><i class="fa fa-check-circle"></i> Accepted Official Player</span>
          <?php elseif (!$applications): ?>
            <a href="apply.php" class="btn btn-primary"><i class="fa fa-pencil-square-o"></i> Start Application Form</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h2><i class="fa fa-id-card"></i> My Football Application &amp; Official PDF</h2>
      </div>
      <div class="card-body">
        <?php if (!$applications): ?>
          <div style="text-align:center; padding:28px 16px;">
            <i class="fa fa-file-pdf-o" style="font-size:38px; color:#16a34a; margin-bottom:10px;"></i>
            <h3 style="margin:0 0 8px;">No Application Submitted Yet</h3>
            <p style="color:#64748b; max-width:440px; margin:0 auto 18px;">
              Complete the player enrollment form to generate your official application PDF.
            </p>
            <a href="apply.php" class="btn btn-primary"><i class="fa fa-plus-circle"></i> Start Application Form</a>
          </div>
        <?php else: ?>
          <?php foreach ($applications as $app): ?>
            <?php
              $appStatus = strtolower(trim((string) ($app['status'] ?? 'pending')));
              $appAccepted = ($appStatus === 'accepted');
              $appRejected = ($appStatus === 'rejected');
              $statusBadge = $appAccepted ? 'success' : ($appRejected ? 'danger' : 'warning');
              $statusLabel = $appAccepted ? 'Accepted' : ($appRejected ? 'Rejected' : 'Pending');
            ?>
            <div style="border:1px solid #e2e8f0; border-left:4px solid #16a34a; border-radius:10px; padding:18px; margin-bottom:18px; background:#ffffff;">
              <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; border-bottom:1px solid #f1f5f9; padding-bottom:12px;">
                <div style="display:flex; align-items:center; gap:14px;">
                  <?php if (!empty($app['passport_photo_url'])): ?>
                    <img src="../../<?= e(ltrim($app['passport_photo_url'], './')) ?>" alt="Player" title="Player Passport Photo" style="width:58px; height:58px; border-radius:8px; object-fit:cover; border:2px solid #16a34a;">
                  <?php endif; ?>
                  <?php if (!empty($app['guardian_photo_url'])): ?>
                    <img src="../../<?= e(ltrim($app['guardian_photo_url'], './')) ?>" alt="Guardian" title="Guardian Passport Photo" style="width:58px; height:58px; border-radius:8px; object-fit:cover; border:2px solid #0f172a;">
                  <?php endif; ?>
                  <div>
                    <div style="font-size:11.5px; font-weight:700; color:#16a34a; text-transform:uppercase;">
                      Ref: <?= e($app['application_ref'] ?: ('ADFC-' . $app['id'])) ?>
                    </div>
                    <h3 style="margin:2px 0; font-size:17px;"><?= e($app['player_name']) ?></h3>
                    <span class="badge badge-<?= $statusBadge ?>">
                      <?= e($statusLabel) ?>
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
                  <?php if (!$appAccepted && !$appRejected): ?>
                    <a href="apply.php?edit=<?= (int) $app['id'] ?>" class="btn btn-sm btn-outline">
                      <i class="fa fa-pencil"></i> Edit Details
                    </a>
                  <?php endif; ?>
                </div>
              </div>

              <?php if ($appRejected): ?>
                <div class="alert alert-warning" style="margin:12px 0 0; background:#fffbeb; border-color:#fde68a; color:#78350f;">
                  <span>
                    <strong><i class="fa fa-heart" style="color:#d97706;"></i> Application Update:</strong>
                    Thank you for applying to Arusha Dream Football Centre. We truly appreciate your passion for football and the effort you put into your application. Unfortunately, we are unable to offer you a place in our current intake. Please do not be discouraged — keep practicing, stay focused on your education, and never stop believing in your dream. We wish you every success ahead.
                  </span>
                </div>
              <?php endif; ?>

              <?php if (!empty($app['admin_notes'])): ?>
                <div class="alert alert-info" style="margin:12px 0 0;">
                  <span><strong><i class="fa fa-commenting"></i> Coach Note:</strong> <?= e($app['admin_notes']) ?></span>
                </div>
              <?php endif; ?>

              <div class="detail-grid">
                <div class="detail-box"><small>Date of Birth</small><strong><?= e($app['dob_or_age']) ?> (<?= e($app['gender']) ?>)</strong></div>
                <div class="detail-box"><small>Application Group</small><strong><?= e($app['age_category']) ?></strong></div>
                <div class="detail-box"><small>Guardian</small><strong><?= e($app['parent_name']) ?> (<?= e($app['parent_phone']) ?>)</strong></div>
                <div class="detail-box"><small>Region</small><strong><?= e($app['location']) ?></strong></div>
                <div class="detail-box"><small>Medical Notes</small><strong><?= e($app['medical_notes'] ?: 'NONE') ?></strong></div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="portal-grid-equal">
      <div class="card">
        <div class="card-header"><h2><i class="fa fa-user"></i> My Account Details</h2></div>
        <div class="card-body">
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">
            <div class="name-row-3">
              <div class="form-group">
                <label for="first_name">First Name *</label>
                <input type="text" id="first_name" name="first_name" class="form-control" required style="text-transform:uppercase;" value="<?= e($applicant['first_name']) ?>">
              </div>
              <div class="form-group">
                <label for="middle_name">Middle Name</label>
                <input type="text" id="middle_name" name="middle_name" class="form-control" style="text-transform:uppercase;" value="<?= e($applicant['middle_name']) ?>">
              </div>
              <div class="form-group">
                <label for="last_name">Last Name *</label>
                <input type="text" id="last_name" name="last_name" class="form-control" required style="text-transform:uppercase;" value="<?= e($applicant['last_name']) ?>">
              </div>
            </div>
            <div class="form-group">
              <label for="email">Email Address *</label>
              <input type="email" id="email" name="email" class="form-control" required style="text-transform:lowercase;" value="<?= e($applicant['email']) ?>">
            </div>
            <div class="form-group">
              <label for="phone">Phone (Optional)</label>
              <input type="tel" id="phone" name="phone" class="form-control" inputmode="numeric" pattern="\+?[0-9]{7,15}" maxlength="16" data-phone-only value="<?= e($applicant['phone']) ?>">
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
                <label>New Password (min 8)</label>
                <input type="password" name="new_password" class="form-control" required minlength="8">
              </div>
              <div class="form-group">
                <label>Confirm Password</label>
                <input type="password" name="confirm_password" class="form-control" required minlength="8">
              </div>
            </div>
            <button type="submit" class="btn btn-outline"><i class="fa fa-key"></i> Change Password</button>
          </form>
        </div>
      </div>
    </div>
  </main>
  <script src="../assets/portal.js?v=2.3"></script>
  <script>
    document.querySelectorAll('[data-phone-only]').forEach(function (inp) {
      inp.addEventListener('input', function () {
        var v = inp.value;
        var hasPlus = v.charAt(0) === '+';
        inp.value = (hasPlus ? '+' : '') + v.replace(/[^0-9]/g, '');
      });
    });
  </script>
</body>
</html>

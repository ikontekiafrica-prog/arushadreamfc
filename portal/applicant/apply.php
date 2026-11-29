<?php
/**
 * Arusha Dream Football Centre - Official Player Enrollment Application Form
 *
 * - First Name, Middle Name, Last Name, and Email carry automatically from account creation
 *   and remain editable anytime before acceptance.
 * - Player Contact in Section 1 is optional (digits only).
 * - Guardian & Alternative Contact starts completely blank (no auto-filled data);
 *   Guardian First Name, Last Name, Phone, and Passport Photo are required.
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$applicant = require_applicant();
$pdo       = getDB();
ensure_applicant_name_columns($pdo);
purge_expired_rejected_applicants($pdo);

// Load latest primary account details (sign out cleanly if account was purged)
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
$squadGroups  = adfc_squad_groups();

$existingStmt = $pdo->prepare('SELECT * FROM player_registrations WHERE applicant_id = :aid ORDER BY id ASC LIMIT 1');
$existingStmt->execute([':aid' => $applicant['id']]);
$existingApp = $existingStmt->fetch() ?: null;

$editing = null;
if ($existingApp) {
    if (($existingApp['status'] ?? '') === 'accepted') {
        set_applicant_flash('info', 'Your application has already been accepted into your Official Player Account.');
        header('Location: dashboard.php');
        exit;
    }
    if (($existingApp['status'] ?? '') === 'rejected') {
        set_applicant_flash('info', 'Thank you for your interest in Arusha Dream Football Centre. This application has already been reviewed for the current intake.');
        header('Location: dashboard.php');
        exit;
    }
    if (isset($_GET['edit']) && (int) $_GET['edit'] === (int) $existingApp['id']) {
        $editing = $existingApp;
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        set_applicant_flash('info', 'You have already submitted an application. Each account may only submit once.');
        header('Location: dashboard.php');
        exit;
    } else {
        $editing = $existingApp;
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_applicant_csrf('apply.php');

    try {
        $captcha = adfc_verify_recaptcha_v3((string) ($_POST['recaptcha_token'] ?? ''), 'player_apply');
        if (!$captcha['ok']) {
            throw new RuntimeException($captcha['error']);
        }
        $editId        = (int) ($_POST['edit_id'] ?? 0);
        if ($existingApp && $editId !== (int) $existingApp['id']) {
            throw new RuntimeException('You have already submitted an application and cannot apply twice.');
        }
        $firstName     = adfc_upper((string) ($_POST['first_name'] ?? ''));
        $middleName    = adfc_upper((string) ($_POST['middle_name'] ?? ''));
        $lastName      = adfc_upper((string) ($_POST['last_name'] ?? ''));
        $playerName    = adfc_join_name($firstName, $middleName, $lastName);
        $accountEmail  = strtolower(trim((string) ($_POST['parent_email'] ?? $applicant['email'])));
        $accountPhone  = adfc_clean_phone((string) ($_POST['account_phone'] ?? ''));
        $dob           = trim((string) ($_POST['dob_or_age'] ?? ''));
        $gender        = trim((string) ($_POST['gender'] ?? 'Male'));
        $nationality   = adfc_upper((string) ($_POST['nationality'] ?? 'TANZANIAN'));
        $category      = trim((string) ($_POST['age_category'] ?? ''));
        $guardianFirst  = adfc_upper((string) ($_POST['guardian_first_name'] ?? ''));
        $guardianMiddle = adfc_upper((string) ($_POST['guardian_middle_name'] ?? ''));
        $guardianLast   = adfc_upper((string) ($_POST['guardian_last_name'] ?? ''));
        $parentName     = adfc_join_name($guardianFirst, $guardianMiddle, $guardianLast);
        $parentRel      = adfc_upper((string) ($_POST['parent_relationship'] ?? ''));
        $parentPhone   = adfc_clean_phone((string) ($_POST['parent_phone'] ?? ''));
        $altName       = adfc_upper((string) ($_POST['emergency_contact_name'] ?? ''));
        $altPhone      = adfc_clean_phone((string) ($_POST['emergency_contact_phone'] ?? ''));
        $location      = adfc_upper((string) ($_POST['location'] ?? ''));
        $medicalNotes  = adfc_upper((string) ($_POST['medical_notes'] ?? ''));
        $declaration   = isset($_POST['declaration_accepted']) ? 1 : 0;

        if ($firstName === '' || $lastName === '') {
            throw new RuntimeException('Please enter both First Name and Last Name.');
        }
        if (!in_array($gender, ['Male', 'Female'], true)) {
            throw new RuntimeException('Please select a valid gender.');
        }
        if (!isset($squadGroups[$category])) {
            throw new RuntimeException('Please select a valid Application Group.');
        }
        if ($accountEmail === '' || !filter_var($accountEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Please enter a valid email address.');
        }
        if ($accountPhone !== '' && !adfc_is_valid_phone($accountPhone)) {
            throw new RuntimeException('Player Contact must contain digits only.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            throw new RuntimeException('Please select a valid Date of Birth.');
        }
        if ($guardianFirst === '' || $guardianLast === '') {
            throw new RuntimeException('Please enter both Guardian First Name and Last Name.');
        }
        if (!adfc_is_valid_phone($parentPhone)) {
            throw new RuntimeException('Please enter a valid Guardian Phone number using digits only.');
        }
        if ($altPhone !== '' && !adfc_is_valid_phone($altPhone)) {
            throw new RuntimeException('Alternative Contact Phone must contain digits only.');
        }
        if ($location === '') {
            throw new RuntimeException('Please enter your Region.');
        }
        if ($declaration !== 1) {
            throw new RuntimeException('Please accept the Safeguarding Declaration to submit.');
        }
        if (adfc_email_exists_elsewhere($pdo, $accountEmail, (int) $applicant['id'])) {
            throw new RuntimeException('That email address is already registered to another account.');
        }
        if (adfc_player_already_applied($pdo, $playerName, $dob, $editId)) {
            throw new RuntimeException('An application for this player already exists. One person cannot apply twice.');
        }

        // Sync updated primary account details before acceptance
        if (!$isAccepted) {
            $pdo->prepare(
                'UPDATE applicant_accounts
                 SET first_name = :fn, middle_name = :mn, last_name = :ln, full_name = :n, email = :em, phone = :p
                 WHERE id = :id'
            )->execute([
                ':fn' => mb_substr($firstName, 0, 60),
                ':mn' => mb_substr($middleName, 0, 60),
                ':ln' => mb_substr($lastName, 0, 60),
                ':n'  => mb_substr($playerName, 0, 140),
                ':em' => mb_substr($accountEmail, 0, 160),
                ':p'  => mb_substr($accountPhone, 0, 60),
                ':id' => $applicant['id'],
            ]);
            $_SESSION['adfc_applicant']['first_name']  = $firstName;
            $_SESSION['adfc_applicant']['middle_name'] = $middleName;
            $_SESSION['adfc_applicant']['last_name']   = $lastName;
            $_SESSION['adfc_applicant']['full_name']   = $playerName;
            $_SESSION['adfc_applicant']['email']       = $accountEmail;
            $_SESSION['adfc_applicant']['phone']       = $accountPhone;
            $applicant = $_SESSION['adfc_applicant'];
        }

        $passportPhoto = trim((string) ($_POST['existing_photo'] ?? ''));
        $uploadedPhoto = handle_image_upload('passport_photo', 'applicant');
        if ($uploadedPhoto !== null) {
            $passportPhoto = $uploadedPhoto;
        }
        if ($passportPhoto === '') {
            throw new RuntimeException('Please upload the Player Passport Photo.');
        }

        $guardianPhoto = trim((string) ($_POST['existing_guardian_photo'] ?? ''));
        $uploadedGuardianPhoto = handle_image_upload('guardian_passport_photo', 'guardian');
        if ($uploadedGuardianPhoto !== null) {
            $guardianPhoto = $uploadedGuardianPhoto;
        }
        if ($guardianPhoto === '') {
            throw new RuntimeException('Please upload the Guardian Passport Photo.');
        }

        if ($editId > 0) {
            $own = $pdo->prepare('SELECT id, status, passport_photo_url, guardian_photo_url FROM player_registrations WHERE id = :id AND applicant_id = :aid LIMIT 1');
            $own->execute([':id' => $editId, ':aid' => $applicant['id']]);
            $ownRow = $own->fetch();
            if (!$ownRow) {
                throw new RuntimeException('Application record not found.');
            }
            if (($ownRow['status'] ?? '') === 'accepted') {
                throw new RuntimeException('Accepted applications cannot be modified.');
            }

            $stmt = $pdo->prepare(
                'UPDATE player_registrations
                 SET player_name = :pname, dob_or_age = :dob, gender = :gender, nationality = :nat,
                     age_category = :cat, preferred_position = "", preferred_foot = "",
                     previous_club = "", jersey_size = "", boot_size = "",
                     school_grade = "", academic_notes = "", parent_name = :parname,
                     parent_relationship = :parrel, parent_phone = :parphone, parent_email = :paremail,
                     emergency_contact_name = :ename, emergency_contact_phone = :ephone,
                     location = :loc, medical_notes = :med, passport_photo_url = :photo,
                     guardian_photo_url = :gphoto, declaration_accepted = 1
                 WHERE id = :id AND applicant_id = :aid'
            );
            $stmt->execute([
                ':pname'    => $playerName,
                ':dob'      => $dob,
                ':gender'   => $gender,
                ':nat'      => $nationality,
                ':cat'      => $category,
                ':parname'  => $parentName,
                ':parrel'   => $parentRel,
                ':parphone' => $parentPhone,
                ':paremail' => $accountEmail,
                ':ename'    => $altName,
                ':ephone'   => $altPhone,
                ':loc'      => $location,
                ':med'      => $medicalNotes,
                ':photo'    => $passportPhoto,
                ':gphoto'   => $guardianPhoto,
                ':id'       => $editId,
                ':aid'      => $applicant['id'],
            ]);

            if (!empty($ownRow['passport_photo_url']) && $ownRow['passport_photo_url'] !== $passportPhoto) {
                adfc_delete_uploaded_file($pdo, (string) $ownRow['passport_photo_url']);
            }
            if (!empty($ownRow['guardian_photo_url']) && $ownRow['guardian_photo_url'] !== $guardianPhoto) {
                adfc_delete_uploaded_file($pdo, (string) $ownRow['guardian_photo_url']);
            }

            save_application_pdf($pdo, $editId);
            set_applicant_flash('success', 'Application updated and your official PDF has been regenerated.');
        } else {
            if ($existingApp) {
                throw new RuntimeException('You have already submitted an application and cannot apply twice.');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO player_registrations (
                    applicant_id, player_name, dob_or_age, gender, nationality, age_category,
                    preferred_position, preferred_foot, previous_club, jersey_size, boot_size,
                    school_grade, academic_notes, parent_name, parent_relationship, parent_phone,
                    parent_email, emergency_contact_name, emergency_contact_phone, location,
                    medical_notes, passport_photo_url, guardian_photo_url, declaration_accepted, status
                 ) VALUES (
                    :aid, :pname, :dob, :gender, :nat, :cat,
                    "", "", "", "", "",
                    "", "", :parname, :parrel, :parphone,
                    :paremail, :ename, :ephone, :loc,
                    :med, :photo, :gphoto, 1, "pending"
                 )'
            );
            $stmt->execute([
                ':aid'      => $applicant['id'],
                ':pname'    => $playerName,
                ':dob'      => $dob,
                ':gender'   => $gender,
                ':nat'      => $nationality,
                ':cat'      => $category,
                ':parname'  => $parentName,
                ':parrel'   => $parentRel,
                ':parphone' => $parentPhone,
                ':paremail' => $accountEmail,
                ':ename'    => $altName,
                ':ephone'   => $altPhone,
                ':loc'      => $location,
                ':med'      => $medicalNotes,
                ':photo'    => $passportPhoto,
                ':gphoto'   => $guardianPhoto,
            ]);
            $newRegId = (int) $pdo->lastInsertId();
            save_application_pdf($pdo, $newRegId);

            set_applicant_flash('success', 'Application submitted successfully! Your official PDF is ready in your dashboard.');
        }

        header('Location: dashboard.php');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$v = static function (string $key, string $default = '') use ($editing): string {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$key])) {
        return (string) $_POST[$key];
    }
    return (string) ($editing[$key] ?? $default);
};

// Pre-fill First / Middle / Last Name from editing record or account details
$editNameParts = $editing ? adfc_split_name((string) ($editing['player_name'] ?? '')) : $accParts;
$firstVal  = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['first_name'] ?? '')  : $editNameParts['first_name'];
$middleVal = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['middle_name'] ?? '') : $editNameParts['middle_name'];
$lastVal   = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['last_name'] ?? '')   : $editNameParts['last_name'];

// Guardian First / Middle / Last Name (always blank for new applications; split when editing)
$editGuardianParts = $editing ? adfc_split_name((string) ($editing['parent_name'] ?? '')) : ['first_name' => '', 'middle_name' => '', 'last_name' => ''];
$gFirstVal  = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['guardian_first_name'] ?? '')  : $editGuardianParts['first_name'];
$gMiddleVal = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['guardian_middle_name'] ?? '') : $editGuardianParts['middle_name'];
$gLastVal   = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['guardian_last_name'] ?? '')   : $editGuardianParts['last_name'];

$dobVal = $v('dob_or_age');
if ($dobVal !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dobVal)) {
    $parsed = strtotime($dobVal);
    $dobVal = $parsed ? date('Y-m-d', $parsed) : '';
}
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
  <link rel="stylesheet" href="../assets/portal.css">
  <style>
    .app-topbar { background:#0f172a; color:#fff; border-bottom:4px solid #16a34a; padding:14px 24px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; }
    .app-wrap { max-width:920px; margin:28px auto; padding:0 18px 50px; }
    .form-step-banner { background:#0f172a; color:#fff; padding:10px 16px; border-left:4px solid #16a34a; border-radius:6px; font-weight:700; font-size:13.5px; text-transform:uppercase; letter-spacing:0.4px; margin:22px 0 14px; }
    .form-step-banner:first-of-type { margin-top:0; }
    .form-row-3 { display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; }
    input[data-upper], textarea[data-upper] { text-transform: uppercase; }
    @media (max-width: 720px) { .form-row-3 { grid-template-columns:1fr; } }
  </style>
</head>
<body>
  <header class="app-topbar">
    <div style="display:flex; align-items:center; gap:12px;">
      <img src="../../images/logo.png" alt="ADFC" style="width:40px; height:40px; background:#fff; border-radius:8px; padding:3px; object-fit:contain;">
      <div>
        <div style="font-weight:800; font-size:16px;"><?= e($accountTitle) ?></div>
        <div style="font-size:11.5px; color:#ffcb05;">Signed in as <?= e($applicant['full_name']) ?> (<?= e($applicant['email']) ?>)</div>
      </div>
    </div>
    <div style="display:flex; gap:10px;">
      <a href="dashboard.php" class="btn btn-sm btn-outline"><i class="fa fa-arrow-left"></i> My Dashboard</a>
      <a href="logout.php" class="btn btn-sm btn-danger"><i class="fa fa-sign-out"></i> Sign Out</a>
    </div>
  </header>

  <main class="app-wrap">
    <div class="card" style="border-top:4px solid #16a34a;">
      <div class="card-header">
        <h2 style="font-size:19px; margin:0;"><?= $editing ? 'Update Player Application' : 'Player Enrollment Application' ?></h2>
      </div>

      <div class="card-body">
        <?php if ($error): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" data-recaptcha-action="player_apply">
          <?= csrf_field() ?>
          <?= recaptcha_field() ?>
          <input type="hidden" name="edit_id" value="<?= (int) ($editing['id'] ?? 0) ?>">
          <input type="hidden" name="existing_photo" value="<?= e($editing['passport_photo_url'] ?? '') ?>">
          <input type="hidden" name="existing_guardian_photo" value="<?= e($editing['guardian_photo_url'] ?? '') ?>">

          <div class="form-step-banner"><i class="fa fa-user"></i> 1. Player Personal Information &amp; Group</div>
          <div class="form-row-3">
            <div class="form-group">
              <label for="first_name">First Name *</label>
              <input type="text" id="first_name" name="first_name" class="form-control" required data-upper
                     placeholder="FIRST NAME" value="<?= e($firstVal) ?>">
            </div>
            <div class="form-group">
              <label for="middle_name">Middle Name</label>
              <input type="text" id="middle_name" name="middle_name" class="form-control" data-upper
                     placeholder="MIDDLE NAME" value="<?= e($middleVal) ?>">
            </div>
            <div class="form-group">
              <label for="last_name">Last Name *</label>
              <input type="text" id="last_name" name="last_name" class="form-control" required data-upper
                     placeholder="LAST NAME" value="<?= e($lastVal) ?>">
            </div>
          </div>

          <div class="form-row-2">
            <div class="form-group">
              <label for="parent_email">Account Email *</label>
              <input type="email" id="parent_email" name="parent_email" class="form-control" required style="text-transform:lowercase;"
                     value="<?= e(strtolower($v('parent_email', $applicant['email']))) ?>">
            </div>
            <div class="form-group">
              <label for="account_phone">Player Contact (Optional)</label>
              <input type="tel" id="account_phone" name="account_phone" class="form-control"
                     inputmode="numeric" pattern="\+?[0-9]{7,15}" maxlength="16" data-phone-only
                     placeholder="+255752553876" value="<?= e($v('account_phone', $applicant['phone'])) ?>">
            </div>
          </div>

          <div class="form-row-3">
            <div class="form-group">
              <label for="dob_or_age">Date of Birth *</label>
              <input type="date" id="dob_or_age" name="dob_or_age" class="form-control" required
                     min="1985-01-01" max="<?= e(date('Y-m-d')) ?>" value="<?= e($dobVal) ?>">
            </div>
            <div class="form-group">
              <label for="gender">Gender *</label>
              <select id="gender" name="gender" class="form-control" required>
                <option value="Male" <?= $v('gender', 'Male') === 'Male' ? 'selected' : '' ?>>Male</option>
                <option value="Female" <?= $v('gender') === 'Female' ? 'selected' : '' ?>>Female</option>
              </select>
            </div>
            <div class="form-group">
              <label for="age_category">Application Group *</label>
              <select id="age_category" name="age_category" class="form-control" required>
                <?php
                $groupList = array_keys($squadGroups);
                $curCat = $v('age_category', $groupList[0]);
                foreach ($groupList as $g):
                ?>
                  <option value="<?= e($g) ?>" <?= $curCat === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-row-2">
            <div class="form-group">
              <label for="nationality">Nationality</label>
              <input type="text" id="nationality" name="nationality" class="form-control" data-upper
                     value="<?= e($v('nationality', 'TANZANIAN')) ?>">
            </div>
            <div class="form-group">
              <label for="location">Region *</label>
              <input type="text" id="location" name="location" class="form-control" required data-upper
                     placeholder="ARUSHA" value="<?= e($v('location')) ?>">
            </div>
          </div>

          <?php
            $existingPhoto = $editing['passport_photo_url'] ?? '';
            $hasPhoto = trim($existingPhoto) !== '';
          ?>
          <div class="form-group">
            <label for="passport_photo">Player Passport Photo *</label>
            <div class="img-upload-zone" data-upload-zone>
              <input type="file" id="passport_photo" name="passport_photo" class="img-upload-input" accept="image/jpeg,image/png,image/webp,image/gif,image/*" <?= $hasPhoto ? '' : 'required' ?>>
              <div class="img-upload-preview <?= $hasPhoto ? 'has-image' : '' ?>" data-upload-preview>
                <img src="<?= $hasPhoto ? e('../../' . ltrim($existingPhoto, './')) : '' ?>" alt="Preview" data-upload-img>
              </div>
              <div class="img-upload-body">
                <div class="img-upload-btn-row">
                  <span class="img-upload-cta"><i class="fa fa-cloud-upload"></i> Choose Photo</span>
                  <span class="img-upload-filename" data-upload-name><?= $hasPhoto ? e(basename($existingPhoto)) : 'No file selected' ?></span>
                </div>
                <div class="img-upload-hint">Auto-optimized to ≤ 350 KB before upload</div>
              </div>
            </div>
          </div>

          <div class="form-step-banner"><i class="fa fa-users"></i> 2. Guardian &amp; Alternative Contact</div>
          <div class="form-row-3">
            <div class="form-group">
              <label for="guardian_first_name">Guardian First Name *</label>
              <input type="text" id="guardian_first_name" name="guardian_first_name" class="form-control" required data-upper
                     placeholder="FIRST NAME" value="<?= e($gFirstVal) ?>">
            </div>
            <div class="form-group">
              <label for="guardian_middle_name">Guardian Middle Name</label>
              <input type="text" id="guardian_middle_name" name="guardian_middle_name" class="form-control" data-upper
                     placeholder="MIDDLE NAME" value="<?= e($gMiddleVal) ?>">
            </div>
            <div class="form-group">
              <label for="guardian_last_name">Guardian Last Name *</label>
              <input type="text" id="guardian_last_name" name="guardian_last_name" class="form-control" required data-upper
                     placeholder="LAST NAME" value="<?= e($gLastVal) ?>">
            </div>
          </div>

          <div class="form-row-2">
            <div class="form-group">
              <label for="parent_relationship">Relationship</label>
              <input type="text" id="parent_relationship" name="parent_relationship" class="form-control" data-upper
                     placeholder="E.G. MOTHER" value="<?= e($v('parent_relationship')) ?>">
            </div>
            <div class="form-group">
              <label for="parent_phone">Guardian Phone *</label>
              <input type="tel" id="parent_phone" name="parent_phone" class="form-control" required
                     inputmode="numeric" pattern="\+?[0-9]{7,15}" maxlength="16" data-phone-only
                     placeholder="+255752553876" value="<?= e($v('parent_phone')) ?>">
            </div>
          </div>

          <?php
            $existingGuardianPhoto = $editing['guardian_photo_url'] ?? '';
            $hasGuardianPhoto = trim($existingGuardianPhoto) !== '';
          ?>
          <div class="form-group">
            <label for="guardian_passport_photo">Guardian Passport Photo *</label>
            <div class="img-upload-zone" data-upload-zone>
              <input type="file" id="guardian_passport_photo" name="guardian_passport_photo" class="img-upload-input" accept="image/jpeg,image/png,image/webp,image/gif,image/*" <?= $hasGuardianPhoto ? '' : 'required' ?>>
              <div class="img-upload-preview <?= $hasGuardianPhoto ? 'has-image' : '' ?>" data-upload-preview>
                <img src="<?= $hasGuardianPhoto ? e('../../' . ltrim($existingGuardianPhoto, './')) : '' ?>" alt="Preview" data-upload-img>
              </div>
              <div class="img-upload-body">
                <div class="img-upload-btn-row">
                  <span class="img-upload-cta"><i class="fa fa-cloud-upload"></i> Choose Photo</span>
                  <span class="img-upload-filename" data-upload-name><?= $hasGuardianPhoto ? e(basename($existingGuardianPhoto)) : 'No file selected' ?></span>
                </div>
                <div class="img-upload-hint">Auto-optimized to ≤ 350 KB before upload</div>
              </div>
            </div>
          </div>

          <div class="form-row-2">
            <div class="form-group">
              <label for="emergency_contact_name">Alternative Contact Name</label>
              <input type="text" id="emergency_contact_name" name="emergency_contact_name" class="form-control" data-upper
                     placeholder="FULL NAME" value="<?= e($v('emergency_contact_name')) ?>">
            </div>
            <div class="form-group">
              <label for="emergency_contact_phone">Alternative Contact Phone</label>
              <input type="tel" id="emergency_contact_phone" name="emergency_contact_phone" class="form-control"
                     inputmode="numeric" pattern="\+?[0-9]{7,15}" maxlength="16" data-phone-only
                     placeholder="+255752553876" value="<?= e($v('emergency_contact_phone')) ?>">
            </div>
          </div>

          <div class="form-step-banner"><i class="fa fa-medkit"></i> 3. Medical Notes &amp; Declaration</div>
          <div class="form-group">
            <label for="medical_notes">Medical Notes (Optional)</label>
            <textarea id="medical_notes" name="medical_notes" class="form-control" data-upper placeholder="NONE"><?= e($v('medical_notes')) ?></textarea>
          </div>

          <div class="info-box" style="margin-bottom:18px;">
            <label class="form-check" style="align-items:flex-start;">
              <input type="checkbox" name="declaration_accepted" value="1" required checked style="margin-top:3px;">
              <span>
                <strong>Safeguarding &amp; Code of Conduct Declaration:</strong> I confirm the information provided is accurate and complete. I agree to abide by the Arusha Dream Football Centre Code of Conduct, Education-First Policy, and Child Safeguarding Standards.
              </span>
            </label>
          </div>

          <div style="display:flex; gap:12px; flex-wrap:wrap;">
            <button type="submit" class="btn btn-primary" style="padding:12px 24px; font-size:14.5px;">
              <i class="fa fa-file-pdf-o"></i> <?= $editing ? 'Save Changes & Update PDF' : 'Submit Application' ?>
            </button>
            <a href="dashboard.php" class="btn btn-outline">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </main>
  <script src="../assets/portal.js"></script>
  <script>
    (function () {
      document.querySelectorAll('[data-phone-only]').forEach(function (inp) {
        inp.addEventListener('input', function () {
          var v = inp.value;
          var hasPlus = v.charAt(0) === '+';
          inp.value = (hasPlus ? '+' : '') + v.replace(/[^0-9]/g, '');
        });
      });

      document.querySelectorAll('[data-upper]').forEach(function (inp) {
        inp.addEventListener('blur', function () {
          inp.value = inp.value.toUpperCase();
        });
      });
    })();
  </script>
  <?php render_recaptcha_v3_scripts(); ?>
</body>
</html>

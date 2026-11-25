<?php
/**
 * Arusha Dream Football Centre - Professional Player Application Form
 *
 * Accessible ONLY to logged-in applicants. On submit:
 *   1. Saves full structured player application into MySQL (player_registrations)
 *   2. Automatically converts the filled form into an official A4 PDF
 *   3. Stores the PDF binary in MySQL (pdf_blob) + backup file so both the
 *      applicant and Admin Portal can preview/download it anytime.
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$applicant = require_applicant();
$pdo       = getDB();

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM player_registrations WHERE id = :id AND applicant_id = :aid LIMIT 1');
    $stmt->execute([':id' => (int) $_GET['edit'], ':aid' => $applicant['id']]);
    $editing = $stmt->fetch() ?: null;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_applicant_csrf('apply.php');

    try {
        $editId        = (int) ($_POST['edit_id'] ?? 0);
        $playerName    = trim($_POST['player_name'] ?? '');
        $dob           = trim($_POST['dob_or_age'] ?? '');
        $gender        = trim($_POST['gender'] ?? 'Male');
        $nationality   = trim($_POST['nationality'] ?? 'Tanzanian');
        $category      = trim($_POST['age_category'] ?? '');
        $position      = trim($_POST['preferred_position'] ?? 'Any / Still Exploring');
        $preferredFoot = trim($_POST['preferred_foot'] ?? 'Right');
        $previousClub  = trim($_POST['previous_club'] ?? 'None');
        $jerseySize    = trim($_POST['jersey_size'] ?? '');
        $bootSize      = trim($_POST['boot_size'] ?? '');
        $schoolGrade   = trim($_POST['school_grade'] ?? '');
        $academicNotes = trim($_POST['academic_notes'] ?? '');
        $parentName    = trim($_POST['parent_name'] ?? '');
        $parentRel     = trim($_POST['parent_relationship'] ?? 'Parent / Guardian');
        $parentPhone   = trim($_POST['parent_phone'] ?? '');
        $parentEmail   = trim($_POST['parent_email'] ?? $applicant['email']);
        $emergName     = trim($_POST['emergency_contact_name'] ?? '');
        $emergPhone    = trim($_POST['emergency_contact_phone'] ?? '');
        $location      = trim($_POST['location'] ?? '');
        $medicalNotes  = trim($_POST['medical_notes'] ?? '');
        $declaration   = isset($_POST['declaration_accepted']) ? 1 : 0;

        if ($playerName === '' || $dob === '' || $category === '' || $schoolGrade === '' || $parentName === '' || $parentPhone === '' || $location === '') {
            throw new RuntimeException('Please complete all required fields marked with *.');
        }
        if ($declaration !== 1) {
            throw new RuntimeException('Please accept the Safeguarding & Education-First Declaration to submit.');
        }

        $passportPhoto = trim($_POST['existing_photo'] ?? '');
        $uploadedPhoto = handle_image_upload('passport_photo', 'applicant');
        if ($uploadedPhoto !== null) {
            $passportPhoto = $uploadedPhoto;
        }

        if ($editId > 0) {
            // Verify ownership
            $own = $pdo->prepare('SELECT id FROM player_registrations WHERE id = :id AND applicant_id = :aid');
            $own->execute([':id' => $editId, ':aid' => $applicant['id']]);
            if (!$own->fetch()) {
                throw new RuntimeException('Application record not found.');
            }

            $stmt = $pdo->prepare(
                'UPDATE player_registrations
                 SET player_name = :pname, dob_or_age = :dob, gender = :gender, nationality = :nat,
                     age_category = :cat, preferred_position = :pos, preferred_foot = :foot,
                     previous_club = :club, jersey_size = :jsize, boot_size = :bsize,
                     school_grade = :school, academic_notes = :acad, parent_name = :parname,
                     parent_relationship = :parrel, parent_phone = :parphone, parent_email = :paremail,
                     emergency_contact_name = :ename, emergency_contact_phone = :ephone,
                     location = :loc, medical_notes = :med, passport_photo_url = :photo,
                     declaration_accepted = 1
                 WHERE id = :id AND applicant_id = :aid'
            );
            $stmt->execute([
                ':pname'    => $playerName,
                ':dob'      => $dob,
                ':gender'   => $gender,
                ':nat'      => $nationality,
                ':cat'      => $category,
                ':pos'      => $position,
                ':foot'     => $preferredFoot,
                ':club'     => $previousClub,
                ':jsize'    => $jerseySize,
                ':bsize'    => $bootSize,
                ':school'   => $schoolGrade,
                ':acad'     => $academicNotes,
                ':parname'  => $parentName,
                ':parrel'   => $parentRel,
                ':parphone' => $parentPhone,
                ':paremail' => $parentEmail,
                ':ename'    => $emergName,
                ':ephone'   => $emergPhone,
                ':loc'      => $location,
                ':med'      => $medicalNotes,
                ':photo'    => $passportPhoto,
                ':id'       => $editId,
                ':aid'      => $applicant['id'],
            ]);

            save_application_pdf($pdo, $editId);
            set_applicant_flash('success', 'Application updated and your official PDF has been regenerated and saved!');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO player_registrations (
                    applicant_id, player_name, dob_or_age, gender, nationality, age_category,
                    preferred_position, preferred_foot, previous_club, jersey_size, boot_size,
                    school_grade, academic_notes, parent_name, parent_relationship, parent_phone,
                    parent_email, emergency_contact_name, emergency_contact_phone, location,
                    medical_notes, passport_photo_url, declaration_accepted, status
                 ) VALUES (
                    :aid, :pname, :dob, :gender, :nat, :cat,
                    :pos, :foot, :club, :jsize, :bsize,
                    :school, :acad, :parname, :parrel, :parphone,
                    :paremail, :ename, :ephone, :loc,
                    :med, :photo, 1, "new"
                 )'
            );
            $stmt->execute([
                ':aid'      => $applicant['id'],
                ':pname'    => $playerName,
                ':dob'      => $dob,
                ':gender'   => $gender,
                ':nat'      => $nationality,
                ':cat'      => $category,
                ':pos'      => $position,
                ':foot'     => $preferredFoot,
                ':club'     => $previousClub,
                ':jsize'    => $jerseySize,
                ':bsize'    => $bootSize,
                ':school'   => $schoolGrade,
                ':acad'     => $academicNotes,
                ':parname'  => $parentName,
                ':parrel'   => $parentRel,
                ':parphone' => $parentPhone,
                ':paremail' => $parentEmail,
                ':ename'    => $emergName,
                ':ephone'   => $emergPhone,
                ':loc'      => $location,
                ':med'      => $medicalNotes,
                ':photo'    => $passportPhoto,
            ]);
            $newRegId = (int) $pdo->lastInsertId();
            save_application_pdf($pdo, $newRegId);

            set_applicant_flash('success', 'Application submitted successfully! Your official PDF has been generated and saved to our database.');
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Official Player Application Form — Arusha Dream Football Centre</title>
  <link rel="shortcut icon" href="../../images/logo.png" type="image/x-icon">
  <link rel="stylesheet" href="../../css/font-awesome.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/portal.css">
  <style>
    .app-topbar { background:#0f172a; color:#fff; border-bottom:4px solid #16a34a; padding:14px 24px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; }
    .app-wrap { max-width:920px; margin:28px auto; padding:0 18px 50px; }
    .form-step-banner { background:#0f172a; color:#fff; padding:10px 16px; border-left:4px solid #16a34a; border-radius:6px; font-weight:700; font-size:13.5px; text-transform:uppercase; letter-spacing:0.4px; margin:22px 0 14px; }
    .form-step-banner:first-of-type { margin-top:0; }
    .form-row-3 { display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; }
    @media (max-width: 720px) { .form-row-3 { grid-template-columns:1fr; } }
  </style>
</head>
<body>
  <header class="app-topbar">
    <div style="display:flex; align-items:center; gap:12px;">
      <img src="../../images/logo.png" alt="ADFC" style="width:40px; height:40px; background:#fff; border-radius:8px; padding:3px; object-fit:contain;">
      <div>
        <div style="font-weight:800; font-size:16px;">Official Player Enrollment Application</div>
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
        <div>
          <h2 style="font-size:19px; margin-bottom:2px;"><?= $editing ? 'Update Player Application' : 'Arusha Dream FC — Official Player Application Form' ?></h2>
          <small style="color:#64748b;">Upon submission, your details are automatically converted into an official PDF stored securely in our database.</small>
        </div>
        <span class="badge badge-success">Official Enrollment</span>
      </div>

      <div class="card-body">
        <?php if ($error): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="edit_id" value="<?= (int) ($editing['id'] ?? 0) ?>">
          <input type="hidden" name="existing_photo" value="<?= e($editing['passport_photo_url'] ?? '') ?>">

          <div class="form-step-banner"><i class="fa fa-user"></i> 1. Player Personal Information</div>
          <div class="form-row-2">
            <div class="form-group">
              <label for="player_name">Player's Full Name *</label>
              <input type="text" id="player_name" name="player_name" class="form-control" required placeholder="e.g. Kelvin Juma Emmanuel" value="<?= e($v('player_name')) ?>">
            </div>
            <div class="form-group">
              <label for="dob_or_age">Date of Birth / Age *</label>
              <input type="text" id="dob_or_age" name="dob_or_age" class="form-control" required placeholder="e.g. 14/05/2012 (14 years)" value="<?= e($v('dob_or_age')) ?>">
            </div>
          </div>

          <div class="form-row-2">
            <div class="form-group">
              <label for="gender">Gender *</label>
              <select id="gender" name="gender" class="form-control" required>
                <option value="Male" <?= $v('gender', 'Male') === 'Male' ? 'selected' : '' ?>>Boy / Male</option>
                <option value="Female" <?= $v('gender') === 'Female' ? 'selected' : '' ?>>Girl / Female</option>
              </select>
            </div>
            <div class="form-group">
              <label for="nationality">Nationality</label>
              <input type="text" id="nationality" name="nationality" class="form-control" value="<?= e($v('nationality', 'Tanzanian')) ?>">
            </div>
          </div>

          <?php
            $existingPhoto = $editing['passport_photo_url'] ?? '';
            $hasPhoto = trim($existingPhoto) !== '';
          ?>
          <div class="form-group">
            <label for="passport_photo">Player Passport Photo (Optional)</label>
            <div class="img-upload-zone" data-upload-zone>
              <input type="file" id="passport_photo" name="passport_photo" class="img-upload-input" accept="image/jpeg,image/png,image/webp,image/gif,image/*">
              <div class="img-upload-preview <?= $hasPhoto ? 'has-image' : '' ?>" data-upload-preview>
                <img src="<?= $hasPhoto ? e('../../' . ltrim($existingPhoto, './')) : '' ?>" alt="Preview" data-upload-img>
              </div>
              <div class="img-upload-body">
                <div class="img-upload-btn-row">
                  <span class="img-upload-cta"><i class="fa fa-cloud-upload"></i> Choose Photo</span>
                  <span class="img-upload-filename" data-upload-name><?= $hasPhoto ? e(basename($existingPhoto)) : 'No file selected' ?></span>
                </div>
                <div class="img-upload-hint">Select from computer or phone camera/gallery (JPG, PNG, WEBP • Max 5 MB)</div>
              </div>
            </div>
          </div>

          <div class="form-group">
            <label for="location">Residential Ward, Street &amp; Region *</label>
            <input type="text" id="location" name="location" class="form-control" required placeholder="e.g. Elerai Ward, Kware Street, Sakina, Arusha" value="<?= e($v('location')) ?>">
          </div>

          <div class="form-step-banner"><i class="fa fa-futbol-o"></i> 2. Football Profile &amp; Kit Sizing</div>
          <div class="form-row-2">
            <div class="form-group">
              <label for="age_category">Target Squad / Age Category *</label>
              <select id="age_category" name="age_category" class="form-control" required>
                <?php
                $cats = [
                    'U6-U8 Grassroots (Ages 5-8)',
                    'U9-U11 Ball Mastery (Ages 9-11)',
                    'U12-U13 Technique (Ages 12-13)',
                    'U14-U15 Tactics & Speed (Ages 14-15)',
                    'U16-U17 Competition (Ages 16-17)',
                    'U18-U20 Elite Academy (Ages 18-20)',
                    'Adults / Senior Team',
                    'Girls & Women Programme',
                ];
                $curCat = $v('age_category', $cats[0]);
                foreach ($cats as $c):
                ?>
                  <option value="<?= e($c) ?>" <?= $curCat === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label for="preferred_position">Preferred Playing Position</label>
              <select id="preferred_position" name="preferred_position" class="form-control">
                <?php
                $positions = ['Any / Still Exploring', 'Goalkeeper', 'Defender (CB / Fullback)', 'Midfielder (CM / CAM / CDM)', 'Forward / Winger / Striker'];
                $curPos = $v('preferred_position', $positions[0]);
                foreach ($positions as $pos):
                ?>
                  <option value="<?= e($pos) ?>" <?= $curPos === $pos ? 'selected' : '' ?>><?= e($pos) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-row-3">
            <div class="form-group">
              <label for="preferred_foot">Preferred Foot</label>
              <select id="preferred_foot" name="preferred_foot" class="form-control">
                <?php foreach (['Right', 'Left', 'Both / Two-Footed'] as $f): ?>
                  <option value="<?= e($f) ?>" <?= $v('preferred_foot', 'Right') === $f ? 'selected' : '' ?>><?= e($f) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label for="jersey_size">Jersey / Kit Size</label>
              <select id="jersey_size" name="jersey_size" class="form-control">
                <?php foreach (['XS (Kids)', 'S (Youth)', 'M', 'L', 'XL'] as $sz): ?>
                  <option value="<?= e($sz) ?>" <?= $v('jersey_size', 'M') === $sz ? 'selected' : '' ?>><?= e($sz) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label for="boot_size">Boot Size (EU)</label>
              <input type="text" id="boot_size" name="boot_size" class="form-control" placeholder="e.g. EU 38 / 41" value="<?= e($v('boot_size')) ?>">
            </div>
          </div>

          <div class="form-group">
            <label for="previous_club">Previous Football Academy / School Team (if any)</label>
            <input type="text" id="previous_club" name="previous_club" class="form-control" placeholder="e.g. None / Sakina Primary Team" value="<?= e($v('previous_club', 'None')) ?>">
          </div>

          <div class="form-step-banner"><i class="fa fa-graduation-cap"></i> 3. Education &amp; Academic Details</div>
          <div class="form-row-2">
            <div class="form-group">
              <label for="school_grade">School / College &amp; Current Class/Grade *</label>
              <input type="text" id="school_grade" name="school_grade" class="form-control" required placeholder="e.g. Sakina Secondary - Form 2 (or Graduated)" value="<?= e($v('school_grade')) ?>">
            </div>
            <div class="form-group">
              <label for="academic_notes">Class Schedule / Academic Notes (Optional)</label>
              <input type="text" id="academic_notes" name="academic_notes" class="form-control" placeholder="e.g. Finishes school at 3:30 PM" value="<?= e($v('academic_notes')) ?>">
            </div>
          </div>

          <div class="form-step-banner"><i class="fa fa-users"></i> 4. Parent / Guardian &amp; Emergency Contact</div>
          <div class="form-row-2">
            <div class="form-group">
              <label for="parent_name">Parent / Guardian Full Name *</label>
              <input type="text" id="parent_name" name="parent_name" class="form-control" required value="<?= e($v('parent_name', $applicant['full_name'])) ?>">
            </div>
            <div class="form-group">
              <label for="parent_relationship">Relationship to Player</label>
              <input type="text" id="parent_relationship" name="parent_relationship" class="form-control" placeholder="Mother / Father / Guardian / Self (Adult)" value="<?= e($v('parent_relationship', 'Parent / Guardian')) ?>">
            </div>
          </div>

          <div class="form-row-2">
            <div class="form-group">
              <label for="parent_phone">Parent / Guardian Phone &amp; WhatsApp *</label>
              <input type="text" id="parent_phone" name="parent_phone" class="form-control" required placeholder="+255 7XX XXX XXX" value="<?= e($v('parent_phone', $applicant['phone'])) ?>">
            </div>
            <div class="form-group">
              <label for="parent_email">Parent / Applicant Email</label>
              <input type="email" id="parent_email" name="parent_email" class="form-control" value="<?= e($v('parent_email', $applicant['email'])) ?>">
            </div>
          </div>

          <div class="form-row-2">
            <div class="form-group">
              <label for="emergency_contact_name">Emergency Contact Name</label>
              <input type="text" id="emergency_contact_name" name="emergency_contact_name" class="form-control" placeholder="Alternative family member / neighbor" value="<?= e($v('emergency_contact_name')) ?>">
            </div>
            <div class="form-group">
              <label for="emergency_contact_phone">Emergency Contact Phone</label>
              <input type="text" id="emergency_contact_phone" name="emergency_contact_phone" class="form-control" placeholder="+255 7XX XXX XXX" value="<?= e($v('emergency_contact_phone')) ?>">
            </div>
          </div>

          <div class="form-step-banner"><i class="fa fa-medkit"></i> 5. Medical Info &amp; Safeguarding Declaration</div>
          <div class="form-group">
            <label for="medical_notes">Medical Conditions, Allergies, Asthma, or Injuries (Optional)</label>
            <textarea id="medical_notes" name="medical_notes" class="form-control" placeholder="Leave blank if none. Let our coaches know anything important for player safety."><?= e($v('medical_notes')) ?></textarea>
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
              <i class="fa fa-file-pdf-o"></i> <?= $editing ? 'Save Changes & Regenerate PDF' : 'Submit Application & Generate Official PDF' ?>
            </button>
            <a href="dashboard.php" class="btn btn-outline">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </main>
  <script src="../assets/portal.js"></script>
</body>
</html>

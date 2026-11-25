<?php
/**
 * Arusha Dream Football Centre - Applicant Account Auth & Helpers
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/pdf_generator.php';

function current_applicant(): ?array
{
    return $_SESSION['adfc_applicant'] ?? null;
}

function require_applicant(): array
{
    $acc = current_applicant();
    if (!$acc) {
        header('Location: login.php');
        exit;
    }
    return $acc;
}

function set_applicant_flash(string $type, string $message): void
{
    $_SESSION['adfc_applicant_flash'] = ['type' => $type, 'message' => $message];
}

function get_applicant_flash(): ?array
{
    if (!empty($_SESSION['adfc_applicant_flash'])) {
        $f = $_SESSION['adfc_applicant_flash'];
        unset($_SESSION['adfc_applicant_flash']);
        return $f;
    }
    return null;
}

function verify_applicant_csrf(string $fallbackUrl = 'dashboard.php'): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        set_applicant_flash('danger', 'Security token expired. Please submit the form again.');
        header('Location: ' . $fallbackUrl);
        exit;
    }
}

/**
 * Generates and persists the official application PDF to both MySQL (pdf_blob)
 * and disk (portal/uploads/applications/) for a player_registrations record.
 */
function save_application_pdf(PDO $pdo, int $registrationId): void
{
    $stmt = $pdo->prepare(
        'SELECT r.*, a.email AS account_email
         FROM player_registrations r
         LEFT JOIN applicant_accounts a ON a.id = r.applicant_id
         WHERE r.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $registrationId]);
    $app = $stmt->fetch();
    if (!$app) {
        return;
    }

    $ref = $app['application_ref'] ?: sprintf('ADFC-%s-%04d', date('Y'), $registrationId);
    $app['application_ref'] = $ref;

    $pdfBytes = AdfcApplicationPdf::generate($app);
    $filename = $ref . '.pdf';

    $pdfDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'applications';
    if (!is_dir($pdfDir)) {
        @mkdir($pdfDir, 0755, true);
    }
    $relPath = 'portal/uploads/applications/' . $filename;
    @file_put_contents($pdfDir . DIRECTORY_SEPARATOR . $filename, $pdfBytes);

    $upd = $pdo->prepare(
        'UPDATE player_registrations
         SET application_ref = :ref, pdf_filename = :fname, pdf_path = :path, pdf_blob = :blob
         WHERE id = :id'
    );
    $upd->bindValue(':ref', $ref, PDO::PARAM_STR);
    $upd->bindValue(':fname', $filename, PDO::PARAM_STR);
    $upd->bindValue(':path', $relPath, PDO::PARAM_STR);
    $upd->bindValue(':blob', $pdfBytes, PDO::PARAM_LOB);
    $upd->bindValue(':id', $registrationId, PDO::PARAM_INT);
    $upd->execute();
}

<?php
/**
 * Arusha Dream Football Centre - Serve Application PDF Directly from MySQL
 *
 * Accessible by:
 *   - The applicant who owns the application
 *   - Any logged-in Admin Portal user
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$admin     = current_admin();
$applicant = current_applicant();

if (!$admin && !$applicant) {
    http_response_code(403);
    exit('Access denied. Please sign in.');
}

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit('Invalid application ID.');
}

$pdo = getDB();
if ($admin) {
    $stmt = $pdo->prepare('SELECT id, applicant_id, application_ref, pdf_filename, pdf_blob FROM player_registrations WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
} else {
    $stmt = $pdo->prepare('SELECT id, applicant_id, application_ref, pdf_filename, pdf_blob FROM player_registrations WHERE id = :id AND applicant_id = :aid LIMIT 1');
    $stmt->execute([':id' => $id, ':aid' => $applicant['id']]);
}

$row = $stmt->fetch();
if (!$row) {
    http_response_code(404);
    exit('Application PDF not found.');
}

// Generate and store on-the-fly if an older record didn't have pdf_blob yet
if (empty($row['pdf_blob'])) {
    save_application_pdf($pdo, (int) $row['id']);
    $stmt2 = $pdo->prepare('SELECT application_ref, pdf_filename, pdf_blob FROM player_registrations WHERE id = :id LIMIT 1');
    $stmt2->execute([':id' => $id]);
    $row = $stmt2->fetch();
}

$pdfBytes = (string) ($row['pdf_blob'] ?? '');
$filename = $row['pdf_filename'] ?: (($row['application_ref'] ?: 'ADFC-Application-' . $id) . '.pdf');
$disposition = isset($_GET['download']) ? 'attachment' : 'inline';

header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disposition . '; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) . '"');
header('Content-Length: ' . strlen($pdfBytes));
header('Cache-Control: private, max-age=0, must-revalidate');

echo $pdfBytes;
exit;

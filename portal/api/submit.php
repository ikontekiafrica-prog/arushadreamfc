<?php
/**
 * Arusha Dream Football Centre - Public Form Submission Endpoint
 *
 * Receives POST requests (JSON or form-urlencoded) from the public website forms:
 *   - action=contact  -> saves to contact_messages
 *   - action=join     -> saves to player_registrations
 *   - action=sponsor  -> saves to sponsor_pledges
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/recaptcha.php';

// Support both application/json and standard form POST
$raw = file_get_contents('php://input');
$payload = [];
if (is_string($raw) && $raw !== '' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
} else {
    $payload = $_POST;
}

$action = strtolower(trim((string) ($payload['action'] ?? '')));

try {
    $pdo = getDB();

    if ($action === 'contact') {
        $captcha = adfc_verify_recaptcha_v3((string) ($payload['recaptcha_token'] ?? ''), 'contact');
        if (!$captcha['ok']) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => $captcha['error']]);
            exit;
        }
        $name     = trim((string) ($payload['name'] ?? ''));
        $email    = trim((string) ($payload['email'] ?? ''));
        $phone    = trim((string) ($payload['phone'] ?? ''));
        $location = trim((string) ($payload['location'] ?? $payload['address'] ?? ''));
        $message  = trim((string) ($payload['message'] ?? ''));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Name, valid email, and message are required.']);
            exit;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO contact_messages (name, email, phone, location_org, message)
             VALUES (:name, :email, :phone, :loc, :msg)'
        );
        $stmt->execute([
            ':name'  => mb_substr($name, 0, 140),
            ':email' => mb_substr($email, 0, 160),
            ':phone' => mb_substr($phone, 0, 60),
            ':loc'   => mb_substr($location, 0, 180),
            ':msg'   => $message,
        ]);

        echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'message' => 'Contact inquiry saved.']);
        exit;
    }

    if ($action === 'join') {
        http_response_code(403);
        echo json_encode([
            'ok'    => false,
            'error' => 'Player applications require an Applicant Account. Please sign in or register at portal/applicant/login.php.',
        ]);
        exit;
    }

    if ($action === 'sponsor') {
        $captcha = adfc_verify_recaptcha_v3((string) ($payload['recaptcha_token'] ?? ''), 'sponsor_pledge');
        if (!$captcha['ok']) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => $captcha['error']]);
            exit;
        }

        $sponsorName = trim((string) ($payload['sponsor_name'] ?? ''));
        $email       = trim((string) ($payload['email'] ?? ''));
        $phone       = trim((string) ($payload['phone'] ?? ''));
        $tier        = trim((string) ($payload['tier'] ?? 'General Support'));
        $message     = trim((string) ($payload['message'] ?? ''));

        if ($sponsorName === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Sponsor name is required.']);
            exit;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO sponsor_pledges (sponsor_name, email, phone, tier, message)
             VALUES (:name, :email, :phone, :tier, :msg)'
        );
        $stmt->execute([
            ':name'  => mb_substr($sponsorName, 0, 160),
            ':email' => mb_substr($email, 0, 160),
            ':phone' => mb_substr($phone, 0, 60),
            ':tier'  => mb_substr($tier, 0, 120),
            ':msg'   => $message,
        ]);

        echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'message' => 'Sponsorship pledge saved.']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown submission action.']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to save submission right now.']);
}

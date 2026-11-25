<?php
/**
 * Arusha Dream Football Centre - Portal Auth, CSRF, Flash & Upload Helpers
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Safe HTML escaping helper.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generates or returns the session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['adfc_csrf_token'])) {
        $_SESSION['adfc_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['adfc_csrf_token'];
}

/**
 * Renders a hidden CSRF input field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/**
 * Verifies a submitted CSRF token and aborts on mismatch.
 */
function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        set_flash('danger', 'Security token expired or invalid. Please try submitting again.');
        $ref = $_SERVER['HTTP_REFERER'] ?? 'index.php';
        header('Location: ' . $ref);
        exit;
    }
}

/**
 * Flash message helpers.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['adfc_flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['adfc_flash'])) {
        $flash = $_SESSION['adfc_flash'];
        unset($_SESSION['adfc_flash']);
        return $flash;
    }
    return null;
}

/**
 * Returns currently logged-in admin record or null.
 */
function current_admin(): ?array
{
    return $_SESSION['adfc_admin'] ?? null;
}

/**
 * Ensures the user is authenticated before viewing a portal page.
 */
function require_auth(): array
{
    $admin = current_admin();
    if (!$admin) {
        header('Location: login.php');
        exit;
    }
    return $admin;
}

/**
 * Redirect helper.
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * URL-friendly slug generator.
 */
function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    $text = trim($text, '-');
    return $text !== '' ? $text : 'item-' . time();
}

/**
 * Handles optional image upload cleanly and securely.
 * Returns relative web path (e.g. "images/uploads/20261124_abc.jpg") or null if no file uploaded.
 */
function handle_image_upload(string $fieldName, string $prefix = 'img'): ?string
{
    if (empty($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$fieldName];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed (code ' . $file['error'] . ').');
    }

    // 5 MB max
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Image file is too large (maximum 5 MB).');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Unsupported image type. Please upload JPG, PNG, WEBP, or GIF.');
    }

    if (!is_dir(ADFC_UPLOAD_DIR)) {
        if (!mkdir(ADFC_UPLOAD_DIR, 0755, true) && !is_dir(ADFC_UPLOAD_DIR)) {
            throw new RuntimeException('Could not create uploads directory.');
        }
    }

    $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'img';
    $filename   = sprintf('%s_%s_%s.%s', $safePrefix, date('Ymd_His'), bin2hex(random_bytes(4)), $allowed[$mime]);
    $destPath   = ADFC_UPLOAD_DIR . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        throw new RuntimeException('Failed to save uploaded image.');
    }

    return ADFC_UPLOAD_WEB_PREFIX . $filename;
}

/**
 * Converts a site-relative image path (like "images/client/foo.jpg") for preview inside /portal/.
 */
function portal_img_src(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return '../images/logo.png';
    }
    if (preg_match('#^https?://#i', $path) || str_starts_with($path, '/')) {
        return $path;
    }
    return '../' . ltrim($path, './');
}

/**
 * Fetches live badge counts for sidebar indicators.
 */
function get_portal_badges(PDO $pdo): array
{
    require_once __DIR__ . '/match_lifecycle.php';
    $badges = [
        'registrations'    => 0,
        'messages'         => 0,
        'pledges'          => 0,
        'awaiting_results' => 0,
    ];
    try {
        $badges['registrations']    = (int) $pdo->query("SELECT COUNT(*) FROM player_registrations WHERE status = 'new'")->fetchColumn();
        $badges['messages']         = (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
        $badges['pledges']          = (int) $pdo->query("SELECT COUNT(*) FROM sponsor_pledges WHERE status = 'new'")->fetchColumn();
        $badges['awaiting_results'] = count_awaiting_results($pdo);
    } catch (Throwable $e) {
        // Ignore if schema partially installed
    }
    return $badges;
}

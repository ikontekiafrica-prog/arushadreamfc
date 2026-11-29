<?php
/**
 * Arusha Dream Football Centre - Portal Auth, CSRF, Flash & Upload Helpers
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/recaptcha.php';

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
 * Maximum allowed saved image size in bytes (350 KB).
 */
const ADFC_MAX_IMAGE_BYTES = 350 * 1024;

/**
 * Iteratively optimizes a raster image on disk until its file size is <= $maxBytes (350 KB).
 * Respects JPEG EXIF orientation, preserves transparency for PNG/WebP, and falls back
 * to progressive JPEG for oversized opaque PNG/GIF photos.
 *
 * Returns the final absolute path (may change extension if converted to .jpg).
 */
function adfc_optimize_image_file(string $absPath, string $mime, int $maxBytes = ADFC_MAX_IMAGE_BYTES): string
{
    if (!is_file($absPath) || !extension_loaded('gd')) {
        return $absPath;
    }

    clearstatcache(true, $absPath);
    $origSize = (int) filesize($absPath);
    if ($origSize <= $maxBytes && $mime !== 'image/jpeg') {
        return $absPath;
    }

    $raw = @file_get_contents($absPath);
    if (!is_string($raw) || $raw === '') {
        return $absPath;
    }

    $src = @imagecreatefromstring($raw);
    if (!$src) {
        return $absPath;
    }

    // Auto-orient JPEG smartphone uploads
    $rotated = false;
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($absPath);
        if (is_array($exif) && !empty($exif['Orientation'])) {
            $ori = (int) $exif['Orientation'];
            if ($ori === 3) {
                $r = @imagerotate($src, 180, 0);
                if ($r) { imagedestroy($src); $src = $r; $rotated = true; }
            } elseif ($ori === 6) {
                $r = @imagerotate($src, -90, 0);
                if ($r) { imagedestroy($src); $src = $r; $rotated = true; }
            } elseif ($ori === 8) {
                $r = @imagerotate($src, 90, 0);
                if ($r) { imagedestroy($src); $src = $r; $rotated = true; }
            }
        }
    }

    // If already <= 350 KB and didn't need rotation, keep untouched
    if ($origSize <= $maxBytes && !$rotated) {
        imagedestroy($src);
        return $absPath;
    }

    $origW = imagesx($src);
    $origH = imagesy($src);
    if ($origW <= 0 || $origH <= 0) {
        imagedestroy($src);
        return $absPath;
    }

    // Detect whether a PNG actually uses alpha transparency
    $hasAlpha = false;
    if ($mime === 'image/png') {
        $stepX = max(1, (int) floor($origW / 40));
        $stepY = max(1, (int) floor($origH / 40));
        for ($y = 0; $y < $origH && !$hasAlpha; $y += $stepY) {
            for ($x = 0; $x < $origW; $x += $stepX) {
                $rgba = imagecolorat($src, $x, $y);
                if ((($rgba >> 24) & 0x7F) > 0) {
                    $hasAlpha = true;
                    break;
                }
            }
        }
    }

    $maxEdgeOrig = max($origW, $origH);
    $maxEdges = array_values(array_unique(array_filter(
        [$maxEdgeOrig, 1920, 1600, 1400, 1200, 1024, 860, 720, 600, 480],
        static fn(int $e): bool => $e <= $maxEdgeOrig
    )));
    $qualities = [86, 80, 74, 68, 62, 56, 50, 44, 38, 32];

    $targetFormat = match ($mime) {
        'image/webp' => 'webp',
        'image/png'  => $hasAlpha ? 'png' : 'jpeg',
        default      => 'jpeg',
    };

    $bestBytes = null;
    $bestSize  = PHP_INT_MAX;

    foreach ($maxEdges as $edge) {
        $scale = min(1.0, $edge / $maxEdgeOrig);
        $w = max(1, (int) round($origW * $scale));
        $h = max(1, (int) round($origH * $scale));

        $canvas = imagecreatetruecolor($w, $h);
        if ($targetFormat === 'png' || $targetFormat === 'webp') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $trans = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $w, $h, $trans);
        } else {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $w, $h, $white);
        }
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $w, $h, $origW, $origH);

        if ($targetFormat === 'png') {
            ob_start();
            imagepng($canvas, null, 9);
            $buf = (string) ob_get_clean();
            if ($buf !== '' && strlen($buf) < $bestSize) {
                $bestBytes = $buf;
                $bestSize  = strlen($buf);
            }
            imagedestroy($canvas);
            if ($bestSize <= $maxBytes) {
                break;
            }
            continue;
        }

        foreach ($qualities as $q) {
            ob_start();
            if ($targetFormat === 'webp' && function_exists('imagewebp')) {
                imagewebp($canvas, null, $q);
            } else {
                imageinterlace($canvas, true);
                imagejpeg($canvas, null, $q);
            }
            $buf = (string) ob_get_clean();
            if ($buf !== '' && strlen($buf) < $bestSize) {
                $bestBytes = $buf;
                $bestSize  = strlen($buf);
            }
            if ($bestSize <= $maxBytes) {
                break;
            }
        }
        imagedestroy($canvas);
        if ($bestSize <= $maxBytes) {
            break;
        }
    }

    imagedestroy($src);

    if ($bestBytes === null) {
        return $absPath;
    }

    $finalPath = $absPath;
    if ($targetFormat === 'jpeg' && !preg_match('/\.jpe?g$/i', $absPath)) {
        $finalPath = preg_replace('/\.[^.]+$/', '.jpg', $absPath) ?: ($absPath . '.jpg');
        @file_put_contents($finalPath, $bestBytes);
        if (is_file($finalPath) && $finalPath !== $absPath) {
            @unlink($absPath);
        }
    } else {
        @file_put_contents($finalPath, $bestBytes);
    }

    return $finalPath;
}

/**
 * Handles optional image upload cleanly and securely, looping optimization until <= 350 KB.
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

    // Allow raw camera files up to 15 MB before automatic optimization down to <= 350 KB
    if ($file['size'] > 15 * 1024 * 1024) {
        throw new RuntimeException('Image file is too large (maximum 15 MB before optimization).');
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

    // Guarantee final stored image is <= 350 KB
    $optimizedPath = adfc_optimize_image_file($destPath, $mime, ADFC_MAX_IMAGE_BYTES);
    return ADFC_UPLOAD_WEB_PREFIX . basename($optimizedPath);
}

/**
 * Safely deletes an uploaded image or generated PDF from disk once no database
 * record references it anymore. Never touches bundled static site assets.
 */
function adfc_delete_uploaded_file(PDO $pdo, ?string $relativePath): bool
{
    $rel = ltrim(str_replace('\\', '/', trim((string) $relativePath)), './');
    if ($rel === '' || str_contains($rel, '..')) {
        return false;
    }

    // Only delete dynamic user/admin uploads & generated application PDFs
    $isUpload = str_starts_with($rel, 'images/uploads/')
        || str_starts_with($rel, 'portal/uploads/applications/');
    if (!$isUpload) {
        return false;
    }

    // Confirm no remaining DB record still references this exact file
    $checks = [
        ['news_articles', 'image_url'],
        ['matches', 'image_url'],
        ['matches', 'home_crest'],
        ['matches', 'opponent_crest'],
        ['gallery_items', 'image_url'],
        ['sponsors', 'logo_url'],
        ['equipment_items', 'image_url'],
        ['team_staff', 'photo_url'],
        ['adults_league_standings', 'crest_url'],
        ['player_registrations', 'passport_photo_url'],
        ['player_registrations', 'guardian_photo_url'],
        ['player_registrations', 'pdf_path'],
    ];

    foreach ($checks as [$table, $col]) {
        try {
            $stmt = $pdo->prepare("SELECT 1 FROM `$table` WHERE `$col` = :p LIMIT 1");
            $stmt->execute([':p' => $rel]);
            if ($stmt->fetchColumn()) {
                return false;
            }
        } catch (Throwable $e) {
            // Skip if table/column doesn't exist
        }
    }

    $siteRoot = dirname(__DIR__, 2);
    $absPath  = $siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (is_file($absPath)) {
        return @unlink($absPath);
    }

    return false;
}

/**
 * Safely deletes multiple uploaded file paths if no longer referenced in DB.
 *
 * @param list<?string> $paths
 */
function adfc_delete_uploaded_files(PDO $pdo, array $paths): void
{
    $seen = [];
    foreach ($paths as $p) {
        $key = trim((string) $p);
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        adfc_delete_uploaded_file($pdo, $key);
    }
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
        $badges['registrations']    = (int) $pdo->query("SELECT COUNT(*) FROM player_registrations WHERE status = 'pending'")->fetchColumn();
        $badges['messages']         = (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
        $badges['pledges']          = (int) $pdo->query("SELECT COUNT(*) FROM sponsor_pledges WHERE status = 'new'")->fetchColumn();
        $badges['awaiting_results'] = count_awaiting_results($pdo);
    } catch (Throwable $e) {
        // Ignore if schema partially installed
    }
    return $badges;
}

<?php
/**
 * Arusha Dream Football Centre - Admin Portal Database Configuration
 *
 * Uses PDO (MySQL) with UTF-8MB4 and prepared statements.
 * Defaults work out-of-the-box with Laragon / XAMPP local MySQL.
 * Override via environment variables or edit the fallback constants below
 * when deploying to production hosting (cPanel / VPS).
 */

declare(strict_types=1);

date_default_timezone_set('Africa/Dar_es_Salaam');

$adfcRemoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$adfcHttpHost   = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
$adfcIsLocalDev = in_array($adfcRemoteAddr, ['127.0.0.1', '::1', ''], true)
    && ($adfcHttpHost === '' || (bool) preg_match('/^(localhost|127\.0\.0\.1|\[::1\]|[^:]+\.test|[^:]+\.local)(:[0-9]+)?$/', $adfcHttpHost));

define('ADFC_DB_HOST', getenv('ADFC_DB_HOST') ?: ($adfcIsLocalDev ? '127.0.0.1' : 'localhost'));
define('ADFC_DB_PORT', getenv('ADFC_DB_PORT') ?: '3306');
define('ADFC_DB_NAME', getenv('ADFC_DB_NAME') ?: 'arushadr_fc');
define('ADFC_DB_USER', getenv('ADFC_DB_USER') ?: ($adfcIsLocalDev ? 'root' : 'arushadr_owden'));
define('ADFC_DB_PASS', getenv('ADFC_DB_PASS') !== false ? (string) getenv('ADFC_DB_PASS') : ($adfcIsLocalDev ? '' : '.k8n20=@E70pYMk0'));
define('ADFC_DB_CHARSET', 'utf8mb4');

define('ADFC_SITE_NAME', 'Arusha Dream Football Centre');
define('ADFC_PORTAL_VERSION', '1.0.0');
define('ADFC_UPLOAD_DIR', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'uploads');
define('ADFC_UPLOAD_WEB_PREFIX', 'images/uploads/');

// Google reCAPTCHA v3 credentials (override via environment variables if desired)
define('ADFC_RECAPTCHA_SITE_KEY', getenv('ADFC_RECAPTCHA_SITE_KEY') ?: '6LdSpDIuAAAAALtrFB9tCLWfOlTSQYrmHEp3VXKY');
define('ADFC_RECAPTCHA_SECRET_KEY', getenv('ADFC_RECAPTCHA_SECRET_KEY') ?: '6LdSpDIuAAAAAO84FuHLaIi3i_w_OY4Rgu3WdsDj');
define('ADFC_RECAPTCHA_MIN_SCORE', (float) (getenv('ADFC_RECAPTCHA_MIN_SCORE') ?: 0.5));

/**
 * Returns a shared PDO instance connected to ADFC_DB_NAME.
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        ADFC_DB_HOST,
        ADFC_DB_PORT,
        ADFC_DB_NAME,
        ADFC_DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, ADFC_DB_USER, ADFC_DB_PASS, $options);
    } catch (PDOException $e) {
        // Fallback between localhost (Unix socket) and 127.0.0.1 (TCP) on cPanel/shared hosts
        $altHost = (ADFC_DB_HOST === 'localhost') ? '127.0.0.1' : 'localhost';
        $altDsn  = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $altHost, ADFC_DB_PORT, ADFC_DB_NAME, ADFC_DB_CHARSET);
        $pdo     = new PDO($altDsn, ADFC_DB_USER, ADFC_DB_PASS, $options);
    }
    try {
        $pdo->exec("SET time_zone = '+03:00'");
    } catch (Throwable $e) {
        // Ignore if host restricts session time_zone changes
    }
    return $pdo;
}

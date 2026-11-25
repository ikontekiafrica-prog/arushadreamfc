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

define('ADFC_DB_HOST', getenv('ADFC_DB_HOST') ?: '127.0.0.1');
define('ADFC_DB_PORT', getenv('ADFC_DB_PORT') ?: '3306');
define('ADFC_DB_NAME', getenv('ADFC_DB_NAME') ?: 'arushadreamfc');
define('ADFC_DB_USER', getenv('ADFC_DB_USER') ?: 'root');
define('ADFC_DB_PASS', getenv('ADFC_DB_PASS') !== false ? (string) getenv('ADFC_DB_PASS') : '');
define('ADFC_DB_CHARSET', 'utf8mb4');

define('ADFC_SITE_NAME', 'Arusha Dream Football Centre');
define('ADFC_PORTAL_VERSION', '1.0.0');
define('ADFC_UPLOAD_DIR', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'uploads');
define('ADFC_UPLOAD_WEB_PREFIX', 'images/uploads/');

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

    $pdo = new PDO($dsn, ADFC_DB_USER, ADFC_DB_PASS, $options);
    $pdo->exec("SET time_zone = '+03:00'");
    return $pdo;
}

/**
 * Returns a PDO connection without selecting a database (used by install.php).
 */
function getServerDB(): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%s;charset=%s',
        ADFC_DB_HOST,
        ADFC_DB_PORT,
        ADFC_DB_CHARSET
    );

    return new PDO($dsn, ADFC_DB_USER, ADFC_DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

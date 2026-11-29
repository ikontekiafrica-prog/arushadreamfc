<?php
/**
 * Arusha Dream Football Centre - Applicant Account Auth, Security & PDF Helpers
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/match_lifecycle.php';
require_once dirname(__DIR__) . '/includes/pdf_generator.php';

/**
 * Returns true once the applicant has at least one submitted application
 * that has been accepted by the Centre admin.
 */
function applicant_is_accepted(PDO $pdo, int $applicantId): bool
{
    $stmt = $pdo->prepare(
        "SELECT 1 FROM player_registrations
         WHERE applicant_id = :aid AND status = 'accepted'
         LIMIT 1"
    );
    $stmt->execute([':aid' => $applicantId]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Returns the dynamic account heading:
 *   - "Official Player Enrollment Application" until submitted & accepted
 *   - "Official Player Account" once submitted & accepted (status = 'accepted')
 */
function applicant_account_title(PDO $pdo, int $applicantId): string
{
    return applicant_is_accepted($pdo, $applicantId)
        ? 'Official Player Account'
        : 'Official Player Enrollment Application';
}

/**
 * Normalizes general text fields (names, locations, schools, etc.) to UPPERCASE.
 */
function adfc_upper(string $value): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    return $clean === '' ? '' : mb_strtoupper($clean, 'UTF-8');
}

/**
 * Strips all non-numeric characters from phone numbers (preserves optional leading +).
 */
function adfc_clean_phone(string $value): string
{
    $trimmed = trim($value);
    $hasPlus = str_starts_with($trimmed, '+');
    $digits  = preg_replace('/[^0-9]/', '', $trimmed) ?? '';
    if ($digits === '') {
        return '';
    }
    return ($hasPlus ? '+' : '') . $digits;
}

function adfc_is_valid_phone(string $value): bool
{
    return (bool) preg_match('/^\+?[0-9]{7,15}$/', $value);
}

/**
 * Ensures first_name, middle_name, and last_name columns exist on applicant_accounts.
 */
function ensure_applicant_name_columns(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM applicant_accounts LIKE 'first_name'")->fetchAll();
        if (!$cols) {
            $pdo->exec(
                "ALTER TABLE applicant_accounts
                 ADD COLUMN `first_name` VARCHAR(60) NOT NULL DEFAULT '' AFTER `id`,
                 ADD COLUMN `middle_name` VARCHAR(60) NOT NULL DEFAULT '' AFTER `first_name`,
                 ADD COLUMN `last_name` VARCHAR(60) NOT NULL DEFAULT '' AFTER `middle_name`"
            );
        }
        $gCols = $pdo->query("SHOW COLUMNS FROM player_registrations LIKE 'guardian_photo_url'")->fetchAll();
        if (!$gCols) {
            $pdo->exec(
                "ALTER TABLE player_registrations
                 ADD COLUMN `guardian_photo_url` VARCHAR(255) DEFAULT '' AFTER `passport_photo_url`"
            );
        }
        $rCols = $pdo->query("SHOW COLUMNS FROM player_registrations LIKE 'rejected_at'")->fetchAll();
        if (!$rCols) {
            $pdo->exec(
                "ALTER TABLE player_registrations
                 ADD COLUMN `rejected_at` DATETIME NULL DEFAULT NULL AFTER `status`"
            );
        }
    } catch (Throwable $e) {
        // Ignore if table not ready
    }
}

/**
 * Produces a canonical email fingerprint (lowercase, trimmed; strips +tags and
 * Gmail/Googlemail dot-aliases) so one person cannot register multiple accounts
 * using email alias tricks.
 */
function adfc_email_fingerprint(string $email): string
{
    $clean = strtolower(trim($email));
    if (!str_contains($clean, '@')) {
        return $clean;
    }
    [$local, $domain] = explode('@', $clean, 2);
    if ($domain === 'googlemail.com') {
        $domain = 'gmail.com';
    }
    if (str_contains($local, '+')) {
        $local = explode('+', $local, 2)[0];
    }
    if ($domain === 'gmail.com') {
        $local = str_replace('.', '', $local);
    }
    return $local . '@' . $domain;
}

/**
 * Checks whether an email (or its canonical alias) is already bound to another
 * applicant account or submitted player application.
 */
function adfc_email_exists(PDO $pdo, string $email, int $excludeAccountId = 0, int $excludeRegId = 0): bool
{
    $normalized  = strtolower(trim($email));
    $fingerprint = adfc_email_fingerprint($normalized);
    if ($normalized === '') {
        return false;
    }

    $stmt = $pdo->prepare('SELECT id, email FROM applicant_accounts WHERE id != :ex');
    $stmt->execute([':ex' => $excludeAccountId]);
    foreach ($stmt->fetchAll() as $row) {
        $em = strtolower(trim((string) ($row['email'] ?? '')));
        if ($em === $normalized || adfc_email_fingerprint($em) === $fingerprint) {
            return true;
        }
    }

    $stmt2 = $pdo->prepare('SELECT id, applicant_id, parent_email FROM player_registrations WHERE id != :exr');
    $stmt2->execute([':exr' => $excludeRegId]);
    foreach ($stmt2->fetchAll() as $row) {
        if ($excludeAccountId > 0 && (int) ($row['applicant_id'] ?? 0) === $excludeAccountId) {
            continue;
        }
        $em = strtolower(trim((string) ($row['parent_email'] ?? '')));
        if ($em !== '' && ($em === $normalized || adfc_email_fingerprint($em) === $fingerprint)) {
            return true;
        }
    }

    return false;
}

/**
 * Alias for checking if an email (or canonical alias) belongs to another account/application.
 */
function adfc_email_exists_elsewhere(PDO $pdo, string $email, int $excludeAccountId = 0, int $excludeRegId = 0): bool
{
    return adfc_email_exists($pdo, $email, $excludeAccountId, $excludeRegId);
}

/**
 * Checks whether a player with the exact same Full Name and Date of Birth
 * already has a submitted application (preventing one person from applying
 * twice under two different accounts).
 */
function adfc_player_already_applied(PDO $pdo, string $playerName, string $dob, int $excludeRegId = 0): bool
{
    $normName = adfc_upper($playerName);
    $normDob  = trim($dob);
    if ($normName === '' || $normDob === '') {
        return false;
    }
    $stmt = $pdo->prepare(
        'SELECT id FROM player_registrations
         WHERE UPPER(TRIM(player_name)) = :pname
           AND dob_or_age = :dob
           AND id != :eid
         LIMIT 1'
    );
    $stmt->execute([
        ':pname' => $normName,
        ':dob'   => $normDob,
        ':eid'   => $excludeRegId,
    ]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Automatically deletes rejected applicant accounts and their application
 * records/files one month after rejection.
 */
function purge_expired_rejected_applicants(PDO $pdo): int
{
    static $ran = false;
    if ($ran) {
        return 0;
    }
    $ran = true;

    try {
        ensure_applicant_name_columns($pdo);
        $stmt = $pdo->query(
            "SELECT id, applicant_id, passport_photo_url, guardian_photo_url, pdf_path
             FROM player_registrations
             WHERE status = 'rejected'
               AND COALESCE(rejected_at, updated_at) <= DATE_SUB(NOW(), INTERVAL 1 MONTH)"
        );
        $expired = $stmt->fetchAll();
        if (!$expired) {
            return 0;
        }

        $siteRoot = dirname(__DIR__, 2);
        $delReg   = $pdo->prepare('DELETE FROM player_registrations WHERE id = :id');
        $delAcc   = $pdo->prepare('DELETE FROM applicant_accounts WHERE id = :aid');
        $purged   = 0;

        foreach ($expired as $row) {
            foreach (['passport_photo_url', 'guardian_photo_url', 'pdf_path'] as $col) {
                $rel = ltrim(str_replace('\\', '/', trim((string) ($row[$col] ?? ''))), './');
                if ($rel !== '' && !str_contains($rel, '..') && (str_starts_with($rel, 'images/uploads/') || str_starts_with($rel, 'portal/uploads/applications/'))) {
                    $abs = $siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    if (is_file($abs)) {
                        @unlink($abs);
                    }
                }
            }

            $delReg->execute([':id' => (int) $row['id']]);
            $aid = (int) ($row['applicant_id'] ?? 0);
            if ($aid > 0) {
                $delAcc->execute([':aid' => $aid]);
                if (!empty($_SESSION['adfc_applicant']['id']) && (int) $_SESSION['adfc_applicant']['id'] === $aid) {
                    unset($_SESSION['adfc_applicant']);
                }
            }
            $purged++;
        }

        return $purged;
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Splits a full name cleanly into [first_name, middle_name, last_name] in UPPERCASE.
 *
 * @return array{first_name: string, middle_name: string, last_name: string}
 */
function adfc_split_name(string $fullName): array
{
    $parts = preg_split('/\s+/', adfc_upper($fullName)) ?: [];
    $parts = array_values(array_filter($parts, static fn(string $p): bool => $p !== ''));
    $count = count($parts);
    if ($count === 0) {
        return ['first_name' => '', 'middle_name' => '', 'last_name' => ''];
    }
    if ($count === 1) {
        return ['first_name' => $parts[0], 'middle_name' => '', 'last_name' => ''];
    }
    if ($count === 2) {
        return ['first_name' => $parts[0], 'middle_name' => '', 'last_name' => $parts[1]];
    }
    return [
        'first_name'  => $parts[0],
        'middle_name' => implode(' ', array_slice($parts, 1, -1)),
        'last_name'   => $parts[$count - 1],
    ];
}

function adfc_join_name(string $first, string $middle, string $last): string
{
    return adfc_upper(trim($first . ' ' . $middle . ' ' . $last));
}

/**
 * Emits strict security headers for all applicant authentication & portal pages.
 */
function send_applicant_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

function current_applicant(): ?array
{
    return $_SESSION['adfc_applicant'] ?? null;
}

function require_applicant(): array
{
    send_applicant_security_headers();
    $acc = current_applicant();
    if (!$acc) {
        set_applicant_flash('warning', 'Please sign in to access your applicant account.');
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

function verify_applicant_csrf(string $fallbackUrl = 'login.php'): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        set_applicant_flash('danger', 'Security token expired or invalid. Please try again.');
        header('Location: ' . $fallbackUrl);
        exit;
    }
}

function rotate_applicant_csrf(): void
{
    $_SESSION['adfc_csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Session-scoped login rate limiter: max 5 failed attempts in 10 minutes.
 * Returns remaining lockout seconds (0 if allowed).
 */
function applicant_login_lockout_seconds(string $email): int
{
    $window = 600; // 10 minutes
    $maxAttempts = 5;
    $now = time();
    $key = 'k_' . hash('sha256', strtolower(trim($email)));

    $bucket = $_SESSION['adfc_login_attempts'][$key] ?? [];
    $bucket = array_values(array_filter($bucket, static fn($ts): bool => ($now - (int) $ts) < $window));
    $_SESSION['adfc_login_attempts'][$key] = $bucket;

    if (count($bucket) >= $maxAttempts) {
        $oldest = (int) $bucket[0];
        return max(1, $window - ($now - $oldest));
    }
    return 0;
}

function applicant_login_record_failure(string $email): void
{
    $key = 'k_' . hash('sha256', strtolower(trim($email)));
    $_SESSION['adfc_login_attempts'][$key][] = time();
}

function applicant_login_clear_failures(string $email): void
{
    $key = 'k_' . hash('sha256', strtolower(trim($email)));
    unset($_SESSION['adfc_login_attempts'][$key]);
}

/**
 * Enforces baseline password hygiene for new applicant accounts.
 */
function applicant_validate_password(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one letter and one number.';
    }
    return null;
}

/**
 * Generates and persists the official application PDF to both MySQL (pdf_blob)
 * and disk (portal/uploads/applications/) for a player_registrations record.
 */
function save_application_pdf(PDO $pdo, int $registrationId): void
{
    $stmt = $pdo->prepare(
        'SELECT r.*, a.email AS account_email, a.phone AS account_phone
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

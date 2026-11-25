<?php
/**
 * Arusha Dream Football Centre - Public Read-Only JSON API
 *
 * Powers dynamic rendering on the website while preserving the exact
 * static layout and visual finesse:
 *   - GET portal/api/public.php?resource=home
 *   - GET portal/api/public.php?resource=news
 *   - GET portal/api/public.php?resource=news_item&slug=...
 *   - GET portal/api/public.php?resource=matches
 *   - GET portal/api/public.php?resource=next_match
 *   - GET portal/api/public.php?resource=standings
 *   - GET portal/api/public.php?resource=gallery
 *   - GET portal/api/public.php?resource=players
 *   - GET portal/api/public.php?resource=sponsors
 *   - GET portal/api/public.php?resource=equipment
 *   - GET portal/api/public.php?resource=team
 *   - GET portal/api/public.php?resource=settings
 *   - GET portal/api/public.php?resource=applicant_status
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/match_lifecycle.php';

$resource = strtolower(trim($_GET['resource'] ?? 'summary'));

if ($resource === 'applicant_status') {
    require_once dirname(__DIR__) . '/includes/auth.php';
    $acc = $_SESSION['adfc_applicant'] ?? null;
    echo json_encode([
        'ok'        => true,
        'logged_in' => $acc !== null,
        'applicant' => $acc ? [
            'full_name' => $acc['full_name'],
            'email'     => $acc['email'],
        ] : null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $pdo = getDB();
    sync_match_statuses($pdo);

    $getNextMatch = static function (PDO $db): ?array {
        // Earliest active (LIVE NOW or upcoming) match whose 90-minute window has not finished
        $m = $db->query(
            "SELECT * FROM matches
             WHERE status != 'cancelled'
               AND DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW()
             ORDER BY match_date ASC
             LIMIT 1"
        )->fetch();
        return $m ? decorate_match_row($m) : null;
    };

    $getStandings = static function (PDO $db): array {
        return $db->query(
            'SELECT id, team_name, crest_url, played, won, drawn, lost, goals_for, goals_against, points, is_adfc,
                    (CAST(goals_for AS SIGNED) - CAST(goals_against AS SIGNED)) AS gd
             FROM adults_league_standings
             ORDER BY points DESC, gd DESC, goals_for DESC, sort_order ASC, id ASC'
        )->fetchAll();
    };

    switch ($resource) {
        case 'home':
            $nextMatch = $getNextMatch($pdo);
            $upcomingRaw = $pdo->query(
                "SELECT id, title, home_team, opponent, home_crest, opponent_crest, match_date, venue, category, score, status
                 FROM matches
                 WHERE status != 'cancelled'
                   AND DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW()
                 ORDER BY match_date ASC
                 LIMIT 6"
            )->fetchAll();
            $upcoming = array_map('decorate_match_row', $upcomingRaw);
            $news = $pdo->query(
                'SELECT id, title, slug, category, summary, image_url, published_date
                 FROM news_articles
                 WHERE is_published = 1
                 ORDER BY published_date DESC, id DESC
                 LIMIT 3'
            )->fetchAll();
            $standings = $getStandings($pdo);
            $team = $pdo->query(
                'SELECT id, full_name, role_title, section, bio, phone, photo_url
                 FROM team_staff
                 WHERE is_active = 1
                 ORDER BY sort_order ASC, id ASC
                 LIMIT 5'
            )->fetchAll();
            $data = [
                'next_match' => $nextMatch,
                'fixtures'   => $upcoming,
                'standings'  => $standings,
                'news'       => $news,
                'team'       => $team,
            ];
            break;

        case 'next_match':
            $data = $getNextMatch($pdo);
            break;

        case 'standings':
            $data = $getStandings($pdo);
            break;

        case 'news':
            $limit = max(1, min(50, (int) ($_GET['limit'] ?? 20)));
            $stmt  = $pdo->prepare(
                'SELECT id, title, slug, category, summary, content, image_url, published_date
                 FROM news_articles
                 WHERE is_published = 1
                 ORDER BY published_date DESC, id DESC
                 LIMIT :lim'
            );
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $data = $stmt->fetchAll();
            break;

        case 'news_item':
            $slug = trim($_GET['slug'] ?? '');
            $id   = (int) ($_GET['id'] ?? 0);
            if ($slug !== '') {
                $stmt = $pdo->prepare('SELECT * FROM news_articles WHERE slug = :slug AND is_published = 1 LIMIT 1');
                $stmt->execute([':slug' => $slug]);
                $data = $stmt->fetch() ?: null;
            } elseif ($id > 0) {
                $stmt = $pdo->prepare('SELECT * FROM news_articles WHERE id = :id AND is_published = 1 LIMIT 1');
                $stmt->execute([':id' => $id]);
                $data = $stmt->fetch() ?: null;
            } else {
                $data = $pdo->query('SELECT * FROM news_articles WHERE is_published = 1 ORDER BY published_date DESC, id DESC LIMIT 1')->fetch() ?: null;
            }
            break;

        case 'players':
            $cat = trim($_GET['category'] ?? '');
            if (in_array($cat, ['u20', 'u5-15', 'women'], true)) {
                $stmt = $pdo->prepare(
                    'SELECT id, full_name, jersey_number, category, position, preferred_foot, strengths, bio, photo_url, video_url, is_featured
                     FROM players WHERE category = :cat ORDER BY is_featured DESC, id DESC'
                );
                $stmt->execute([':cat' => $cat]);
                $data = $stmt->fetchAll();
            } else {
                $data = $pdo->query(
                    'SELECT id, full_name, jersey_number, category, position, preferred_foot, strengths, bio, photo_url, video_url, is_featured
                     FROM players ORDER BY is_featured DESC, id DESC'
                )->fetchAll();
            }
            break;

        case 'matches':
            $status = trim($_GET['status'] ?? '');
            if ($status === 'upcoming') {
                $rows = $pdo->query(
                    "SELECT * FROM matches
                     WHERE status != 'cancelled'
                       AND DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW()
                     ORDER BY match_date ASC"
                )->fetchAll();
            } elseif ($status === 'completed') {
                // Only published results (score filled by admin after 90 minutes)
                $rows = $pdo->query(
                    "SELECT * FROM matches
                     WHERE status != 'cancelled'
                       AND NOW() >= DATE_ADD(match_date, INTERVAL 90 MINUTE)
                       AND TRIM(COALESCE(score, '')) != ''
                     ORDER BY match_date DESC"
                )->fetchAll();
            } else {
                // Public view: Live + Upcoming + Completed WITH published score (hides awaiting_result!)
                $rows = $pdo->query(
                    "SELECT * FROM matches
                     WHERE status != 'cancelled'
                       AND (
                         DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW()
                         OR TRIM(COALESCE(score, '')) != ''
                       )
                     ORDER BY
                       CASE WHEN DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW() THEN 0 ELSE 1 END ASC,
                       CASE WHEN DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW() THEN match_date END ASC,
                       match_date DESC"
                )->fetchAll();
            }
            $data = array_map('decorate_match_row', $rows);
            break;

        case 'gallery':
            $data = $pdo->query(
                'SELECT id, title, description, category, badge_label, image_url
                 FROM gallery_items
                 WHERE is_visible = 1
                 ORDER BY sort_order ASC, id DESC'
            )->fetchAll();
            break;

        case 'sponsors':
            $data = $pdo->query(
                'SELECT id, name, tier, description, contribution_summary, logo_url, website_url, is_featured
                 FROM sponsors
                 WHERE is_active = 1
                 ORDER BY is_featured DESC, id DESC'
            )->fetchAll();
            break;

        case 'equipment':
            $status = trim($_GET['status'] ?? '');
            if (in_array($status, ['owned', 'required', 'uniform'], true)) {
                $stmt = $pdo->prepare('SELECT * FROM equipment_items WHERE status = :st ORDER BY id DESC');
                $stmt->execute([':st' => $status]);
                $data = $stmt->fetchAll();
            } else {
                $data = $pdo->query('SELECT * FROM equipment_items ORDER BY status ASC, id DESC')->fetchAll();
            }
            break;

        case 'team':
            $data = $pdo->query(
                'SELECT id, full_name, role_title, section, bio, phone, photo_url
                 FROM team_staff
                 WHERE is_active = 1
                 ORDER BY sort_order ASC, id ASC'
            )->fetchAll();
            break;

        case 'settings':
            $rows = $pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll();
            $data = [];
            foreach ($rows as $row) {
                $data[$row['setting_key']] = $row['setting_value'];
            }
            break;

        case 'summary':
        default:
            $settings = [];
            foreach ($pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll() as $row) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
            $data = [
                'settings'   => $settings,
                'next_match' => $getNextMatch($pdo),
                'counts'     => [
                    'news'      => (int) $pdo->query('SELECT COUNT(*) FROM news_articles WHERE is_published = 1')->fetchColumn(),
                    'matches'   => (int) $pdo->query("SELECT COUNT(*) FROM matches WHERE status != 'cancelled'")->fetchColumn(),
                    'standings' => (int) $pdo->query('SELECT COUNT(*) FROM adults_league_standings')->fetchColumn(),
                    'gallery'   => (int) $pdo->query('SELECT COUNT(*) FROM gallery_items WHERE is_visible = 1')->fetchColumn(),
                    'players'   => (int) $pdo->query('SELECT COUNT(*) FROM players')->fetchColumn(),
                    'sponsors'  => (int) $pdo->query('SELECT COUNT(*) FROM sponsors WHERE is_active = 1')->fetchColumn(),
                    'equipment' => (int) $pdo->query('SELECT COUNT(*) FROM equipment_items')->fetchColumn(),
                    'team'      => (int) $pdo->query('SELECT COUNT(*) FROM team_staff WHERE is_active = 1')->fetchColumn(),
                ],
            ];
            break;
    }

    echo json_encode(['ok' => true, 'resource' => $resource, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database unavailable or not initialized.']);
}

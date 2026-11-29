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

    // Only sync match lifecycle on resources that actually read matches (zero write overhead on static reads)
    if (in_array($resource, ['home', 'next_match', 'matches', 'calendar', 'summary'], true)) {
        sync_match_statuses($pdo);
    }

    $getNextMatch = static function (PDO $db): ?array {
        $m = $db->query(
            "SELECT * FROM matches
             WHERE status != 'cancelled'
               AND DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW()
             ORDER BY match_date ASC
             LIMIT 1"
        )->fetch();
        return $m ? decorate_match_row($m) : null;
    };

    $getMatchdayFixtures = static function (PDO $db, ?array $primaryMatch): array {
        if (!$primaryMatch) {
            return [];
        }
        $targetDate = substr((string) $primaryMatch['match_date'], 0, 10);
        $stmt = $db->prepare(
            "SELECT * FROM matches
             WHERE status != 'cancelled'
               AND DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW()
               AND (DATE(match_date) = :dt OR NOW() >= match_date)
             ORDER BY match_date ASC, id ASC"
        );
        $stmt->execute([':dt' => $targetDate]);
        return array_map('decorate_match_row', $stmt->fetchAll());
    };

    $getStandingsBoards = static function (PDO $db): array {
        $sql = 'SELECT id, group_name, team_name, crest_url, played, won, drawn, lost, goals_for, goals_against, points, is_adfc,
                       (CAST(goals_for AS SIGNED) - CAST(goals_against AS SIGNED)) AS gd
                FROM adults_league_standings
                ORDER BY points DESC, gd DESC, goals_for DESC, sort_order ASC, id ASC';
        try {
            $rows = $db->query($sql)->fetchAll();
        } catch (Throwable $e) {
            ensure_standings_groups_schema($db);
            $rows = $db->query($sql)->fetchAll();
        }

        $grouped = [];
        foreach (adfc_squad_groups() as $gName => $gLabel) {
            $grouped[$gName] = [
                'group'       => $gName,
                'short_label' => $gLabel,
                'rows'        => [],
            ];
        }
        foreach ($rows as $r) {
            $g = isset($grouped[$r['group_name']]) ? $r['group_name'] : '20+Above';
            $grouped[$g]['rows'][] = $r;
        }
        return array_values($grouped);
    };

    switch ($resource) {
        case 'home':
            $nextMatch = $getNextMatch($pdo);
            $matchdayFixtures = $getMatchdayFixtures($pdo, $nextMatch);
            $upcomingRaw = $pdo->query(
                "SELECT id, title, home_team, opponent, home_crest, opponent_crest, match_date, venue, category, score, status
                 FROM matches
                 WHERE status != 'cancelled'
                   AND DATE_ADD(match_date, INTERVAL 90 MINUTE) > NOW()
                 ORDER BY match_date ASC
                 LIMIT 8"
            )->fetchAll();
            $upcoming = array_map('decorate_match_row', $upcomingRaw);
            $news = $pdo->query(
                'SELECT id, title, slug, category, summary, image_url, published_date
                 FROM news_articles
                 WHERE is_published = 1
                 ORDER BY published_date DESC, id DESC
                 LIMIT 3'
            )->fetchAll();
            $standingsBoards = $getStandingsBoards($pdo);
            $team = $pdo->query(
                'SELECT id, full_name, role_title, section, bio, phone, photo_url
                 FROM team_staff
                 WHERE is_active = 1
                 ORDER BY sort_order ASC, id ASC'
            )->fetchAll();
            $resultsRaw = $pdo->query(
                "SELECT id, title, home_team, opponent, home_crest, opponent_crest, match_date, venue, category, score, caption, image_url, status
                 FROM matches
                 WHERE status != 'cancelled'
                   AND NOW() >= DATE_ADD(match_date, INTERVAL 90 MINUTE)
                   AND TRIM(COALESCE(score, '')) != ''
                 ORDER BY match_date DESC
                 LIMIT 3"
            )->fetchAll();
            $results = array_map('decorate_match_row', $resultsRaw);
            $data = [
                'next_match'        => $nextMatch,
                'matchday_fixtures' => $matchdayFixtures,
                'fixtures'          => $upcoming,
                'results'           => $results,
                'standings_boards'  => $standingsBoards,
                'news'              => $news,
                'team'              => $team,
            ];
            break;

        case 'next_match':
            $nextMatch = $getNextMatch($pdo);
            $data = [
                'primary'  => $nextMatch,
                'matchday' => $getMatchdayFixtures($pdo, $nextMatch),
            ];
            break;

        case 'standings':
            $data = $getStandingsBoards($pdo);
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

        case 'calendar':
            $data = [
                'today'          => date('Y-m-d'),
                'retention_days' => 14,
                'items'          => get_unified_calendar_items($pdo, true),
            ];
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

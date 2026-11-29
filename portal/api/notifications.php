<?php
/**
 * Arusha Dream Football Centre - Authenticated Portal Notifications API
 *
 * Powers real-time match-finished alerts and live badge counts for the
 * installable Admin Portal PWA.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/match_lifecycle.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!current_admin()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
    exit;
}

try {
    $pdo = getDB();
    sync_match_statuses($pdo);

    $now = time();
    $rows = $pdo->query(
        "SELECT id, title, home_team, opponent, match_date, venue, category, score, status
         FROM matches
         WHERE status != 'cancelled'
           AND (
             (NOW() >= DATE_ADD(match_date, INTERVAL 90 MINUTE) AND TRIM(COALESCE(score, '')) = '')
             OR (NOW() >= match_date AND NOW() < DATE_ADD(match_date, INTERVAL 90 MINUTE))
             OR (match_date > NOW() AND match_date <= DATE_ADD(NOW(), INTERVAL 24 HOUR))
           )
         ORDER BY match_date ASC"
    )->fetchAll();

    $awaiting = [];
    $live     = [];
    $soon     = [];

    foreach ($rows as $row) {
        $m = decorate_match_row($row, $now);
        $item = [
            'id'           => (int) $m['id'],
            'home_team'    => $m['home_team'] ?: 'Arusha Dream FC',
            'opponent'     => (string) ($m['opponent'] ?? ''),
            'category'     => (string) ($m['category'] ?? '20+Above'),
            'venue'        => (string) ($m['venue'] ?? 'Arusha'),
            'match_date'   => (string) $m['match_date'],
            'kickoff_iso'  => $m['kickoff_iso'] ?? null,
            'fulltime_iso' => $m['fulltime_iso'] ?? null,
            'elapsed_min'  => $m['elapsed_min'] ?? null,
            'live_state'   => $m['live_state'],
            'url'          => 'matches.php#postmatch-' . (int) $m['id'],
        ];

        if ($m['live_state'] === 'awaiting_result') {
            $awaiting[] = $item;
        } elseif ($m['live_state'] === 'live') {
            $live[] = $item;
        } elseif ($m['live_state'] === 'upcoming') {
            $soon[] = $item;
        }
    }

    $badges = get_portal_badges($pdo);

    echo json_encode([
        'ok'               => true,
        'server_time_iso'  => date('c', $now),
        'awaiting_matches' => $awaiting,
        'live_matches'     => $live,
        'upcoming_soon'    => $soon,
        'counts'           => [
            'awaiting_results' => count($awaiting),
            'registrations'    => (int) ($badges['registrations'] ?? 0),
            'messages'         => (int) ($badges['messages'] ?? 0),
            'pledges'          => (int) ($badges['pledges'] ?? 0),
            'total_alerts'     => count($awaiting) + (int) ($badges['registrations'] ?? 0) + (int) ($badges['messages'] ?? 0) + (int) ($badges['pledges'] ?? 0),
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to check portal notifications right now.']);
}

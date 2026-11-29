<?php
/**
 * Arusha Dream Football Centre - Automatic Match Lifecycle Engine
 *
 * Lifecycle (East Africa Time, Africa/Dar_es_Salaam / UTC+3):
 *   1. now < kickoff                    => upcoming (countdown active, on upcoming calendar)
 *   2. kickoff <= now < kickoff + 90m   => live     ("LIVE NOW")
 *   3. now >= kickoff + 90m & no score  => awaiting_result (auto-removed from upcoming, waits on Admin Results Board, hidden from public)
 *   4. now >= kickoff + 90m & has score => completed (published on public results pages)
 *   5. status === 'cancelled'           => cancelled
 */

declare(strict_types=1);

const ADFC_MATCH_DURATION_SECONDS = 90 * 60; // 90 minutes

/**
 * The 8 official Arusha Dream Football Centre age groups (Boys & Girls)
 * used across Match Fixtures, League Standings Boards, Player Applications, and Calendar sync.
 *
 * @return array<string, string>
 */
function adfc_squad_groups(): array
{
    return [
        'Under 5'  => 'Under 5',
        'Under 7'  => 'Under 7',
        'Under 9'  => 'Under 9',
        'Under 11' => 'Under 11',
        'Under 13' => 'Under 13',
        'Under 15' => 'Under 15',
        'Under 17' => 'Under 17',
        '20+Above' => '20+Above',
    ];
}

/**
 * Ensures the `group_name` column exists on `adults_league_standings` so all
 * 8 official age group standings boards work seamlessly on existing DBs.
 */
function ensure_standings_groups_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM adults_league_standings LIKE 'group_name'")->fetchAll();
        if (!$cols) {
            $pdo->exec(
                "ALTER TABLE adults_league_standings
                 ADD COLUMN `group_name` VARCHAR(80) NOT NULL DEFAULT '20+Above' AFTER `id`,
                 ADD INDEX `idx_group_name` (`group_name`)"
            );
        }
    } catch (Throwable $e) {
        // Ignore if table not yet created
    }
}

/**
 * Keeps the stored `status` column in sync with real time in MySQL.
 */
function sync_match_statuses(PDO $pdo): void
{
    try {
        // Any non-cancelled match past kickoff + 90 minutes becomes 'completed' in DB
        $pdo->exec(
            "UPDATE matches
             SET status = 'completed'
             WHERE status = 'upcoming'
               AND NOW() >= DATE_ADD(match_date, INTERVAL 90 MINUTE)"
        );
        // Any non-cancelled match still before kickoff + 90 minutes without a final score is 'upcoming'
        $pdo->exec(
            "UPDATE matches
             SET status = 'upcoming'
             WHERE status = 'completed'
               AND TRIM(COALESCE(score, '')) = ''
               AND NOW() < DATE_ADD(match_date, INTERVAL 90 MINUTE)"
        );
    } catch (Throwable $e) {
        // Ignore if table not yet created
    }
}

/**
 * Computes the exact live lifecycle state of a match row.
 *
 * @param array<string, mixed> $match
 * @return string One of: 'cancelled' | 'upcoming' | 'live' | 'awaiting_result' | 'completed'
 */
function compute_match_state(array $match, ?int $nowTs = null): string
{
    if (($match['status'] ?? '') === 'cancelled') {
        return 'cancelled';
    }

    $now      = $nowTs ?? time();
    $kickoff  = strtotime((string) ($match['match_date'] ?? ''));
    $hasScore = trim((string) ($match['score'] ?? '')) !== '';

    if ($kickoff === false) {
        return $hasScore ? 'completed' : 'upcoming';
    }

    $fullTime = $kickoff + ADFC_MATCH_DURATION_SECONDS;

    if ($now < $kickoff) {
        return 'upcoming';
    }

    if ($now < $fullTime) {
        return 'live';
    }

    // Past 90 minutes
    return $hasScore ? 'completed' : 'awaiting_result';
}

/**
 * Decorates a match row with computed lifecycle fields for API & UI rendering.
 *
 * @param array<string, mixed> $match
 * @return array<string, mixed>
 */
function decorate_match_row(array $match, ?int $nowTs = null): array
{
    $now     = $nowTs ?? time();
    $kickoff = strtotime((string) ($match['match_date'] ?? ''));
    $state   = compute_match_state($match, $now);

    $match['live_state'] = $state;
    $match['is_live']    = ($state === 'live');
    if ($kickoff !== false) {
        $match['kickoff_iso']  = date('c', $kickoff);
        $match['fulltime_iso'] = date('c', $kickoff + ADFC_MATCH_DURATION_SECONDS);
        $match['elapsed_min']  = $state === 'live' ? max(1, min(90, (int) floor(($now - $kickoff) / 60) + 1)) : null;
    }

    return $match;
}

/**
 * Counts completed matches waiting for the admin to fill in their final score.
 */
function count_awaiting_results(PDO $pdo): int
{
    try {
        sync_match_statuses($pdo);
        return (int) $pdo->query(
            "SELECT COUNT(*) FROM matches
             WHERE status != 'cancelled'
               AND NOW() >= DATE_ADD(match_date, INTERVAL 90 MINUTE)
               AND TRIM(COALESCE(score, '')) = ''"
        )->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Ensures the calendar_events table exists and automatically prunes past
 * custom events older than 14 days (keeps past records up to 14 days).
 */
function sync_calendar_events(PDO $pdo): void
{
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `calendar_events` (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `title` VARCHAR(180) NOT NULL,
              `event_type` ENUM('training', 'tournament', 'trial', 'meeting', 'community', 'other') NOT NULL DEFAULT 'training',
              `event_date` DATE NOT NULL,
              `start_time` TIME NULL,
              `end_time` TIME NULL,
              `location` VARCHAR(160) DEFAULT 'Sakina & Elerai Grounds, Arusha',
              `audience` VARCHAR(120) DEFAULT 'All Squads',
              `description` TEXT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              INDEX `idx_event_date` (`event_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        // Keep past events up to 14 days; auto-prune anything older than 14 days
        $pdo->exec("DELETE FROM calendar_events WHERE event_date < DATE_SUB(CURDATE(), INTERVAL 14 DAY)");
    } catch (Throwable $e) {
        // Ignore if DB unavailable
    }
}

/**
 * Returns a unified list of calendar items combining:
 *   1. Match Fixtures from `matches` (last 14 days + all upcoming)
 *   2. Scheduled Centre Events from `calendar_events` (last 14 days + all upcoming)
 *
 * @return list<array<string, mixed>>
 */
function get_unified_calendar_items(PDO $pdo, bool $publicOnly = true): array
{
    if (!$publicOnly) {
        sync_match_statuses($pdo);
        sync_calendar_events($pdo);
    }

    $items = [];

    // 1. Scheduled Match Fixtures (non-cancelled, within past 14 days or future)
    $matchRows = $pdo->query(
        "SELECT * FROM matches
         WHERE status != 'cancelled'
           AND DATE(match_date) >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
         ORDER BY match_date ASC"
    )->fetchAll();

    foreach ($matchRows as $m) {
        $m = decorate_match_row($m);
        // On public calendar, hide completed matches whose result has NOT been filled yet
        if ($publicOnly && $m['live_state'] === 'awaiting_result') {
            continue;
        }
        $ts = strtotime((string) $m['match_date']);
        $dateStr = $ts ? date('Y-m-d', $ts) : substr((string) $m['match_date'], 0, 10);
        $timeStr = $ts ? date('H:i', $ts) : '';

        $items[] = [
            'uid'            => 'match-' . $m['id'],
            'source'         => 'match',
            'id'             => (int) $m['id'],
            'title'          => ($m['home_team'] ?: 'Arusha Dream FC') . ' vs ' . $m['opponent'],
            'home_team'      => $m['home_team'] ?: 'Arusha Dream FC',
            'opponent'       => $m['opponent'],
            'home_crest'     => $m['home_crest'] ?: 'images/client/logo-official.png',
            'opponent_crest' => $m['opponent_crest'] ?: 'images/client/opponent-crest.svg',
            'event_type'     => $m['live_state'] === 'live' ? 'live_match' : 'match',
            'live_state'     => $m['live_state'],
            'score'          => $m['live_state'] === 'completed' ? ($m['score'] ?? '') : '',
            'date'           => $dateStr,
            'start_time'     => $timeStr,
            'end_time'       => '',
            'location'       => $m['venue'] ?: 'Arusha',
            'audience'       => $m['category'] ?: 'Match Fixture',
            'description'    => $m['live_state'] === 'completed' ? ($m['caption'] ?? '') : ('Scheduled ' . ($m['category'] ?: 'fixture') . ' at ' . ($m['venue'] ?: 'Arusha')),
            'is_past'        => $dateStr < date('Y-m-d'),
        ];
    }

    // 2. Custom Centre Calendar Events (within past 14 days or future)
    try {
        $eventRows = $pdo->query(
            "SELECT * FROM calendar_events
             WHERE event_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
             ORDER BY event_date ASC, id ASC"
        )->fetchAll();
    } catch (Throwable $e) {
        sync_calendar_events($pdo);
        $eventRows = $pdo->query(
            "SELECT * FROM calendar_events
             WHERE event_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
             ORDER BY event_date ASC, id ASC"
        )->fetchAll();
    }

    foreach ($eventRows as $ev) {
        $items[] = [
            'uid'         => 'event-' . $ev['id'],
            'source'      => 'event',
            'id'          => (int) $ev['id'],
            'title'       => $ev['title'],
            'event_type'  => 'event',
            'live_state'  => $ev['event_date'] < date('Y-m-d') ? 'past' : 'scheduled',
            'score'       => '',
            'date'        => $ev['event_date'],
            'start_time'  => '',
            'end_time'    => '',
            'location'    => '',
            'audience'    => '',
            'description' => $ev['description'] ?? '',
            'is_past'     => $ev['event_date'] < date('Y-m-d'),
        ];
    }

    // Sort chronologically by date + start_time
    usort($items, static function (array $a, array $b): int {
        return strcmp(($a['date'] . ' ' . $a['start_time']), ($b['date'] . ' ' . $b['start_time']));
    });

    return $items;
}

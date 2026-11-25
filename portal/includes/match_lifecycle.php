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

<?php
require_once __DIR__ . '/config.php';

class Database {
    private static $inst = null;
    private $c;
    private function __construct() {
        try {
            $this->c = new PDO("mysql:host=".DB_HOST.";port=".DB_PORT.";dbname=".DB_NAME.";charset=utf8mb4",
                DB_USER, DB_PASS,
                [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                 PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                 PDO::ATTR_EMULATE_PREPARES=>false]);
        } catch (PDOException $e) {
            die('<div style="font:14px sans-serif;padding:30px;background:#f0fdf4;border:2px solid #16a34a;border-radius:12px;color:#14532d;max-width:580px;margin:40px auto">
                <b style="font-size:17px">❌ Database Connection Failed</b><br><br>
                <code style="background:#dcfce7;padding:4px 8px;border-radius:6px">'.htmlspecialchars($e->getMessage()).'</code><br><br>
                <b>Fix:</b><br>
                1. Start <b>MySQL</b> in XAMPP<br>
                2. Edit <code>includes/config.php</code> credentials<br>
                3. Import <code>database.sql</code> in phpMyAdmin
            </div>');
        }
    }
    public static function get() { if(!self::$inst) self::$inst=new self(); return self::$inst; }
    public function q($sql,$p=[]){$s=$this->c->prepare($sql);$s->execute($p);return $s;}
    public function all($sql,$p=[]){return $this->q($sql,$p)->fetchAll();}
    public function one($sql,$p=[]){return $this->q($sql,$p)->fetch();}
    public function ins($sql,$p=[]){$this->q($sql,$p);return $this->c->lastInsertId();}
    public function run($sql,$p=[]){return $this->q($sql,$p)->rowCount();}
}
function db(){return Database::get();}

/** Rebuild leaderboard_cache from scratch. Call after any score change. */
function updateLeaderboard() {
    try {
        // ── Step 1: Auto-repair points_awarded ──
        db()->run("
            UPDATE scores s
            JOIN event_points ep ON ep.event_id = s.event_id AND ep.rank_place = s.rank_place
            SET s.points_awarded = ep.points
            WHERE s.rank_place IS NOT NULL AND s.rank_place > 0 AND s.points_awarded = 0
        ");
        db()->run("
            UPDATE scores s
            SET s.points_awarded = CASE s.rank_place
                WHEN 1 THEN 10 WHEN 2 THEN 7 WHEN 3 THEN 5 WHEN 4 THEN 3 WHEN 5 THEN 1 ELSE 0 END
            WHERE s.rank_place IS NOT NULL AND s.rank_place > 0 AND s.points_awarded = 0
              AND NOT EXISTS (SELECT 1 FROM event_points ep WHERE ep.event_id=s.event_id AND ep.rank_place=s.rank_place)
        ");

        // ── Step 2: Rebuild cache ──
        db()->run("DELETE FROM leaderboard_cache");

        // v9 categories: Sports | Socio-Cultural | Pageant
        // Sports = category='Sports'
        // Socio  = category='Socio-Cultural' + finalized Pageant
        // Only count events that are admin-revealed (reveal_locked=0)
        // For Pageant: must also be fully scored
        $finalizedPageantIds = getPageantFinalizedEventIds();

        $allPageantIds = array_column(
            db()->all("SELECT event_id FROM events WHERE category='Pageant'"),
            'event_id'
        );
        // Pageant: must be BOTH finalized AND revealed
        $revealedPageant = array_column(
            db()->all("SELECT event_id FROM events WHERE category='Pageant' AND reveal_locked=0"),
            'event_id'
        );
        $finalizedPageantIds  = array_values(array_intersect($finalizedPageantIds, $revealedPageant));
        $unfinishedPageantIds = array_values(array_diff($allPageantIds, $finalizedPageantIds));

        // Sports & Socio: exclude any events where reveal_locked=1
        $lockedNonPageant = array_column(
            db()->all("SELECT event_id FROM events WHERE category != 'Pageant' AND reveal_locked=1"),
            'event_id'
        );

        // socioWhereC filters for Socio-Cultural + finalized Pageant only
        // Must repeat 4× because used in 4 CASE WHEN expressions
        $cacheParams = $unfinishedPageantIds
            ? array_merge(
                $unfinishedPageantIds,  // socio_points
                $unfinishedPageantIds,  // socio_gold
                $unfinishedPageantIds,  // socio_silver
                $unfinishedPageantIds   // socio_bronze
              )
            : [];

        // Build exclusion list: unfinished/locked pageant + locked non-pageant
        $excludedEids = array_unique(array_merge($unfinishedPageantIds, $lockedNonPageant));

        // Sports exclusion filter
        $sportLockedIds = array_values(array_filter($lockedNonPageant, function($id) {
            static $sportsIds = null;
            if ($sportsIds === null) {
                $sportsIds = array_column(db()->all("SELECT event_id FROM events WHERE category='Sports'"), 'event_id');
            }
            return in_array($id, $sportsIds);
        }));

        if ($unfinishedPageantIds || $lockedNonPageant) {
            $allExcluded = array_unique(array_merge($unfinishedPageantIds, $lockedNonPageant));
            $ph2 = implode(',', array_fill(0, count($allExcluded), '?'));
            $socioWhereC = "(ecat = 'Socio-Cultural' OR ecat = 'Pageant') AND eid NOT IN ($ph2)";
        } else {
            $socioWhereC = "ecat IN ('Socio-Cultural','Pageant')";
        }

        db()->run("
            INSERT INTO leaderboard_cache (
                team_id,
                sports_points, sports_gold, sports_silver, sports_bronze,
                socio_points,  socio_gold,  socio_silver,  socio_bronze,
                total_points,  gold_medals, silver_medals, bronze_medals
            )
            SELECT
                t.team_id,
                -- Sports: category='Sports' (covers both team & individual sports)
                COALESCE(SUM(CASE WHEN ecat = 'Sports' THEN pts ELSE 0 END), 0),
                COALESCE(SUM(CASE WHEN ecat = 'Sports' AND rnk=1 THEN 1 ELSE 0 END), 0),
                COALESCE(SUM(CASE WHEN ecat = 'Sports' AND rnk=2 THEN 1 ELSE 0 END), 0),
                COALESCE(SUM(CASE WHEN ecat = 'Sports' AND rnk=3 THEN 1 ELSE 0 END), 0),
                -- Socio: Socio-Cultural + finalized Pageant
                COALESCE(SUM(CASE WHEN ($socioWhereC) THEN pts ELSE 0 END), 0),
                COALESCE(SUM(CASE WHEN ($socioWhereC) AND rnk=1 THEN 1 ELSE 0 END), 0),
                COALESCE(SUM(CASE WHEN ($socioWhereC) AND rnk=2 THEN 1 ELSE 0 END), 0),
                COALESCE(SUM(CASE WHEN ($socioWhereC) AND rnk=3 THEN 1 ELSE 0 END), 0),
                -- Overall totals
                COALESCE(SUM(pts), 0),
                COALESCE(SUM(CASE WHEN rnk=1 THEN 1 ELSE 0 END), 0),
                COALESCE(SUM(CASE WHEN rnk=2 THEN 1 ELSE 0 END), 0),
                COALESCE(SUM(CASE WHEN rnk=3 THEN 1 ELSE 0 END), 0)
            FROM teams t
            LEFT JOIN (
                -- Team/dept-based scores
                SELECT s.team_id AS tid, e.category AS ecat, e.event_id AS eid,
                       s.points_awarded AS pts, s.rank_place AS rnk
                FROM scores s JOIN events e ON s.event_id = e.event_id
                WHERE s.participant_type = 'team'

                UNION ALL

                -- Student-based scores resolved to their dept/college
                SELECT st.team_id AS tid, e.category AS ecat, e.event_id AS eid,
                       s.points_awarded AS pts, s.rank_place AS rnk
                FROM scores s
                JOIN events e ON s.event_id = e.event_id
                JOIN students st ON s.student_id = st.student_id
                WHERE s.participant_type = 'student'
            ) sc ON t.team_id = sc.tid
            GROUP BY t.team_id
        ", $cacheParams);

        // ── Rank sports (medal-based or points-based per setting) ──
        $sportsRankOrder = (defined('SPORTS_RANKING_MODE') && SPORTS_RANKING_MODE === 'points')
            ? 'sports_points DESC, sports_gold DESC, sports_silver DESC, sports_bronze DESC'
            : 'sports_gold DESC, sports_silver DESC, sports_bronze DESC, sports_points DESC';
        $rows = db()->all("SELECT team_id FROM leaderboard_cache ORDER BY $sportsRankOrder");
        foreach ($rows as $i => $r)
            db()->run("UPDATE leaderboard_cache SET sports_rank=? WHERE team_id=?", [$i+1, $r['team_id']]);

        // ── Rank socio (points-based or medal-based per setting) ──
        $socioRankOrder = (defined('SOCIO_RANKING_MODE') && SOCIO_RANKING_MODE === 'medal')
            ? 'socio_gold DESC, socio_silver DESC, socio_bronze DESC, socio_points DESC'
            : 'socio_points DESC, socio_gold DESC, socio_silver DESC, socio_bronze DESC';
        $rows = db()->all("SELECT team_id FROM leaderboard_cache ORDER BY $socioRankOrder");
        foreach ($rows as $i => $r)
            db()->run("UPDATE leaderboard_cache SET socio_rank=? WHERE team_id=?", [$i+1, $r['team_id']]);

        // ── Step 3: Overall rank (follows sports mode for intrams/sports_pageant, else points) ──
        $overallRankOrder = (defined('SPORTS_RANKING_MODE') && SPORTS_RANKING_MODE === 'medal')
            ? 'gold_medals DESC, silver_medals DESC, bronze_medals DESC, total_points DESC'
            : 'total_points DESC, gold_medals DESC, silver_medals DESC, bronze_medals DESC';
        $rows = db()->all("SELECT team_id FROM leaderboard_cache ORDER BY $overallRankOrder");
        foreach ($rows as $i => $r)
            db()->run("UPDATE leaderboard_cache SET current_rank=? WHERE team_id=?", [$i+1, $r['team_id']]);

    } catch (Exception $e) {
        error_log('updateLeaderboard error: '.$e->getMessage());
    }
}

/**
 * Archive results for a given year. Call this before resetting for a new Intrams year.
 * Copies all scored events into results_archive with intrams_year label.
 */
function archiveResultsForYear(int $year): int {
    $count = 0;
    $scored = db()->all("
        SELECT s.event_id, s.team_id, s.student_id, s.rank_place, s.points_awarded,
               e.event_name, e.category,
               t.team_name,
               st.full_name AS student_name
        FROM scores s
        JOIN events e ON s.event_id = e.event_id
        LEFT JOIN teams t ON s.team_id = t.team_id
        LEFT JOIN students st ON s.student_id = st.student_id
        WHERE s.rank_place IS NOT NULL AND s.rank_place > 0
        ORDER BY e.category, s.rank_place
    ");
    foreach ($scored as $row) {
        try {
            db()->ins("INSERT INTO results_archive
                (intrams_year,event_id,event_name,category,team_id,team_name,student_id,student_name,rank_place,points_awarded)
                VALUES (?,?,?,?,?,?,?,?,?,?)",
                [$year, $row['event_id'], $row['event_name'], $row['category'],
                 $row['team_id'], $row['team_name'] ?? '',
                 $row['student_id'], $row['student_name'],
                 $row['rank_place'], $row['points_awarded']]);
            $count++;
        } catch (Exception $e) {}
    }
    return $count;
}

/** Upsert a score. Supports dept_slot for multiple participants per dept. */
function upsertScore(array $data): int {
    $data['rank_place']     = (int)($data['rank_place']     ?? 1);
    $data['points_awarded'] = (int)($data['points_awarded'] ?? 0);
    $data['raw_score']      = (float)($data['raw_score']    ?? 0);
    $data['dept_slot']      = (int)($data['dept_slot']      ?? 1);
    if ($data['rank_place'] < 1) $data['rank_place'] = 1;

    $existing = null;
    if (!empty($data['student_id'])) {
        $existing = db()->one("SELECT score_id FROM scores WHERE event_id=? AND student_id=?",
            [$data['event_id'], $data['student_id']]);
    } elseif (!empty($data['team_id'])) {
        $existing = db()->one("SELECT score_id FROM scores WHERE event_id=? AND team_id=? AND dept_slot=?",
            [$data['event_id'], $data['team_id'], $data['dept_slot']]);
    }
    if ($existing) {
        db()->run("UPDATE scores SET raw_score=?,opponent_id=?,opponent_score=?,rank_place=?,points_awarded=?,remarks=?,recorded_by=?,updated_at=NOW() WHERE score_id=?",
            [$data['raw_score'], $data['opponent_id']??null, $data['opponent_score']??null,
             $data['rank_place'], $data['points_awarded'], $data['remarks'], $data['recorded_by'],
             $existing['score_id']]);
        return (int)$existing['score_id'];
    } else {
        return (int)db()->ins(
            "INSERT INTO scores (event_id,team_id,student_id,dept_slot,participant_type,raw_score,opponent_id,opponent_score,rank_place,points_awarded,remarks,recorded_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
            [$data['event_id'], $data['team_id']??null, $data['student_id']??null,
             $data['dept_slot'], $data['participant_type'], $data['raw_score'],
             $data['opponent_id']??null, $data['opponent_score']??null,
             $data['rank_place'], $data['points_awarded'], $data['remarks'], $data['recorded_by']]
        );
    }
}

/** Return HTML for team logo (photo or colored initial) */
function teamLogo(array $team, int $size=40, string $extra='', bool $round=false): string {
    $c   = htmlspecialchars($team['team_color'] ?? '#16a34a');
    $n   = htmlspecialchars($team['team_name']  ?? '?');
    $r   = $round ? '50%' : '10px';
    $fs  = max(10, (int)($size * 0.38));
    $init= strtoupper(mb_substr($team['team_name'] ?? '?', 0, 1));
    if (!empty($team['logo_path']) && file_exists(UPLOAD_DIR.$team['logo_path'])) {
        $url = UPLOAD_URL . htmlspecialchars($team['logo_path']);
        return "<img src='$url' alt='$n' style='width:{$size}px;height:{$size}px;border-radius:$r;object-fit:cover;border:2px solid {$c}55;flex-shrink:0;$extra'>";
    }
    return "<div style='width:{$size}px;height:{$size}px;border-radius:$r;background:{$c}22;border:2px solid {$c}55;display:flex;align-items:center;justify-content:center;font-size:{$fs}px;font-weight:900;color:{$c};flex-shrink:0;$extra'>$init</div>";
}

/** Category badge HTML */
function catBadge(string $cat): string {
    $map = unserialize(CAT_COLORS);
    $s   = $map[$cat] ?? ['bg'=>'#f3f4f6','text'=>'#374151','border'=>'#d1d5db','label'=>$cat];
    $lbl = htmlspecialchars($s['label']);
    return "<span style='background:{$s['bg']};color:{$s['text']};border:1px solid {$s['border']};padding:2px 10px;border-radius:20px;font-size:11px;font-weight:700;white-space:nowrap;'>$lbl</span>";
}

/** Get points map for a specific event. Falls back to global POINTS_MAP. */
function getEventPoints(int $eventId): array {
    $rows = db()->all("SELECT rank_place, points FROM event_points WHERE event_id=? ORDER BY rank_place ASC", [$eventId]);
    if ($rows) {
        $map = [];
        foreach ($rows as $r) $map[(int)$r['rank_place']] = (int)$r['points'];
        return $map;
    }
    return unserialize(POINTS_MAP);
}

/** Save custom points for an event */
function saveEventPoints(int $eventId, array $pointsData): void {
    db()->run("DELETE FROM event_points WHERE event_id=?", [$eventId]);
    foreach ($pointsData as $rank => $pts) {
        $rank = (int)$rank; $pts = (int)$pts;
        if ($rank < 1 || $pts < 0) continue;
        try { db()->ins("INSERT INTO event_points(event_id,rank_place,points) VALUES(?,?,?)", [$eventId,$rank,$pts]); }
        catch (Exception $e) {}
    }
}

/**
 * Returns event_ids of Pageant events where ALL judges have fully scored
 * ALL participants. Only these are safe to show in standings.
 */
function getPageantFinalizedEventIds(): array {
    $pageantEvents = db()->all("SELECT event_id, status FROM events WHERE category='Pageant'");
    if (!$pageantEvents) return [];

    $finalized = [];
    foreach ($pageantEvents as $ev) {
        $eid = (int)$ev['event_id'];

        // ── Fast path: admin marked as Done ─────────────────────────────────
        if (($ev['status'] ?? '') === 'Done') {
            $finalized[] = $eid;
            continue;
        }

        // ── Smart check: has any prelim scoring happened? ────────────────────
        $criteria = db()->all("SELECT criteria_id, phase_type FROM pageant_criteria WHERE event_id=?", [$eid]);
        if (!$criteria) continue;

        $prelimCriteriaIds = array_column(array_filter($criteria, fn($c) => $c['phase_type'] === 'prelim'), 'criteria_id');
        $finalCriteriaIds  = array_column(array_filter($criteria, fn($c) => $c['phase_type'] === 'final'),  'criteria_id');

        // Need at least prelim criteria defined
        if (!$prelimCriteriaIds) continue;

        $regs = db()->all("SELECT student_id, team_id FROM event_registrations WHERE event_id=?", [$eid]);
        if (!$regs) continue;

        // Get judges assigned to this event (or all pageant judges as fallback)
        $judges = db()->all(
            "SELECT DISTINCT u.user_id FROM users u
             INNER JOIN judge_events je ON je.judge_id = u.user_id AND je.event_id = ?
             WHERE u.role = 'pageant_judge'", [$eid]
        );
        if (!$judges) {
            $judges = db()->all("SELECT user_id FROM users WHERE role = 'pageant_judge'");
        }
        if (!$judges) continue;

        // ── Prelim check: every judge scored every contestant on every prelim criteria ──
        $prelimDone = true;
        $totalPrelim = count($prelimCriteriaIds);
        foreach ($judges as $j) {
            $jid = (int)$j['user_id'];
            foreach ($regs as $reg) {
                $tid = $reg['team_id']    ? (int)$reg['team_id']    : null;
                $sid = $reg['student_id'] ? (int)$reg['student_id'] : null;
                if ($tid) {
                    $scored = (int)db()->one(
                        "SELECT COUNT(DISTINCT criteria_id) c FROM pageant_scores
                         WHERE event_id=? AND judge_id=? AND team_id=? AND phase_type='prelim'",
                        [$eid, $jid, $tid])['c'];
                } else {
                    $scored = (int)db()->one(
                        "SELECT COUNT(DISTINCT criteria_id) c FROM pageant_scores
                         WHERE event_id=? AND judge_id=? AND student_id=? AND phase_type='prelim'",
                        [$eid, $jid, $sid])['c'];
                }
                if ($scored < $totalPrelim) { $prelimDone = false; break 2; }
            }
        }
        if (!$prelimDone) continue;

        // ── Final check: only if final criteria exist ────────────────────────
        if ($finalCriteriaIds) {
            $top5 = db()->all("SELECT student_id, team_id FROM pageant_top5 WHERE event_id=?", [$eid]);
            // If final criteria exist but no top5 promoted yet → not done
            if (!$top5) continue;

            $finalDone = true;
            $totalFinal = count($finalCriteriaIds);
            foreach ($judges as $j) {
                $jid = (int)$j['user_id'];
                foreach ($top5 as $finalist) {
                    $tid = $finalist['team_id']    ? (int)$finalist['team_id']    : null;
                    $sid = $finalist['student_id'] ? (int)$finalist['student_id'] : null;
                    if ($tid) {
                        $scored = (int)db()->one(
                            "SELECT COUNT(DISTINCT criteria_id) c FROM pageant_scores
                             WHERE event_id=? AND judge_id=? AND team_id=? AND phase_type='final'",
                            [$eid, $jid, $tid])['c'];
                    } else {
                        $scored = (int)db()->one(
                            "SELECT COUNT(DISTINCT criteria_id) c FROM pageant_scores
                             WHERE event_id=? AND judge_id=? AND student_id=? AND phase_type='final'",
                            [$eid, $jid, $sid])['c'];
                    }
                    if ($scored < $totalFinal) { $finalDone = false; break 2; }
                }
            }
            if (!$finalDone) continue;
        }

        $finalized[] = $eid;
    }

    return $finalized;
}

/** Get teams with standings (sports or socio) */
function getTeamStandings(string $type = 'sports'): array {
    $cols      = db()->all("SHOW COLUMNS FROM leaderboard_cache");
    $hasSports = in_array('sports_points', array_column($cols, 'Field'));

    // Determine ORDER BY based on ranking mode settings from config/DB
    $sportsOrder = (defined('SPORTS_RANKING_MODE') && SPORTS_RANKING_MODE === 'points')
        ? 'tp DESC, gm DESC, sm DESC, bm DESC'
        : 'gm DESC, sm DESC, bm DESC, tp DESC';   // medal-based (default for sports)
    $socioOrder  = (defined('SOCIO_RANKING_MODE') && SOCIO_RANKING_MODE === 'medal')
        ? 'gm DESC, sm DESC, bm DESC, tp DESC'
        : 'tp DESC, gm DESC, sm DESC, bm DESC';   // points-based (default for socio)

    if ($hasSports) {
        if ($type === 'sports') {
            return db()->all("
                SELECT t.*,
                    COALESCE(lc.sports_points,0) tp,
                    COALESCE(lc.sports_gold,0)   gm,
                    COALESCE(lc.sports_silver,0) sm,
                    COALESCE(lc.sports_bronze,0) bm
                FROM teams t
                LEFT JOIN leaderboard_cache lc ON t.team_id = lc.team_id
                ORDER BY $sportsOrder
            ");
        } else {
            // Socio tab: Socio-Cultural + finalized Pageant
            $finalizedIds = getPageantFinalizedEventIds();
            $allPageantIds = array_column(
                db()->all("SELECT event_id FROM events WHERE category='Pageant'"),
                'event_id'
            );
            $unfinishedIds = array_values(array_diff($allPageantIds, $finalizedIds));

            if ($unfinishedIds) {
                $placeholders = implode(',', array_fill(0, count($unfinishedIds), '?'));
                $eventFilter  = "(e2.category = 'Socio-Cultural' OR (e2.category='Pageant' AND e2.event_id NOT IN ($placeholders))) AND COALESCE(e2.reveal_locked,0)=0";
                $params = $unfinishedIds;
            } else {
                $eventFilter = "e2.category IN ('Socio-Cultural','Pageant') AND COALESCE(e2.reveal_locked,0)=0";
                $params = [];
            }

            return db()->all("
                SELECT t.team_id, t.team_name, t.team_color, t.logo_path,
                       t.coach_name, t.created_at,
                    COALESCE(SUM(s.pts), 0)                          AS tp,
                    COALESCE(SUM(CASE WHEN s.rnk=1 THEN 1 END), 0)  AS gm,
                    COALESCE(SUM(CASE WHEN s.rnk=2 THEN 1 END), 0)  AS sm,
                    COALESCE(SUM(CASE WHEN s.rnk=3 THEN 1 END), 0)  AS bm
                FROM teams t
                LEFT JOIN (
                    SELECT s2.team_id AS tid, s2.points_awarded AS pts, s2.rank_place AS rnk
                    FROM scores s2
                    JOIN events e2 ON s2.event_id = e2.event_id
                    WHERE s2.participant_type = 'team'
                      AND ($eventFilter)

                    UNION ALL

                    SELECT st.team_id AS tid, s2.points_awarded AS pts, s2.rank_place AS rnk
                    FROM scores s2
                    JOIN events e2 ON s2.event_id = e2.event_id
                    JOIN students st ON s2.student_id = st.student_id
                    WHERE s2.participant_type = 'student'
                      AND ($eventFilter)
                ) s ON t.team_id = s.tid
                GROUP BY t.team_id, t.team_name, t.team_color, t.logo_path,
                         t.coach_name, t.created_at
                ORDER BY $socioOrder
            ", array_merge($params, $params));
        }
    } else {
        // Legacy schema (no sports_points column) — use unified ranking mode
        $legacyOrder = (defined('SPORTS_RANKING_MODE') && SPORTS_RANKING_MODE === 'points')
            ? 'tp DESC, gm DESC, sm DESC, bm DESC'
            : 'gm DESC, sm DESC, bm DESC, tp DESC';
        return db()->all("
            SELECT t.*,
                COALESCE(lc.total_points,0)  tp,
                COALESCE(lc.gold_medals,0)   gm,
                COALESCE(lc.silver_medals,0) sm,
                COALESCE(lc.bronze_medals,0) bm
            FROM teams t
            LEFT JOIN leaderboard_cache lc ON t.team_id = lc.team_id
            ORDER BY $legacyOrder
        ");
    }
}
<?php
require_once 'includes/auth.php'; startSession();

// Roles:
// superadmin  — can manage criteria, promote top5, view scores — CANNOT score
// pageant_judge — can ONLY score their assigned event — CANNOT manage criteria
// others/public — viewer only
$canEdit      = isLoggedIn() && (isSuperAdmin() || isPageantJudge());
$isViewer     = !isLoggedIn() || (!isSuperAdmin() && !isPageantJudge());
$isJudgeOnly  = isLoggedIn() && isPageantJudge() && !isSuperAdmin();
$isAdminOnly  = isLoggedIn() && isSuperAdmin();

// Block scoring POST from non-judges
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canEdit) {
    header('Location: ' . BASE_URL . '/pageant.php'); exit;
}

// ─── POST handlers ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    $a = $_POST['action'] ?? '';
    // For AJAX actions, buffer output so any PHP notices/warnings don't corrupt JSON
    $isAjaxAction = in_array($a, ['save_scores', 'promote_top5']);
    if ($isAjaxAction) {
        ob_start();
        error_reporting(0); // suppress notices/warnings that break JSON
    }

    // ── Save Finals Top-N setting (superadmin only)
    if ($a === 'save_finals_top_n' && isSuperAdmin()) {
        $n        = (int)($_POST['finals_top_n'] ?? 5);
        $eid_topn = (int)($_POST['event_id'] ?? 0);
        if($n < 3) $n = 3;
        if($n > 8) $n = 8;
        db()->run(
            "INSERT INTO system_settings(setting_key,setting_value) VALUES('pageant_finals_top_n',?)
             ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",
            [$n]
        );
        header('Location: pageant.php?eid='.$eid_topn.'&ok=topn'); exit;
    }

    // Save criteria for a pageant event (superadmin only)
    // Now accepts phase_type per criteria set
    if ($a === 'save_criteria' && isSuperAdmin()) {
        $eid       = (int)($_POST['event_id'] ?? 0);
        $names     = $_POST['crit_name']   ?? [];
        $wts       = $_POST['crit_weight'] ?? [];
        $maxs      = $_POST['crit_max']    ?? [];
        $ptypes    = $_POST['crit_phase']  ?? [];  // 'prelim' or 'final' per row
        if ($eid) {
            // Delete only the phase being saved so the other phase is preserved
            $phaseBeingSaved = in_array($_POST['phase_being_saved'] ?? '', ['prelim','final'])
                               ? $_POST['phase_being_saved'] : null;
            if ($phaseBeingSaved) {
                db()->run("DELETE FROM pageant_criteria WHERE event_id=? AND phase_type=?", [$eid, $phaseBeingSaved]);
            } else {
                db()->run("DELETE FROM pageant_criteria WHERE event_id=?", [$eid]);
            }
            foreach ($names as $i => $name) {
                $name  = trim($name);
                if (!$name) continue;
                $wt    = max(0, (float)($wts[$i] ?? 0));
                $max   = max(1, (float)($maxs[$i] ?? 100));
                $ptype = in_array($ptypes[$i] ?? '', ['prelim','final']) ? $ptypes[$i] : 'prelim';
                db()->ins(
                    "INSERT INTO pageant_criteria(event_id,phase_type,criteria_name,weight_pct,max_score,sort_order) VALUES(?,?,?,?,?,?)",
                    [$eid, $ptype, $name, $wt, $max, $i]
                );
            }
        }
        header('Location: pageant.php?eid='.$eid.'&ok=criteria'); exit;
    }

    // ── Promote Top-5 per gender from prelim cumulative scores (superadmin only)
    if ($a === 'promote_top5' && isSuperAdmin()) {
        $eid = (int)($_POST['event_id'] ?? 0);
        try {
            if ($eid) promoteTop5($eid);
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode(['ok'=>true,'msg'=>'Top 5 promoted']); exit;
        } catch (Exception $e) {
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/json');
            $msg = $e->getMessage();
            if (strpos($msg, 'pageant_top5') !== false || strpos($msg, "doesn't exist") !== false) {
                $msg = 'Database tables missing. Please run database.sql in phpMyAdmin first, then refresh this page.';
            }
            echo json_encode(['ok'=>false,'msg'=>$msg]); exit;
        }
    }

    // ── Unforce Top 5 — clears pageant_top5 so prelim can be re-scored / re-calculated
    if ($a === 'unforce_top5' && isSuperAdmin()) {
        $eid = (int)($_POST['event_id'] ?? 0);
        try {
            if ($eid) {
                // Remove Top 5 and Top 3 promotions
                db()->run("DELETE FROM pageant_top5 WHERE event_id=?", [$eid]);
                try { db()->run("DELETE FROM pageant_top3 WHERE event_id=?", [$eid]); } catch (Exception $e2) {}
                // Reset any Pageant-Final scores back to Pageant-Prelim and clear final pageant_scores
                db()->run(
                    "UPDATE scores SET remarks='Pageant-Prelim', points_awarded=0 WHERE event_id=? AND remarks='Pageant-Final'",
                    [$eid]
                );
                db()->run("DELETE FROM pageant_scores WHERE event_id=? AND phase_type='final'", [$eid]);
                // Re-run prelim compute so rank_place is fresh
                computePageantPrelim($eid);
            }
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode(['ok'=>true,'msg'=>'Top 5 unforced — prelim reset, finals scores cleared']); exit;
        } catch (Exception $e) {
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); exit;
        }
    }

    // ── Save judge scores for contestants
    if ($a === 'save_scores') {
        $eid       = (int)($_POST['event_id']  ?? 0);
        $judgeId   = (int)($_POST['judge_id']  ?? 0);
        $ptype     = $_POST['participant_type'] ?? 'student';
        $phaseType = in_array($_POST['phase_type'] ?? '', ['prelim','final']) ? $_POST['phase_type'] : 'prelim';
        $scores    = $_POST['scores'] ?? [];

        // Superadmin cannot score — only assigned pageant_judges can
        if (!isPageantJudge() || isSuperAdmin()) {
            header('Content-Type: application/json');
            echo json_encode(['ok'=>false,'msg'=>'Only assigned judges can submit scores.']); exit;
        }
        // Judge can only score their own assigned event
        // If no assignments exist in judge_events, allow all pageant_judges (open mode)
        $assignedEvents = db()->all(
            "SELECT event_id FROM judge_events WHERE judge_id=?", [$judgeId]
        );
        if (!empty($assignedEvents)) {
            $assignedEids = array_map('intval', array_column($assignedEvents, 'event_id'));
            if (!in_array($eid, $assignedEids)) {
                header('Content-Type: application/json');
                echo json_encode(['ok'=>false,'msg'=>'You are not assigned to judge this event.']); exit;
            }
        }
        // If assignedEvents is empty = open mode (no assignments configured yet) → allow

        if (empty($scores)) {
            header('Content-Type: application/json');
            echo json_encode(['ok'=>false,'msg'=>'No scores submitted. Please enter at least one score.']); exit;
        }

        // Pre-load all registrations for this event so we can verify pid and resolve correct tid/sid
        $regMap = [];
        $regRows = db()->all(
            "SELECT student_id, team_id, participant_type FROM event_registrations WHERE event_id=?",
            [$eid]
        );
        foreach ($regRows as $rr) {
            // Use participant_type to determine the correct pid — NOT just team_id presence.
            // A student-type registration can have team_id set (college affiliation),
            // but the real identifier for scoring is student_id.
            if ($rr['participant_type'] === 'team' && !empty($rr['team_id'])) {
                $rpid = (int)$rr['team_id'];
            } else {
                $rpid = (int)$rr['student_id'];
            }
            $regMap[$rpid] = $rr;
        }

        try {
        foreach ($scores as $critId => $participants) {
            $critId = (int)$critId;
            foreach ($participants as $pid => $rawVal) {
                $pid = (int)$pid;
                // Skip empty inputs — empty string = judge didn't score this criteria yet
                // (float)"" = 0.0 which would falsely mark criteria as scored
                if ($rawVal === '' || $rawVal === null) continue;
                $raw = (float)$rawVal;
                if (!$pid || !$critId) continue;

                // BUG FIX: Use participant_type to resolve tid/sid — mirrors getPid() exactly.
                // Old code set both $tid and $sid for any registration that has both columns,
                // which caused student-type contestants to be keyed by team_id (college),
                // making all students from the same college share scores.
                if (isset($regMap[$pid])) {
                    $reg_row = $regMap[$pid];
                    if (($reg_row['participant_type'] ?? '') === 'team' && !empty($reg_row['team_id'])) {
                        $tid = (int)$reg_row['team_id'];
                        $sid = null;
                    } else {
                        $tid = null;
                        $sid = !empty($reg_row['student_id']) ? (int)$reg_row['student_id'] : null;
                    }
                } else {
                    // Fallback to POST ptype if not found in regMap
                    $tid = $ptype === 'team'    ? $pid : null;
                    $sid = $ptype === 'student' ? $pid : null;
                }

                if ($tid) {
                    $ex = db()->one(
                        "SELECT ps_id FROM pageant_scores WHERE event_id=? AND criteria_id=? AND team_id=? AND judge_id=? AND phase_type=?",
                        [$eid, $critId, $tid, $judgeId, $phaseType]
                    );
                } else {
                    $ex = db()->one(
                        "SELECT ps_id FROM pageant_scores WHERE event_id=? AND criteria_id=? AND student_id=? AND judge_id=? AND phase_type=?",
                        [$eid, $critId, $sid, $judgeId, $phaseType]
                    );
                }
                if ($ex) {
                    db()->run("UPDATE pageant_scores SET raw_score=?, recorded_at=NOW() WHERE ps_id=?", [$raw, $ex['ps_id']]);
                } else {
                    db()->ins(
                        "INSERT INTO pageant_scores(event_id,phase_type,criteria_id,team_id,student_id,judge_id,raw_score) VALUES(?,?,?,?,?,?,?)",
                        [$eid, $phaseType, $critId, $tid, $sid, $judgeId, $raw]
                    );
                }
            }
        }
        // Recompute the appropriate phase
        if ($phaseType === 'final') {
            computePageantFinals($eid);
        } else {
            computePageantPrelim($eid);
        }
        // ── Auto-promote Top 5 if ALL judges have scored ALL prelim contestants
        // ── Auto-promote Top 3 if ALL judges have scored ALL final contestants
        $autoPromoted = false;
        $autoTop3     = false;
        if ($phaseType === 'prelim') {
            $autoPromoted = checkAndAutoPromoteTop5($eid);
        } elseif ($phaseType === 'final') {
            $autoTop3 = checkAndAutoPromoteTop3($eid);
        }
        while (ob_get_level() > 0) ob_end_clean(); // discard any buffered warnings
        header('Content-Type: application/json');
        echo json_encode(['ok'=>true,'msg'=>'Scores saved','phase'=>$phaseType,'auto_promoted'=>$autoPromoted,'auto_top3'=>$autoTop3]); exit;
        } catch (Exception $e) {
            while (ob_get_level() > 0) ob_end_clean(); // discard any buffered output/warnings
            header('Content-Type: application/json');
            $msg = $e->getMessage();
            if (strpos($msg, 'phase_type') !== false || strpos($msg, "doesn't exist") !== false || strpos($msg, 'pageant_top5') !== false) {
                $msg = 'Database tables missing. Please run database.sql in phpMyAdmin first, then refresh this page.';
            }
            echo json_encode(['ok'=>false,'msg'=>$msg]); exit;
        }
    }
}

// ─── Helper: resolve correct participant ID based on participant_type ─────────
// A student-type registration may have team_id set (college affiliation),
// but the real scoring key is student_id. Always use participant_type, not team_id presence.
function getPid(array $reg): int {
    if (($reg['participant_type'] ?? '') === 'team' && !empty($reg['team_id'])) {
        return (int)$reg['team_id'];
    }
    return (int)($reg['student_id'] ?? 0);
}

// ─── Helper: compute weighted score for one participant in one phase ──────────
function computeWeightedScore(int $eid, ?int $tid, ?int $sid, array $criteria, string $phaseType): float {
    $phaseCriteria = array_filter($criteria, fn($c) => $c['phase_type'] === $phaseType);
    if (!$phaseCriteria) return 0.0;

    $totalWeight = array_sum(array_column(array_values($phaseCriteria), 'weight_pct'));
    if ($totalWeight <= 0) return 0.0;

    $weightedTotal = 0.0;
    foreach ($phaseCriteria as $crit) {
        $cid = (int)$crit['criteria_id'];
        if ($tid) {
            $row = db()->one(
                "SELECT AVG(raw_score) AS avg FROM pageant_scores WHERE event_id=? AND criteria_id=? AND team_id=? AND phase_type=?",
                [$eid, $cid, $tid, $phaseType]
            );
        } else {
            $row = db()->one(
                "SELECT AVG(raw_score) AS avg FROM pageant_scores WHERE event_id=? AND criteria_id=? AND student_id=? AND phase_type=?",
                [$eid, $cid, $sid, $phaseType]
            );
        }
        $avg      = (float)($row['avg'] ?? 0);
        $maxScore = (float)$crit['max_score'];
        if ($maxScore > 0) {
            $weightedTotal += ($avg / $maxScore) * 100.0 * ((float)$crit['weight_pct'] / $totalWeight);
        }
    }
    return $weightedTotal;
}

// ─── Phase 1: Compute prelim scores for ALL participants ─────────────────────
// Stores a prelim_score per participant in the scores table (remarks='Pageant-Prelim')
// and ranks ALL participants per gender to show standings.
function computePageantPrelim(int $eid): void {
    $allCriteria = db()->all("SELECT * FROM pageant_criteria WHERE event_id=? ORDER BY sort_order", [$eid]);
    if (!$allCriteria) return;

    $hasPrelim = !empty(array_filter($allCriteria, fn($c) => $c['phase_type'] === 'prelim'));
    if (!$hasPrelim) return;

    $regs = db()->all("SELECT * FROM event_registrations WHERE event_id=?", [$eid]);
    if (!$regs) return;

    foreach ($regs as $reg) {
        $tid   = $reg['team_id']    ? (int)$reg['team_id']    : null;
        $sid   = $reg['student_id'] ? (int)$reg['student_id'] : null;
        $ptype = $reg['participant_type'];

        $score = round(computeWeightedScore($eid, $tid, $sid, $allCriteria, 'prelim'), 4);

        if ($tid) $ex = db()->one("SELECT score_id FROM scores WHERE event_id=? AND team_id=?",    [$eid, $tid]);
        else       $ex = db()->one("SELECT score_id FROM scores WHERE event_id=? AND student_id=?", [$eid, $sid]);

        if ($ex) {
            db()->run("UPDATE scores SET raw_score=?, remarks='Pageant-Prelim', updated_at=NOW() WHERE score_id=?", [$score, $ex['score_id']]);
        } else {
            // Use INSERT ... ON DUPLICATE KEY UPDATE to safely handle race conditions
            // and any existing unique key constraints (uk_stu_score, etc.)
            db()->run(
                "INSERT INTO scores(event_id,team_id,student_id,participant_type,raw_score,points_awarded,remarks)
                 VALUES(?,?,?,?,?,0,'Pageant-Prelim')
                 ON DUPLICATE KEY UPDATE raw_score=VALUES(raw_score), remarks='Pageant-Prelim', updated_at=NOW()",
                [$eid, $tid, $sid, $ptype, $score]
            );
        }
    }

    // Rank SEPARATELY per gender — rank_place only, for standings and Top 5 selection.
    // DEPT POINTS FIX: points_awarded stays 0 during prelim.
    // Dept points are only awarded after finals are complete (in computePageantFinals).
    foreach (['Female', 'Male', 'Other'] as $gender) {
        $genderRanked = db()->all("
            SELECT s.score_id, s.raw_score
            FROM scores s
            LEFT JOIN students st ON s.student_id = st.student_id
            WHERE s.event_id = ?
              AND COALESCE(st.gender, 'Female') = ?
            ORDER BY s.raw_score DESC
        ", [$eid, $gender]);
        foreach ($genderRanked as $i => $row) {
            $rank = $i + 1;
            // No dept points yet — only rank_place for Top 5 selection
            db()->run("UPDATE scores SET rank_place=?, points_awarded=0 WHERE score_id=?", [$rank, $row['score_id']]);
        }
    }
}

// ─── Auto-check: promote Top 5 if ALL prelim scoring complete ────────────────
function checkAndAutoPromoteTop5(int $eid): bool {
    $prelimCriteria = db()->all(
        "SELECT criteria_id FROM pageant_criteria WHERE event_id=? AND phase_type='prelim'",
        [$eid]
    );
    if (!$prelimCriteria) return false;

    // Only count pageant_judges assigned to this event via judge_events
    // If none assigned yet, fall back to ALL pageant_judges (so system still works)
    $judges = db()->all(
        "SELECT u.user_id FROM users u
         INNER JOIN judge_events je ON je.judge_id = u.user_id AND je.event_id = ?
         WHERE u.role = 'pageant_judge'",
        [$eid]
    );
    if (!$judges) {
        // Fallback: no assignments in judge_events → use all pageant_judges
        $judges = db()->all("SELECT user_id FROM users WHERE role = 'pageant_judge'");
    }
    if (!$judges) return false;

    $regs = db()->all(
        "SELECT student_id, team_id, participant_type FROM event_registrations WHERE event_id=?",
        [$eid]
    );
    if (!$regs) return false;

    // Check every judge × every contestant × every prelim criteria has a score
    foreach ($judges as $judge) {
        $jid = (int)$judge['user_id'];
        foreach ($regs as $reg) {
            // BUG 3 FIX: Use participant_type to resolve tid/sid — mirrors getPid() exactly.
            // Old code used $reg['team_id'] presence which is WRONG for student-type
            // contestants who have a college team_id — they are scored by student_id.
            if (($reg['participant_type'] ?? '') === 'team' && !empty($reg['team_id'])) {
                $tid = (int)$reg['team_id'];
                $sid = null;
            } else {
                $tid = null;
                $sid = !empty($reg['student_id']) ? (int)$reg['student_id'] : null;
            }
            foreach ($prelimCriteria as $crit) {
                $cid = (int)$crit['criteria_id'];
                if ($tid) {
                    $exists = db()->one(
                        "SELECT ps_id FROM pageant_scores WHERE event_id=? AND criteria_id=? AND team_id=? AND judge_id=? AND phase_type='prelim'",
                        [$eid, $cid, $tid, $jid]
                    );
                } else {
                    $exists = db()->one(
                        "SELECT ps_id FROM pageant_scores WHERE event_id=? AND criteria_id=? AND student_id=? AND judge_id=? AND phase_type='prelim'",
                        [$eid, $cid, $sid, $jid]
                    );
                }
                if (!$exists) return false; // not all scored yet
            }
        }
    }

    // All scored! Auto-promote Top 5
    try {
        promoteTop5($eid);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// ─── Promote Top 5 per gender from prelim scores ─────────────────────────────
// Uses pageant_scores (raw judge input) to compute weighted prelim scores on-the-fly,
// so it works regardless of whether the scores table has been pre-populated.
// Removed "raw_score > 0" filter — that was blocking auto-promote when scores
// existed but computePageantPrelim hadn't written aggregated rows yet.
function promoteTop5(int $eid): void {
    // PRELIM SCORE FIX: compute prelim_score fresh from pageant_scores (judge inputs)
    // via computeWeightedScore() — never trust scores.raw_score here because it may
    // still be 0 if computePageantPrelim() hasn't fully committed yet (race condition),
    // or if this is the very first save that triggered the auto-promote.
    $allCriteria = db()->all("SELECT * FROM pageant_criteria WHERE event_id=? ORDER BY sort_order", [$eid]);

    // Get all registrations with gender info
    $allRegs = db()->all("
        SELECT er.student_id, er.team_id, er.participant_type,
               COALESCE(st.gender, 'Female') AS gender
        FROM event_registrations er
        LEFT JOIN students st ON er.student_id = st.student_id
        WHERE er.event_id = ?
    ", [$eid]);

    // Compute fresh weighted prelim score per contestant
    $scoreMap = []; // gender -> [ [student_id, team_id, prelim_score], ... ]
    foreach ($allRegs as $reg) {
        if (($reg['participant_type'] ?? '') === 'team' && !empty($reg['team_id'])) {
            $tid = (int)$reg['team_id']; $sid = null;
        } else {
            $tid = null; $sid = !empty($reg['student_id']) ? (int)$reg['student_id'] : null;
        }
        if (!$tid && !$sid) continue;
        $prelimScore = round(computeWeightedScore($eid, $tid, $sid, $allCriteria, 'prelim'), 4);
        $gender = $reg['gender'];
        $scoreMap[$gender][] = ['student_id' => $sid, 'team_id' => $tid, 'prelim_score' => $prelimScore];
    }

    // Sort each gender by prelim_score DESC
    foreach ($scoreMap as $gender => &$list) {
        usort($list, fn($a, $b) => $b['prelim_score'] <=> $a['prelim_score']);
    }
    unset($list);

    // Now also run computePageantPrelim so scores table is up-to-date
    computePageantPrelim($eid);

    db()->run("DELETE FROM pageant_top5 WHERE event_id=?", [$eid]);

    foreach (['Female', 'Male', 'Other'] as $gender) {
        $topNRow  = db()->one("SELECT setting_value FROM system_settings WHERE setting_key='pageant_finals_top_n'");
        $topN     = (int)($topNRow['setting_value'] ?? 5);
        if($topN < 3 || $topN > 8) $topN = 5;
        $top5list = array_slice($scoreMap[$gender] ?? [], 0, $topN);
        foreach ($top5list as $rank => $entry) {
            db()->ins(
                "INSERT INTO pageant_top5(event_id,student_id,team_id,gender,prelim_score,rank_in_gender) VALUES(?,?,?,?,?,?)",
                [$eid, $entry['student_id'], $entry['team_id'], $gender, $entry['prelim_score'], $rank + 1]
            );
        }
    }
}

// ─── Auto-check: promote Top 3 if ALL final scoring is complete ──────────────
function checkAndAutoPromoteTop3(int $eid): bool {
    $finalCriteria = db()->all(
        "SELECT criteria_id FROM pageant_criteria WHERE event_id=? AND phase_type='final'",
        [$eid]
    );
    if (!$finalCriteria) return false;

    $top5 = db()->all("SELECT * FROM pageant_top5 WHERE event_id=?", [$eid]);
    if (!$top5) return false;

    $judges = db()->all(
        "SELECT u.user_id FROM users u
         INNER JOIN judge_events je ON je.judge_id = u.user_id AND je.event_id = ?
         WHERE u.role = 'pageant_judge'",
        [$eid]
    );
    if (!$judges) {
        $judges = db()->all("SELECT user_id FROM users WHERE role = 'pageant_judge'");
    }
    if (!$judges) return false;

    // Check every judge × every top-5 finalist × every final criteria has a score
    // AUTO-PROMOTE FIX: use participant_type to resolve tid/sid correctly
    foreach ($judges as $judge) {
        $jid = (int)$judge['user_id'];
        foreach ($top5 as $finalist) {
            // Use participant_type from pageant_top5 row if available;
            // fall back to: if team_id set AND student_id null → team type
            $isTeam = !empty($finalist['team_id']) && empty($finalist['student_id']);
            if ($isTeam) {
                $tid = (int)$finalist['team_id'];
                $sid = null;
            } else {
                $tid = null;
                $sid = !empty($finalist['student_id']) ? (int)$finalist['student_id'] : null;
            }
            foreach ($finalCriteria as $crit) {
                $cid = (int)$crit['criteria_id'];
                if ($tid) {
                    $exists = db()->one(
                        "SELECT ps_id FROM pageant_scores WHERE event_id=? AND criteria_id=? AND team_id=? AND judge_id=? AND phase_type='final'",
                        [$eid, $cid, $tid, $jid]
                    );
                } else {
                    $exists = db()->one(
                        "SELECT ps_id FROM pageant_scores WHERE event_id=? AND criteria_id=? AND student_id=? AND judge_id=? AND phase_type='final'",
                        [$eid, $cid, $sid, $jid]
                    );
                }
                if (!$exists) return false;
            }
        }
    }

    // All scored! Finalize top 3
    try {
        promoteTop3($eid);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// ─── Promote Top 3 winners from final scores ─────────────────────────────────
// Called after all judges have scored the Top-5 finalists.
// Writes top-3 winners per gender to pageant_top3 table.
function promoteTop3(int $eid): void {
    // Create pageant_top3 table if it doesn't exist yet
    db()->run("CREATE TABLE IF NOT EXISTS pageant_top3 (
        top3_id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT NOT NULL,
        student_id INT DEFAULT NULL,
        team_id INT DEFAULT NULL,
        gender VARCHAR(20) DEFAULT 'Female',
        final_score DECIMAL(10,4) DEFAULT 0,
        prelim_score DECIMAL(10,4) DEFAULT 0,
        rank_in_gender INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_top3_evt_stu (event_id, student_id),
        UNIQUE KEY uq_top3_evt_team (event_id, team_id)
    )");

    db()->run("DELETE FROM pageant_top3 WHERE event_id=?", [$eid]);

    foreach (['Female', 'Male', 'Other'] as $gender) {
        $rows = db()->all("
            SELECT s.score_id, s.raw_score, s.student_id, s.team_id,
                   p5.prelim_score
            FROM scores s
            INNER JOIN pageant_top5 p5 ON (
                (s.student_id IS NOT NULL AND s.student_id = p5.student_id)
                OR (s.team_id IS NOT NULL AND s.team_id = p5.team_id)
            )
            LEFT JOIN students st ON s.student_id = st.student_id
            WHERE s.event_id = ?
              AND p5.event_id = ?
              AND p5.gender = ?
              AND s.remarks = 'Pageant-Final'
            ORDER BY s.raw_score DESC
            LIMIT 3
        ", [$eid, $eid, $gender]);

        foreach ($rows as $rank => $row) {
            db()->ins(
                "INSERT INTO pageant_top3(event_id,student_id,team_id,gender,final_score,prelim_score,rank_in_gender) VALUES(?,?,?,?,?,?,?)",
                [$eid, $row['student_id'], $row['team_id'], $gender, $row['raw_score'], $row['prelim_score'], $rank + 1]
            );
        }
    }
}

// ─── Phase 2: Compute final scores for TOP-5 only ────────────────────────────
// Final scores are SEPARATE from prelim. Only top-5 per gender are scored here.
// The final scores determine Mr/Ms Intrams ranking (Top 3 are the winners).
// Non-top-5 keep their prelim scores and rankings for dept points purposes.
function computePageantFinals(int $eid): void {
    $allCriteria = db()->all("SELECT * FROM pageant_criteria WHERE event_id=? ORDER BY sort_order", [$eid]);
    $finalCriteria = array_filter($allCriteria, fn($c) => $c['phase_type'] === 'final');
    if (!$finalCriteria) return;

    $top5 = db()->all("SELECT * FROM pageant_top5 WHERE event_id=?", [$eid]);
    if (!$top5) return;

    foreach ($top5 as $finalist) {
        $tid   = $finalist['team_id']    ? (int)$finalist['team_id']    : null;
        $sid   = $finalist['student_id'] ? (int)$finalist['student_id'] : null;
        $ptype = $sid ? 'student' : 'team';

        $finalScore = round(computeWeightedScore($eid, $tid, $sid, $allCriteria, 'final'), 4);

        if ($tid) $ex = db()->one("SELECT score_id FROM scores WHERE event_id=? AND team_id=?",    [$eid, $tid]);
        else       $ex = db()->one("SELECT score_id FROM scores WHERE event_id=? AND student_id=?", [$eid, $sid]);

        if ($ex) {
            db()->run(
                "UPDATE scores SET raw_score=?, remarks='Pageant-Final', updated_at=NOW() WHERE score_id=?",
                [$finalScore, $ex['score_id']]
            );
        } else {
            // Use INSERT ... ON DUPLICATE KEY UPDATE to safely handle race conditions
            // and any existing unique key constraints (uk_stu_score, etc.)
            db()->run(
                "INSERT INTO scores(event_id,team_id,student_id,participant_type,raw_score,points_awarded,remarks)
                 VALUES(?,?,?,?,?,0,'Pageant-Final')
                 ON DUPLICATE KEY UPDATE raw_score=VALUES(raw_score), remarks='Pageant-Final', updated_at=NOW()",
                [$eid, $tid, $sid, $ptype, $finalScore]
            );
        }
    }

    // DEPT POINTS FIX: Award dept points to ALL contestants here (after finals complete).
    // Prelim sets points_awarded=0; this is the only place pts get written.
    // - Top-5 finalists: re-ranked 1-5 by finals score → ptMap[1..5]
    // - Non-finalists: ranked 6,7,8... by their prelim rank_place → ptMap[6+]
    $ptMap = getEventPoints($eid);
    foreach (['Female', 'Male', 'Other'] as $gender) {
        // Step 1: rank Top-5 finalists by their final score and assign dept pts
        $finalistRanked = db()->all("
            SELECT s.score_id, s.raw_score
            FROM scores s
            INNER JOIN pageant_top5 p5 ON (
                (s.student_id IS NOT NULL AND s.student_id = p5.student_id)
                OR (s.team_id IS NOT NULL AND s.team_id = p5.team_id)
            )
            WHERE s.event_id = ? AND p5.event_id = ? AND p5.gender = ?
            ORDER BY s.raw_score DESC
        ", [$eid, $eid, $gender]);
        foreach ($finalistRanked as $i => $row) {
            $rank = $i + 1;
            $pts  = $ptMap[$rank] ?? 0;
            db()->run("UPDATE scores SET rank_place=?, points_awarded=?, remarks='Pageant-Final' WHERE score_id=?",
                [$rank, $pts, $row['score_id']]);
        }

        // Step 2: assign dept pts to non-finalists continuing from rank 6+
        $nonFinalists = db()->all("
            SELECT s.score_id, s.rank_place
            FROM scores s
            LEFT JOIN students st ON s.student_id = st.student_id
            LEFT JOIN pageant_top5 p5 ON (
                (s.student_id IS NOT NULL AND s.student_id = p5.student_id AND p5.event_id = ?)
                OR (s.team_id IS NOT NULL AND s.team_id = p5.team_id AND p5.event_id = ?)
            )
            WHERE s.event_id = ?
              AND COALESCE(st.gender, 'Female') = ?
              AND p5.top5_id IS NULL
            ORDER BY s.rank_place ASC
        ", [$eid, $eid, $eid, $gender]);

        $nonFinalistRank = count($finalistRanked) + 1;
        foreach ($nonFinalists as $row) {
            $pts = $ptMap[$nonFinalistRank] ?? 0;
            db()->run(
                "UPDATE scores SET rank_place=?, points_awarded=? WHERE score_id=?",
                [$nonFinalistRank, $pts, $row['score_id']]
            );
            $nonFinalistRank++;
        }
    }

    // Auto-mark Done ONLY when every judge has scored every finalist on every final criteria
    $allFinalsDone = (function() use ($eid) {
        $finalCriteria = db()->all(
            "SELECT criteria_id FROM pageant_criteria WHERE event_id=? AND phase_type='final'",
            [$eid]
        );
        if (!$finalCriteria) return false;
        $top5 = db()->all("SELECT * FROM pageant_top5 WHERE event_id=?", [$eid]);
        if (!$top5) return false;
        $judges = db()->all(
            "SELECT u.user_id FROM users u
             INNER JOIN judge_events je ON je.judge_id=u.user_id AND je.event_id=?
             WHERE u.role='pageant_judge'", [$eid]
        );
        if (!$judges) {
            $judges = db()->all("SELECT user_id FROM users WHERE role='pageant_judge'");
        }
        if (!$judges) return false;
        foreach ($judges as $judge) {
            foreach ($top5 as $finalist) {
                $isTeam = !empty($finalist['team_id']) && empty($finalist['student_id']);
                $tid = $isTeam ? (int)$finalist['team_id'] : null;
                $sid = !$isTeam && !empty($finalist['student_id']) ? (int)$finalist['student_id'] : null;
                foreach ($finalCriteria as $crit) {
                    if ($tid) {
                        $exists = db()->one(
                            "SELECT ps_id FROM pageant_scores WHERE event_id=? AND criteria_id=? AND team_id=? AND judge_id=? AND phase_type='final'",
                            [$eid, $crit['criteria_id'], $tid, $judge['user_id']]
                        );
                    } else {
                        $exists = db()->one(
                            "SELECT ps_id FROM pageant_scores WHERE event_id=? AND criteria_id=? AND student_id=? AND judge_id=? AND phase_type='final'",
                            [$eid, $crit['criteria_id'], $sid, $judge['user_id']]
                        );
                    }
                    if (!$exists) return false;
                }
            }
        }
        return true;
    })();
    if ($allFinalsDone) {
        db()->run("UPDATE events SET status='Done', reveal_locked=0 WHERE event_id=?", [$eid]);
        updateLeaderboard();
    }
}

// ─── Read Finals Top-N setting ───────────────────────────────────────────────
$finalsTopNRow = db()->one("SELECT setting_value FROM system_settings WHERE setting_key='pageant_finals_top_n'");
$finalsTopN    = (int)($finalsTopNRow['setting_value'] ?? 5);
if($finalsTopN < 3 || $finalsTopN > 8) $finalsTopN = 5;

// ─── Fetch data ───────────────────────────────────────────────────────────────
$pageantEvents = db()->all("SELECT * FROM events WHERE category='Pageant' ORDER BY event_date ASC, event_name ASC");
$selectedEid   = (int)($_GET['eid'] ?? ($pageantEvents[0]['event_id'] ?? 0));
$selEvent      = $selectedEid ? db()->one("SELECT * FROM events WHERE event_id=?", [$selectedEid]) : null;

// ── Phase-split criteria
$allCriteria    = $selectedEid ? db()->all("SELECT * FROM pageant_criteria WHERE event_id=? ORDER BY sort_order", [$selectedEid]) : [];
$criteria       = $allCriteria; // keep $criteria for backward compat in HTML
$prelimCriteria = array_values(array_filter($allCriteria, fn($c) => $c['phase_type'] === 'prelim'));
$finalCriteria  = array_values(array_filter($allCriteria, fn($c) => $c['phase_type'] === 'final'));

// Pageant judges assigned to this event — if none assigned, show all pageant_judges
$judges = [];
if ($selectedEid) {
    $judges = db()->all("
        SELECT u.user_id, u.full_name
        FROM users u
        INNER JOIN judge_events je ON je.judge_id = u.user_id AND je.event_id = ?
        WHERE u.role = 'pageant_judge'
        ORDER BY u.full_name
    ", [$selectedEid]);
    // Fallback: if no assignments set yet, show all pageant_judges
    if (!$judges) {
        $judges = db()->all(
            "SELECT user_id, full_name FROM users WHERE role = 'pageant_judge' ORDER BY full_name"
        );
    }
}
$regs     = $selectedEid ? db()->all("
    SELECT er.*,
        CASE WHEN er.participant_type='student' THEN st.full_name  ELSE t.team_name  END AS pname,
        CASE WHEN er.participant_type='student' THEN tm.team_color ELSE t.team_color END AS pcolor,
        CASE WHEN er.participant_type='student' THEN tm.logo_path  ELSE t.logo_path  END AS plogo,
        st.photo_path AS contestant_photo,
        COALESCE(st.gender, 'Female') AS gender,
        tm.team_name AS college_name,
        st.candidate_no
    FROM event_registrations er
    LEFT JOIN teams    t  ON er.team_id=t.team_id
    LEFT JOIN students st ON er.student_id=st.student_id
    LEFT JOIN teams    tm ON st.team_id=tm.team_id
    WHERE er.event_id=?
    ORDER BY COALESCE(st.candidate_no, 9999) ASC, college_name ASC, pname ASC
", [$selectedEid]) : [];

// ── Top-5 finalists (indexed by pid)
$top5Rows = $selectedEid ? db()->all("SELECT * FROM pageant_top5 WHERE event_id=? ORDER BY gender, rank_in_gender", [$selectedEid]) : [];
$top5ByPid = [];
foreach ($top5Rows as $t5) {
    $pid = $t5['student_id'] ?? $t5['team_id'];
    $top5ByPid[$pid] = $t5;
}
$top5Promoted = !empty($top5Rows);

// ── Top-3 winners (indexed by pid) — from final scores
$top3Rows = [];
$top3ByPid = [];
$top3Promoted = false;
if ($selectedEid) {
    try {
        $top3Rows = db()->all("SELECT * FROM pageant_top3 WHERE event_id=? ORDER BY gender, rank_in_gender", [$selectedEid]);
        foreach ($top3Rows as $t3) {
            $pid = $t3['student_id'] ?? $t3['team_id'];
            $top3ByPid[$pid] = $t3;
        }
        $top3Promoted = !empty($top3Rows);
    } catch (Exception $e) {
        // pageant_top3 table may not exist yet — silently ignore
        $top3Rows = [];
        $top3ByPid = [];
        $top3Promoted = false;
    }
}

// ── Existing raw scores split by phase: [phase][criteria_id][pid][judge_id] = score
$rawScores      = ['prelim' => [], 'final' => []];
$rawScoresFlat  = []; // [criteria_id][pid][judge_id] — merged for backward compat
if ($selectedEid) {
    // BUG FIX: JOIN event_registrations to get participant_type so we resolve pid
    // the same way getPid() does. The old code used !empty(team_id) ? team_id : student_id
    // which is WRONG for student-type contestants who have a team_id as their college
    // affiliation — all students from the same college share the same team_id, so they
    // all appeared to have identical scores.
    $rows = db()->all("
        SELECT ps.*, er.participant_type
        FROM pageant_scores ps
        LEFT JOIN event_registrations er
            ON er.event_id = ps.event_id
            AND (
                (er.participant_type = 'team'  AND er.team_id    = ps.team_id    AND ps.team_id    IS NOT NULL)
                OR
                (er.participant_type != 'team' AND er.student_id = ps.student_id AND ps.student_id IS NOT NULL)
            )
        WHERE ps.event_id = ?
    ", [$selectedEid]);
    foreach ($rows as $r) {
        // Mirror getPid() exactly: student-type always uses student_id as the key
        if (($r['participant_type'] ?? '') === 'team' && !empty($r['team_id'])) {
            $pid = (int)$r['team_id'];
        } else {
            $pid = (int)($r['student_id'] ?? 0);
        }
        if (!$pid) continue;
        $phase = in_array($r['phase_type'] ?? '', ['prelim','final']) ? $r['phase_type'] : 'prelim';
        $rawScores[$phase][$r['criteria_id']][$pid][$r['judge_id']] = (float)$r['raw_score'];
        $rawScoresFlat[$r['criteria_id']][$pid][$r['judge_id']] = (float)$r['raw_score'];
    }
}

// ── Judge status per phase
// judgeStatus[phase][jid][pid] = [scored, total, complete]
$judgeStatus = ['prelim' => [], 'final' => []];
foreach (['prelim' => $prelimCriteria, 'final' => $finalCriteria] as $phase => $phaseCrits) {
    $totalPhaseCrit = count($phaseCrits);
    if (!$phaseCrits || !$regs || !$judges) continue;
    // For final phase, only score top-5
    $scoringRegs = ($phase === 'final' && $top5Promoted)
        ? array_filter($regs, fn($r) => isset($top5ByPid[getPid($r)]))
        : $regs;
    foreach ($judges as $j) {
        $jid = $j['user_id'];
        foreach ($scoringRegs as $reg) {
            $pid    = getPid($reg);
            $scored = 0;
            foreach ($phaseCrits as $c) {
                if (isset($rawScores[$phase][$c['criteria_id']][$pid][$jid])) $scored++;
            }
            $judgeStatus[$phase][$jid][$pid] = [
                'scored'   => $scored,
                'total'    => $totalPhaseCrit,
                'complete' => $scored === $totalPhaseCrit && $totalPhaseCrit > 0,
            ];
        }
    }
}

// ── Backward-compat $judgeStatus flat (uses prelim for scoring cards)
$judgeStatusFlat = $judgeStatus['prelim'];
$totalCriteria   = count($prelimCriteria); // used in card rendering

// ── Per-participant: how many judges have fully scored them? (prelim)
$participantJudgeCount = [];
if ($regs && $judges) {
    foreach ($regs as $reg) {
        $pid  = getPid($reg);
        $done = 0;
        foreach ($judges as $j) {
            if ($judgeStatus['prelim'][$j['user_id']][$pid]['complete'] ?? false) $done++;
        }
        $participantJudgeCount[$pid] = ['done'=>$done, 'total'=>count($judges)];
    }
}

// ── Compute whether ALL judges have fully scored ALL prelim contestants
$prelimAllDone = false;
if ($regs && $judges && $prelimCriteria) {
    $prelimAllDone = true;
    foreach ($regs as $reg) {
        $pid = getPid($reg);
        foreach ($judges as $j) {
            if (!($judgeStatus['prelim'][$j['user_id']][$pid]['complete'] ?? false)) {
                $prelimAllDone = false;
                break 2;
            }
        }
    }
}

// ── Compute whether ALL judges have fully scored ALL finals contestants
$finalsAllDone = false;
if ($top5Rows && $judges && $finalCriteria) {
    $finalsAllDone = true;
    $top5Pids = [];
    foreach ($top5Rows as $t5) $top5Pids[] = $t5['student_id'] ?? $t5['team_id'];
    foreach ($regs as $reg) {
        $pid = getPid($reg);
        if (!in_array($pid, $top5Pids)) continue;
        foreach ($judges as $j) {
            if (!($judgeStatus['final'][$j['user_id']][$pid]['complete'] ?? false)) {
                $finalsAllDone = false;
                break 2;
            }
        }
    }
}

// Results are "officially ready" only when finals are done (or prelim if no finals criteria)
$resultsReady = $finalCriteria ? ($top5Promoted && $finalsAllDone) : $prelimAllDone;

// Final results (from scores table)
$results = [];
if ($selectedEid) {
    $rows = db()->all("
        SELECT s.*,
            CASE WHEN s.participant_type='student' THEN st.full_name  ELSE t.team_name  END AS pname,
            CASE WHEN s.participant_type='student' THEN tm.team_color ELSE t.team_color END AS pcolor,
            CASE WHEN s.participant_type='student' THEN tm.logo_path  ELSE t.logo_path  END AS plogo,
            COALESCE(st.gender, 'Female') AS gender,
            tm.team_name AS college_name
        FROM scores s
        LEFT JOIN teams    t  ON s.team_id=t.team_id
        LEFT JOIN students st ON s.student_id=st.student_id
        LEFT JOIN teams    tm ON st.team_id=tm.team_id
        WHERE s.event_id=?
        ORDER BY COALESCE(st.gender,'Female') ASC, s.raw_score DESC
    ", [$selectedEid]);
    foreach ($rows as $r) $results[] = $r;
}

$ok  = $_GET['ok']  ?? '';
$err = $_GET['err'] ?? '';
// Judges always score as themselves — superadmin has no judge ID for scoring
$selectedJudgeId = (int)me()['id'];

// ── Migration check: detect if v6 tables/columns are missing
$migrationNeeded = false;
$migrationMsg    = '';
try {
    db()->one("SELECT phase_type FROM pageant_criteria LIMIT 1");
    db()->one("SELECT phase_type FROM pageant_scores LIMIT 1");
    db()->one("SELECT top5_id FROM pageant_top5 LIMIT 1");
} catch (Exception $e) {
    $migrationNeeded = true;
    $migrationMsg = 'Missing database columns. Please run <code>migration_v6_pageant_phases.sql</code> in phpMyAdmin to enable two-phase scoring.';
}

require_once 'includes/header.php';
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800;900&family=Barlow:wght@400;500;600;700&display=swap');

:root {
  --ink:      #0f172a; --ink-2:#1e293b; --ink-3:#475569; --ink-4:#94a3b8; --ink-5:#cbd5e1;
  --surface:  #ffffff; --sf2:#f8fafc; --sf3:#f1f5f9;
  --border:   #e2e8f0; --border-2:#cbd5e1;
  --pink:     #be185d; --pink-lt:#fdf2f8; --pink-bd:#f9a8d4;
  --green:    #16a34a; --green-lt:#f0fdf4; --green-bd:#bbf7d0;
  --gold:     #f59e0b; --silver:#94a3b8; --bronze:#cd7c2f;
  --r:14px; --r-sm:9px;
  --shadow:0 1px 3px rgba(0,0,0,.06);
  --shadow-md:0 4px 16px rgba(0,0,0,.08),0 2px 6px rgba(0,0,0,.04);
  font-family:'Barlow',sans-serif;
}

/* Prevent horizontal overflow globally */
html, body { overflow-x: hidden; max-width: 100%; }

@keyframes fadeDown{from{opacity:0;transform:translateY(-10px)}to{opacity:1;transform:translateY(0)}}
@keyframes fadeUp  {from{opacity:0;transform:translateY(14px)} to{opacity:1;transform:translateY(0)}}
@keyframes rowIn   {from{opacity:0;transform:translateX(-5px)} to{opacity:1;transform:translateX(0)}}
@keyframes pulse   {0%,100%{box-shadow:0 0 0 0 rgba(190,24,93,.4)}50%{box-shadow:0 0 0 6px rgba(190,24,93,0)}}
@keyframes ticker  {0%{transform:translateX(0)}100%{transform:translateX(-50%)}}
@keyframes popIn   {from{opacity:0;transform:scale(.88)}to{opacity:1;transform:scale(1)}}
@keyframes fadeIn  {from{opacity:0}to{opacity:1}}
@keyframes slideUp {from{opacity:0;transform:translateY(30px) scale(.95)}to{opacity:1;transform:none}}

.pg-header{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px;animation:fadeDown .4s ease both}
.pg-title{font-family:'Barlow Condensed',sans-serif;font-size:34px;font-weight:900;letter-spacing:3px;color:var(--ink);line-height:1;text-transform:uppercase}
.pg-title span{color:var(--pink)}
.pg-sub{font-size:13px;color:var(--ink-4);margin-top:5px}
.pg-sub strong{color:var(--pink);font-weight:700}
.pg-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.pg-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:var(--r-sm);font-size:12px;font-weight:700;cursor:pointer;border:1.5px solid var(--border-2);background:var(--surface);color:var(--ink-3);transition:all .13s;text-decoration:none}
.pg-btn:hover,.pg-btn.active{border-color:var(--pink);color:var(--pink);background:var(--pink-lt)}
.pg-btn.primary{background:var(--pink);border-color:var(--pink);color:#fff}
.pg-btn.primary:hover{background:#9d174d;border-color:#9d174d}

/* EVENT TABS */
.ev-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:18px;animation:fadeDown .4s ease .05s both;overflow-x:auto;-webkit-overflow-scrolling:touch;padding-bottom:4px;scrollbar-width:none;}
.ev-tabs::-webkit-scrollbar{display:none;}
.ev-tab{display:inline-flex;align-items:center;padding:6px 14px;border-radius:999px;font-size:12px;font-weight:700;text-decoration:none;border:1.5px solid var(--border-2);background:var(--surface);color:var(--ink-3);transition:all .13s;white-space:nowrap}
.ev-tab:hover{border-color:var(--pink);color:var(--pink);background:var(--pink-lt)}
.ev-tab.active{background:var(--ink);color:#fff;border-color:var(--ink)}

.pg-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r);box-shadow:var(--shadow-md);overflow:hidden;margin-bottom:18px;animation:fadeUp .4s ease .1s both;position:relative}
.pg-card::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,transparent,var(--pink),transparent);pointer-events:none}
.pg-card-head{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border);background:var(--sf2);flex-wrap:wrap;gap:6px;}
.pg-card-title{font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:15px;color:var(--ink);letter-spacing:.5px;text-transform:uppercase}

/* SECTION TABS */
.sec-tabs{display:flex;gap:0;border-bottom:2px solid var(--border);background:var(--sf2);overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;}
.sec-tabs::-webkit-scrollbar{display:none;}
.sec-tab{padding:12px 20px;font-size:13px;font-weight:700;color:var(--ink-4);cursor:pointer;border-bottom:2.5px solid transparent;margin-bottom:-2px;transition:all .13s;white-space:nowrap}
.sec-tab.active{color:var(--pink);border-bottom-color:var(--pink)}
.sec-tab:hover:not(.active){color:var(--ink-3)}
.sec-panel{display:none;padding:20px 18px}
.sec-panel.active{display:block}

.crit-row{display:grid;grid-template-columns:1fr 90px 90px 36px;gap:8px;align-items:center;margin-bottom:8px;animation:rowIn .3s ease both}
.crit-row input{padding:8px 10px;border-radius:var(--r-sm);border:1.5px solid var(--border-2);font-size:13px;font-family:'Barlow',sans-serif;color:var(--ink);background:var(--surface);transition:border-color .13s}
.crit-row input:focus{outline:none;border-color:var(--pink)}
.crit-label{font-size:11px;font-weight:700;color:var(--ink-4);text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px}
.crit-del{width:32px;height:32px;border-radius:8px;border:1.5px solid #fee2e2;background:#fff;color:#ef4444;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:15px;transition:all .13s}
.crit-del:hover{background:#fee2e2}
.weight-warn{font-size:11px;color:#dc2626;font-weight:700;margin-top:6px;display:none}
.weight-ok  {font-size:11px;color:var(--green);font-weight:700;margin-top:6px}

.judge-selector{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;align-items:center}
.judge-pill{padding:6px 13px;border-radius:999px;font-size:12px;font-weight:700;border:1.5px solid var(--border-2);background:var(--surface);color:var(--ink-3);cursor:pointer;transition:all .13s}
.judge-pill.active{background:var(--pink);border-color:var(--pink);color:#fff}

.score-tbl{width:100%;border-collapse:separate;border-spacing:0;font-size:13px}
.score-tbl thead th{background:var(--sf3);color:var(--ink-4);font-family:'Barlow Condensed',sans-serif;font-size:10.5px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;padding:10px 12px;border-bottom:2px solid var(--border-2);border-right:1px solid var(--border);white-space:nowrap}
.score-tbl thead th:first-child{text-align:left;min-width:140px;position:sticky;left:0;z-index:2;background:var(--sf3);border-right:2px solid var(--border-2)}
.score-tbl tbody td{padding:10px 12px;border-bottom:1px solid var(--border);border-right:1px solid var(--border);vertical-align:middle;background:var(--surface)}
.score-tbl tbody td:first-child{position:sticky;left:0;z-index:1;background:var(--surface);border-right:2px solid var(--border-2)}
.score-tbl tbody tr:last-child td{border-bottom:0}
.score-tbl tbody tr:hover td{background:var(--pink-lt)!important}
.score-tbl tbody tr:hover td:first-child{background:#fce7f3!important}
.score-input{width:70px;padding:5px 7px;border-radius:7px;border:1.5px solid var(--border-2);font-size:13px;font-weight:700;text-align:center;color:var(--ink);transition:all .13s;font-family:'Barlow',sans-serif}
.score-input:focus{outline:none;border-color:var(--pink);box-shadow:0 0 0 3px rgba(190,24,93,.12)}
.score-input.over-max{border-color:#ef4444;background:#fee2e2}

/* RESULTS TABLE */
.res-tbl-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
.res-tbl{width:100%;border-collapse:separate;border-spacing:0;font-size:13px}
.res-tbl thead th{background:var(--sf3);color:var(--ink-4);font-family:'Barlow Condensed',sans-serif;font-size:10.5px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;padding:10px 14px;border-bottom:2px solid var(--border-2);white-space:nowrap}
.res-tbl tbody td{padding:12px 14px;border-bottom:1px solid var(--border);vertical-align:middle;background:var(--surface)}
.res-tbl tbody tr:last-child td{border-bottom:0}
.res-tbl tbody tr:hover td{background:var(--pink-lt)}
.res-tbl tbody tr.r1 td{background:#fffdf0}
.res-tbl tbody tr.r1 td:first-child{border-left:3px solid var(--gold)}
.res-tbl tbody tr.r2 td:first-child{border-left:3px solid var(--silver)}
.res-tbl tbody tr.r3 td:first-child{border-left:3px solid var(--bronze)}

.crit-breakdown{display:flex;flex-direction:column;gap:4px;margin-top:6px}
.crit-bar-row{display:flex;align-items:center;gap:6px;font-size:11px}
.crit-bar-label{min-width:110px;color:var(--ink-4);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.crit-bar-track{flex:1;height:5px;border-radius:999px;background:var(--sf3);overflow:hidden}
.crit-bar-fill{height:100%;border-radius:999px;background:var(--pink)}
.crit-bar-val{min-width:36px;text-align:right;font-weight:700;color:var(--ink-3)}

.p-cell{display:flex;align-items:center;gap:9px}
.p-logo{border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 2px 6px rgba(0,0,0,.09)}
.p-name{font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:14px;color:var(--ink)}
.rank-badge{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:13px}
.rk1{background:#fef9c3;color:#92400e;border:1.5px solid #fde68a}
.rk2{background:#f1f5f9;color:#475569;border:1.5px solid #cbd5e1}
.rk3{background:#fff7ed;color:#9a3412;border:1.5px solid #fed7aa}
.rkn{background:var(--sf3);color:var(--ink-4);border:1.5px solid var(--border)}

.empty-state{text-align:center;padding:48px 16px}
.empty-state .e-icon{font-size:44px;margin-bottom:10px}
.empty-state .e-msg{font-weight:700;color:var(--ink-3);font-size:15px}
.empty-state .e-sub{font-size:13px;color:var(--ink-4);margin-top:4px}

.toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);z-index:9999;pointer-events:none;opacity:0;transition:all .3s ease;background:var(--ink);color:#fff;padding:10px 20px;border-radius:999px;font-size:13px;font-weight:700;white-space:nowrap}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}

/* CONTESTANT CARDS */
.contestant-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:16px}
.c-card{border-radius:16px;border:2px solid var(--border);background:var(--surface);cursor:pointer;overflow:hidden;transition:all .2s cubic-bezier(.16,1,.3,1);box-shadow:0 2px 8px rgba(0,0,0,.06);position:relative}
.c-card:hover{transform:translateY(-4px);box-shadow:0 12px 32px rgba(0,0,0,.12);border-color:var(--c,var(--pink))}
.c-card--done{border-color:var(--green-bd);background:var(--green-lt)}
.c-card--done:hover{border-color:var(--green)}
.c-card--partial{border-color:#fde68a}
.c-card__photo{position:relative;width:100%;aspect-ratio:3/4;background:var(--sf3);overflow:hidden}
.c-card__img{width:100%;height:100%;object-fit:cover;object-position:top center;transition:transform .3s ease}
.c-card:hover .c-card__img{transform:scale(1.04)}
.c-card__initial{width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-size:64px;font-weight:900}
.c-card__badge{position:absolute;bottom:8px;left:50%;transform:translateX(-50%);padding:4px 12px;border-radius:999px;font-size:10.5px;font-weight:800;white-space:nowrap;backdrop-filter:blur(8px)}
.c-card__badge--done{background:rgba(22,163,74,.85);color:#fff}
.c-card__badge--partial{background:rgba(245,158,11,.85);color:#fff}
.c-card__badge--none{background:rgba(15,23,42,.6);color:#fff}
.c-card__info{padding:10px 12px 12px}
.c-card__name{font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:14px;color:var(--ink);line-height:1.2;margin-bottom:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.c-card__college{font-size:11px;font-weight:700;margin-bottom:6px}
.c-card__judges{display:flex;align-items:center;gap:4px}
.c-card__judge-dot{width:8px;height:8px;border-radius:50%;background:var(--border-2);flex-shrink:0;transition:background .2s}
.c-card__judge-dot.done{background:var(--green)}
.c-card__judge-lbl{font-size:10px;color:var(--ink-4);font-weight:600;margin-left:2px}

/* ══ SCORE MODAL — Split-Panel Redesign ══ */
@keyframes smIn{from{opacity:0;transform:scale(.96) translateY(16px)}to{opacity:1;transform:none}}
@keyframes smPanelL{from{opacity:0;transform:translateX(-18px)}to{opacity:1;transform:none}}
@keyframes smPanelR{from{opacity:0;transform:translateX(18px)}to{opacity:1;transform:none}}
@keyframes navPop{0%{transform:scale(1)}50%{transform:scale(.88)}100%{transform:scale(1)}}
@keyframes critIn{from{opacity:0;transform:translateX(10px)}to{opacity:1;transform:none}}

.score-modal{
  display:none;position:fixed;inset:0;
  background:rgba(5,8,18,.82);
  backdrop-filter:blur(14px);
  -webkit-backdrop-filter:blur(14px);
  z-index:9000;
  align-items:center;justify-content:center;
  padding:16px;
}
.score-modal.open{display:flex}

/* ── Outer shell ── */
.score-modal__box{
  position:relative;
  display:flex;flex-direction:row;
  width:min(920px,96vw);
  height:min(620px,92vh);
  border-radius:24px;
  overflow:hidden;
  box-shadow:0 48px 120px rgba(0,0,0,.6),0 0 0 1px rgba(255,255,255,.07);
  animation:smIn .35s cubic-bezier(.16,1,.3,1) both;
}

/* ── LEFT PANEL — photo ── */
.sm-left{
  position:relative;
  width:50%;
  flex-shrink:0;
  background:#0a0d14;
  overflow:hidden;
  animation:smPanelL .4s cubic-bezier(.16,1,.3,1) .06s both;
}
.sm-left__img{
  width:100%;height:100%;
  object-fit:cover;object-position:center top;
  display:block;
  position:absolute;top:0;left:0;
  transition:opacity .28s ease;
}
.sm-left__initial{
  position:absolute;top:0;left:0;
  width:100%;height:100%;
  display:flex;align-items:center;justify-content:center;
  font-family:'Barlow Condensed',sans-serif;font-size:120px;font-weight:900;
}
.sm-left__grad{
  position:absolute;inset:0;
  background:linear-gradient(
    to top,
    rgba(0,0,0,.92) 0%,
    rgba(0,0,0,.55) 35%,
    rgba(0,0,0,.12) 65%,
    transparent 100%
  );
  pointer-events:none;
}
.sm-left__num{
  position:absolute;top:16px;left:16px;
  min-width:44px;height:44px;padding:0 14px;
  border-radius:22px;
  display:flex;align-items:center;justify-content:center;
  font-family:'Barlow Condensed',sans-serif;font-size:22px;font-weight:900;
  color:#fff;letter-spacing:.5px;
  backdrop-filter:blur(12px);
  box-shadow:0 4px 20px rgba(0,0,0,.5);
}
.sm-left__info{
  position:absolute;bottom:0;left:0;right:0;
  padding:20px 18px 22px;
}
.sm-left__name{
  font-family:'Barlow Condensed',sans-serif;
  font-size:26px;font-weight:900;letter-spacing:.3px;line-height:1.1;
  color:#fff;text-shadow:0 2px 12px rgba(0,0,0,.6);
  margin-bottom:5px;
}
.sm-left__college{
  font-size:12px;font-weight:700;
  color:rgba(255,255,255,.7);
  letter-spacing:.3px;
}
.sm-left__judge-pill{
  display:inline-flex;align-items:center;gap:6px;
  margin-top:10px;
  padding:5px 11px;
  border-radius:999px;
  border:1.5px solid rgba(255,255,255,.18);
  background:rgba(255,255,255,.1);
  backdrop-filter:blur(8px);
  font-size:10px;font-weight:800;
  color:rgba(255,255,255,.9);
  letter-spacing:.4px;
  text-transform:uppercase;
}
.sm-left__judge-dot{
  width:7px;height:7px;border-radius:50%;
  background:#4ade80;
  box-shadow:0 0 6px #4ade80;
}

/* ── NAV ARROWS ── */
.sm-nav{
  position:absolute;top:50%;transform:translateY(-50%);
  width:44px;height:44px;
  border-radius:50%;
  border:1.5px solid rgba(255,255,255,.25);
  background:rgba(10,13,20,.65);
  backdrop-filter:blur(10px);
  color:#fff;
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;
  transition:all .18s ease;
  z-index:20;
  box-shadow:0 4px 20px rgba(0,0,0,.5);
}
.sm-nav:hover{
  background:rgba(190,24,93,.75);
  border-color:rgba(249,168,212,.4);
  box-shadow:0 6px 24px rgba(190,24,93,.4);
}
.sm-nav:active{animation:navPop .2s ease}
.sm-nav--prev{left:12px}
.sm-nav--next{
  left:auto;right:calc(50% - 22px);
}

/* ── RIGHT PANEL — scoring ── */
.sm-right{
  flex:1;
  display:flex;flex-direction:column;
  background:#fff;
  overflow:hidden;
  animation:smPanelR .4s cubic-bezier(.16,1,.3,1) .06s both;
}

.sm-right__topbar{
  display:flex;align-items:center;justify-content:space-between;
  padding:10px 16px 9px;
  border-bottom:1.5px solid var(--border);
  background:#fff;
  flex-shrink:0;
}
.sm-right__judge-label{
  display:flex;align-items:center;gap:8px;
  font-size:10px;font-weight:700;color:var(--ink-4);
  text-transform:uppercase;letter-spacing:.6px;
}
.sm-right__judge-name{
  font-family:'Barlow Condensed',sans-serif;
  font-size:15px;font-weight:900;color:var(--pink);
  letter-spacing:.3px;text-transform:none;
}
.sm-right__scored-badge{
  font-size:9px;font-weight:800;
  padding:3px 9px;border-radius:999px;
  background:var(--sf3);color:var(--ink-4);
  letter-spacing:.3px;
}
.sm-right__scored-badge.done{background:#f0fdf4;color:#16a34a;}
.sm-right__scored-badge.partial{background:#fffbeb;color:#d97706;}

.sm-right__counter{
  display:flex;align-items:center;justify-content:center;gap:5px;
  padding:6px 16px;
  background:var(--sf2);
  border-bottom:1px solid var(--border);
  flex-shrink:0;
}
.sm-right__ctr-num{
  font-family:'Barlow Condensed',sans-serif;
  font-size:16px;font-weight:900;color:var(--ink);line-height:1;
}
.sm-right__ctr-of{
  font-size:10px;color:var(--ink-4);font-weight:700;
}
.sm-right__ctr-dot{
  width:6px;height:6px;border-radius:50%;
  background:var(--border-2);
  transition:all .2s;
  cursor:pointer;flex-shrink:0;
}
.sm-right__ctr-dot.active{background:var(--pink);transform:scale(1.4);}

.sm-right__criteria{
  flex:1;overflow-y:auto;
  padding:12px 16px;
  display:flex;flex-direction:column;gap:8px;
  scroll-behavior:smooth;
}
.sm-right__criteria::-webkit-scrollbar{width:4px}
.sm-right__criteria::-webkit-scrollbar-thumb{background:var(--border-2);border-radius:4px}

.crit-score-row{
  padding:10px 13px;
  border-radius:11px;
  border:1.5px solid var(--border);
  background:var(--sf2);
  transition:border-color .15s, box-shadow .15s;
  animation:critIn .25s ease both;
}
.crit-score-row:focus-within{
  border-color:var(--pink);
  box-shadow:0 0 0 3px rgba(190,24,93,.09);
  background:#fff;
}
.crit-score-info{display:flex;align-items:center;justify-content:space-between;margin-bottom:6px}
.crit-score-name{
  font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:12px;
  color:var(--ink);text-transform:uppercase;letter-spacing:.5px;
}
.crit-score-meta{
  font-size:9px;color:var(--ink-4);font-weight:700;
  padding:2px 7px;border-radius:5px;
  background:var(--border);
}
.crit-score-input-wrap{display:flex;align-items:center;gap:8px;margin-bottom:6px}
.crit-score-input{
  flex:1;
  padding:6px 10px;
  border:2px solid var(--border-2);
  border-radius:9px;
  font-family:'Barlow Condensed',sans-serif;
  font-size:22px;font-weight:900;
  color:var(--ink);text-align:center;
  background:#fff;
  transition:border-color .13s,box-shadow .13s;
  -moz-appearance:textfield;
}
.crit-score-input::-webkit-outer-spin-button,
.crit-score-input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
.crit-score-input:focus{outline:none;border-color:var(--pink);box-shadow:0 0 0 3px rgba(190,24,93,.12)}
.crit-score-input.over-max{border-color:#ef4444;background:#fef2f2;color:#dc2626}
.crit-score-max{
  font-size:12px;color:var(--ink-4);font-weight:700;
  white-space:nowrap;text-align:right;line-height:1.3;
  flex-shrink:0;
}
.crit-score-bar-wrap{height:4px;border-radius:999px;background:var(--border);overflow:hidden}
.crit-score-bar{height:100%;border-radius:999px;background:linear-gradient(90deg,var(--pink),#f43f5e);width:0%;transition:width .28s ease}

.sm-right__footer{
  display:flex;align-items:center;justify-content:space-between;
  padding:10px 16px 14px;
  border-top:1.5px solid var(--border);
  background:#fff;
  flex-shrink:0;
  gap:10px;
}
.sm-right__total-wrap{display:flex;flex-direction:column;gap:0px}
.sm-right__total-label{font-size:8px;font-weight:800;color:var(--ink-4);text-transform:uppercase;letter-spacing:.8px}
.sm-right__total-val{
  font-family:'Barlow Condensed',sans-serif;
  font-size:28px;font-weight:900;color:var(--pink);line-height:1;
}
.sm-save-btn{
  display:inline-flex;align-items:center;gap:7px;
  padding:10px 22px;
  border-radius:11px;
  background:linear-gradient(135deg,var(--pink) 0%,#9d174d 100%);
  color:#fff;
  font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;
  letter-spacing:.5px;
  border:none;cursor:pointer;
  box-shadow:0 4px 14px rgba(190,24,93,.3);
  transition:all .16s ease;
  text-transform:uppercase;
}
.sm-save-btn:hover{
  box-shadow:0 8px 22px rgba(190,24,93,.4);
  transform:translateY(-1px);
}
.sm-save-btn:active{transform:translateY(0);box-shadow:0 3px 10px rgba(190,24,93,.25)}
.sm-save-btn:disabled{
  background:var(--border-2);
  box-shadow:none;cursor:not-allowed;transform:none;
}

.sm-close{
  position:absolute;top:14px;right:14px;
  width:36px;height:36px;border-radius:50%;
  border:none;background:rgba(0,0,0,.4);
  color:#fff;font-size:15px;
  cursor:pointer;
  display:flex;align-items:center;justify-content:center;
  transition:all .15s;z-index:30;
  backdrop-filter:blur(8px);
}
.sm-close:hover{background:rgba(239,68,68,.8);transform:scale(1.08)}

/* ════════════════════════════════
   RESPONSIVE — MOBILE & TABLET
   ════════════════════════════════ */

/* Tablet (≤ 900px) */
@media (max-width: 900px) {
  .score-modal__box {
    width: 98vw;
  }
  .sm-left { width: 48%; }
  .sm-nav--next { right: calc(52% - 22px); }
}

/* Large mobile / small tablet (≤ 740px) — bottom sheet modal */
@media (max-width: 740px) {
  .score-modal {
    padding: 0 !important;
    align-items: flex-end !important;
  }
  .score-modal__box {
    flex-direction: column !important;
    width: 100% !important;
    height: 94vh !important;
    max-width: 100% !important;
    border-radius: 24px 24px 0 0 !important;
  }
  .sm-left {
    width: 100% !important;
    height: 44vw !important;
    min-height: 170px !important;
    max-height: 250px !important;
    flex-shrink: 0 !important;
  }
  .sm-left__initial { font-size: 64px !important; }
  .sm-left__name    { font-size: 20px !important; }
  .sm-left__college { font-size: 11px !important; }
  .sm-left__num {
    min-width: 36px !important; height: 36px !important;
    font-size: 17px !important; padding: 0 10px !important;
  }
  /* Nav arrows sit inside photo panel on mobile */
  .sm-nav {
    top: auto !important;
    bottom: 16px !important;
    transform: none !important;
  }
  .sm-nav--prev { left: 14px !important; }
  .sm-nav--next {
    left: auto !important;
    right: 14px !important;
  }
  .sm-right { flex: 1 !important; overflow: hidden !important; }
  .sm-right__criteria { padding: 10px 14px !important; gap: 7px !important; }
  .crit-score-input { font-size: 22px !important; }
  .sm-right__total-val { font-size: 24px !important; }
  .sm-save-btn { padding: 10px 18px !important; font-size: 14px !important; }
  .sm-right__topbar { padding: 8px 14px !important; }
  .sm-right__judge-name { font-size: 13px !important; }
}

/* Phone (≤ 480px) */
@media (max-width: 480px) {
  /* Hero */
  .pg-hero-inner {
    flex-direction: column !important;
  }
  .pg-hero-stats {
    flex-direction: row !important;
    width: 100% !important;
    gap: 8px !important;
  }
  .pg-hero-stat-card {
    flex: 1 !important;
    min-width: 0 !important;
    padding: 10px 10px !important;
  }

  /* Tabs */
  .ev-tab { font-size: 11px !important; padding: 5px 10px !important; }
  .sec-tab { font-size: 11px !important; padding: 9px 12px !important; }
  .sec-panel.active { padding: 12px 10px !important; }

  /* Criteria form */
  .crit-row { grid-template-columns: 1fr 62px 62px 30px !important; gap: 5px !important; }
  .crit-row input { font-size: 12px !important; padding: 6px 8px !important; }

  /* Judge pills */
  .judge-pill { font-size: 11px !important; padding: 5px 10px !important; }

  /* Contestant grid — 2 columns always */
  .contestant-grid { grid-template-columns: repeat(2, 1fr) !important; gap: 10px !important; }
  .c-card__initial { font-size: 44px !important; }
  .c-card__name    { font-size: 12px !important; }
  .c-card__college { font-size: 10px !important; }
  .c-card__badge   { font-size: 9.5px !important; padding: 3px 9px !important; }

  /* Score modal */
  .sm-left { height: 38vw !important; min-height: 155px !important; }
  .score-modal__box { height: 96vh !important; }
  .crit-score-input { font-size: 20px !important; }
  .crit-score-name  { font-size: 11px !important; }
  .crit-score-row   { padding: 8px 10px !important; }
  .sm-right__criteria { gap: 6px !important; }

  /* Results table */
  .res-tbl thead th, .res-tbl tbody td {
    padding: 8px 9px !important;
    font-size: 11px !important;
  }
  .p-name   { font-size: 12px !important; }
  .p-logo   { width: 28px !important; height: 28px !important; }
  .rank-badge { width: 26px !important; height: 26px !important; font-size: 11px !important; }

  /* Breakdown table */
  #breakdownTableWrap { padding: 10px !important; }
  #breakdownTableWrap table { font-size: 11px !important; }
  #breakdownTableWrap th,
  #breakdownTableWrap td { padding: 6px 7px !important; }

  /* Ticker */
  #pgntTicker > span { padding: 0 12px !important; font-size: 11px !important; }

  /* Card head */
  .pg-card-head { padding: 10px 12px !important; flex-wrap: wrap !important; }
}

/* Very small phones (≤ 360px) */
@media (max-width: 360px) {
  .contestant-grid { grid-template-columns: repeat(2, 1fr) !important; gap: 7px !important; }
  .crit-row { grid-template-columns: 1fr 55px 55px 28px !important; gap: 4px !important; }
  .sm-left { height: 36vw !important; }
}

/* iPhone safe area */
@supports (padding-bottom: env(safe-area-inset-bottom)) {
  .sm-right__footer {
    padding-bottom: calc(14px + env(safe-area-inset-bottom)) !important;
  }
}

@media (max-width: 640px) {
  .score-tbl thead th:first-child,.score-tbl tbody td:first-child{min-width:110px}
  .score-input{width:58px}
}

@media print{.no-print{display:none!important}}

/* DARK MODE OVERRIDES */
[data-theme="dark"] { --ink:#f0f4ff; --ink-2:#8b95b0; --ink-3:#8b95b0; --ink-4:#4a5568; --ink-5:#2d3748; --surface:#131928; --sf2:#182030; --sf3:#111827; --border:rgba(255,255,255,.08); --border-2:rgba(255,255,255,.13); --green:#f5a623; --green-lt:rgba(245,166,35,.08); --green-bd:rgba(245,166,35,.22); }
[data-theme="dark"] body { background: #080b12; }
[data-theme="dark"] .pg-card { background: #131928; border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .pg-card-head { background: rgba(255,255,255,.02); border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .pg-card-title { color: #f0f4ff; }
[data-theme="dark"] .ev-tab { background: #131928; border-color: rgba(255,255,255,.13); color: #4a5568; }
[data-theme="dark"] .ev-tab:hover { border-color: rgba(190,24,93,.4); color: #f9a8d4; }
[data-theme="dark"] .ev-tab.active { background: rgba(190,24,93,.12); border-color: rgba(190,24,93,.35); color: #f9a8d4; }
[data-theme="dark"] .sec-tabs { background: rgba(255,255,255,.02); border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .sec-tab { color: #4a5568; }
[data-theme="dark"] .sec-tab.active { color: #f9a8d4; border-bottom-color: #be185d; }
[data-theme="dark"] .crit-row input { background: #111827; border-color: rgba(255,255,255,.13); color: #f0f4ff; }
[data-theme="dark"] .crit-row input:focus { border-color: #be185d; }
[data-theme="dark"] .judge-pill { background: #131928; border-color: rgba(255,255,255,.13); color: #4a5568; }
[data-theme="dark"] .score-tbl thead th { background: #111827; color: #4a5568; border-color: rgba(255,255,255,.13); }
[data-theme="dark"] .score-tbl tbody td { background: #131928; border-color: rgba(255,255,255,.08); color: #f0f4ff; }
[data-theme="dark"] .score-tbl tbody td:first-child { background: #131928; }
[data-theme="dark"] .score-tbl tbody tr:hover td { background: rgba(190,24,93,.06) !important; }
[data-theme="dark"] .res-tbl thead th { background: #111827; color: #4a5568; border-color: rgba(255,255,255,.13); }
[data-theme="dark"] .res-tbl tbody td { background: #131928; border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .res-tbl tbody tr:hover td { background: #182030; }
[data-theme="dark"] .c-card { background: #131928; border-color: rgba(255,255,255,.13); }
[data-theme="dark"] .c-card--done { background: rgba(16,185,129,.06); border-color: rgba(16,185,129,.35); }
[data-theme="dark"] .c-card--partial { border-color: rgba(245,166,35,.35); }
[data-theme="dark"] .c-card__name { color: #f0f4ff; }
[data-theme="dark"] .pg-btn { background: #131928; border-color: rgba(255,255,255,.13); color: #8b95b0; }
[data-theme="dark"] .pg-btn:hover { border-color: #be185d; color: #f9a8d4; background: rgba(190,24,93,.08); }
[data-theme="dark"] .score-input { background: #111827; border-color: rgba(255,255,255,.13); color: #f0f4ff; }

</style>

<?php if($migrationNeeded): ?>
<div style="margin-bottom:16px;padding:14px 18px;border-radius:12px;background:#fef2f2;border:1.5px solid #fca5a5;display:flex;align-items:flex-start;gap:12px;">
  <span style="font-size:20px;flex-shrink:0;">⚠️</span>
  <div>
    <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#dc2626;margin-bottom:4px;">Database Migration Required</div>
    <div style="font-size:13px;color:#7f1d1d;"><?=$migrationMsg?></div>
    <div style="font-size:12px;color:#991b1b;margin-top:6px;">
      In phpMyAdmin → select <strong>intrams_db</strong> → click <strong>SQL</strong> tab → paste and run the contents of <code>migration_v6_pageant_phases.sql</code>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- PAGEANT HERO -->
<div class="pg-hero" style="border-radius:20px;overflow:hidden;margin-bottom:20px;position:relative;background:linear-gradient(135deg,#1a0533 0%,#4a0072 35%,#9d174d 70%,#be185d 100%);box-shadow:0 16px 56px rgba(74,0,114,.4);animation:fadeDown .5s ease both;">
  <div style="position:absolute;inset:0;background-image:radial-gradient(rgba(255,255,255,.07) 1px,transparent 1px);background-size:26px 26px;pointer-events:none;"></div>
  <div style="position:absolute;top:-40px;right:-40px;width:280px;height:280px;border-radius:50%;background:radial-gradient(circle,rgba(255,255,255,.08),transparent 70%);pointer-events:none;"></div>
  <div style="position:absolute;bottom:-60px;left:20%;width:200px;height:200px;border-radius:50%;background:radial-gradient(circle,rgba(190,24,93,.2),transparent 70%);pointer-events:none;"></div>

  <div class="pg-hero-inner" style="position:relative;padding:24px 20px 20px;display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
    <div style="flex:1;min-width:0;">
      <div style="display:inline-flex;align-items:center;gap:7px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.22);border-radius:999px;padding:4px 13px;font-size:9.5px;font-weight:700;color:#fff;letter-spacing:1.5px;text-transform:uppercase;margin-bottom:12px;animation:fadeDown .45s ease .05s both;">
        <div style="width:7px;height:7px;border-radius:50%;background:#f9a8d4;animation:pulse 1.5s infinite;"></div>
        <?php echo IS_PAGEANT_MODE?'Live Pageant':'Pageant Scoring'; ?>
      </div>
      <h1 style="font-family:'Barlow Condensed',sans-serif;font-size:clamp(28px,6vw,52px);font-weight:900;letter-spacing:clamp(1px,1vw,4px);color:#fff;line-height:.9;margin-bottom:6px;text-transform:uppercase;animation:fadeUp .5s cubic-bezier(.16,1,.3,1) .1s both;word-break:break-word;">
        <?php if(IS_PAGEANT_MODE):?>👑 <?=htmlspecialchars(EVENT_TITLE)?>
        <?php else:?>👑 PAGEANT<?php endif;?>
      </h1>
      <div style="font-size:12px;color:rgba(255,255,255,.55);font-weight:500;animation:fadeUp .5s ease .18s both;">
        <?=htmlspecialchars(SCHOOL_NAME)?> &nbsp;·&nbsp; <?=SITE_YEAR?>
        <?php if(!IS_PAGEANT_MODE):?> &nbsp;·&nbsp; Criteria-based scoring<?php endif;?>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;animation:fadeUp .5s ease .24s both;">
        <?php if($ok==='criteria'):?><div style="padding:5px 12px;border-radius:8px;background:rgba(134,239,172,.15);border:1px solid rgba(134,239,172,.3);color:#86efac;font-size:12px;font-weight:700;">✅ Criteria saved!</div><?php endif;?>
        <?php if($ok==='scores'):?><div style="padding:5px 12px;border-radius:8px;background:rgba(134,239,172,.15);border:1px solid rgba(134,239,172,.3);color:#86efac;font-size:12px;font-weight:700;">✅ Scores saved!</div><?php endif;?>
        <a href="index.php" style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:9px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.25);color:#fff;font-size:12px;font-weight:700;text-decoration:none;transition:all .13s;" onmouseover="this.style.background='rgba(255,255,255,.2)'" onmouseout="this.style.background='rgba(255,255,255,.12)'">
          ← Dashboard
        </a>
      </div>
    </div>
    <?php
    $totalF = count(array_filter($regs, function($r){return ($r['gender']??'Female')==='Female';}));
    $totalM = count(array_filter($regs, function($r){return ($r['gender']??'Female')==='Male';}));
    ?>
    <div class="pg-hero-stats" style="display:flex;flex-direction:column;gap:8px;flex-shrink:0;animation:popIn .55s cubic-bezier(.16,1,.3,1) .3s both;">
      <div class="pg-hero-stat-card" style="background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);border-radius:14px;padding:12px 18px;backdrop-filter:blur(12px);text-align:center;min-width:110px;">
        <div style="font-family:'Barlow Condensed',sans-serif;font-size:clamp(28px,5vw,38px);font-weight:900;color:#fff;line-height:1;"><?=count($regs)?></div>
        <div style="font-size:10px;font-weight:700;color:rgba(255,255,255,.55);text-transform:uppercase;letter-spacing:1px;margin-top:2px;"><?=TERM_CONTESTANT?>s</div>
        <div style="display:flex;justify-content:center;gap:8px;margin-top:5px;">
          <?php if($totalF):?><span style="font-size:10px;font-weight:800;color:#f9a8d4;">&#9792; <?=$totalF?> F</span><?php endif;?>
          <?php if($totalM):?><span style="font-size:10px;font-weight:800;color:#93c5fd;">&#9794; <?=$totalM?> M</span><?php endif;?>
        </div>
      </div>
      <div class="pg-hero-stat-card" style="background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);border-radius:14px;padding:10px 18px;backdrop-filter:blur(12px);text-align:center;">
        <div style="font-family:'Barlow Condensed',sans-serif;font-size:clamp(20px,4vw,28px);font-weight:900;color:#f9a8d4;line-height:1;"><?=count($judges)?></div>
        <div style="font-size:10px;font-weight:700;color:rgba(255,255,255,.55);text-transform:uppercase;letter-spacing:1px;margin-top:2px;">Judges</div>
      </div>
    </div>
  </div>
</div>

<!-- TICKER -->
<?php if($regs): ?>
<div style="overflow:hidden;background:linear-gradient(90deg,#1a0533,#4a0072,#1a0533);padding:0;margin-bottom:18px;border-radius:12px;position:relative;">
  <div style="position:absolute;top:0;bottom:0;left:0;width:40px;background:linear-gradient(to right,#1a0533,transparent);z-index:2;pointer-events:none;border-radius:12px 0 0 12px;"></div>
  <div style="position:absolute;top:0;bottom:0;right:0;width:40px;background:linear-gradient(to left,#1a0533,transparent);z-index:2;pointer-events:none;border-radius:0 12px 12px 0;"></div>
  <div style="display:flex;white-space:nowrap;animation:ticker 35s linear infinite;padding:8px 0;" id="pgntTicker">
    <?php
    $allTick = array_merge(
      array_values(array_filter($regs, function($r){return ($r['gender']??'Female')==='Female';})),
      array_values(array_filter($regs, function($r){return ($r['gender']??'Female')==='Male';}))
    );
    $tickNums=[]; $fN=0; $mN=0;
    foreach($allTick as $tk){
      $isFem=($tk['gender']??'Female')==='Female';
      if($isFem) $fN++; else $mN++;
      $tickNums[]=[$tk, $isFem?$fN:$mN, $isFem];
    }
    for($tt=0;$tt<2;$tt++):
      foreach($tickNums as [$tr,$tNum,$isFemale]):
    ?>
    <span style="display:inline-flex;align-items:center;gap:7px;padding:0 18px;font-size:12px;font-weight:700;color:rgba(255,255,255,.85);">
      <span style="color:#f9a8d4;font-size:14px;">★</span>
      <span style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;font-size:9.5px;font-weight:900;flex-shrink:0;background:<?php echo $isFemale?'rgba(190,24,93,.8)':'rgba(29,78,216,.8)'; ?>;color:#fff;"><?=$tNum?></span>
      <span><?=htmlspecialchars($tr['pname']??'')?></span>
      <span style="color:rgba(255,255,255,.45);font-size:10.5px;font-weight:600;"><?=htmlspecialchars($tr['college_name']??'')?></span>
    </span>
    <?php endforeach; endfor; ?>
  </div>
</div>
<?php endif; ?>

<!-- No events -->
<?php if (!$pageantEvents): ?>
<div class="pg-card">
  <div class="empty-state">
    <div class="e-icon">👑</div>
    <div class="e-msg">No Pageant events yet.</div>
    <div class="e-sub">Go to <a href="events.php" style="color:var(--pink);font-weight:700;">Events</a> and create an event with category <strong>Pageant</strong>.</div>
  </div>
</div>
<?php else: ?>

<!-- EVENT TABS -->
<div class="ev-tabs no-print">
  <?php foreach($pageantEvents as $ev): ?>
  <a href="pageant.php?eid=<?php echo $ev['event_id']?>" class="ev-tab <?=$ev['event_id']==$selectedEid?'active':''; ?>">
    <?=htmlspecialchars($ev['event_name'])?>
    <span style="margin-left:5px;font-size:10px;opacity:.6;"><?=$ev['status']?></span>
  </a>
  <?php endforeach; ?>
</div>

<?php if($isViewer): ?>
<!-- ════════════ VIEWER GALLERY ════════════ -->
<?php
// $regs is already sorted by candidate_no ASC — keep unified order
$allViewRegs = array_values($regs);
$femRegsV    = array_values(array_filter($regs, function($r){ return ($r['gender']??'Female')==='Female'; }));
$maleRegsV   = array_values(array_filter($regs, function($r){ return ($r['gender']??'Female')==='Male'; }));
$fCountV = count($femRegsV);
$viewerData = [];
foreach($allViewRegs as $vi=>$reg){
  $isFem = ($reg['gender']??'Female')==='Female';
  $photo = !empty($reg['contestant_photo'])&&file_exists(UPLOAD_DIR.$reg['contestant_photo'])
           ? UPLOAD_URL.$reg['contestant_photo'] : null;
  $candNum = isset($reg['candidate_no']) && $reg['candidate_no'] !== null && (int)$reg['candidate_no'] > 0
             ? (int)$reg['candidate_no'] : ($vi + 1);
  $viewerData[] = [
    'name'    => $reg['pname']??'-',
    'college' => $reg['college_name']??'',
    'color'   => $reg['pcolor']??($isFem?'#be185d':'#1d4ed8'),
    'photo'   => $photo,
    'gender'  => $isFem?'Female':'Male',
    'initial' => strtoupper(mb_substr($reg['pname']??'?',0,1)),
    'num'     => $candNum,
  ];
}
?>

<?php if(!$regs): ?>
<div style="text-align:center;padding:60px 20px;color:var(--ink-4);">
  <div style="font-size:48px;margin-bottom:14px;">👑</div>
  <div style="font-family:'Barlow Condensed',sans-serif;font-size:22px;font-weight:900;color:var(--ink);">No candidates yet</div>
  <div style="font-size:13px;margin-top:6px;">Check back soon!</div>
</div>
<?php else: ?>

<?php if($femRegsV): ?>
<div style="margin-bottom:32px;animation:fadeUp .45s ease .1s both;">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;padding:10px 16px;border-radius:14px;background:linear-gradient(135deg,#fdf2f8,#fff0f6);border:1.5px solid #f9a8d4;">
    <span style="font-size:22px;">&#9792;</span>
    <div>
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:18px;font-weight:900;color:#9d174d;text-transform:uppercase;letter-spacing:.5px;">Female <?=TERM_CONTESTANT?>s</div>
      <div style="font-size:11px;color:#be185d;font-weight:600;"><?=count($femRegsV)?> candidates</div>
    </div>
  </div>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px;">
    <?php foreach($femRegsV as $fi=>$reg):
      $col  = htmlspecialchars($reg['pcolor']??'#be185d');
      $init = strtoupper(mb_substr($reg['pname']??'?',0,1));
      $photo= !empty($reg['contestant_photo'])&&file_exists(UPLOAD_DIR.$reg['contestant_photo'])?UPLOAD_URL.htmlspecialchars($reg['contestant_photo']):null;
      $delay= round($fi*.07,2);
      $fCandNum = isset($reg['candidate_no']) && $reg['candidate_no'] !== null && (int)$reg['candidate_no'] > 0 ? (int)$reg['candidate_no'] : ($fi+1);
      // Find this reg's index in $allViewRegs for the profile modal
      $fGlobalIdx = array_search($reg, $allViewRegs);
      if($fGlobalIdx === false) $fGlobalIdx = $fi;
    ?>
    <div onclick="openViewerProfile(<?=$fGlobalIdx?>)" style="cursor:pointer;border-radius:18px;overflow:hidden;background:var(--surface);border:1.5px solid var(--border);box-shadow:0 6px 24px rgba(0,0,0,.09);transition:all .28s cubic-bezier(.16,1,.3,1);animation:popIn .5s cubic-bezier(.16,1,.3,1) <?=$delay?>s both;"
         onmouseover="this.style.transform='translateY(-8px) scale(1.02)';this.style.boxShadow='0 20px 50px rgba(0,0,0,.16)';this.style.borderColor='<?=$col?>'"
         onmouseout="this.style.transform='';this.style.boxShadow='0 6px 24px rgba(0,0,0,.09)';this.style.borderColor='var(--border)'">
      <div style="width:100%;aspect-ratio:3/4;background:<?=$col?>18;overflow:hidden;position:relative;">
        <?php if($photo):?>
        <img src="<?=$photo?>" alt="<?=htmlspecialchars($reg['pname']??'')?>" style="width:100%;height:100%;object-fit:cover;object-position:top center;transition:transform .4s ease;" onmouseover="this.style.transform='scale(1.07)'" onmouseout="this.style.transform=''">
        <?php else:?>
        <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-size:64px;font-weight:900;color:<?=$col?>;"><?=$init?></div>
        <?php endif;?>
        <div style="position:absolute;bottom:0;left:0;right:0;height:60%;background:linear-gradient(to top,rgba(0,0,0,.78) 0%,rgba(0,0,0,.3) 55%,transparent 100%);pointer-events:none;"></div>
        <div style="position:absolute;top:10px;left:10px;min-width:28px;height:28px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-size:13px;font-weight:900;background:rgba(190,24,93,.92);color:#fff;box-shadow:0 3px 10px rgba(0,0,0,.25);padding:0 7px;"><?=$fCandNum?></div>
        <div style="position:absolute;bottom:0;left:0;right:0;padding:10px 12px;">
          <div style="font-family:'Barlow Condensed',sans-serif;font-size:14px;font-weight:900;color:#fff;line-height:1.2;text-shadow:0 1px 6px rgba(0,0,0,.6);"><?=htmlspecialchars($reg['pname']??'-')?></div>
          <div style="font-size:10px;font-weight:700;color:rgba(255,255,255,.8);margin-top:2px;"><?=htmlspecialchars($reg['college_name']??'')?></div>
        </div>
      </div>
      <div style="height:4px;background:<?=$col?>;"></div>
    </div>
    <?php endforeach;?>
  </div>
</div>
<?php endif;?>

<?php if($maleRegsV): ?>
<div style="margin-bottom:32px;animation:fadeUp .45s ease .15s both;">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;padding:10px 16px;border-radius:14px;background:linear-gradient(135deg,#eff6ff,#f0f9ff);border:1.5px solid #bfdbfe;">
    <span style="font-size:22px;">&#9794;</span>
    <div>
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:18px;font-weight:900;color:#1e40af;text-transform:uppercase;letter-spacing:.5px;">Male <?=TERM_CONTESTANT?>s</div>
      <div style="font-size:11px;color:#1d4ed8;font-weight:600;"><?=count($maleRegsV)?> candidates</div>
    </div>
  </div>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px;">
    <?php foreach($maleRegsV as $mi=>$reg):
      $col  = htmlspecialchars($reg['pcolor']??'#1d4ed8');
      $init = strtoupper(mb_substr($reg['pname']??'?',0,1));
      $photo= !empty($reg['contestant_photo'])&&file_exists(UPLOAD_DIR.$reg['contestant_photo'])?UPLOAD_URL.htmlspecialchars($reg['contestant_photo']):null;
      $delay= round($mi*.07,2);
      $mCandNum = isset($reg['candidate_no']) && $reg['candidate_no'] !== null && (int)$reg['candidate_no'] > 0 ? (int)$reg['candidate_no'] : ($fCountV + $mi + 1);
      $mGlobalIdx = array_search($reg, $allViewRegs);
      if($mGlobalIdx === false) $mGlobalIdx = $fCountV + $mi;
    ?>
    <div onclick="openViewerProfile(<?=$mGlobalIdx?>)" style="cursor:pointer;border-radius:18px;overflow:hidden;background:var(--surface);border:1.5px solid var(--border);box-shadow:0 6px 24px rgba(0,0,0,.09);transition:all .28s cubic-bezier(.16,1,.3,1);animation:popIn .5s cubic-bezier(.16,1,.3,1) <?=$delay?>s both;"
         onmouseover="this.style.transform='translateY(-8px) scale(1.02)';this.style.boxShadow='0 20px 50px rgba(0,0,0,.16)';this.style.borderColor='<?=$col?>'"
         onmouseout="this.style.transform='';this.style.boxShadow='0 6px 24px rgba(0,0,0,.09)';this.style.borderColor='var(--border)'">
      <div style="width:100%;aspect-ratio:3/4;background:<?=$col?>18;overflow:hidden;position:relative;">
        <?php if($photo):?>
        <img src="<?=$photo?>" alt="<?=htmlspecialchars($reg['pname']??'')?>" style="width:100%;height:100%;object-fit:cover;object-position:top center;transition:transform .4s ease;" onmouseover="this.style.transform='scale(1.07)'" onmouseout="this.style.transform=''">
        <?php else:?>
        <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-size:64px;font-weight:900;color:<?=$col?>;"><?=$init?></div>
        <?php endif;?>
        <div style="position:absolute;bottom:0;left:0;right:0;height:60%;background:linear-gradient(to top,rgba(0,0,0,.78) 0%,rgba(0,0,0,.3) 55%,transparent 100%);pointer-events:none;"></div>
        <div style="position:absolute;top:10px;left:10px;min-width:28px;height:28px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-size:13px;font-weight:900;background:rgba(29,78,216,.92);color:#fff;box-shadow:0 3px 10px rgba(0,0,0,.25);padding:0 7px;"><?=$mCandNum?></div>
        <div style="position:absolute;bottom:0;left:0;right:0;padding:10px 12px;">
          <div style="font-family:'Barlow Condensed',sans-serif;font-size:14px;font-weight:900;color:#fff;line-height:1.2;text-shadow:0 1px 6px rgba(0,0,0,.6);"><?=htmlspecialchars($reg['pname']??'-')?></div>
          <div style="font-size:10px;font-weight:700;color:rgba(255,255,255,.8);margin-top:2px;"><?=htmlspecialchars($reg['college_name']??'')?></div>
        </div>
      </div>
      <div style="height:4px;background:<?=$col?>;"></div>
    </div>
    <?php endforeach;?>
  </div>
</div>
<?php endif;?>

<?php endif; // end if(!$regs) else ?>

<!-- VIEWER PROFILE MODAL -->
<div id="viewerProfileModal" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.9);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);align-items:center;justify-content:center;padding:12px;" onclick="if(event.target===this)closeViewerProfile()">
  <div style="position:relative;width:100%;max-width:460px;">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;padding:0 4px;">
      <div id="vpCounterTop" style="font-family:'Barlow Condensed',sans-serif;font-size:14px;font-weight:700;color:rgba(255,255,255,.7);"></div>
      <button onclick="closeViewerProfile()" style="width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.15);border:1.5px solid rgba(255,255,255,.25);color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .15s;font-size:16px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
    <div id="vpCard" style="border-radius:20px;overflow:hidden;background:#111;box-shadow:0 32px 80px rgba(0,0,0,.7);animation:slideUp .4s cubic-bezier(.16,1,.3,1) both;">
      <div style="width:100%;aspect-ratio:3/4;background:#1a1a2e;overflow:hidden;position:relative;">
        <div id="vpImg" style="width:100%;height:100%;transition:opacity .25s ease;"></div>
        <div style="position:absolute;bottom:0;left:0;right:0;height:65%;background:linear-gradient(to top,rgba(0,0,0,.92) 0%,rgba(0,0,0,.5) 45%,transparent 100%);pointer-events:none;"></div>
        <div id="vpNum" style="position:absolute;top:14px;left:14px;min-width:32px;height:32px;border-radius:16px;display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#fff;padding:0 9px;box-shadow:0 4px 14px rgba(0,0,0,.4);backdrop-filter:blur(8px);"></div>
        <div id="vpGender" style="position:absolute;top:14px;right:14px;padding:4px 11px;border-radius:999px;font-size:10px;font-weight:800;color:#fff;backdrop-filter:blur(8px);"></div>
        <div style="position:absolute;bottom:0;left:0;right:0;padding:18px 20px 20px;">
          <div id="vpNameBig" style="font-family:'Barlow Condensed',sans-serif;font-size:clamp(24px,5vw,34px);font-weight:900;color:#fff;line-height:1;text-shadow:0 2px 10px rgba(0,0,0,.6);margin-bottom:5px;"></div>
          <div id="vpCollegeBig" style="font-size:13px;font-weight:700;color:rgba(255,255,255,.8);"></div>
        </div>
        <button onclick="navigateViewer(-1)" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);width:42px;height:42px;border-radius:50%;background:rgba(255,255,255,.15);border:1.5px solid rgba(255,255,255,.22);color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .18s;backdrop-filter:blur(8px);">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
        </button>
        <button onclick="navigateViewer(1)" style="position:absolute;right:12px;top:50%;transform:translateY(-50%);width:42px;height:42px;border-radius:50%;background:rgba(255,255,255,.15);border:1.5px solid rgba(255,255,255,.22);color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .18s;backdrop-filter:blur(8px);">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
        </button>
      </div>
      <div style="padding:14px 20px 18px;background:linear-gradient(135deg,#111,#1a0a28);">
        <div id="vpDots" style="display:flex;gap:5px;flex-wrap:wrap;align-items:center;margin-bottom:12px;"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <button onclick="navigateViewer(-1)" style="display:flex;align-items:center;justify-content:center;gap:7px;padding:11px;border-radius:11px;border:1.5px solid rgba(255,255,255,.18);background:rgba(255,255,255,.08);font-size:13px;font-weight:700;cursor:pointer;color:rgba(255,255,255,.85);transition:all .15s;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
            Previous
          </button>
          <button onclick="navigateViewer(1)" style="display:flex;align-items:center;justify-content:center;gap:7px;padding:11px;border-radius:11px;border:1.5px solid rgba(255,255,255,.18);background:rgba(255,255,255,.08);font-size:13px;font-weight:700;cursor:pointer;color:rgba(255,255,255,.85);transition:all .15s;">
            Next
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<?php else: ?>
<!-- ════════════ JUDGE / ADMIN FULL UI ════════════ -->

<?php if($selEvent): ?>
<div class="pg-card">
  <div class="sec-tabs no-print">
    <div class="sec-tab active" data-maintab="criteria" onclick="switchTab('criteria')">⚙️ Criteria</div>
    <div class="sec-tab" data-maintab="scores" onclick="switchTab('scores')">📝 Scoring</div>
    <div class="sec-tab" data-maintab="results" onclick="switchTab('results')">🏆 Results</div>
  </div>

  <!-- ══ TAB 1: CRITERIA (Two-Phase: Prelim + Final) ══ -->
  <div class="sec-panel active" id="tab-criteria">
    <?php if(!isSuperAdmin()): ?>
      <?php if($allCriteria): ?>
      <!-- Read-only view for judges -->
      <?php foreach(['prelim'=>'🎯 Preliminary','final'=>'👑 Finals (Top 5)'] as $ph=>$phLabel): ?>
      <?php $phCrits=array_filter($allCriteria,fn($c)=>$c['phase_type']===$ph); if(!$phCrits) continue; ?>
      <div style="margin-bottom:18px;">
        <div style="font-size:12px;font-weight:800;color:var(--pink);text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px;"><?=$phLabel?></div>
        <table class="score-tbl" style="max-width:520px;">
          <thead><tr><th style="text-align:left;">Criteria</th><th>Weight %</th><th>Max Score</th></tr></thead>
          <tbody>
            <?php foreach($phCrits as $c): ?>
            <tr><td><?=htmlspecialchars($c['criteria_name'])?></td><td style="text-align:center;"><?=$c['weight_pct']?>%</td><td style="text-align:center;"><?=$c['max_score']?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endforeach; ?>
      <?php else: ?>
      <div class="empty-state"><div class="e-icon">⚙️</div><div class="e-msg">No criteria set yet.</div><div class="e-sub">Ask the superadmin to configure criteria first.</div></div>
      <?php endif; ?>
    <?php else: ?>

    <!-- Phase sub-tabs for admin -->
    <div style="display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:18px;overflow-x:auto;">
      <div id="crit-phase-prelim-tab" class="sec-tab active" onclick="switchCritPhase('prelim')" style="cursor:pointer;">🎯 Preliminary Criteria</div>
      <div id="crit-phase-final-tab"  class="sec-tab"        onclick="switchCritPhase('final')"  style="cursor:pointer;">👑 Finals Criteria <small style="font-size:10px;opacity:.7;">(Top <?=$finalsTopN?> only)</small></div>
    </div>

    <?php foreach(['prelim'=>['🎯','Preliminary — scores ALL contestants to determine Top 5'],'final'=>['👑','Finals — only Top 5 contestants scored; determines Mr/Ms Intrams']] as $ph=>[$icon,$hint]): ?>
    <div id="crit-phase-<?php echo $ph?>" style="display:<?=$ph==='prelim'?'block':'none'; ?>;">
      <div style="font-size:12px;color:var(--ink-4);margin-bottom:14px;padding:8px 12px;border-radius:9px;background:var(--sf2);border:1px solid var(--border);">
        <?=$icon?> <strong><?=ucfirst($ph)?> Phase:</strong> <?=$hint?>
      </div>
      <form method="POST" id="criteriaForm<?=$ph?>">
        <input type="hidden" name="action" value="save_criteria">
        <input type="hidden" name="event_id" value="<?=$selectedEid?>">
        <input type="hidden" name="phase_being_saved" value="<?=$ph?>">
        <div style="display:grid;grid-template-columns:1fr 90px 90px 36px;gap:8px;margin-bottom:6px;">
          <div class="crit-label">Criteria Name</div>
          <div class="crit-label" style="text-align:center;">Weight %</div>
          <div class="crit-label" style="text-align:center;">Max Score</div>
          <div></div>
        </div>
        <div id="critRows<?=$ph?>">
          <?php $phCrits=array_values(array_filter($allCriteria,fn($c)=>$c['phase_type']===$ph)); ?>
          <?php if($phCrits): ?>
            <?php foreach($phCrits as $i=>$c): ?>
            <div class="crit-row" style="animation-delay:<?=($i*.05)?>s">
              <input type="hidden" name="crit_phase[]" value="<?=$ph?>">
              <input type="text"   name="crit_name[]"   value="<?=htmlspecialchars($c['criteria_name'])?>" placeholder="e.g. Casual Wear" required>
              <input type="number" name="crit_weight[]" value="<?=$c['weight_pct']?>" min="0" max="100" step="0.01" oninput="checkWeights('<?=$ph?>')">
              <input type="number" name="crit_max[]"    value="<?=$c['max_score']?>"  min="1" step="0.01">
              <button type="button" class="crit-del" onclick="delRow(this,'<?=$ph?>')">✕</button>
            </div>
            <?php endforeach; ?>
          <?php else: ?>
            <?php $defaults=$ph==='prelim'?[['Production Number',25,100],['Casual Attire',25,100],['Formal Attire',25,100],['Q&A',25,100]]:[['Final Q&A',50,100],['Gown/Swimsuit',50,100]]; ?>
            <?php foreach($defaults as $i=>[$n,$w,$m]): ?>
            <div class="crit-row" style="animation-delay:<?=($i*.05)?>s">
              <input type="hidden" name="crit_phase[]" value="<?=$ph?>">
              <input type="text"   name="crit_name[]"   value="<?=$n?>" placeholder="Criteria name" required>
              <input type="number" name="crit_weight[]" value="<?=$w?>" min="0" max="100" step="0.01" oninput="checkWeights('<?=$ph?>')">
              <input type="number" name="crit_max[]"    value="<?=$m?>" min="1" step="0.01">
              <button type="button" class="crit-del" onclick="delRow(this,'<?=$ph?>')">✕</button>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
        <div id="weightWarn<?=$ph?>" class="weight-warn">⚠️ Weights must total 100% (currently <span id="wTotal<?=$ph?>">0</span>%)</div>
        <div id="weightOk<?=$ph?>"   class="weight-ok" style="display:none">✅ Weights total 100%</div>
        <div style="display:flex;gap:8px;margin-top:14px;flex-wrap:wrap;">
          <button type="button" onclick="addRow('<?=$ph?>')" class="pg-btn">➕ Add Criteria</button>
          <button type="submit" class="pg-btn primary" id="saveCritBtn<?=$ph?>">💾 Save <?=ucfirst($ph)?> Criteria</button>
        </div>
      </form>
    </div>
    <?php endforeach; ?>

    <?php endif; ?>

    <?php if(isSuperAdmin()): ?>
    <div style="margin-top:24px;padding:16px 18px;border-radius:14px;border:2px solid #fde68a;background:linear-gradient(135deg,#fffdf0,#fff7ed);">
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#92400e;text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px;">
        👑 Finals Top-N Setting
      </div>
      <div style="font-size:12px;color:#b45309;margin-bottom:14px;">
        Ilang contestants ang papasok sa Finals round? Current: <strong>Top <?=$finalsTopN?></strong>
      </div>
      <form method="POST" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <input type="hidden" name="action" value="save_finals_top_n">
        <input type="hidden" name="event_id" value="<?=$selectedEid?>">
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <?php foreach([3,4,5,6,7,8] as $n): ?>
          <label style="display:flex;align-items:center;gap:5px;padding:8px 16px;border-radius:10px;border:2px solid <?=$n==$finalsTopN?'#f59e0b':'var(--border-2)'?>;background:<?=$n==$finalsTopN?'#fef9c3':'var(--surface)'?>;cursor:pointer;font-size:13px;font-weight:700;color:<?=$n==$finalsTopN?'#92400e':'var(--ink-3)'?>;transition:all .13s;">
            <input type="radio" name="finals_top_n" value="<?=$n?>" <?=$n==$finalsTopN?'checked':''?> style="accent-color:#f59e0b;">
            Top <?=$n?>
          </label>
          <?php endforeach; ?>
        </div>
        <button type="submit" class="pg-btn primary" style="background:#f59e0b;border-color:#f59e0b;">
          💾 Save
        </button>
      </form>
      <?php if(($ok??'')==='topn'): ?>
      <div style="margin-top:10px;padding:6px 12px;border-radius:8px;background:#f0fdf4;border:1px solid #bbf7d0;font-size:12px;font-weight:700;color:#16a34a;">✅ Saved! Finals will now use Top <?=$finalsTopN?></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- ══ TAB 2: SCORING (Phase-aware: Prelim / Finals) ══ -->
  <div class="sec-panel" id="tab-scores">
    <?php if(!$prelimCriteria && !$finalCriteria): ?>
    <div class="empty-state"><div class="e-icon">⚙️</div><div class="e-msg">Set up criteria first.</div><div class="e-sub">Go to the Criteria tab to define Preliminary and Finals scoring categories.</div></div>
    <?php elseif(!$regs): ?>
    <div class="empty-state"><div class="e-icon">👥</div><div class="e-msg">No participants registered.</div><div class="e-sub">Register participants in <a href="admin/registrations.php" style="color:var(--pink);">Registrations</a>.</div></div>
    <?php else: ?>

    <!-- Phase toggle bar -->
    <div style="display:flex;align-items:center;gap:0;border-bottom:2px solid var(--border);background:var(--sf2);">
      <div id="score-phase-prelim-tab" class="sec-tab active" onclick="switchScoringPhase('prelim')" style="cursor:pointer;">🎯 Preliminary <small style="font-size:10px;opacity:.7;">(All Contestants)</small></div>
      <div id="score-phase-final-tab"  class="sec-tab"
           onclick="<?php echo $top5Promoted ? "switchScoringPhase('final')" : "showToast('⏳ Finals tab locked — finish all Prelim scoring first.')"; ?>"
           style="cursor:pointer;<?php echo !$top5Promoted?'opacity:.45;':''; ?>">
        <?php if(!$top5Promoted): ?>🔒<?php else: ?>👑<?php endif; ?> Finals
        <?php if($top5Promoted && !$top3Promoted): ?>
          <span style="font-size:9px;font-weight:800;padding:2px 7px;background:#fef9c3;color:#92400e;border-radius:5px;margin-left:4px;">✅ Top 5 Ready</span>
        <?php elseif(!$top5Promoted): ?>
          <small style="font-size:10px;opacity:.7;">(locked until prelim done)</small>
        <?php endif; ?>
        <?php if($top3Promoted): ?>
          <span style="font-size:9px;font-weight:800;padding:2px 7px;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;border-radius:5px;margin-left:4px;">🏆 Top 3 Done</span>
        <?php endif; ?>
      </div>
      <?php if(isSuperAdmin()): ?>
      <div style="margin-left:auto;padding:4px 14px;display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
        <?php if($top5Promoted): ?>
        <button onclick="promoteTop5Ajax(<?=$selectedEid?>)" class="pg-btn" id="promoteTop5Btn"
          style="font-size:11px;border-color:var(--green);color:var(--green);"
          title="Re-calculate Top 5 from latest prelim scores">
          🔄 Re-calculate Top 5
        </button>
        <button onclick="unforceTop5Ajax(<?=$selectedEid?>)" class="pg-btn" id="unforceTop5Btn"
          style="font-size:11px;border-color:#ef4444;color:#ef4444;"
          title="Remove Top 5 promotion — resets finals and unlocks prelim re-scoring">
          🗑️ Unforce Top 5
        </button>
        <?php else: ?>
        <button onclick="promoteTop5Ajax(<?=$selectedEid?>)" class="pg-btn" id="promoteTop5Btn"
          style="font-size:11px;border-color:var(--pink);color:var(--pink);"
          title="Force promote Top 5 to unlock Finals tab">
          ⬆️ Force Top 5
        </button>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- PRELIM SCORING PANEL -->
    <div id="score-phase-prelim">
      <?php if(!$prelimCriteria): ?>
      <div class="empty-state" style="padding:28px;"><div class="e-icon">⚙️</div><div class="e-msg">No preliminary criteria set.</div><div class="e-sub">Go to Criteria tab → Preliminary to add criteria.</div></div>
      <?php else: ?>

      <div style="padding:12px 16px;border-bottom:1px solid var(--border);background:var(--sf2);">
        <?php if($isAdminOnly): ?>
        <!-- Superadmin: overview only, cannot score -->
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <div style="padding:6px 14px;border-radius:9px;background:#fef9c3;border:1.5px solid #fde68a;font-size:12px;font-weight:700;color:#92400e;">
            👁 Admin View — monitoring only. <?php echo count($judges); ?> judge<?php echo count($judges)!=1?'s':''; ?> assigned.
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <?php foreach($judges as $j):
              // Count how many contestants this judge has fully scored
              $jTotal = count($regs) * count($prelimCriteria);
              $jDone  = 0;
              foreach($regs as $reg) {
                $pid2 = getPid($reg);
                foreach($prelimCriteria as $c2) {
                  if(isset($rawScores['prelim'][$c2['criteria_id']][$pid2][$j['user_id']])) $jDone++;
                }
              }
              $jPct = $jTotal > 0 ? round($jDone/$jTotal*100) : 0;
            ?>
            <div style="display:flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;background:var(--sf3);border:1.5px solid <?php echo $jPct==100?'var(--green-bd)':'var(--border)'?>;font-size:11px;font-weight:700;color:<?=$jPct==100?'var(--green)':'var(--ink-3)'; ?>;">
              <?=$jPct==100?'✅':($jPct>0?'⚡':'⏳')?>
              <?=htmlspecialchars($j['full_name'])?>
              <span style="font-size:10px;opacity:.7;"><?=$jPct?>%</span>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php else: ?>
        <!-- Judge: sees only themselves + own progress -->
        <?php
        $myJudge = me();
        $myTotal = count($regs) * count($prelimCriteria);
        $myDone  = 0;
        foreach($regs as $reg) {
          $pid2 = getPid($reg);
          foreach($prelimCriteria as $c2) {
            if(isset($rawScores['prelim'][$c2['criteria_id']][$pid2][$selectedJudgeId])) $myDone++;
          }
        }
        $myPct = $myTotal > 0 ? round($myDone/$myTotal*100) : 0;
        ?>
        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding-bottom:4px;">
          <div style="width:40px;height:40px;border-radius:50%;background:var(--pink);display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-size:18px;font-weight:900;color:#fff;flex-shrink:0;"><?=strtoupper(substr($myJudge['full_name'],0,1))?></div>
          <div>
            <div style="font-size:14px;font-weight:800;color:var(--ink);"><?=htmlspecialchars($myJudge['full_name'])?></div>
            <div style="font-size:11px;color:var(--pink);font-weight:700;">Pageant Judge</div>
          </div>
          <div style="margin-left:auto;text-align:right;">
            <div style="font-size:11px;font-weight:800;color:<?php echo $myPct==100?'var(--green)':'var(--pink)'; ?>;" id="judgeProgressLbl">
              <?=$myDone?>/<?=$myTotal?> scored &nbsp;<span id="judgeProgressPct"><?=$myPct?>%</span>
            </div>
            <div style="width:130px;height:5px;border-radius:999px;background:var(--border);overflow:hidden;margin-top:4px;margin-left:auto;">
              <div id="judgeProgressBar" style="height:100%;width:<?php echo $myPct?>%;background:<?=$myPct==100?'var(--green)':'var(--pink)'; ?>;border-radius:999px;transition:width .4s;"></div>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <!-- CONTESTANT CARD GRID — ALL contestants (Prelim) -->
      <div style="padding:18px 16px;">
        <div style="font-size:11px;font-weight:700;color:var(--ink-4);text-transform:uppercase;letter-spacing:.5px;margin-bottom:16px;">
          👆 Tap a contestant to score them &nbsp;·&nbsp; <span style="color:var(--pink);">Preliminary Phase</span>
        </div>

        <?php
        $femaleRegs = array_filter($regs, function($r){ return ($r['gender']??'Female') === 'Female'; });
        $maleRegs   = array_filter($regs, function($r){ return ($r['gender']??'Female') === 'Male'; });
        $otherRegs  = array_filter($regs, function($r){ $g=$r['gender']??'Female'; return $g!=='Female'&&$g!=='Male'; });

        function renderContestantCard($reg, $num, $selectedJudgeId, $judgeStatus, $totalCriteria, $participantJudgeCount, $judges, $top5ByPid=[]) {
          $pid        = getPid($reg);
          $col        = htmlspecialchars($reg['pcolor'] ?? '#be185d');
          $init       = strtoupper(mb_substr($reg['pname']??'?',0,1));
          $myStatus   = $judgeStatus[$selectedJudgeId][$pid] ?? ['scored'=>0,'total'=>$totalCriteria,'complete'=>false];
          $pjCount    = $participantJudgeCount[$pid] ?? ['done'=>0,'total'=>count($judges)];
          $photo      = !empty($reg['contestant_photo']) && file_exists(UPLOAD_DIR.$reg['contestant_photo'])
                        ? UPLOAD_URL.htmlspecialchars($reg['contestant_photo']) : null;
          $statusClass = $myStatus['complete']?'c-card--done':($myStatus['scored']>0?'c-card--partial':'');
          $isTop5     = isset($top5ByPid[$pid]);
          $top5Rank   = $isTop5 ? $top5ByPid[$pid]['rank_in_gender'] : null;
          $dataJson   = htmlspecialchars(json_encode([
            'pid'       => $pid,
            'name'      => $reg['pname'],
            'college'   => $reg['college_name'] ?? '',
            'color'     => $reg['pcolor'] ?? '#be185d',
            'photo'     => $photo,
            'initial'   => $init,
            'ptype'     => $reg['participant_type'],
            'status'    => $myStatus,
            'num'       => $num,
            'gender'    => $reg['gender'] ?? 'Female',
            'phaseType' => 'prelim',
          ]));
          echo '<div class="c-card '.$statusClass.'" onclick="openScoreModal('.$pid.', '.$dataJson.', null)" style="--c:'.$col.';position:relative;">';
          if($isTop5) {
            echo '<div style="position:absolute;top:6px;right:6px;z-index:5;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;font-size:9px;font-weight:900;padding:3px 8px;border-radius:999px;box-shadow:0 2px 8px rgba(245,158,11,.5);">TOP '.($top5Rank?:'5').'</div>';
          }
          echo '<div class="c-card__photo">';
          if($photo) {
            echo '<img src="'.$photo.'" alt="'.htmlspecialchars($reg['pname']??'').'" class="c-card__img">';
          } else {
            echo '<div class="c-card__initial" style="background:'.$col.'22;color:'.$col.';">'.$init.'</div>';
          }
          if($myStatus['complete']) {
            echo '<div class="c-card__badge c-card__badge--done">&#10003; Scored</div>';
          } elseif($myStatus['scored'] > 0) {
            echo '<div class="c-card__badge c-card__badge--partial">&#9889; '.$myStatus['scored'].'/'.$myStatus['total'].'</div>';
          } else {
            echo '<div class="c-card__badge c-card__badge--none">Tap to Score</div>';
          }
          echo '</div>';
          echo '<div class="c-card__info">';
          echo '<div style="display:flex;align-items:center;gap:5px;margin-bottom:3px;">';
          echo '<span style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;background:'.$col.'22;border:1.5px solid '.$col.'55;font-size:9.5px;font-weight:900;color:'.$col.';flex-shrink:0;">'.$num.'</span>';
          echo '<div class="c-card__name" style="margin-bottom:0;">'.htmlspecialchars($reg['pname']??'-').'</div>';
          echo '</div>';
          if(!empty($reg['college_name'])) {
            echo '<div class="c-card__college" style="color:'.$col.';">'.htmlspecialchars($reg['college_name']).'</div>';
          }
          echo '<div class="c-card__judges">';
          foreach($judges as $ji => $jj) {
            $jDone = $judgeStatus[$jj['user_id']][$pid]['complete'] ?? false;
            echo '<div class="c-card__judge-dot '.($jDone?'done':'').'" title="'.htmlspecialchars($jj['full_name']).'"></div>';
          }
          echo '<span class="c-card__judge-lbl">'.$pjCount['done'].'/'.$pjCount['total'].' judges</span>';
          echo '</div>';
          echo '</div>';
          echo '</div>';
        }
        ?>

        <?php if($femaleRegs): ?>
        <div style="margin-bottom:24px;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;padding:8px 14px;border-radius:12px;background:linear-gradient(135deg,#fdf2f8,#fff0f6);border:1.5px solid #f9a8d4;">
            <span style="font-size:18px;">👩</span>
            <div>
              <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#9d174d;letter-spacing:.5px;text-transform:uppercase;">Female <?=TERM_CONTESTANT?>s</div>
              <div style="font-size:11px;color:#be185d;font-weight:600;"><?=count($femaleRegs)?> registered</div>
            </div>
          </div>
          <div class="contestant-grid">
            <?php foreach($femaleRegs as $reg):
              $fn = isset($reg['candidate_no']) && $reg['candidate_no'] !== null && (int)$reg['candidate_no'] > 0 ? (int)$reg['candidate_no'] : '?';
              renderContestantCard($reg, $fn, $selectedJudgeId, $judgeStatusFlat, $totalCriteria, $participantJudgeCount, $judges, $top5ByPid);
            endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <?php if($maleRegs): ?>
        <div style="margin-bottom:24px;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;padding:8px 14px;border-radius:12px;background:linear-gradient(135deg,#eff6ff,#f0f9ff);border:1.5px solid #bfdbfe;">
            <span style="font-size:18px;">👨</span>
            <div>
              <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#1e40af;letter-spacing:.5px;text-transform:uppercase;">Male <?=TERM_CONTESTANT?>s</div>
              <div style="font-size:11px;color:#1d4ed8;font-weight:600;"><?=count($maleRegs)?> registered</div>
            </div>
          </div>
          <div class="contestant-grid">
            <?php foreach($maleRegs as $reg):
              $mn = isset($reg['candidate_no']) && $reg['candidate_no'] !== null && (int)$reg['candidate_no'] > 0 ? (int)$reg['candidate_no'] : '?';
              renderContestantCard($reg, $mn, $selectedJudgeId, $judgeStatusFlat, $totalCriteria, $participantJudgeCount, $judges, $top5ByPid);
            endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <?php if($otherRegs): ?>
        <div style="margin-bottom:24px;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;padding:8px 14px;border-radius:12px;background:var(--sf2);border:1.5px solid var(--border);">
            <span style="font-size:18px;">&#11088;</span>
            <div>
              <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:var(--ink);letter-spacing:.5px;text-transform:uppercase;">Other <?=TERM_CONTESTANT?>s</div>
              <div style="font-size:11px;color:var(--ink-4);font-weight:600;"><?=count($otherRegs)?> registered</div>
            </div>
          </div>
          <div class="contestant-grid">
            <?php $on=0; foreach($otherRegs as $reg): $on++;
              renderContestantCard($reg, $on, $selectedJudgeId, $judgeStatusFlat, $totalCriteria, $participantJudgeCount, $judges, $top5ByPid);
            endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <?php if(!$femaleRegs && !$maleRegs && !$otherRegs): ?>
        <div style="text-align:center;padding:40px 20px;color:var(--ink-4);">
          <div style="font-size:36px;margin-bottom:10px;">👥</div>
          <div style="font-size:14px;font-weight:700;">No contestants registered yet.</div>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; // end if prelimCriteria ?>
    </div><!-- end #score-phase-prelim -->

    <!-- FINALS SCORING PANEL — Top 5 only -->
    <div id="score-phase-final" style="display:none;">
      <?php if(!$finalCriteria): ?>
      <div class="empty-state" style="padding:28px;"><div class="e-icon">⚙️</div><div class="e-msg">No Finals criteria set.</div><div class="e-sub">Go to Criteria tab → Finals to add criteria.</div></div>
      <?php elseif(!$top5Promoted): ?>
      <div class="empty-state" style="padding:40px 20px;">
        <div class="e-icon">⬆️</div>
        <div class="e-msg">Top 5 not yet promoted.</div>
        <div class="e-sub">Complete Preliminary scoring — once all judges have scored all contestants, Top 5 will be <strong>automatically promoted</strong> and this tab will unlock.</div>
        <?php if(isSuperAdmin()): ?>
        <div style="margin-top:14px;font-size:12px;color:var(--ink-4);">
          Superadmin: if all prelim scores are done but Top 5 didn't auto-promote,
          <button onclick="promoteTop5Ajax(<?=$selectedEid?>)" class="pg-btn" style="font-size:11px;padding:5px 10px;">force promote</button>
        </div>
        <?php endif; ?>
      </div>
      <?php else: ?>

      <?php
      // Show judge selector for finals too
      $top5Regs_F = array_filter($regs, function($r) use ($top5ByPid) {
        $pid = getPid($r);
        return isset($top5ByPid[$pid]) && ($r['gender']??'Female') === 'Female';
      });
      $top5Regs_M = array_filter($regs, function($r) use ($top5ByPid) {
        $pid = getPid($r);
        return isset($top5ByPid[$pid]) && ($r['gender']??'Female') === 'Male';
      });
      $totalFinalCrit = count($finalCriteria);
      ?>

      <div style="padding:12px 16px;border-bottom:1px solid var(--border);background:linear-gradient(135deg,#fffdf0,#fff);">
        <div style="font-size:12px;font-weight:800;color:#92400e;padding:8px 12px;border-radius:9px;background:#fef9c3;border:1px solid #fde68a;margin-bottom:10px;">
          👑 Finals Scoring — Top 5 compete · highest 3 scores become 1st, 2nd, 3rd Place.
        </div>
        <?php if($isAdminOnly): ?>
        <!-- admin sees judge list in finals too, read-only -->
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px;">
          <?php foreach($judges as $j): ?>
          <span style="padding:4px 11px;border-radius:999px;font-size:11px;font-weight:700;background:var(--sf3);border:1px solid var(--border);color:var(--ink-3);"><?=htmlspecialchars($j['full_name'])?></span>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <!-- judge sees their name -->
        <?php $myJ=me(); ?>
        <div style="font-size:12px;font-weight:700;color:var(--ink-3);margin-top:4px;">
          Scoring as: <strong style="color:var(--pink);"><?=htmlspecialchars($myJ['full_name'])?></strong>
        </div>
        <?php endif; ?>
      </div>

      <div style="padding:18px 16px;">
        <?php if($top5Regs_F): ?>
        <div style="margin-bottom:24px;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;padding:8px 14px;border-radius:12px;background:linear-gradient(135deg,#fffdf0,#fff7ed);border:1.5px solid #fde68a;">
            <span style="font-size:20px;">👸</span>
            <div>
              <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#92400e;letter-spacing:.5px;text-transform:uppercase;">Top 5 Female Finalists</div>
              <div style="font-size:11px;color:#d97706;font-weight:600;">Finals scoring — Top 3 become Ms. <?=htmlspecialchars(EVENT_TITLE)?> 1st/2nd/3rd</div>
            </div>
          </div>
          <div class="contestant-grid">
            <?php $fn=0; foreach($top5Regs_F as $reg):
              $pid  = getPid($reg);
              $t5   = $top5ByPid[$pid];
              $fn++;
              $col  = htmlspecialchars($reg['pcolor']??'#be185d');
              $init = strtoupper(mb_substr($reg['pname']??'?',0,1));
              $photo= !empty($reg['contestant_photo'])&&file_exists(UPLOAD_DIR.$reg['contestant_photo'])?UPLOAD_URL.htmlspecialchars($reg['contestant_photo']):null;
              $fjStatus = $judgeStatus['final'][$selectedJudgeId][$pid] ?? ['scored'=>0,'total'=>$totalFinalCrit,'complete'=>false];
              $fjDone   = 0; foreach($judges as $j){ if($judgeStatus['final'][$j['user_id']][$pid]['complete']??false) $fjDone++; }
              $statusClass = $fjStatus['complete']?'c-card--done':($fjStatus['scored']>0?'c-card--partial':'');
              $dataJson = htmlspecialchars(json_encode(['pid'=>$pid,'name'=>$reg['pname'],'college'=>$reg['college_name']??'','color'=>$reg['pcolor']??'#be185d','photo'=>$photo,'initial'=>$init,'ptype'=>$reg['participant_type'],'status'=>$fjStatus,'num'=>$t5['rank_in_gender'],'gender'=>$reg['gender']??'Female','phaseType'=>'final']));
            ?>
            <div class="c-card <?=$statusClass?>" onclick="openScoreModal(<?=$pid?>, <?=$dataJson?>, null)" style="--c:<?=$col?>;position:relative;">
              <div style="position:absolute;top:6px;right:6px;z-index:5;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;font-size:9px;font-weight:900;padding:3px 8px;border-radius:999px;">TOP <?=$correctedTop5Rank[$pid] ?? $t5['rank_in_gender']?></div>
              <div class="c-card__photo">
                <?php if($photo):?><img src="<?=$photo?>" alt="<?=htmlspecialchars($reg['pname']??'')?>" class="c-card__img"><?php else: ?><div class="c-card__initial" style="background:<?=$col?>22;color:<?=$col?>;"><?=$init?></div><?php endif;?>
                <div class="c-card__badge <?=$fjStatus['complete']?'c-card__badge--done':($fjStatus['scored']>0?'c-card__badge--partial':'c-card__badge--none')?>"><?=$fjStatus['complete']?'✅ Final Scored':($fjStatus['scored']>0?'⚡ '.$fjStatus['scored'].'/'.$totalFinalCrit:'Score Finals')?></div>
              </div>
              <div class="c-card__info">
                <div style="display:flex;align-items:center;gap:5px;margin-bottom:3px;">
                  <span style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;background:#fef9c3;border:1.5px solid #fde68a;font-size:9.5px;font-weight:900;color:#92400e;flex-shrink:0;"><?=$correctedTop5Rank[$pid] ?? $t5['rank_in_gender']?></span>
                  <div class="c-card__name" style="margin-bottom:0;"><?=htmlspecialchars($reg['pname']??'-')?></div>
                </div>
                <div class="c-card__college" style="color:<?=$col?>;"><?=htmlspecialchars($reg['college_name']??'')?></div>
                <div style="font-size:10px;color:var(--ink-4);margin-top:3px;">Prelim: <?=round((float)$t5['prelim_score'],2)?></div>
                <div class="c-card__judges">
                  <?php foreach($judges as $jj): $jDone=$judgeStatus['final'][$jj['user_id']][$pid]['complete']??false; ?>
                  <div class="c-card__judge-dot <?php echo $jDone?'done':''; ?>" title="<?=htmlspecialchars($jj['full_name'])?>"></div>
                  <?php endforeach; ?>
                  <span class="c-card__judge-lbl"><?=$fjDone?>/<?=count($judges)?> judges</span>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <?php if($top5Regs_M): ?>
        <div style="margin-bottom:24px;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;padding:8px 14px;border-radius:12px;background:linear-gradient(135deg,#fffdf0,#fff7ed);border:1.5px solid #fde68a;">
            <span style="font-size:20px;">🤴</span>
            <div>
              <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#92400e;letter-spacing:.5px;text-transform:uppercase;">Top 5 Male Finalists</div>
              <div style="font-size:11px;color:#d97706;font-weight:600;">Finals scoring — Top 3 become Mr. <?=htmlspecialchars(EVENT_TITLE)?> 1st/2nd/3rd</div>
            </div>
          </div>
          <div class="contestant-grid">
            <?php $mn=0; foreach($top5Regs_M as $reg):
              $pid  = getPid($reg);
              $t5   = $top5ByPid[$pid];
              $mn++;
              $col  = htmlspecialchars($reg['pcolor']??'#1d4ed8');
              $init = strtoupper(mb_substr($reg['pname']??'?',0,1));
              $photo= !empty($reg['contestant_photo'])&&file_exists(UPLOAD_DIR.$reg['contestant_photo'])?UPLOAD_URL.htmlspecialchars($reg['contestant_photo']):null;
              $fjStatus = $judgeStatus['final'][$selectedJudgeId][$pid] ?? ['scored'=>0,'total'=>$totalFinalCrit,'complete'=>false];
              $fjDone   = 0; foreach($judges as $j){ if($judgeStatus['final'][$j['user_id']][$pid]['complete']??false) $fjDone++; }
              $statusClass = $fjStatus['complete']?'c-card--done':($fjStatus['scored']>0?'c-card--partial':'');
              $dataJson = htmlspecialchars(json_encode(['pid'=>$pid,'name'=>$reg['pname'],'college'=>$reg['college_name']??'','color'=>$reg['pcolor']??'#1d4ed8','photo'=>$photo,'initial'=>$init,'ptype'=>$reg['participant_type'],'status'=>$fjStatus,'num'=>$t5['rank_in_gender'],'gender'=>$reg['gender']??'Male','phaseType'=>'final']));
            ?>
            <div class="c-card <?=$statusClass?>" onclick="openScoreModal(<?=$pid?>, <?=$dataJson?>, null)" style="--c:<?=$col?>;position:relative;">
              <div style="position:absolute;top:6px;right:6px;z-index:5;background:linear-gradient(135deg,#3b82f6,#1d4ed8);color:#fff;font-size:9px;font-weight:900;padding:3px 8px;border-radius:999px;">TOP <?=$t5['rank_in_gender']?></div>
              <div class="c-card__photo">
                <?php if($photo):?><img src="<?=$photo?>" alt="<?=htmlspecialchars($reg['pname']??'')?>" class="c-card__img"><?php else: ?><div class="c-card__initial" style="background:<?=$col?>22;color:<?=$col?>;"><?=$init?></div><?php endif;?>
                <div class="c-card__badge <?=$fjStatus['complete']?'c-card__badge--done':($fjStatus['scored']>0?'c-card__badge--partial':'c-card__badge--none')?>"><?=$fjStatus['complete']?'✅ Final Scored':($fjStatus['scored']>0?'⚡ '.$fjStatus['scored'].'/'.$totalFinalCrit:'Score Finals')?></div>
              </div>
              <div class="c-card__info">
                <div style="display:flex;align-items:center;gap:5px;margin-bottom:3px;">
                  <span style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;background:#dbeafe;border:1.5px solid #93c5fd;font-size:9.5px;font-weight:900;color:#1e40af;flex-shrink:0;"><?=$t5['rank_in_gender']?></span>
                  <div class="c-card__name" style="margin-bottom:0;"><?=htmlspecialchars($reg['pname']??'-')?></div>
                </div>
                <div class="c-card__college" style="color:<?=$col?>;"><?=htmlspecialchars($reg['college_name']??'')?></div>
                <div style="font-size:10px;color:var(--ink-4);margin-top:3px;">Prelim: <?=round((float)$t5['prelim_score'],2)?></div>
                <div class="c-card__judges">
                  <?php foreach($judges as $jj): $jDone=$judgeStatus['final'][$jj['user_id']][$pid]['complete']??false; ?>
                  <div class="c-card__judge-dot <?php echo $jDone?'done':''; ?>" title="<?=htmlspecialchars($jj['full_name'])?>"></div>
                  <?php endforeach; ?>
                  <span class="c-card__judge-lbl"><?=$fjDone?>/<?=count($judges)?> judges</span>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; // end if top5Promoted ?>
    </div><!-- end #score-phase-final -->

    <?php endif; // end criteria/regs check ?>
  </div>

  <!-- ══ TAB 3: RESULTS ══ -->
  <div class="sec-panel" id="tab-results">
    <?php if(!$resultsReady && !isSuperAdmin()): ?>
    <div class="empty-state">
      <div class="e-icon">🔒</div>
      <div class="e-msg" style="color:var(--pink);">Results not yet available.</div>
      <div class="e-sub">
        <?php if(!$prelimAllDone): ?>
          Waiting for all judges to finish <strong>preliminary scoring</strong>.
        <?php elseif($finalCriteria && !$top5Promoted): ?>
          Prelim done — waiting for <strong>Top 5 promotion</strong>.
        <?php elseif($finalCriteria && !$finalsAllDone): ?>
          Waiting for all judges to finish <strong>finals scoring</strong>.
        <?php else: ?>
          Scoring in progress.
        <?php endif; ?>
      </div>
    </div>
    <?php elseif(!$results && !$regs): ?>
    <div class="empty-state">
      <div class="e-icon">🏆</div>
      <div class="e-msg">No results yet.</div>
      <div class="e-sub">Enter scores to generate rankings.</div>
    </div>
    <?php else: ?>
    <?php
    // Per-phase per-criteria averages
    $critAvgs = ['prelim'=>[], 'final'=>[]];
    if($selectedEid) {
      foreach($allCriteria as $c) {
        $ph   = $c['phase_type'] ?? 'prelim';
        $rows = db()->all(
          "SELECT CASE WHEN team_id IS NOT NULL THEN team_id ELSE student_id END AS pid,
                  AVG(raw_score) AS avg
           FROM pageant_scores WHERE event_id=? AND criteria_id=? AND phase_type=? GROUP BY pid",
          [$selectedEid, $c['criteria_id'], $ph]
        );
        foreach($rows as $r) $critAvgs[$ph][$r['pid']][$c['criteria_id']] = round((float)$r['avg'],2);
      }
    }
    // Split into finalists vs prelim-only
    $finalistResults = array_values(array_filter($results, fn($r) => ($r['remarks']??'')=='Pageant-Final'));
    $prelimResults   = array_values($results); // all (for prelim table)
    ?>

    <?php if($finalistResults): ?>
    <!-- ══ TOP 3 WINNERS (from finals) ══ -->
    <div style="margin-bottom:22px;padding:16px 16px 18px;background:linear-gradient(135deg,#1a0533 0%,#4a0072 40%,#9d174d 100%);border-radius:16px;box-shadow:0 12px 40px rgba(74,0,114,.3);">
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:20px;font-weight:900;color:#fff;text-transform:uppercase;letter-spacing:1px;margin-bottom:14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        🏆 <?=htmlspecialchars(EVENT_TITLE)?> — Official Winners
        <span style="font-size:11px;font-weight:700;padding:3px 10px;border-radius:999px;background:rgba(255,255,255,.15);color:rgba(255,255,255,.85);letter-spacing:.3px;text-transform:none;">Based on Finals Scores</span>
      </div>
      <?php
      $winF = array_values(array_filter($finalistResults, fn($r) => ($r['gender']??'Female')==='Female'));
      $winM = array_values(array_filter($finalistResults, fn($r) => ($r['gender']??'Female')==='Male'));
      usort($winF, fn($a,$b) => $b['raw_score'] <=> $a['raw_score']);
      usort($winM, fn($a,$b) => $b['raw_score'] <=> $a['raw_score']);
      $winnerLabels = ['1st Place','2nd Place','3rd Place'];
      $winnerColors = ['#f59e0b','#94a3b8','#cd7c2f'];
      $medalEmoji   = ['🥇','🥈','🥉'];
      foreach([['&#9792; Female','#f9a8d4',$winF],['&#9794; Male','#93c5fd',$winM]] as [$gLabel,$gAccent,$gList]):
        if(!$gList) continue;
        $top3list = array_slice($gList, 0, 3);
        $restlist = array_slice($gList, 3);
      ?>
      <div style="margin-bottom:16px;">
        <div style="font-size:11px;font-weight:800;color:<?=$gAccent?>;text-transform:uppercase;letter-spacing:.8px;margin-bottom:10px;"><?=$gLabel?></div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px;margin-bottom:10px;">
          <?php foreach($top3list as $wi=>$res):
            $pid   = !empty($res['team_id'])?(int)$res['team_id']:(int)$res['student_id'];
            $col   = htmlspecialchars($res['pcolor']??'#be185d');
            $rank  = $wi + 1;
            $wColor = $winnerColors[$wi];
            $medal  = $medalEmoji[$wi];
            $prelScore = $top5ByPid[$pid]['prelim_score'] ?? 0;
          ?>
          <div style="border-radius:14px;background:rgba(255,255,255,.1);border:2px solid <?=$wColor?>;overflow:hidden;box-shadow:0 8px 28px rgba(0,0,0,.3);">
            <div style="height:5px;background:<?=$wColor?>;"></div>
            <div style="padding:14px 14px 12px;display:flex;align-items:flex-start;gap:10px;">
              <div style="font-size:28px;flex-shrink:0;line-height:1;"><?=$medal?></div>
              <div style="flex:1;min-width:0;">
                <div style="font-size:9px;font-weight:900;color:<?=$wColor?>;text-transform:uppercase;letter-spacing:.8px;margin-bottom:3px;"><?=$winnerLabels[$wi]?></div>
                <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#fff;line-height:1.1;word-break:break-word;"><?=htmlspecialchars($res['pname']??'-')?></div>
                <?php if(!empty($res['college_name'])): ?><div style="font-size:10px;color:rgba(255,255,255,.6);font-weight:600;margin-top:2px;"><?=htmlspecialchars($res['college_name'])?></div><?php endif; ?>
                <div style="margin-top:8px;display:flex;align-items:baseline;gap:6px;">
                  <span style="font-family:'Barlow Condensed',sans-serif;font-size:22px;font-weight:900;color:<?=$wColor?>;"><?=round((float)$res['raw_score'],2)?></span>
                  <span style="font-size:10px;color:rgba(255,255,255,.5);font-weight:600;">finals</span>
                </div>
                <div style="font-size:9.5px;color:rgba(255,255,255,.45);margin-top:1px;">Prelim: <?=round((float)$prelScore,2)?></div>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php if($restlist): ?>
        <div style="font-size:10px;font-weight:700;color:rgba(255,255,255,.5);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;">Also in Finals (4th–5th)</div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <?php foreach($restlist as $ri=>$res):
            $pid = !empty($res['team_id'])?(int)$res['team_id']:(int)$res['student_id'];
            $rank = $ri + 4;
            $prelScore = $top5ByPid[$pid]['prelim_score'] ?? 0;
          ?>
          <div style="display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:10px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.15);">
            <span style="font-family:'Barlow Condensed',sans-serif;font-size:16px;font-weight:900;color:rgba(255,255,255,.4);"><?=$rank?></span>
            <div>
              <div style="font-family:'Barlow Condensed',sans-serif;font-size:13px;font-weight:800;color:rgba(255,255,255,.75);"><?=htmlspecialchars($res['pname']??'-')?></div>
              <?php if(!empty($res['college_name'])): ?><div style="font-size:10px;color:rgba(255,255,255,.4);"><?=htmlspecialchars($res['college_name'])?></div><?php endif; ?>
              <div style="font-size:10px;color:rgba(255,255,255,.5);margin-top:2px;">Finals: <?=round((float)$res['raw_score'],2)?> · Prelim: <?=round((float)$prelScore,2)?></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Full Finals Breakdown Table -->
    <div style="margin-bottom:22px;padding:12px 16px 16px;background:linear-gradient(135deg,#fffdf0,#fff7ed);border-radius:12px;border:1.5px solid #fde68a;">
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:16px;font-weight:900;color:#92400e;text-transform:uppercase;letter-spacing:.5px;margin-bottom:12px;">
        👑 Finals Full Breakdown — Top 5 Per Gender
        <span style="font-size:11px;font-weight:600;color:#b45309;text-transform:none;letter-spacing:0;"> · 🥇🥈🥉 = official winners</span>
      </div>
      <?php
      $finF = array_filter($finalistResults, fn($r) => ($r['gender']??'Female')==='Female');
      $finM = array_filter($finalistResults, fn($r) => ($r['gender']??'Female')==='Male');
      foreach([['&#9792; Female Finalists','#9d174d','#fdf2f8','#f9a8d4',$finF],['&#9794; Male Finalists','#1e40af','#eff6ff','#bfdbfe',$finM]] as [$gLabel,$gColor,$gBg,$gBd,$gList]):
        if(!$gList) continue;
        $gList = array_values($gList);
        usort($gList, fn($a,$b) => $b['raw_score'] <=> $a['raw_score']);
      ?>
      <div style="margin-bottom:14px;">
        <div style="font-size:11px;font-weight:800;color:<?=$gColor?>;text-transform:uppercase;padding:4px 9px;border-radius:6px;background:<?=$gBg?>;display:inline-block;border:1px solid <?=$gBd?>;margin-bottom:7px;"><?=$gLabel?></div>
        <div class="res-tbl-wrap"><table class="res-tbl">
          <thead><tr>
            <th style="text-align:center;width:44px;">Rank</th>
            <th style="text-align:left;">Finalist</th>
            <?php foreach($finalCriteria as $c): ?>
            <th style="text-align:center;"><?=htmlspecialchars($c['criteria_name'])?><br><span style="font-size:9px;opacity:.6;"><?=$c['weight_pct']?>%</span></th>
            <?php endforeach; ?>
            <th style="text-align:center;background:#fef9c3;color:#92400e;">Finals Score</th>
            <th style="text-align:center;">Award</th>
            <th style="text-align:center;">Dept Pts<?php if(!$finalsAllDone): ?><br><span style="font-size:8px;color:var(--ink-5);font-weight:500;">after finals</span><?php endif; ?></th>
          </tr></thead>
          <tbody>
          <?php $gRank=0; foreach($gList as $res):
            $gRank++;
            $pid   = !empty($res['team_id'])?(int)$res['team_id']:(int)$res['student_id'];
            $col   = htmlspecialchars($res['pcolor']??'#be185d');
            $init  = strtoupper(mb_substr($res['pname']??'?',0,1));
            $medal3 = $gRank==1?'🥇':($gRank==2?'🥈':($gRank==3?'🥉':''));
            $awardLabel = $gRank==1?'1st Place':($gRank==2?'2nd Place':($gRank==3?'3rd Place':'Finalist'));
            $awardBg = $gRank==1?'linear-gradient(135deg,#f59e0b,#d97706)':($gRank==2?'linear-gradient(135deg,#94a3b8,#64748b)':($gRank==3?'linear-gradient(135deg,#cd7c2f,#a16207)':'var(--sf3)'));
            $awardColor = $gRank<=3 ? '#fff' : 'var(--ink-4)';
            $rkCls = $gRank==1?'r1':($gRank==2?'r2':($gRank==3?'r3':''));
            $prelScore = $top5ByPid[$pid]['prelim_score'] ?? 0;
          ?>
          <tr class="<?=$rkCls?>" style="animation:rowIn .3s ease <?=($gRank*.06)?>s both">
            <td style="text-align:center;">
              <div class="rank-badge <?php echo ($gRank==1?'rk1':($gRank==2?'rk2':($gRank==3?'rk3':'rkn'))); ?>" style="margin:0 auto;"><?php echo $medal3?:$gRank; ?></div>
            </td>
            <td>
              <div class="p-cell">
                <div class="p-logo" style="width:34px;height:34px;background:<?=$col?>22;border:2px solid <?=$col?>55;">
                  <?php if(!empty($res['plogo'])&&file_exists(UPLOAD_DIR.$res['plogo'])): ?>
                  <img src="<?=UPLOAD_URL.htmlspecialchars($res['plogo'])?>" style="width:30px;height:30px;border-radius:50%;object-fit:cover;">
                  <?php else: ?><span style="font-size:12px;font-weight:900;color:<?=$col?>"><?=$init?></span><?php endif; ?>
                </div>
                <div>
                  <div class="p-name"><?=htmlspecialchars($res['pname']??'')?></div>
                  <?php if(!empty($res['college_name'])): ?><div style="font-size:10px;color:var(--ink-4);"><?=htmlspecialchars($res['college_name'])?></div><?php endif; ?>
                  <div style="font-size:9.5px;color:var(--ink-4);">Prelim: <?=round((float)$prelScore,2)?></div>
                </div>
              </div>
            </td>
            <?php foreach($finalCriteria as $c): $avg=$critAvgs['final'][$pid][$c['criteria_id']]??null; ?>
            <td style="text-align:center;">
              <?php if($avg!==null): ?>
              <div style="font-size:13px;font-weight:700;color:var(--ink-2);"><?=$avg?></div>
              <div style="height:4px;border-radius:999px;background:var(--sf3);overflow:hidden;margin-top:3px;width:40px;margin-left:auto;margin-right:auto;">
                <div style="height:100%;border-radius:999px;background:#f59e0b;width:<?=min(100,round($avg/$c['max_score']*100))?>%;"></div>
              </div>
              <?php else: ?><span style="color:var(--ink-5);">&#8212;</span><?php endif; ?>
            </td>
            <?php endforeach; ?>
            <td style="text-align:center;background:#fef9c3;">
              <span style="font-family:'Barlow Condensed',sans-serif;font-size:20px;font-weight:900;color:#92400e;"><?=round((float)$res['raw_score'],2)?></span>
              <div style="font-size:10px;color:var(--ink-4);">/ 100</div>
            </td>
            <td style="text-align:center;">
              <span style="display:inline-block;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:800;color:<?=$awardColor?>;background:<?=$awardBg?>;"><?=$medal3?> <?=$awardLabel?></span>
            </td>
            <td style="text-align:center;">
              <span style="display:inline-block;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:800;color:#fff;background:<?=$col?>;"> <?=$res['points_awarded']?></span>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; // finalistResults ?>

    <!-- ══ BEST IN CRITERIA — Special Awards ══ -->
    <?php
    // For each criteria: find top-1 contestant per GENDER by highest AVG score across all judges
    $bestInCriteria = [];
    if ($selectedEid && $prelimAllDone) {
      // Split regs by gender
      $rFemale = array_values(array_filter($regs, fn($r) => ($r['gender']??'Female') === 'Female'));
      $rMale   = array_values(array_filter($regs, fn($r) => ($r['gender']??'Female') === 'Male'));

      foreach ($prelimCriteria as $c) {
        $cid   = (int)$c['criteria_id'];
        $entry = ['criteria' => $c, 'female' => null, 'male' => null];

        foreach ([['female', $rFemale], ['male', $rMale]] as [$key, $group]) {
          $best = null; $bestAvg = -1;
          foreach ($group as $reg) {
            $pid  = getPid($reg);
            $vals = array_values($rawScores['prelim'][$cid][$pid] ?? []);
            if (!$vals) continue;
            $avg = round(array_sum($vals) / count($vals), 2);
            if ($avg > $bestAvg) { $bestAvg = $avg; $best = $reg; $best['_avg'] = $avg; }
          }
          $entry[$key] = $best;
        }
        if ($entry['female'] || $entry['male']) $bestInCriteria[] = $entry;
      }
    }
    ?>

    <?php if ($bestInCriteria): ?>
    <div style="margin-bottom:22px;">
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:16px;font-weight:900;color:var(--ink);text-transform:uppercase;letter-spacing:.5px;margin-bottom:12px;padding:10px 14px;border-radius:12px;background:linear-gradient(90deg,#fdf2f8,#fff);border:1.5px solid #f9a8d4;display:flex;align-items:center;gap:8px;">
        🌟 Best in Criteria — Special Awards
        <span style="font-size:11px;font-weight:600;color:var(--ink-4);text-transform:none;letter-spacing:0;margin-left:4px;">· Top 1 per gender · highest average score per criteria</span>
      </div>
      <div style="display:flex;flex-direction:column;gap:14px;">
        <?php foreach ($bestInCriteria as $item):
          $c = $item['criteria'];
        ?>
        <div style="border:1.5px solid var(--border);border-radius:14px;overflow:hidden;">
          <!-- criteria header -->
          <div style="padding:8px 14px;background:linear-gradient(90deg,var(--sf2),var(--surface));border-bottom:1.5px solid var(--border);display:flex;align-items:center;gap:8px;">
            <span style="font-family:'Barlow Condensed',sans-serif;font-size:14px;font-weight:900;color:var(--ink);text-transform:uppercase;letter-spacing:.4px;">
              🏅 Best in <?=htmlspecialchars($c['criteria_name'])?>
            </span>
            <span style="font-size:10px;color:var(--ink-4);"><?=$c['weight_pct']?>% · max <?=$c['max_score']?></span>
          </div>
          <!-- winners row -->
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:0;">
            <?php foreach([['female',$item['female'],'#9d174d','#fdf2f8','#f9a8d4','♀ Female'],['male',$item['male'],'#1e40af','#eff6ff','#bfdbfe','♂ Male']] as [$key,$w,$col,$bg,$bd,$lbl]): ?>
            <div style="padding:14px 16px;background:<?=$bg?>;<?=$key==='female'?'border-right:1px solid '.$bd.';':''?>">
              <div style="font-size:9.5px;font-weight:800;color:<?=$col?>;text-transform:uppercase;letter-spacing:.6px;margin-bottom:8px;"><?=$lbl?></div>
              <?php if($w): $wCol=htmlspecialchars($w['pcolor']??$col); $init=strtoupper(mb_substr($w['pname']??'?',0,1)); ?>
              <div style="display:flex;align-items:center;gap:10px;">
                <!-- gold #1 badge -->
                <div style="position:relative;flex-shrink:0;">
                  <div style="width:42px;height:42px;border-radius:50%;background:<?=$wCol?>22;border:2.5px solid <?=$wCol?>66;display:flex;align-items:center;justify-content:center;">
                    <?php if(!empty($w['plogo'])&&file_exists(UPLOAD_DIR.$w['plogo'])): ?>
                    <img src="<?=UPLOAD_URL.htmlspecialchars($w['plogo'])?>" style="width:38px;height:38px;border-radius:50%;object-fit:cover;">
                    <?php else: ?>
                    <span style="font-family:'Barlow Condensed',sans-serif;font-size:16px;font-weight:900;color:<?=$wCol?>"><?=$init?></span>
                    <?php endif; ?>
                  </div>
                  <div style="position:absolute;bottom:-3px;right:-3px;width:18px;height:18px;border-radius:50%;background:#f59e0b;border:2px solid #fff;display:flex;align-items:center;justify-content:center;font-size:9px;font-weight:900;color:#fff;font-family:'Barlow Condensed',sans-serif;">1</div>
                </div>
                <div style="min-width:0;">
                  <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:var(--ink);line-height:1.1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?=htmlspecialchars($w['pname']??'—')?></div>
                  <?php if(!empty($w['college_name'])): ?>
                  <div style="font-size:10px;color:var(--ink-4);margin-top:1px;"><?=htmlspecialchars($w['college_name'])?></div>
                  <?php endif; ?>
                  <div style="margin-top:5px;display:flex;align-items:center;gap:6px;">
                    <div style="flex:1;height:4px;border-radius:99px;background:<?=$bd?>;">
                      <?php $maxSc=(float)($c['max_score']??100); $pct=$maxSc>0?min(100,round($w['_avg']/$maxSc*100)):0; ?>
                      <div style="width:<?=$pct?>%;height:100%;border-radius:99px;background:<?=$col?>;"></div>
                    </div>
                    <span style="font-family:'Barlow Condensed',sans-serif;font-size:14px;font-weight:900;color:<?=$col?>;white-space:nowrap;">🥇 <?=$w['_avg']?> / <?=(int)$maxSc?></span>
                  </div>
                </div>
              </div>
              <?php else: ?>
              <div style="font-size:12px;color:var(--ink-5);padding:6px 0;">No contestants yet</div>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; // bestInCriteria ?>

    <!-- Preliminary Standings -->
    <div>
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:var(--ink);text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px;padding:8px 14px;border-radius:10px;background:var(--sf2);border:1.5px solid var(--border);">
        🎯 Preliminary Standings — All Contestants
        <span style="font-size:11px;font-weight:600;color:var(--ink-4);text-transform:none;letter-spacing:0;"> · determines Top 5 selection &amp; dept bonus points</span>
      </div>
      <?php
      // Build lookup from results for dept pts / rank_place
      $resultsByPid = [];
      foreach($results as $r) {
        $rpid = !empty($r['team_id']) ? (int)$r['team_id'] : (int)$r['student_id'];
        $resultsByPid[$rpid] = $r;
      }

      // RANKING FIX: Compute live prelim score for every contestant from rawScores
      // so the table is sorted by ACTUAL score — not by stale rank_place from scores table.
      $totalWeightAll = array_sum(array_column($prelimCriteria, 'weight_pct'));
      $liveScoreMap = []; // pid => computed prelim score
      foreach($regs as $reg2) {
        $pid2 = getPid($reg2);
        $ws = 0.0;
        if ($totalWeightAll > 0) {
          foreach ($prelimCriteria as $pc3) {
            $cid3 = (int)$pc3['criteria_id'];
            $v3 = array_values($rawScores['prelim'][$cid3][$pid2] ?? []);
            if ($v3) {
              $avg3 = array_sum($v3) / count($v3);
              $ms3  = (float)$pc3['max_score'];
              if ($ms3 > 0) $ws += ($avg3 / $ms3) * 100.0 * ((float)$pc3['weight_pct'] / $totalWeightAll);
            }
          }
        }
        $liveScoreMap[$pid2] = round($ws, 4);
      }

      $prelF = array_values(array_filter($regs, fn($r) => ($r['gender']??'Female')==='Female'));
      $prelM = array_values(array_filter($regs, fn($r) => ($r['gender']??'Female')==='Male'));
      // Sort by live prelim score DESC — highest score = rank 1
      $sortByLiveScore = function($a,$b) use ($liveScoreMap) {
        $pa = getPid($a); $pb = getPid($b);
        return ($liveScoreMap[$pb] ?? 0) <=> ($liveScoreMap[$pa] ?? 0);
      };
      usort($prelF, $sortByLiveScore);
      usort($prelM, $sortByLiveScore);

      // RANK FIX: rebuild correct rank_in_gender for TOP badge display
      // based on live score order (highest = TOP 1) per gender
      $correctedTop5Rank = []; // pid => correct rank (1=highest)
      foreach([$prelF, $prelM] as $gList2) {
        $gTop5rank = 1;
        foreach($gList2 as $reg3) {
          $pid3 = getPid($reg3);
          if(isset($top5ByPid[$pid3])) {
            $correctedTop5Rank[$pid3] = $gTop5rank++;
          }
        }
      }
      foreach([['\u2640 Female','#9d174d','#fdf2f8','#f9a8d4',$prelF],['\u2642 Male','#1e40af','#eff6ff','#bfdbfe',$prelM]] as [$gLabel,$gColor,$gBg,$gBd,$gList]):
        if(!$gList) continue;
      ?>
      <div style="margin-bottom:16px;">
        <div style="font-size:11px;font-weight:800;color:<?=$gColor?>;text-transform:uppercase;padding:4px 9px;border-radius:6px;background:<?=$gBg?>;display:inline-block;border:1px solid <?=$gBd?>;margin-bottom:7px;"><?=$gLabel?></div>
        <div class="res-tbl-wrap"><table class="res-tbl">
          <thead><tr>
            <th style="text-align:center;width:40px;">#</th>
            <th style="text-align:left;">Contestant</th>
            <?php foreach($prelimCriteria as $c): ?>
            <th style="text-align:center;"><?=htmlspecialchars($c['criteria_name'])?><br><span style="font-size:9px;opacity:.6;"><?=$c['weight_pct']?>%</span></th>
            <?php endforeach; ?>
            <th style="text-align:center;background:#fdf2f8;color:var(--pink);">Prelim Score</th>
            <th style="text-align:center;">Top5?</th>
            <th style="text-align:center;">Dept Pts</th>
          </tr></thead>
          <tbody>
          <?php $pRank=0; foreach($gList as $reg):
            $pRank++;
            $pid    = getPid($reg);
            $res    = $resultsByPid[$pid] ?? null;
            $col    = htmlspecialchars($reg['pcolor']??'#be185d');
            $init   = strtoupper(mb_substr($reg['pname']??'?',0,1));
            $isF    = isset($top5ByPid[$pid]);
            // RANK FIX: use corrected rank from live-score order, not stale pageant_top5.rank_in_gender
            $t5rank = $correctedTop5Rank[$pid] ?? ($isF ? $top5ByPid[$pid]['rank_in_gender'] : null);
            $rkCls  = $pRank<=5 ? ('r'.min($pRank,3)) : '';
            // Use pre-computed live score from liveScoreMap (already computed above)
            $displayPrelimScore = round((float)($liveScoreMap[$pid] ?? 0), 2);
          ?>
          <tr class="<?=$rkCls?>" style="animation:rowIn .3s ease <?=($pRank*.04)?>s both">
            <td style="text-align:center;font-family:'Barlow Condensed',sans-serif;font-weight:900;color:<?php echo $pRank<=5?'var(--pink)':'var(--ink-4)'; ?>;"><?=$pRank?></td>
            <td>
              <div class="p-cell">
                <div class="p-logo" style="width:30px;height:30px;background:<?=$col?>22;border:2px solid <?=$col?>55;">
                  <?php if(!empty($reg['plogo'])&&file_exists(UPLOAD_DIR.$reg['plogo'])): ?>
                  <img src="<?=UPLOAD_URL.htmlspecialchars($reg['plogo'])?>" style="width:26px;height:26px;border-radius:50%;object-fit:cover;">
                  <?php else: ?><span style="font-size:11px;font-weight:900;color:<?=$col?>"><?=$init?></span><?php endif; ?>
                </div>
                <div>
                  <div class="p-name"><?=htmlspecialchars($reg['pname']??'')?></div>
                  <?php if(!empty($reg['college_name'])): ?><div style="font-size:10px;color:var(--ink-4);"><?=htmlspecialchars($reg['college_name'])?></div><?php endif; ?>
                </div>
              </div>
            </td>
            <?php foreach($prelimCriteria as $c): $avg=$critAvgs['prelim'][$pid][$c['criteria_id']]??null; ?>
            <td style="text-align:center;">
              <?php if($avg!==null): ?>
              <div style="font-size:13px;font-weight:700;color:var(--ink-2);"><?=$avg?></div>
              <div style="height:4px;border-radius:999px;background:var(--sf3);overflow:hidden;margin-top:3px;width:38px;margin-left:auto;margin-right:auto;">
                <div style="height:100%;border-radius:999px;background:var(--pink);width:<?=min(100,round($avg/$c['max_score']*100))?>%;"></div>
              </div>
              <?php else: ?><span style="color:var(--ink-5);">&#8212;</span><?php endif; ?>
            </td>
            <?php endforeach; ?>
            <td style="text-align:center;background:#fdf2f8;">
              <span style="font-family:'Barlow Condensed',sans-serif;font-size:18px;font-weight:900;color:var(--pink);"><?=$displayPrelimScore?></span>
            </td>
            <td style="text-align:center;">
              <?php if($isF): ?>
              <span style="background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;font-size:9px;font-weight:900;padding:3px 7px;border-radius:999px;">TOP <?=$t5rank?></span>
              <?php else: ?><span style="color:var(--ink-5);font-size:11px;">&#8212;</span><?php endif; ?>
            </td>
            <td style="text-align:center;">
              <?php if($finalsAllDone && ($res['points_awarded']??0) > 0): ?>
              <span style="display:inline-block;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:800;color:#fff;background:<?=$col?>;"> <?=$res['points_awarded']??0?></span>
              <?php else: ?>
              <span style="color:var(--ink-5);font-size:11px;" title="Dept points awarded after finals">—</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php endif; // end $results/$regs check ?>
  </div>

</div><!-- end .pg-card -->

<!-- SCORE MODAL — Split Panel -->
<div id="scoreModal" class="score-modal" onclick="if(event.target===this)closeScoreModal()">
  <div class="score-modal__box">

    <button class="sm-close" onclick="closeScoreModal()" title="Close (Esc)">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    </button>

    <!-- ══ LEFT — full portrait photo ══ -->
    <div class="sm-left" id="smLeft">
      <div id="smPhotoWrap" style="position:absolute;top:0;left:0;width:100%;height:100%;"></div>
      <div class="sm-left__grad"></div>
      <div class="sm-left__num" id="smNum" style="background:rgba(190,24,93,.85);">1</div>
      <div class="sm-left__info">
        <div class="sm-left__name" id="smName">—</div>
        <div class="sm-left__college" id="smCollege">—</div>
        <div class="sm-left__judge-pill" id="smJudgePill">
          <div class="sm-left__judge-dot"></div>
          <span id="smJudgePillName">Judge</span>
        </div>
      </div>
    </div>

    <!-- PREV arrow -->
    <button class="sm-nav sm-nav--prev" onclick="navigateContestant(-1)" title="Previous (←)" id="smPrevBtn">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
    </button>

    <!-- NEXT arrow -->
    <button class="sm-nav sm-nav--next" onclick="navigateContestant(1)" title="Next (→)" id="smNextBtn">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
    </button>

    <!-- ══ RIGHT — scoring panel ══ -->
    <div class="sm-right">

      <div class="sm-right__topbar">
        <div>
          <div class="sm-right__judge-label">Scoring as</div>
          <div class="sm-right__judge-name" id="modalJudgeName"><?=htmlspecialchars($judges[array_search($selectedJudgeId, array_column($judges,'user_id'))]['full_name'] ?? 'Judge')?></div>
        </div>
        <div class="sm-right__scored-badge" id="modalScoredBadge">Not yet scored</div>
      </div>

      <div class="sm-right__counter">
        <span class="sm-right__ctr-num" id="modalContestantNum">1</span>
        <span class="sm-right__ctr-of" id="modalContestantOf">of 0</span>
        <span style="margin-left:4px;display:flex;gap:5px;align-items:center;" id="smDotNav"></span>
      </div>

      <form method="POST" id="modalScoresForm" onsubmit="submitModalScores(event); return false;" style="display:flex;flex-direction:column;flex:1;overflow:hidden;">
        <input type="hidden" name="action" value="save_scores">
        <input type="hidden" name="event_id" value="<?=$selectedEid?>">
        <input type="hidden" name="judge_id" id="modalJudgeId" value="<?=$selectedJudgeId?>">
        <input type="hidden" name="participant_type" id="modalPtype" value="<?=$regs[0]['participant_type']??'student'?>">

        <!-- Criteria rows are built dynamically by openScoreModal() based on active phase -->
        <div class="sm-right__criteria" id="modalCriteria">
          <div style="padding:20px;text-align:center;color:var(--ink-4);font-size:13px;">
            Select a contestant to begin scoring.
          </div>
        </div>

        <div class="sm-right__footer">
          <div class="sm-right__total-wrap">
            <div class="sm-right__total-label">Raw Total</div>
            <div class="sm-right__total-val" id="modalTotal">—</div>
            <div id="modalPhaseLabel" style="font-size:9px;font-weight:800;color:var(--pink);margin-top:2px;letter-spacing:.3px;">🎯 Preliminary Round</div>
          </div>
          <button type="submit" class="sm-save-btn" id="modalSaveBtn">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
            Save Scores
          </button>
        </div>

      </form>
    </div><!-- end .sm-right -->

  </div>
</div>

<!-- JUDGE SCORE BREAKDOWN -->
<?php if($criteria && $regs && $judges): ?>
<div class="pg-card no-print">
  <div class="pg-card-head">
    <div class="pg-card-title">📊 Judge Score Breakdown</div>
    <div style="font-size:11px;color:var(--ink-4);">Per judge · per criteria · updates live</div>
  </div>
  <div style="padding:16px;overflow-x:auto;-webkit-overflow-scrolling:touch;" id="breakdownTableWrap">
    <?php
    // Pre-split regs by gender for the breakdown tables
    $bdFemale = array_values(array_filter($regs, fn($r) => ($r['gender']??'Female') === 'Female'));
    $bdMale   = array_values(array_filter($regs, fn($r) => ($r['gender']??'Female') === 'Male'));

    $bdPrelimCriteria = array_values(array_filter($allCriteria, fn($c) => ($c['phase_type']??'prelim') === 'prelim'));
    $bdFinalCriteria  = array_values(array_filter($allCriteria, fn($c) => ($c['phase_type']??'prelim') === 'final'));

    // ── PRELIM criteria first
    if($bdPrelimCriteria): ?>
    <div style="margin-bottom:10px;padding:6px 12px;border-radius:8px;background:#fdf2f8;border:1.5px solid var(--pink-bd);display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:800;color:var(--pink);text-transform:uppercase;letter-spacing:.5px;">
      🎯 Preliminary Round Scores
    </div>
    <?php foreach($bdPrelimCriteria as $c):
      $ph  = 'prelim';
      $cid = $c['criteria_id'];
    ?>
    <div style="margin-bottom:28px;" data-crit-id="<?=$cid?>" data-phase="<?=$ph?>">
      <div style="font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:14px;color:var(--ink);margin-bottom:10px;text-transform:uppercase;letter-spacing:.3px;">
        <?=htmlspecialchars($c['criteria_name'])?> <span style="font-weight:500;color:var(--ink-4);font-size:12px;">(max <?=$c['max_score']?> · <?=$c['weight_pct']?>%)</span>
      </div>

      <?php
      // Helper to render one gender table
      $renderBdTable = function(array $group, string $gLabel, string $gColor, string $gBg, string $gBd)
        use ($c, $ph, $cid, $judges, $rawScores) {
        if (!$group) return;
        // find best avg in this group for highlight
        $groupAvgs = [];
        foreach ($group as $reg) {
          $pid  = getPid($reg);
          $vals = array_values($rawScores[$ph][$cid][$pid] ?? []);
          $groupAvgs[$pid] = $vals ? round(array_sum($vals)/count($vals), 2) : null;
        }
        $validAvgs = array_filter($groupAvgs, fn($v) => $v !== null);
        $bestAvg   = $validAvgs ? max($validAvgs) : null;
      ?>
      <div style="margin-bottom:14px;">
        <!-- gender label -->
        <div style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:6px;background:<?=$gBg?>;border:1px solid <?=$gBd?>;font-size:10px;font-weight:800;color:<?=$gColor?>;text-transform:uppercase;letter-spacing:.5px;margin-bottom:7px;">
          <?=$gLabel?>
        </div>
        <table style="width:100%;border-collapse:separate;border-spacing:0;font-size:12px;min-width:400px;">
          <thead>
            <tr>
              <th style="text-align:left;padding:7px 10px;background:var(--sf3);border-bottom:1.5px solid var(--border-2);font-weight:700;color:var(--ink-4);text-transform:uppercase;font-size:10px;letter-spacing:.5px;">Participant</th>
              <?php foreach($judges as $j): ?>
              <th style="text-align:center;padding:7px 10px;background:var(--sf3);border-bottom:1.5px solid var(--border-2);font-weight:700;color:var(--ink-4);text-transform:uppercase;font-size:10px;letter-spacing:.5px;"><?=htmlspecialchars(explode(' ',$j['full_name'])[0])?></th>
              <?php endforeach; ?>
              <th style="text-align:center;padding:7px 10px;background:#fdf2f8;border-bottom:1.5px solid var(--pink-bd);font-weight:700;color:var(--pink);font-size:10px;text-transform:uppercase;letter-spacing:.5px;">Avg</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach($group as $reg):
              $pid         = getPid($reg);
              $judgeScores = $rawScores[$ph][$cid][$pid] ?? [];
              $vals        = array_values($judgeScores);
              $avg         = $vals ? round(array_sum($vals)/count($vals), 2) : null;
              $isBest      = ($bestAvg !== null && $avg !== null && $avg == $bestAvg);
              $rowBg       = $isBest ? 'background:linear-gradient(90deg,'.($gBg).',rgba(255,255,255,0));' : '';
            ?>
            <tr data-pid="<?=$pid?>" style="<?=$rowBg?>">
              <td style="padding:8px 10px;border-bottom:1px solid var(--border);font-weight:700;color:var(--ink);">
                <?php if($isBest): ?>
                <span style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;background:<?=$gColor?>;color:#fff;font-size:9px;font-weight:900;margin-right:4px;">1</span>
                <?php endif; ?>
                <?=htmlspecialchars($reg['pname']??'-')?>
                <?php if(!empty($reg['college_name'])): ?>
                <span style="font-size:10px;color:var(--ink-4);font-weight:400;margin-left:4px;"><?=htmlspecialchars($reg['college_name'])?></span>
                <?php endif; ?>
              </td>
              <?php foreach($judges as $j):
                $s = $judgeScores[$j['user_id']] ?? null;
              ?>
              <td style="text-align:center;padding:8px 10px;border-bottom:1px solid var(--border);color:var(--ink-3);" data-judge-id="<?=$j['user_id']?>">
                <?= $s !== null ? $s : '<span style="color:var(--ink-5);">—</span>' ?>
              </td>
              <?php endforeach; ?>
              <td style="text-align:center;padding:8px 10px;border-bottom:1px solid var(--border);background:#fdf2f8;" data-avg="1">
                <?php if($avg !== null): ?>
                  <?php if($isBest): ?>
                  <strong style="color:<?=$gColor?>;font-size:13px;">🥇 <?=$avg?></strong>
                  <?php else: ?>
                  <strong style="color:var(--pink);font-size:13px;"><?=$avg?></strong>
                  <?php endif; ?>
                <?php else: ?>
                  <span style="color:var(--ink-5);">—</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php }; // end renderBdTable closure ?>

      <?php $renderBdTable($bdFemale, '♀ Female', '#9d174d', '#fdf2f8', '#f9a8d4'); ?>
      <?php $renderBdTable($bdMale,   '♂ Male',   '#1e40af', '#eff6ff', '#bfdbfe'); ?>

    </div>
    <?php endforeach; ?>
    <?php endif; // end bdPrelimCriteria ?>

    <?php // ── FINALS criteria at the bottom, clearly separated ?>
    <?php if($bdFinalCriteria && $top5Promoted): ?>
    <div style="margin-top:28px;margin-bottom:10px;padding:6px 12px;border-radius:8px;background:#fef9c3;border:1.5px solid #fde68a;display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:800;color:#92400e;text-transform:uppercase;letter-spacing:.5px;">
      👑 Finals Round Scores — Top 5 Only
    </div>
    <?php
    // For finals breakdown only show the Top-5 finalists (not all contestants)
    $bdFinalFemale = array_values(array_filter($regs, fn($r) => ($r['gender']??'Female')==='Female' && isset($top5ByPid[getPid($r)])));
    $bdFinalMale   = array_values(array_filter($regs, fn($r) => ($r['gender']??'Female')==='Male'   && isset($top5ByPid[getPid($r)])));
    ?>
    <?php foreach($bdFinalCriteria as $c):
      $ph  = 'final';
      $cid = $c['criteria_id'];
      // FINALS BREAKDOWN FIX: must create a new closure per criteria that captures
      // the CURRENT $c/$ph/$cid for finals. Cannot reuse $renderBdTable — it was
      // defined in the prelim loop and its 'use' vars are frozen at prelim values.
      $renderFinalBdTable = function(array $group, string $gLabel, string $gColor, string $gBg, string $gBd)
        use ($c, $ph, $cid, $judges, $rawScores) {
        if (!$group) return;
        $groupAvgs = [];
        foreach ($group as $reg) {
          $pid  = getPid($reg);
          $vals = array_values($rawScores[$ph][$cid][$pid] ?? []);
          $groupAvgs[$pid] = $vals ? round(array_sum($vals)/count($vals), 2) : null;
        }
        $validAvgs = array_filter($groupAvgs, fn($v) => $v !== null);
        $bestAvg   = $validAvgs ? max($validAvgs) : null;
      ?>
      <div style="margin-bottom:14px;">
        <div style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:6px;background:<?=$gBg?>;border:1px solid <?=$gBd?>;font-size:10px;font-weight:800;color:<?=$gColor?>;text-transform:uppercase;letter-spacing:.5px;margin-bottom:7px;"><?=$gLabel?></div>
        <table style="width:100%;border-collapse:separate;border-spacing:0;font-size:12px;min-width:400px;">
          <thead><tr>
            <th style="text-align:left;padding:7px 10px;background:var(--sf3);border-bottom:1.5px solid var(--border-2);font-weight:700;color:var(--ink-4);text-transform:uppercase;font-size:10px;letter-spacing:.5px;">Finalist</th>
            <?php foreach($judges as $j): ?>
            <th style="text-align:center;padding:7px 10px;background:var(--sf3);border-bottom:1.5px solid var(--border-2);font-weight:700;color:var(--ink-4);text-transform:uppercase;font-size:10px;letter-spacing:.5px;"><?=htmlspecialchars(explode(' ',$j['full_name'])[0])?></th>
            <?php endforeach; ?>
            <th style="text-align:center;padding:7px 10px;background:#fef9c3;border-bottom:1.5px solid #fde68a;font-weight:700;color:#92400e;font-size:10px;text-transform:uppercase;letter-spacing:.5px;">Avg</th>
          </tr></thead>
          <tbody>
            <?php foreach($group as $reg):
              $pid         = getPid($reg);
              $judgeScores = $rawScores[$ph][$cid][$pid] ?? [];
              $vals        = array_values($judgeScores);
              $avg         = $vals ? round(array_sum($vals)/count($vals), 2) : null;
              $isBest      = ($bestAvg !== null && $avg !== null && $avg == $bestAvg);
              $rowBg       = $isBest ? 'background:linear-gradient(90deg,'.($gBg).',rgba(255,255,255,0));' : '';
            ?>
            <tr data-pid="<?=$pid?>" style="<?=$rowBg?>">
              <td style="padding:8px 10px;border-bottom:1px solid var(--border);font-weight:700;color:var(--ink);">
                <?php if($isBest): ?><span style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;background:<?=$gColor?>;color:#fff;font-size:9px;font-weight:900;margin-right:4px;">1</span><?php endif; ?>
                <?=htmlspecialchars($reg['pname']??'-')?>
                <?php if(!empty($reg['college_name'])): ?><span style="font-size:10px;color:var(--ink-4);font-weight:400;margin-left:4px;"><?=htmlspecialchars($reg['college_name'])?></span><?php endif; ?>
              </td>
              <?php foreach($judges as $j): $s = $judgeScores[$j['user_id']] ?? null; ?>
              <td style="text-align:center;padding:8px 10px;border-bottom:1px solid var(--border);color:var(--ink-3);" data-judge-id="<?=$j['user_id']?>">
                <?= $s !== null ? $s : '<span style="color:var(--ink-5);">—</span>' ?>
              </td>
              <?php endforeach; ?>
              <td style="text-align:center;padding:8px 10px;border-bottom:1px solid var(--border);background:#fef9c3;" data-avg="1">
                <?php if($avg !== null): ?>
                  <strong style="color:<?=$isBest ? $gColor : '#92400e'?>;font-size:13px;"><?=$isBest ? '🥇 ' : ''?><?=$avg?></strong>
                <?php else: ?><span style="color:var(--ink-5);">—</span><?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php };  // end $renderFinalBdTable ?>
    ?>
    <div style="margin-bottom:28px;" data-crit-id="<?=$cid?>" data-phase="<?=$ph?>">
      <div style="font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:14px;color:var(--ink);margin-bottom:10px;text-transform:uppercase;letter-spacing:.3px;">
        <?=htmlspecialchars($c['criteria_name'])?> <span style="font-weight:500;color:var(--ink-4);font-size:12px;">(max <?=$c['max_score']?> · <?=$c['weight_pct']?>%)</span>
      </div>
      <?php $renderFinalBdTable($bdFinalFemale, '♀ Female', '#9d174d', '#fdf2f8', '#f9a8d4'); ?>
      <?php $renderFinalBdTable($bdFinalMale,   '♂ Male',   '#1e40af', '#eff6ff', '#bfdbfe'); ?>
    </div>
    <?php endforeach; ?>
    <?php endif; // end bdFinalCriteria ?>

  </div>
</div>
<?php endif; ?>

<?php endif; // end if($selEvent) ?>

<?php endif; // end if($isViewer) else (judge/admin) ?>

<?php endif; // end if($pageantEvents) ?>

<div class="toast" id="toast"></div>

<script>
// ── Tab switching
function switchTab(name) {
  // Only target the 3 main tabs by data-maintab attribute — never grabs sub-tabs
  document.querySelectorAll('[data-maintab]').forEach(function(t) {
    if (t.dataset.maintab === name) { t.classList.add('active'); }
    else { t.classList.remove('active'); }
  });
  ['criteria','scores','results'].forEach(function(id) {
    var el = document.getElementById('tab-' + id);
    if (el) {
      if (id === name) { el.classList.add('active'); }
      else { el.classList.remove('active'); }
    }
  });
}

<?php if($isViewer): ?>
// ── VIEWER MODE SCRIPTS
var viewerData = <?=json_encode($viewerData??[])?>;
var viewerIdx  = 0;

function openViewerProfile(idx) {
  viewerIdx = idx;
  var modal = document.getElementById('viewerProfileModal');
  if(!modal) return;
  renderViewerProfile();
  modal.style.display = 'flex';
  document.body.style.overflow = 'hidden';
}

function closeViewerProfile() {
  var modal = document.getElementById('viewerProfileModal');
  if(modal){ modal.style.display='none'; document.body.style.overflow=''; }
}

function navigateViewer(dir) {
  if(!viewerData.length) return;
  viewerIdx = ((viewerIdx + dir) + viewerData.length) % viewerData.length;
  renderViewerProfile();
}

function renderViewerProfile() {
  if(!viewerData.length) return;
  var d = viewerData[viewerIdx];
  var isFemale = d.gender === 'Female';
  var accent = isFemale ? '#be185d' : '#1d4ed8';

  var card = document.getElementById('vpCard');
  if(card){ card.style.animation='none'; void card.offsetHeight; card.style.animation='slideUp .38s cubic-bezier(.16,1,.3,1) both'; }

  var imgEl = document.getElementById('vpImg');
  if(imgEl){
    imgEl.style.opacity = '0';
    setTimeout(function(){
      if(d.photo){
        imgEl.innerHTML = '<img src="'+d.photo+'" style="width:100%;height:100%;object-fit:cover;object-position:top center;" alt="'+d.name+'">';
      } else {
        imgEl.innerHTML = '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-family:Barlow Condensed,sans-serif;font-size:clamp(60px,15vw,110px);font-weight:900;background:'+d.color+'18;color:'+d.color+';">'+d.initial+'</div>';
      }
      imgEl.style.opacity = '1';
    }, 80);
  }

  var numEl = document.getElementById('vpNum');
  if(numEl){ numEl.style.background = accent+'ee'; numEl.textContent = d.num; }

  var genEl = document.getElementById('vpGender');
  if(genEl){
    genEl.style.background = isFemale ? 'rgba(190,24,93,.8)' : 'rgba(29,78,216,.8)';
    genEl.textContent = isFemale ? '♀ Female' : '♂ Male';
  }

  var nm = document.getElementById('vpNameBig'); if(nm) nm.textContent = d.name;
  var cl = document.getElementById('vpCollegeBig');
  if(cl){ cl.textContent = d.college; cl.style.color = isFemale ? '#f9a8d4' : '#93c5fd'; }

  var ctr = document.getElementById('vpCounterTop');
  if(ctr) ctr.textContent = 'Candidate No. ' + d.num + ' of ' + viewerData.length;

  var dots = document.getElementById('vpDots');
  if(dots){
    dots.innerHTML = '';
    var max = Math.min(viewerData.length, 14);
    for(var i=0; i<max; i++){
      var dot = document.createElement('div');
      var isActive = (i === viewerIdx);
      var dColor = viewerData[i] && viewerData[i].gender === 'Female' ? '#f9a8d4' : '#93c5fd';
      dot.style.cssText = 'width:'+(isActive?'22px':'7px')+';height:7px;border-radius:999px;background:'+(isActive?dColor:'rgba(255,255,255,.25)')+';cursor:pointer;transition:all .22s;flex-shrink:0;';
      (function(ii){ dot.onclick = function(){ viewerIdx=ii; renderViewerProfile(); }; })(i);
      dots.appendChild(dot);
    }
    if(viewerData.length > 14){
      var more = document.createElement('span');
      more.style.cssText = 'font-size:10px;color:rgba(255,255,255,.5);font-weight:700;align-self:center;margin-left:4px;';
      more.textContent = '+'+(viewerData.length-14)+' more';
      dots.appendChild(more);
    }
  }
}

document.addEventListener('keydown', function(e){
  var modal = document.getElementById('viewerProfileModal');
  if(!modal || modal.style.display === 'none') return;
  if(e.key==='Escape')                              { closeViewerProfile(); }
  if(e.key==='ArrowRight'||e.key==='ArrowDown')    { navigateViewer(1); }
  if(e.key==='ArrowLeft' ||e.key==='ArrowUp')      { navigateViewer(-1); }
});

<?php else: ?>
// ── JUDGE / ADMIN SCRIPTS

// ── Phase UI switches
function switchCritPhase(phase) {
  ['prelim','final'].forEach(p => {
    const tab = document.getElementById('crit-phase-'+p+'-tab');
    const panel = document.getElementById('crit-phase-'+p);
    if(tab)   tab.classList.toggle('active', p === phase);
    if(panel) panel.style.display = p === phase ? 'block' : 'none';
  });
  if(document.getElementById('critRows'+phase)) checkWeights(phase);
}
const top5Promoted = <?=json_encode($top5Promoted)?>;
function switchScoringPhase(phase) {
  if (phase === 'final' && !top5Promoted) {
    showToast('⏳ Finals locked — complete all Prelim judging first.');
    return;
  }
  ['prelim','final'].forEach(p => {
    const tab = document.getElementById('score-phase-'+p+'-tab');
    const panel = document.getElementById('score-phase-'+p);
    if(tab)   tab.classList.toggle('active', p === phase);
    if(panel) panel.style.display = p === phase ? 'block' : 'none';
  });
  activeScoringPhase = phase;
}
let activeScoringPhase = 'prelim';

// ── Promote Top 5 via AJAX
async function promoteTop5Ajax(eid) {
  const btn = document.getElementById('promoteTop5Btn');
  if(btn){ btn.disabled=true; btn.textContent='⏳ Promoting…'; }
  try {
    const fd = new FormData();
    fd.append('action','promote_top5');
    fd.append('event_id', eid);
    const r = await fetch('pageant.php', {method:'POST', body:fd});
    const j = await r.json();
    if(j.ok){ showToast('✅ Top 5 promoted! Reloading…'); setTimeout(()=>location.reload(),1200); }
    else showToast('❌ ' + (j.msg||'Error'));
  } catch(e){ showToast('❌ Network/DB error: ' + (e.message||'Check that database.sql was imported in phpMyAdmin')); }
  if(btn){ btn.disabled=false; btn.textContent='⬆️ Force Top 5'; }
}

// ── Unforce Top 5 via AJAX — resets back to prelim so admin can re-score or re-calculate
async function unforceTop5Ajax(eid) {
  if(!confirm('⚠️ Unforce Top 5?\n\nThis will:\n• Remove the current Top 5 promotion\n• Clear all Finals scores\n• Reset ranks to Prelim\n\nJudges will need to re-score the Finals. Continue?')) return;
  const btn = document.getElementById('unforceTop5Btn');
  if(btn){ btn.disabled=true; btn.textContent='⏳ Unforcing…'; }
  try {
    const fd = new FormData();
    fd.append('action','unforce_top5');
    fd.append('event_id', eid);
    const r = await fetch('pageant.php', {method:'POST', body:fd});
    const j = await r.json();
    if(j.ok){ showToast('✅ Top 5 unforced — Finals reset. Reloading…'); setTimeout(()=>location.reload(),1400); }
    else showToast('❌ ' + (j.msg||'Error'));
  } catch(e){ showToast('❌ Network error: ' + (e.message||'')); }
  if(btn){ btn.disabled=false; btn.textContent='🗑️ Unforce Top 5'; }
}

// ── Criteria rows (phase-aware)
function addRow(phase) {
  phase = phase || 'prelim';
  const div = document.createElement('div');
  div.className = 'crit-row';
  div.style.animationDelay = '0s';
  div.innerHTML = `
    <input type="hidden"  name="crit_phase[]"  value="${phase}">
    <input type="text"    name="crit_name[]"   placeholder="Criteria name" required>
    <input type="number"  name="crit_weight[]" value="0"   min="0" max="100" step="0.01" oninput="checkWeights('${phase}')">
    <input type="number"  name="crit_max[]"    value="100" min="1" step="0.01">
    <button type="button" class="crit-del" onclick="delRow(this,'${phase}')">✕</button>`;
  const container = document.getElementById('critRows'+phase);
  if(container) container.appendChild(div);
  checkWeights(phase);
}
function delRow(btn, phase) {
  btn.closest('.crit-row').remove();
  checkWeights(phase || 'prelim');
}
function checkWeights(phase) {
  phase = phase || 'prelim';
  const form = document.getElementById('criteriaForm'+phase);
  if(!form) return;
  const inputs = form.querySelectorAll('input[name="crit_weight[]"]');
  let total = 0;
  inputs.forEach(i => total += parseFloat(i.value||0));
  total = Math.round(total * 100) / 100;
  const wt   = document.getElementById('wTotal'+phase);
  const warn = document.getElementById('weightWarn'+phase);
  const ok   = document.getElementById('weightOk'+phase);
  const btn  = document.getElementById('saveCritBtn'+phase);
  if(wt)   wt.textContent = total;
  if(Math.abs(total - 100) < 0.01){
    if(warn) warn.style.display = 'none';
    if(ok)   ok.style.display   = 'block';
    if(btn)  btn.disabled = false;
  } else {
    if(warn) warn.style.display = 'block';
    if(ok)   ok.style.display   = 'none';
  }
}
// init weights on page load
['prelim','final'].forEach(p => { if(document.getElementById('critRows'+p)) checkWeights(p); });

// allScores is now phase-split: {prelim: {crit_id: {pid: {judge_id: score}}}, final: {...}}
const allScores       = <?=json_encode($rawScores)?>;
const allCriteria     = <?=json_encode(array_values($allCriteria))?>;
const prelimCriteria  = <?=json_encode(array_values($prelimCriteria))?>;
const finalCriteria   = <?=json_encode(array_values($finalCriteria))?>;
let activeCriteria    = prelimCriteria; // updated when modal opens
let activePhaseType   = 'prelim';
let activeJudgeId     = <?=$selectedJudgeId?>;
let activeJudgeName   = <?=json_encode($judges[array_search($selectedJudgeId,array_column($judges,'user_id'))]['full_name'] ?? 'Judge')?>;
let activePid         = null;

var contestantList = (function(){
  var femaleList = [], maleList = [], otherList = [];
  <?php
  $fn2 = 0; $mn2 = 0; $on2 = 0;
  foreach ($regs as $r):
    $pid2   = getPid($r);
    $photo2 = !empty($r['contestant_photo']) && file_exists(UPLOAD_DIR.$r['contestant_photo'])
              ? UPLOAD_URL.htmlspecialchars($r['contestant_photo']) : null;
    $gender2 = $r['gender'] ?? 'Female';
    if ($gender2 === 'Female')      { $fn2++; $gNum2 = $fn2; }
    elseif ($gender2 === 'Male')    { $mn2++; $gNum2 = $mn2; }
    else                            { $on2++; $gNum2 = $on2; }
    $entry2 = json_encode([
      'pid'     => $pid2,
      'name'    => $r['pname'] ?? '',
      'college' => $r['college_name'] ?? '',
      'color'   => $r['pcolor'] ?? '#be185d',
      'photo'   => $photo2,
      'initial' => strtoupper(mb_substr($r['pname']??'?',0,1)),
      'ptype'   => $r['participant_type'],
      'gender'  => $gender2,
      'num'     => $gNum2,
    ]);
  ?>
  <?php if ($gender2 === 'Female'): ?>femaleList.push(<?=$entry2?>);
  <?php elseif ($gender2 === 'Male'): ?>maleList.push(<?=$entry2?>);
  <?php else: ?>otherList.push(<?=$entry2?>);
  <?php endif; ?>
  <?php endforeach; ?>
  return { female: femaleList, male: maleList, other: otherList, all: femaleList.concat(maleList).concat(otherList) };
})();

function getGenderList(gender) {
  if(gender === 'Male')   return contestantList.male;
  if(gender === 'Female') return contestantList.female;
  return contestantList.other;
}

function navigateContestant(dir) {
  var currentData = contestantList.all.find(function(c){ return c.pid === activePid; });
  var group = currentData ? getGenderList(currentData.gender) : contestantList.all;
  if(!group.length) return;
  var idx = group.findIndex(function(c){ return c.pid === activePid; });
  if(idx === -1) idx = 0;
  var newIdx = ((idx + dir) + group.length) % group.length;
  var d = group[newIdx];
  d.phaseType = activePhaseType;
  openScoreModal(d.pid, d, allScores[activePhaseType] || {});
}

function updateModalNav(pid, gender) {
  var group = getGenderList(gender);
  var idx = group.findIndex(function(c){ return c.pid === pid; });
  var numEl = document.getElementById('modalContestantNum');
  var ofEl  = document.getElementById('modalContestantOf');
  if(numEl) numEl.textContent = idx + 1;
  if(ofEl)  ofEl.textContent  = 'of ' + group.length + (gender ? ' ' + gender : '');

  var dotNav = document.getElementById('smDotNav');
  if(dotNav) {
    dotNav.innerHTML = '';
    var max = Math.min(group.length, 12);
    for(var i = 0; i < max; i++) {
      var dot = document.createElement('div');
      dot.className = 'sm-right__ctr-dot' + (i === idx ? ' active' : '');
      (function(ii){ dot.onclick = function(){
        var d = group[ii]; d.phaseType = activePhaseType;
        openScoreModal(d.pid, d, allScores[activePhaseType] || {});
      }; })(i);
      dotNav.appendChild(dot);
    }
    if(group.length > 12) {
      var more = document.createElement('span');
      more.style.cssText = 'font-size:9px;color:var(--ink-4);font-weight:700;margin-left:2px;';
      more.textContent = '+' + (group.length - 12);
      dotNav.appendChild(more);
    }
  }
}

function selectJudge(id, el) {
  // Judges cannot switch — this is now admin-view only (read-only pills)
  // activeJudgeId stays as the logged-in user's ID
}

function openScoreModal(pid, data, scores) {
  // scores param may be null if called from PHP cards; use allScores[phase] instead
  activePid = pid;
  document.getElementById('modalJudgeId').value = activeJudgeId;
  document.getElementById('modalJudgeName').textContent = activeJudgeName;
  var pillName = document.getElementById('smJudgePillName');
  if(pillName) pillName.textContent = activeJudgeName;
  document.getElementById('modalPtype').value = data.ptype;
  document.getElementById('smName').textContent    = data.name;
  document.getElementById('smCollege').textContent = data.college || '';

  var isMale = data.gender === 'Male';
  var accentColor = isMale ? 'rgba(29,78,216,.85)' : 'rgba(190,24,93,.85)';
  var numEl = document.getElementById('smNum');
  if(numEl){
    numEl.textContent      = data.num;
    numEl.style.background = accentColor;
  }

  var photoWrap = document.getElementById('smPhotoWrap');
  if(photoWrap) {
    photoWrap.style.transition = 'opacity .18s ease';
    photoWrap.style.opacity = '0';
    setTimeout(function() {
      if(data.photo){
        photoWrap.innerHTML = '<img class="sm-left__img" src="'+data.photo+'" alt="'+data.name+'" style="position:absolute;top:0;left:0;width:100%;height:100%;object-fit:cover;object-position:center top;">';
      } else {
        photoWrap.innerHTML = '<div class="sm-left__initial" style="position:absolute;top:0;left:0;width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-family:Barlow Condensed,sans-serif;font-size:clamp(60px,8vw,120px);font-weight:900;background:'+data.color+'18;color:'+data.color+';">'+data.initial+'</div>';
      }
      photoWrap.style.transition = 'opacity .22s ease';
      photoWrap.style.opacity = '1';
    }, 60);
  }

  // Set active phase from data (card passes phaseType)
  activePhaseType  = data.phaseType || activeScoringPhase || 'prelim';
  activeScoringPhase = activePhaseType; // keep in sync
  activeCriteria   = activePhaseType === 'final' ? finalCriteria : prelimCriteria;
  const phaseScores = allScores[activePhaseType] || {};

  // Rebuild criteria rows in modal for the active phase
  const criteriaContainer = document.getElementById('modalCriteria');
  if(criteriaContainer) {
    criteriaContainer.innerHTML = '';
    activeCriteria.forEach((c, idx) => {
      const row = document.createElement('div');
      row.className = 'crit-score-row';
      row.style.animationDelay = (idx * 0.06) + 's';
      const existing = phaseScores?.[c.criteria_id]?.[pid]?.[activeJudgeId];
      const val = (existing !== undefined && existing !== null) ? existing : '';
      row.innerHTML = `
        <div class="crit-score-info">
          <div class="crit-score-name">${c.criteria_name}</div>
          <div class="crit-score-meta">${c.weight_pct}% · max ${c.max_score}</div>
        </div>
        <div class="crit-score-input-wrap">
          <input type="number" class="crit-score-input" name="scores[${c.criteria_id}][${pid}]"
            id="critInput_${c.criteria_id}" min="0" max="${c.max_score}" step="0.01"
            placeholder="—" data-max="${c.max_score}" value="${val}"
            oninput="validateCritScore(this); updateModalTotal()">
          <div class="crit-score-max">/ ${c.max_score}</div>
        </div>
        <div class="crit-score-bar-wrap">
          <div class="crit-score-bar" id="critBar_${c.criteria_id}"></div>
        </div>`;
      criteriaContainer.appendChild(row);
      // init bar
      const inp = row.querySelector('.crit-score-input');
      if(inp) updateCritBar(inp, c.criteria_id, c.max_score);
    });
  }

  // Add phase badge to modal footer
  const phaseLabel = document.getElementById('modalPhaseLabel');
  if(phaseLabel) {
    phaseLabel.textContent = activePhaseType === 'final' ? '👑 Finals Round' : '🎯 Preliminary Round';
    phaseLabel.style.color = activePhaseType === 'final' ? '#d97706' : 'var(--pink)';
  }

  updateModalTotal();
  updateModalScoredBadge(pid);
  document.getElementById('scoreModal').classList.add('open');
  document.body.style.overflow = 'hidden';
  updateModalNav(pid, data.gender);

  const first = criteriaContainer ? criteriaContainer.querySelector('.crit-score-input') : null;
  if(first) setTimeout(() => first.focus(), 240);
}

function updateModalScoredBadge(pid) {
  const phaseScores = allScores[activePhaseType] || {};
  var scored = 0;
  activeCriteria.forEach(c => {
    const s = phaseScores?.[c.criteria_id]?.[pid]?.[activeJudgeId];
    if(s !== undefined && s !== null && s !== '') scored++;
  });
  var el = document.getElementById('modalScoredBadge');
  if(!el) return;
  el.className = 'sm-right__scored-badge';
  if(scored === activeCriteria.length && activeCriteria.length > 0){
    el.textContent = '✅ All scored';
    el.classList.add('done');
  } else if(scored > 0){
    el.textContent = scored + '/' + activeCriteria.length + ' scored';
    el.classList.add('partial');
  } else {
    el.textContent = 'Not yet scored';
  }
}

function closeScoreModal() {
  document.getElementById('scoreModal').classList.remove('open');
  document.body.style.overflow = '';
  activePid = null;
}

function validateCritScore(input) {
  const max = parseFloat(input.dataset.max || 100);
  const val = parseFloat(input.value);
  input.classList.toggle('over-max', !isNaN(val) && val > max);
  const critId = input.id.replace('critInput_', '');
  updateCritBar(input, critId, max);
  updateModalTotal();
}

function updateCritBar(input, critId, max) {
  const bar = document.getElementById('critBar_' + critId);
  if(!bar) return;
  const val = parseFloat(input.value);
  const pct = (!isNaN(val) && max > 0) ? Math.min(100, (val/max)*100) : 0;
  bar.style.width = pct + '%';
  bar.style.background = pct > 90 ? '#16a34a' : pct > 60 ? 'var(--pink)' : '#f59e0b';
}

function updateModalTotal() {
  let sum = 0, filled = 0;
  document.querySelectorAll('.crit-score-input').forEach(inp => {
    const v = parseFloat(inp.value);
    if(!isNaN(v)){ sum += v; filled++; }
  });
  const el = document.getElementById('modalTotal');
  el.textContent = filled > 0 ? sum.toFixed(2) : '-';
}

async function submitModalScores(e) {
  e.preventDefault();
  const btn = document.getElementById('modalSaveBtn');
  btn.disabled = true;
  btn.innerHTML = '⏳ Saving…';

  // Snapshot globals before the async fetch so if the user taps another
  // contestant while the request is in-flight, we still update the right pid.
  const snapshotPid      = activePid;
  const snapshotPhase    = activePhaseType;
  const snapshotCriteria = activeCriteria.slice();
  const snapshotJudgeId  = activeJudgeId; // BUG 4 FIX: snapshot judge too

  const form = document.getElementById('modalScoresForm');
  const data = new FormData(form);
  data.set('phase_type', snapshotPhase);

  try {
    const resp = await fetch('pageant.php', { method:'POST', body: data });
    const json = await resp.json();
    if(json.ok){
      const phase = json.phase || snapshotPhase;
      snapshotCriteria.forEach(c => {
        const input = document.getElementById('critInput_' + c.criteria_id);
        if(!input) return;
        const rawStr = input.value.trim();
        // Only update allScores for criteria that were actually filled in
        // Empty inputs are skipped — they weren't scored in this submission
        if(rawStr === '') return;
        const val = parseFloat(rawStr);
        if(isNaN(val)) return;
        if(!allScores[phase]) allScores[phase] = {};
        if(!allScores[phase][c.criteria_id]) allScores[phase][c.criteria_id] = {};
        if(!allScores[phase][c.criteria_id][snapshotPid]) allScores[phase][c.criteria_id][snapshotPid] = {};
        allScores[phase][c.criteria_id][snapshotPid][snapshotJudgeId] = val;
      });
      if(json.auto_promoted) {
        // All judges done! Top 5 auto-promoted → reload to unlock Finals tab
        closeScoreModal();
        showToast('🎉 All prelim scores done! Top 5 auto-promoted — Finals tab unlocked!');
        setTimeout(() => location.reload(), 2000);
      } else if(json.auto_top3) {
        // All finals judges done! Top 3 winners determined
        closeScoreModal();
        showToast('🏆 Finals complete! Top 3 winners determined — check Results tab!');
        setTimeout(() => location.reload(), 2000);
      } else {
        showToast('✅ ' + (phase === 'final' ? 'Finals' : 'Prelim') + ' scores saved!');
        closeScoreModal();
        refreshCardStatuses();
        refreshBreakdownTable();
        refreshJudgeProgress(); // BUG 4 FIX: update progress bar % live
      }
    } else {
      showToast('❌ ' + (json.msg || 'Error saving'));
    }
  } catch(err) {
    // Try to get the actual PHP error from response
    try {
      const respClone = resp ? await resp.clone().text() : '';
      const preview = respClone.substring(0, 120).replace(/<[^>]*>/g,'').trim();
      showToast('❌ ' + (preview || 'Error saving. Check PHP/database setup.'));
    } catch(_) {
      showToast('❌ Network error. Check that database.sql was imported correctly.');
    }
  }

  btn.disabled = false;
  btn.innerHTML = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg> Save Scores';
}

function refreshBreakdownTable() {
  const bdWrap = document.getElementById('breakdownTableWrap');
  if(!bdWrap) return;
  const critBlocks = bdWrap.querySelectorAll('[data-crit-id]');
  critBlocks.forEach(block => {
    const critId    = parseInt(block.dataset.critId);
    const phase     = block.dataset.phase || 'prelim';
    const phScores  = allScores[phase] || {};
    const rows = block.querySelectorAll('[data-pid]');
    rows.forEach(row => {
      const pid = parseInt(row.dataset.pid);
      const judgeCells = row.querySelectorAll('[data-judge-id]');
      let vals = [];
      judgeCells.forEach(cell => {
        const jid = parseInt(cell.dataset.judgeId);
        const s = phScores?.[critId]?.[pid]?.[jid];
        if(s !== undefined && s !== null && s !== ''){
          cell.textContent = s;
          cell.style.color = 'var(--ink-3)';
          vals.push(parseFloat(s));
        } else {
          cell.innerHTML = '<span style="color:var(--ink-5);">—</span>';
        }
      });
      const avgCell = row.querySelector('[data-avg]');
      if(avgCell){
        if(vals.length){
          const avg = Math.round((vals.reduce((a,b)=>a+b,0)/vals.length)*100)/100;
          avgCell.innerHTML = `<strong style="color:var(--pink);font-size:13px;">${avg}</strong>`;
        } else {
          avgCell.innerHTML = '<span style="color:var(--ink-5);">—</span>';
        }
      }
    });
  });
}

// BUG 4 FIX: Refresh the judge's own progress bar (% scored) dynamically after each save.
// The progress bar is server-rendered PHP, so we recompute it client-side from allScores.
function refreshJudgeProgress() {
  const phase  = activeScoringPhase || 'prelim';
  const crits  = phase === 'final' ? finalCriteria : prelimCriteria;
  const phScores = allScores[phase] || {};
  const allRegs  = contestantList.all;

  if (!crits.length || !allRegs.length) return;

  let done = 0, total = allRegs.length * crits.length;
  allRegs.forEach(con => {
    crits.forEach(c => {
      const s = phScores?.[c.criteria_id]?.[con.pid]?.[activeJudgeId];
      if (s !== undefined && s !== null && s !== '') done++;
    });
  });
  const pct = total > 0 ? Math.round(done / total * 100) : 0;

  // Update the percentage text node (find by data attribute we'll add, or by class)
  const pctEl = document.getElementById('judgeProgressPct');
  if (pctEl) pctEl.textContent = pct + '%';

  // Update the progress bar fill
  const barEl = document.getElementById('judgeProgressBar');
  if (barEl) barEl.style.width = pct + '%';

  // Update the done/total label
  const lblEl = document.getElementById('judgeProgressLbl');
  if (lblEl) lblEl.textContent = done + ' / ' + total + ' scored';
}

function refreshCardStatuses() {
  const judgeIds = <?=json_encode(array_column($judges,'user_id'))?>;

  // Update each phase panel independently — prevents phase bleed
  ['prelim', 'final'].forEach(function(phase) {
    const panel = document.getElementById('score-phase-' + phase);
    if (!panel) return;
    const phScores = allScores[phase] || {};
    const crits    = phase === 'final' ? finalCriteria : prelimCriteria;
    if (!crits.length) return;
    const cardScope = panel;

  cardScope.querySelectorAll('.c-card').forEach(card => {
    const pidMatch = card.getAttribute('onclick')?.match(/openScoreModal\((\d+)/);
    if(!pidMatch) return;
    const pid = parseInt(pidMatch[1]);

    let scored = 0;
    crits.forEach(c => {
      const s = phScores?.[c.criteria_id]?.[pid]?.[activeJudgeId];
      if(s !== undefined && s !== null && s !== '') scored++;
    });

    const total    = crits.length;
    const complete = scored === total && total > 0;
    const badge    = card.querySelector('.c-card__badge');

    card.classList.remove('c-card--done', 'c-card--partial');
    if(complete){
      card.classList.add('c-card--done');
      if(badge){ badge.className='c-card__badge c-card__badge--done'; badge.textContent= phase==='final'?'✅ Final Scored':'✅ Scored'; }
    } else if(scored > 0){
      card.classList.add('c-card--partial');
      if(badge){ badge.className='c-card__badge c-card__badge--partial'; badge.textContent=`⚡ ${scored}/${total}`; }
    } else {
      if(badge){ badge.className='c-card__badge c-card__badge--none'; badge.textContent= phase==='final'?'Score Finals':'Tap to Score'; }
    }

    const dots = card.querySelectorAll('.c-card__judge-dot');
    dots.forEach((dot, i) => {
      const jid = judgeIds[i];
      if(!jid) return;
      let jScored = 0;
      crits.forEach(c => {
        const s = phScores?.[c.criteria_id]?.[pid]?.[jid];
        if(s !== undefined && s !== null && s !== '') jScored++;
      });
      dot.classList.toggle('done', jScored === crits.length && crits.length > 0);
    });

    const lbl = card.querySelector('.c-card__judge-lbl');
    if(lbl){
      let doneJudges = 0;
      judgeIds.forEach(jid => {
        let jScored = 0;
        crits.forEach(c => {
          const s = phScores?.[c.criteria_id]?.[pid]?.[jid];
          if(s !== undefined && s !== null && s !== '') jScored++;
        });
        if(jScored === crits.length && crits.length > 0) doneJudges++;
      });
      lbl.textContent = `${doneJudges}/${judgeIds.length} judges`;
    }
    });
  }); // end forEach phase
}

<?php if($ok==='scores'): ?>
switchTab('results');
<?php endif; ?>

document.addEventListener('keydown', function(e){
  var sm = document.getElementById('scoreModal');
  if(!sm || !sm.classList.contains('open')) return;
  if(e.key==='Escape')                              { closeScoreModal(); }
  if(e.key==='ArrowRight'||e.key==='ArrowDown')    { navigateContestant(1); }
  if(e.key==='ArrowLeft' ||e.key==='ArrowUp')      { navigateContestant(-1); }
});

<?php endif; // end if($isViewer) else in JS ?>

function showToast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), 3000);
}

// ── Live polling: sync all judges' scores without page reload ──────────────
<?php if($selectedEid && !$isViewer): ?>
(function() {
  const POLL_EID     = <?= $selectedEid ?>;
  const POLL_INTERVAL = 5000; // 5 seconds
  let   lastTimestamp = '';
  let   pollTimer     = null;
  let   isPolling     = false;

  function mergeScores(remote) {
    // remote = {prelim: {crit_id: {pid: {judge_id: score}}}, final: {...}}
    ['prelim','final'].forEach(phase => {
      if (!remote[phase]) return;
      Object.keys(remote[phase]).forEach(cid => {
        const cidInt = parseInt(cid);
        Object.keys(remote[phase][cid]).forEach(pid => {
          const pidInt = parseInt(pid);
          Object.keys(remote[phase][cid][pid]).forEach(jid => {
            const jidInt = parseInt(jid);
            const val    = remote[phase][cid][pid][jid];
            if (!allScores[phase])                              allScores[phase] = {};
            if (!allScores[phase][cidInt])                      allScores[phase][cidInt] = {};
            if (!allScores[phase][cidInt][pidInt])              allScores[phase][cidInt][pidInt] = {};
            allScores[phase][cidInt][pidInt][jidInt] = val;
          });
        });
      });
    });
  }

  function applyTop5(remoteTop5) {
    // remoteTop5 = {pid: {prelim_score, rank_in_gender, gender, ...}}
    if (!remoteTop5) return;
    // Update judge-dot labels on finalist cards if Finals tab is rendered
    document.querySelectorAll('.c-card').forEach(card => {
      const pidMatch = card.getAttribute('onclick')?.match(/openScoreModal\((\d+)/);
      if (!pidMatch) return;
      const pid = parseInt(pidMatch[1]);
      if (remoteTop5[pid]) {
        // Mark as top5 finalist badge if not already
        const badge = card.querySelector('.c-card__badge');
        if (badge && !badge.classList.contains('c-card__badge--finalist')) {
          badge.classList.add('c-card__badge--finalist');
        }
      }
    });
  }

  async function poll() {
    if (isPolling) return;
    isPolling = true;
    try {
      const res  = await fetch('pageant_status.php?eid=' + POLL_EID + '&t=' + Date.now());
      const data = await res.json();
      if (!data.ok) return;

      // FIX 1: compare hash strings with === not <=
      const newTs = data.timestamp || '';
      if (newTs === lastTimestamp) return; // nothing changed
      lastTimestamp = newTs;

      mergeScores(data.scores || {});
      applyTop5(data.top5 || {});
      refreshCardStatuses();
      refreshBreakdownTable();

      // FIX 2: if modal is open for current contestant, refresh the input values
      // so judges can see other judges' previously-saved scores (read-only update)
      if (activePid !== null) {
        const phaseScores = allScores[activePhaseType] || {};
        activeCriteria.forEach(c => {
          const inp = document.getElementById('critInput_' + c.criteria_id);
          if (!inp) return;
          // Only update if this input belongs to a DIFFERENT judge (don't overwrite current judge's typing)
          // We only patch the breakdown display, not the active judge's inputs
        });
        updateModalScoredBadge(activePid);
      }

      // FIX 3: correct element ID for finals tab check
      const finalsTab = document.getElementById('score-phase-final-tab');
      const top5WasPromoted = data.top5Promoted && Object.keys(data.top5 || {}).length > 0;
      if (top5WasPromoted && finalsTab && finalsTab.style.display === 'none') {
        showToast('🎉 Top 5 promoted! Reloading to unlock Finals tab…');
        setTimeout(() => location.reload(), 1800);
      }
    } catch(_) {
      // silent fail — don't spam toast on network blip
    } finally {
      isPolling = false;
    }
  }

  // Start polling when page is visible, pause when hidden (saves server load)
  function startPoll() { if (!pollTimer) pollTimer = setInterval(poll, POLL_INTERVAL); }
  function stopPoll()  { clearInterval(pollTimer); pollTimer = null; }

  document.addEventListener('visibilitychange', () => {
    document.hidden ? stopPoll() : startPoll();
  });
  startPoll();
  poll(); // immediate first fetch
})();
<?php endif; ?>
</script>

<?php require_once 'includes/footer.php'; ?>
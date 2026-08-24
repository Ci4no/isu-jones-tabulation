<?php
require_once 'includes/auth.php';
startSession();
header('Content-Type: application/json');

if (!isLoggedIn()) { echo json_encode(['ok'=>false]); exit; }

$eid = (int)($_GET['eid'] ?? 0);
if (!$eid) { echo json_encode(['ok'=>false,'msg'=>'No event ID']); exit; }

try {

// Get all pageant_scores for this event
// NOTE: in pageant_scores, team_id and student_id are mutually exclusive (one is always NULL)
// so COALESCE is safe HERE. But in event_registrations they can BOTH be set,
// so we must use participant_type there instead.
$scores = db()->all(
    "SELECT phase_type, criteria_id,
            COALESCE(team_id, student_id) AS pid,
            judge_id, raw_score
     FROM pageant_scores WHERE event_id=?", [$eid]
);

$rawScores = ['prelim'=>[], 'final'=>[]];
foreach ($scores as $r) {
    $phase = in_array($r['phase_type'],['prelim','final']) ? $r['phase_type'] : 'prelim';
    $rawScores[$phase][$r['criteria_id']][$r['pid']][$r['judge_id']] = (float)$r['raw_score'];
}

// Top5 state
$top5Rows = db()->all(
    "SELECT student_id, team_id, gender, prelim_score, rank_in_gender FROM pageant_top5 WHERE event_id=? ORDER BY gender, rank_in_gender",
    [$eid]
);
$top5ByPid = [];
foreach ($top5Rows as $t5) {
    // Use participant_type-aware pid: student_id is the real contestant key for pageant
    $pid = !empty($t5['student_id']) ? (int)$t5['student_id'] : (int)$t5['team_id'];
    $top5ByPid[$pid] = $t5;
}

// Judge list
$judges = db()->all(
    "SELECT u.user_id, u.full_name FROM users u
     INNER JOIN judge_events je ON je.judge_id=u.user_id AND je.event_id=?
     WHERE u.role='pageant_judge' ORDER BY u.full_name", [$eid]
);
if (!$judges) {
    $judges = db()->all("SELECT user_id, full_name FROM users WHERE role='pageant_judge' ORDER BY full_name");
}

// Criteria
$allCriteria = db()->all(
    "SELECT * FROM pageant_criteria WHERE event_id=? ORDER BY sort_order", [$eid]
);
$prelimCriteria = array_values(array_filter($allCriteria, fn($c) => $c['phase_type']==='prelim'));
$finalCriteria  = array_values(array_filter($allCriteria, fn($c) => $c['phase_type']==='final'));

// Registrations — use participant_type to resolve pid correctly
// A pageant contestant row can have BOTH team_id (their college) and student_id (the person)
// participant_type='student' means the contestant IS the student → use student_id as pid
// participant_type='team'    means the contestant IS the team  → use team_id as pid
$regs = db()->all("SELECT student_id, team_id, participant_type FROM event_registrations WHERE event_id=?", [$eid]);

$judgeProgress = []; // [judge_id] => ['prelim'=>pct, 'final'=>pct, 'name'=>...]
foreach ($judges as $j) {
    $jid = (int)$j['user_id'];
    foreach (['prelim'=>$prelimCriteria, 'final'=>$finalCriteria] as $phase=>$crits) {
        $total = 0; $done = 0;
        $scoringRegs = $regs;
        if ($phase === 'final' && !empty($top5ByPid)) {
            $scoringRegs = array_filter($regs, function($r) use ($top5ByPid) {
                // Use participant_type to pick the correct id
                $pid = $r['participant_type'] === 'team'
                    ? (int)$r['team_id']
                    : (int)$r['student_id'];
                return isset($top5ByPid[$pid]);
            });
        }
        foreach ($scoringRegs as $reg) {
            // KEY FIX: use participant_type, not !empty(team_id)
            // A student contestant has team_id=college AND student_id=person
            // We must use student_id when participant_type='student'
            $pid = $reg['participant_type'] === 'team'
                ? (int)$reg['team_id']
                : (int)$reg['student_id'];
            foreach ($crits as $c) {
                $total++;
                if (isset($rawScores[$phase][$c['criteria_id']][$pid][$jid])) $done++;
            }
        }
        $judgeProgress[$jid][$phase] = [
            'done'  => $done,
            'total' => $total,
            'pct'   => $total > 0 ? round($done/$total*100) : 0,
        ];
    }
    $judgeProgress[$jid]['name'] = $j['full_name'];
}

// Use a hash of actual score data as the "timestamp"
// This way the client only re-renders when data actually changes, not every second
$dataHash = md5(json_encode($rawScores) . json_encode($top5ByPid));

} catch (Exception $e) {
    echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); exit;
}

echo json_encode([
    'ok'           => true,
    'scores'       => $rawScores,
    'top5'         => $top5ByPid,
    'top5Promoted' => !empty($top5ByPid),
    'judgeProgress'=> $judgeProgress,
    'judgeIds'     => array_column($judges, 'user_id'),
    'timestamp'    => $dataHash,
    'criteriaCount'=> ['prelim' => count($prelimCriteria), 'final' => count($finalCriteria)],
]);
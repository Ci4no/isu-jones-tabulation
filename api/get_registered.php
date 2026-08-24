<?php
require_once '../includes/db.php';
header('Content-Type: application/json');
header('Cache-Control: no-cache');

$eid = (int)($_GET['event_id'] ?? 0);
if (!$eid) { echo json_encode(['participants'=>[]]); exit; }

$event = db()->one("SELECT * FROM events WHERE event_id=?", [$eid]);
if (!$event) { echo json_encode(['participants'=>[]]); exit; }

function logoUrl(?string $path): ?string {
    if (empty($path)) return null;
    if (str_starts_with($path, 'http') || str_starts_with($path, '/')) return $path;
    return defined('UPLOAD_URL') ? rtrim(UPLOAD_URL, '/') . '/' . ltrim($path, '/') : '/' . $path;
}

$participants = [];
$cat    = $event['category'];
$maxPPD = (int)($event['max_participants_per_dept'] ?? 1);

// v9 logic:
// Sports + maxPPD >= 2  → individual student slots (each dept can have up to 2 students)
// Pageant               → individual student contestants
// Sports + maxPPD = 1   → dept team (H2H eligible)
// Socio-Cultural        → dept team (may also have individual slots)
// Sports + maxPPD >= 2 with team registrations = 2 teams per dept (team-based, not student-based)
// Only treat as student-based if actual student registrations exist
$hasTeamRegs    = (bool)db()->one("SELECT 1 FROM event_registrations WHERE event_id=? AND participant_type='team' LIMIT 1", [$eid]);
$hasStudentRegs = (bool)db()->one("SELECT 1 FROM event_registrations WHERE event_id=? AND participant_type='student' LIMIT 1", [$eid]);
$isStudentBased = ($cat === 'Pageant') || ($hasStudentRegs && !$hasTeamRegs);

if ($isStudentBased) {
    // Student-based: load individual registrations (Pageant or student-type sports)
    $rows = db()->all("
        SELECT r.reg_id, r.student_id, r.dept_slot,
            s.full_name, s.year_level, s.section, COALESCE(s.gender,'Female') AS gender,
            t.team_name, t.team_color, t.logo_path,
            sc.score_id, sc.raw_score, sc.rank_place, sc.points_awarded,
            sc.opponent_score, sc.opponent_id, sc.remarks
        FROM event_registrations r
        JOIN students s ON r.student_id = s.student_id
        LEFT JOIN teams t  ON s.team_id = t.team_id
        LEFT JOIN scores sc ON sc.event_id = r.event_id AND sc.student_id = r.student_id
        WHERE r.event_id = ? AND r.participant_type = 'student'
        ORDER BY t.team_name, r.dept_slot, s.full_name
    ", [$eid]);

    foreach ($rows as $r) {
        $slotLabel = $maxPPD > 1 ? ' [Slot ' . ($r['dept_slot'] ?? 1) . ']' : '';
        $sub = $cat === 'Pageant'
            ? ($r['team_name'] ?? '-')
            : ($r['team_name'] ?? '-') . ' · Y' . $r['year_level'] . '-' . $r['section'] . $slotLabel;
        $participants[] = [
            'id'        => $r['student_id'],
            'type'      => 'student',
            'dept_slot' => (int)($r['dept_slot'] ?? 1),
            'name'      => $r['full_name'],
            'sub'       => $sub,
            'color'     => $r['team_color'] ?? '#be185d',
            'logo'      => logoUrl($r['logo_path']),
            'initial'   => strtoupper(mb_substr($r['full_name'], 0, 1)),
            'gender'    => $r['gender'] ?? 'Female',
            'existing_score' => $r['score_id'] ? [
                'score_id'       => $r['score_id'],
                'raw_score'      => $r['raw_score'],
                'rank_place'     => $r['rank_place'],
                'points_awarded' => $r['points_awarded'],
                'opponent_score' => $r['opponent_score'],
                'opponent_id'    => $r['opponent_id'],
                'remarks'        => $r['remarks'],
            ] : null,
        ];
    }
} else {
    // Dept/team-based: Sports (any maxPPD) and Socio-Cultural with team registrations
    // Each row = one team slot — if maxPPD=2 a dept may appear twice (slot 1 and slot 2)
    $rows = db()->all("
        SELECT r.reg_id, r.team_id, r.dept_slot,
            t.team_name, t.team_color, t.logo_path, t.coach_name,
            sc.score_id, sc.raw_score, sc.rank_place, sc.points_awarded,
            sc.opponent_score, sc.opponent_id, sc.remarks
        FROM event_registrations r
        JOIN teams t ON r.team_id = t.team_id
        LEFT JOIN scores sc ON sc.event_id = r.event_id AND sc.team_id = r.team_id AND sc.dept_slot = r.dept_slot
        WHERE r.event_id = ? AND r.participant_type = 'team'
        ORDER BY t.team_name, r.dept_slot
    ", [$eid]);

    foreach ($rows as $r) {
        $slot = (int)($r['dept_slot'] ?? 1);
        // When a dept has 2 slots, label them "IT (Team 1)" / "IT (Team 2)"
        $hasMultiSlot = ($maxPPD >= 2);
        $displayName  = $hasMultiSlot && $slot > 1
            ? $r['team_name'] . ' (Team ' . $slot . ')'
            : $r['team_name'] . ($hasMultiSlot ? ' (Team 1)' : '');
        $sub = $r['coach_name'] ? 'Coach: ' . $r['coach_name'] : 'College Team';
        if ($hasMultiSlot) $sub .= ' · Slot ' . $slot;

        $participants[] = [
            'id'        => $r['team_id'],
            'type'      => 'team',
            'dept_slot' => $slot,
            'name'      => $displayName,
            'sub'       => $sub,
            'color'     => $r['team_color'],
            'logo'      => logoUrl($r['logo_path']),
            'initial'   => strtoupper(mb_substr($r['team_name'], 0, 1)),
            'existing_score' => $r['score_id'] ? [
                'score_id'       => $r['score_id'],
                'raw_score'      => $r['raw_score'],
                'rank_place'     => $r['rank_place'],
                'points_awarded' => $r['points_awarded'],
                'opponent_score' => $r['opponent_score'],
                'opponent_id'    => $r['opponent_id'],
                'remarks'        => $r['remarks'],
            ] : null,
        ];
    }
}

echo json_encode([
    'participants'             => $participants,
    'category'                 => $cat,
    'max_participants_per_dept' => $maxPPD,
]);

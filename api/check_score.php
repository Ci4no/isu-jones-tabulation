<?php
require_once '../includes/db.php';
header('Content-Type: application/json');
header('Cache-Control: no-cache');

$eid  = (int)($_GET['event_id'] ?? 0);
$pid  = (int)($_GET['participant_id'] ?? 0);
$type = $_GET['type'] ?? 'team';

if (!$eid || !$pid) { echo json_encode(['exists'=>false]); exit; }

if ($type === 'team') {
    $row = db()->one("SELECT * FROM scores WHERE event_id=? AND team_id=?", [$eid, $pid]);
} else {
    $row = db()->one("SELECT * FROM scores WHERE event_id=? AND student_id=?", [$eid, $pid]);
}

echo json_encode(['exists' => (bool)$row, 'score' => $row ?: null]);

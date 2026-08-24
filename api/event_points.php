<?php
require_once '../includes/db.php';
header('Content-Type: application/json');
header('Cache-Control: no-cache');

$eid = (int)($_GET['event_id'] ?? 0);
if (!$eid) { echo json_encode(['points'=>[]]); exit; }

$rows = db()->all("SELECT rank_place, points FROM event_points WHERE event_id=? ORDER BY rank_place ASC", [$eid]);

if ($rows) {
    $map = [];
    foreach ($rows as $r) $map[(int)$r['rank_place']] = (int)$r['points'];
    echo json_encode(['points' => $map]);
} else {
    // Return global defaults
    echo json_encode(['points' => [1=>10, 2=>7, 3=>5, 4=>3, 5=>1]]);
}

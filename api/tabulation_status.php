<?php
require_once '../includes/db.php';
header('Content-Type: application/json');
header('Cache-Control: no-cache');

// Returns which events are revealed to the public.
// Used by tabulation.php to auto-refresh when an event is revealed OR hidden.
// Covers Sports, Socio-Cultural, and Pageant events.

$allEvents    = db()->all("SELECT event_id, category, status, reveal_locked FROM events");
$finalizedIds = getPageantFinalizedEventIds();

$done         = [];
$revealStates = []; // raw reveal_locked per event — used to build a hash

foreach ($allEvents as $ev) {
    $eid    = (int)$ev['event_id'];
    $locked = isset($ev['reveal_locked']) ? (int)$ev['reveal_locked'] : 0;

    $revealStates[$eid] = $locked; // track raw state for hash

    if ($ev['category'] === 'Pageant') {
        // Pageant: must be fully scored AND admin-revealed
        $scoringDone = in_array($eid, $finalizedIds, true) || $ev['status'] === 'Done';
        $done[$eid]  = $scoringDone && ($locked === 0);
    } else {
        // Sports & Socio-Cultural: only reveal_locked matters
        $done[$eid] = ($locked === 0);
    }
}

// A fingerprint of all reveal states — changes whenever admin reveals OR hides any event.
// The public tabulation page compares this on each poll and reloads if it changed.
ksort($revealStates);
$revealHash = md5(json_encode($revealStates));

echo json_encode(['ok' => true, 'done' => $done, 'reveal_hash' => $revealHash, 'ts' => time()]);

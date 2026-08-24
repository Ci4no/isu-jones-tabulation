<?php
/**
 * reveal_ajax.php
 * The .htaccess exception rule stops this file from being 301-redirected.
 * All per-event and global reveal/lock AJAX calls go here.
 */
// No stray output
ob_start();
error_reporting(0);

require_once '../includes/auth.php';
startSession();

ob_end_clean();
header('Content-Type: application/json');
header('Cache-Control: no-store');

// ── Auth ─────────────────────────────────────────────────────────────────────
if (!isLoggedIn() || !isSuperAdmin()) {
    echo json_encode(['ok'=>false,'msg'=>'Unauthorized']); exit;
}

// ── Only accept POST ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok'=>false,'msg'=>'POST required']); exit;
}

// ── Parse body: FormData OR URLSearchParams OR JSON ──────────────────────────
$action = trim($_POST['action'] ?? '');
$eid    = (int)($_POST['event_id'] ?? 0);
$cat    = trim($_POST['category'] ?? '');

if ($action === '') {
    // Fallback: read raw body
    $raw = (string)file_get_contents('php://input');
    if ($raw !== '') {
        // Try URL-encoded first (URLSearchParams sends this)
        parse_str($raw, $parsed);
        $action = trim($parsed['action'] ?? '');
        $eid    = (int)($parsed['event_id'] ?? 0);
        $cat    = trim($parsed['category'] ?? '');
        // Try JSON if still empty
        if ($action === '') {
            $j = json_decode($raw, true);
            if (is_array($j)) {
                $action = trim($j['action'] ?? '');
                $eid    = (int)($j['event_id'] ?? 0);
                $cat    = trim($j['category'] ?? '');
            }
        }
    }
}

if ($action === '') {
    echo json_encode([
        'ok'    => false,
        'msg'   => 'No action received',
        'debug' => [
            'method'   => $_SERVER['REQUEST_METHOD'],
            'post'     => $_POST,
            'raw_body' => substr((string)file_get_contents('php://input'), 0, 300),
        ]
    ]);
    exit;
}

// ── DB actions ───────────────────────────────────────────────────────────────
try {
    // Auto-add column if migration was never run
    $colExists = db()->all("SHOW COLUMNS FROM events LIKE 'reveal_locked'");
    if (empty($colExists)) {
        db()->run("ALTER TABLE events ADD COLUMN reveal_locked TINYINT(1) NOT NULL DEFAULT 1 AFTER status");
        db()->run("UPDATE events SET reveal_locked=0 WHERE category != 'Pageant'");
    }

    switch ($action) {
        case 'reveal':
            if (!$eid) { echo json_encode(['ok'=>false,'msg'=>'Missing event_id']); exit; }
            db()->run("UPDATE events SET reveal_locked=0 WHERE event_id=?", [$eid]);
            updateLeaderboard();
            echo json_encode(['ok'=>true,'msg'=>'Results revealed!','state'=>'revealed','eid'=>$eid]);
            break;

        case 'lock':
            if (!$eid) { echo json_encode(['ok'=>false,'msg'=>'Missing event_id']); exit; }
            db()->run("UPDATE events SET reveal_locked=1 WHERE event_id=?", [$eid]);
            updateLeaderboard();
            echo json_encode(['ok'=>true,'msg'=>'Results hidden.','state'=>'locked','eid'=>$eid]);
            break;

        case 'reveal_category':
            if (!$cat) { echo json_encode(['ok'=>false,'msg'=>'Missing category']); exit; }
            db()->run("UPDATE events SET reveal_locked=0 WHERE category=?", [$cat]);
            updateLeaderboard();
            echo json_encode(['ok'=>true,'msg'=>"All $cat results revealed!"]);
            break;

        case 'lock_category':
            if (!$cat) { echo json_encode(['ok'=>false,'msg'=>'Missing category']); exit; }
            db()->run("UPDATE events SET reveal_locked=1 WHERE category=?", [$cat]);
            updateLeaderboard();
            echo json_encode(['ok'=>true,'msg'=>"All $cat results hidden."]);
            break;

        case 'reveal_all':
            db()->run("UPDATE events SET reveal_locked=0");
            updateLeaderboard();
            echo json_encode(['ok'=>true,'msg'=>'All results revealed!']);
            break;

        case 'lock_all':
            db()->run("UPDATE events SET reveal_locked=1");
            updateLeaderboard();
            echo json_encode(['ok'=>true,'msg'=>'All results hidden.']);
            break;

        default:
            echo json_encode(['ok'=>false,'msg'=>'Unknown action: '.$action]);
    }
} catch (Exception $e) {
    echo json_encode(['ok'=>false,'msg'=>'DB error: '.$e->getMessage()]);
}
exit;
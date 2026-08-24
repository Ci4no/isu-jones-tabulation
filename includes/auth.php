<?php
require_once __DIR__ . '/db.php';

function startSession() {
    if (session_status() === PHP_SESSION_NONE) session_start();
}

function login($u, $p) {
    $user = db()->one("SELECT * FROM users WHERE username=?", [$u]);
    if ($user && password_verify($p, $user['password'])) {
        $_SESSION = array_merge($_SESSION ?? [], [
            'user_id'    => $user['user_id'],
            'username'   => $user['username'],
            'full_name'  => $user['full_name'],
            'role'       => $user['role'],
            'logged_in'  => true,
            'login_time' => time(),
        ]);
        return true;
    }
    return false;
}

function logout() {
    session_destroy();
    header('Location: ' . BASE_URL . '/login');
    exit;
}

function isLoggedIn() {
    startSession();
    if (empty($_SESSION['logged_in'])) return false;
    if (time() - $_SESSION['login_time'] > SESSION_TIMEOUT) { logout(); return false; }
    $_SESSION['login_time'] = time();
    return true;
}

function requireLogin() {
    if (!isLoggedIn()) { header('Location: ' . BASE_URL . '/login'); exit; }
}

function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header('Location: ' . BASE_URL . '/unauthorized'); exit;
    }
}

function me() {
    return [
        'id'        => $_SESSION['user_id']  ?? null,
        'username'  => $_SESSION['username'] ?? null,
        'full_name' => $_SESSION['full_name'] ?? 'Guest',
        'role'      => $_SESSION['role']     ?? 'guest',
    ];
}

// Role helpers
function isSuperAdmin()    { return isLoggedIn() && me()['role'] === 'superadmin'; }
function isJudge()         { return isLoggedIn() && me()['role'] === 'moderator'; }   // moderator = sports/socio moderator
function isModerator()     { return isLoggedIn() && me()['role'] === 'moderator'; }
function isPageantJudge()  { return isLoggedIn() && me()['role'] === 'pageant_judge'; }
function isAnyJudge()      { return isLoggedIn() && in_array(me()['role'], ['moderator','pageant_judge']); }
function isAnyStaff()      { return isLoggedIn() && in_array(me()['role'], ['superadmin','moderator','pageant_judge']); }

// Get event IDs this moderator is assigned to (sports/individual/socio only — not pageant judges)
function myEventIds() {
    if (isSuperAdmin()) return null; // null = all events
    if (isPageantJudge()) return []; // pageant judges have no sports event assignments
    $rows = db()->all("SELECT event_id FROM judge_events WHERE judge_id=?", [me()['id']]);
    return array_column($rows, 'event_id');
}

// Check if current user can access a specific event
function canAccessEvent($eventId) {
    if (isSuperAdmin()) return true;
    if (!isLoggedIn()) return false;
    if (isPageantJudge()) {
        // Pageant judges can only access Pageant events
        $cat = db()->one("SELECT category FROM events WHERE event_id=?", [$eventId])['category'] ?? '';
        return $cat === 'Pageant';
    }
    return (bool) db()->one("SELECT id FROM judge_events WHERE judge_id=? AND event_id=?", [me()['id'], $eventId]);
}

<?php
// ── DATABASE ── (edit these for your server only)
define('DB_HOST', 'localhost');
define('DB_USER', 'your_db_username');
define('DB_PASS', 'your_db_password');
define('DB_NAME', 'isujone2_intrams_db');
define('DB_PORT', 3306);


define('BASE_URL',   'https://isujones.ph/tabulation');
define('UPLOAD_DIR', __DIR__ . '/../uploads/teams/');
define('UPLOAD_URL', BASE_URL . '/uploads/teams/');
define('SESSION_TIMEOUT', 7200);
define('POINTS_MAP', serialize([1=>10, 2=>7, 3=>5, 4=>3, 5=>1]));

// v9: 3 categories — Sports | Socio-Cultural | Pageant
define('CAT_COLORS', serialize([
    'Sports'         => ['bg'=>'#dbeafe','text'=>'#1d4ed8','border'=>'#bfdbfe','label'=>'Sports'],
    'Socio-Cultural' => ['bg'=>'#d1fae5','text'=>'#065f46','border'=>'#6ee7b7','label'=>'Socio-Cultural'],
    'Pageant'        => ['bg'=>'#fce7f3','text'=>'#9d174d','border'=>'#f9a8d4','label'=>'Pageant'],
]));

// ── Load settings from database (set via Admin → Settings) ──
function _loadSettings(): array {
    static $loaded = null;
    if ($loaded !== null) return $loaded;
    try {
        $dsn = 'mysql:host='.DB_HOST.';port='.DB_PORT.';dbname='.DB_NAME.';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $rows = $pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
        $loaded = $rows ?: [];
    } catch (Exception $e) {
        $loaded = []; // table doesn't exist yet — use hardcoded defaults below
    }
    return $loaded;
}

$_s = _loadSettings();

// ── All settings — DB value takes priority, fallback to hardcoded default ──
define('SYSTEM_MODE',    $_s['system_mode']    ?? 'intrams');
define('SITE_NAME',      $_s['site_name']      ?? 'ISU Intrams Tabulation');
define('SCHOOL_NAME',    $_s['school_name']    ?? 'Isabela State University');
define('SCHOOL_SHORT',   $_s['school_short']   ?? 'ISU');
define('SITE_YEAR',      $_s['site_year']      ?? '2025');
define('EVENT_TITLE',    $_s['event_title']    ?? 'STUDENTS WEEK');
define('EVENT_SUBTITLE', $_s['event_subtitle'] ?? '');
define('TERM_TEAM',      $_s['term_team']      ?? 'College');
define('TERM_TEAMS',     $_s['term_teams']     ?? 'Colleges');
define('TERM_COACH',     $_s['term_coach']     ?? 'Coach');
define('TERM_CONTESTANT',$_s['term_contestant']?? 'Contestant');

// ── Computed helpers ──
// SYSTEM_MODE values:
//   'intrams'        → Sports + Socio-Cultural + Pageant  (full intrams)
//   'socio_pageant'  → Socio-Cultural + Pageant only
//   'sports_pageant' → Sports + Pageant only
//   'pageant'        → Pageant only
define('IS_PAGEANT_MODE',       SYSTEM_MODE === 'pageant');
define('IS_INTRAMS_MODE',       SYSTEM_MODE === 'intrams');
define('IS_SOCIO_PAGEANT_MODE', SYSTEM_MODE === 'socio_pageant');
define('IS_SPORTS_PAGEANT_MODE',SYSTEM_MODE === 'sports_pageant');
// Convenience: does this mode include Sports? include Socio?
define('HAS_SPORTS', in_array(SYSTEM_MODE, ['intrams', 'sports_pageant']));
define('HAS_SOCIO',  in_array(SYSTEM_MODE, ['intrams', 'socio_pageant']));

// ── Ranking modes per tab ──
// sports_ranking_mode: how to rank the Sports standings
//   'medal'  → sort by Gold → Silver → Bronze → Points  (default for sports)
//   'points' → sort by Points → Gold → Silver → Bronze
// socio_ranking_mode: how to rank the Socio-Cultural standings
//   'points' → sort by Points → Gold → Silver → Bronze  (default for socio)
//   'medal'  → sort by Gold → Silver → Bronze → Points
//
// Auto-defaults based on SYSTEM_MODE if not set in DB:
//   intrams        → sports=medal,  socio=points
//   sports_pageant → sports=medal,  socio=points  (no socio tab but keep consistent)
//   socio_pageant  → sports=points, socio=points
//   pageant        → n/a
$_defaultSportsRank = in_array(SYSTEM_MODE, ['intrams','sports_pageant']) ? 'medal' : 'points';
$_defaultSocioRank  = 'points'; // Socio/Pageant always points-based by default

define('SPORTS_RANKING_MODE', $_s['sports_ranking_mode'] ?? $_defaultSportsRank);
define('SOCIO_RANKING_MODE',  $_s['socio_ranking_mode']  ?? $_defaultSocioRank);
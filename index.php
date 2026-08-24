<?php
require_once 'includes/auth.php'; startSession();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isSuperAdmin() && ($_POST['action'] ?? '') === 'recalc') {
    updateLeaderboard();
    header('Location: ' . BASE_URL . '/index.php?recalc=1'); exit;
}

$_zeroCheck  = db()->one("SELECT SUM(lc.total_points) tot FROM leaderboard_cache lc");
$_scoreCheck = db()->one("SELECT COUNT(*) c FROM scores WHERE rank_place > 0");
if (($_zeroCheck['tot'] ?? 0) == 0 && ($_scoreCheck['c'] ?? 0) > 0) {
    updateLeaderboard();
}

if (IS_PAGEANT_MODE) {
    $teams      = getTeamStandings('socio');
    $socioTeams = $teams;
    $nextEvt    = db()->one("SELECT * FROM events WHERE status!='Done' AND category='Pageant' ORDER BY event_date ASC,event_time ASC");
    $recent     = db()->all("SELECT s.*,e.event_name,st.full_name pn,tm.team_color pc,tm.logo_path pl FROM scores s LEFT JOIN events e ON s.event_id=e.event_id LEFT JOIN students st ON s.student_id=st.student_id LEFT JOIN teams tm ON st.team_id=tm.team_id WHERE e.category='Pageant' AND COALESCE(e.reveal_locked,0)=0 ORDER BY s.updated_at DESC LIMIT 6");
    $sched      = db()->all("SELECT * FROM events WHERE status!='Done' AND category='Pageant' ORDER BY event_date ASC,event_time ASC LIMIT 5");
    $stats      = [
        'teams'   => db()->one("SELECT COUNT(*) c FROM teams")['c'],
        'events'  => db()->one("SELECT COUNT(*) c FROM events WHERE category='Pageant'")['c'],
        'done'    => db()->one("SELECT COUNT(*) c FROM events WHERE category='Pageant' AND status='Done'")['c'],
        'athletes'=> db()->one("SELECT COUNT(*) c FROM students")['c'],
    ];
} else {
    $teams      = getTeamStandings('sports');
    $socioTeams = getTeamStandings('socio');
    $nextEvt    = db()->one("SELECT * FROM events WHERE status!='Done' ORDER BY event_date ASC,event_time ASC");
    $recent     = db()->all("SELECT s.*,e.event_name,CASE WHEN s.participant_type='team' THEN t.team_name ELSE st.full_name END pn,CASE WHEN s.participant_type='team' THEN t.team_color ELSE tm.team_color END pc,CASE WHEN s.participant_type='team' THEN t.logo_path ELSE tm.logo_path END pl FROM scores s LEFT JOIN events e ON s.event_id=e.event_id LEFT JOIN teams t ON s.team_id=t.team_id LEFT JOIN students st ON s.student_id=st.student_id LEFT JOIN teams tm ON st.team_id=tm.team_id WHERE COALESCE(e.reveal_locked,0)=0 ORDER BY s.updated_at DESC LIMIT 6");
    $sched      = db()->all("SELECT * FROM events WHERE status!='Done' ORDER BY event_date ASC,event_time ASC LIMIT 5");
    $stats      = [
        'teams'   => count($teams),
        'events'  => db()->one("SELECT COUNT(*) c FROM events")['c'],
        'done'    => db()->one("SELECT COUNT(*) c FROM events WHERE status='Done'")['c'],
        'athletes'=> db()->one("SELECT COUNT(*) c FROM students")['c'],
    ];
}

// Chart: use live standing data (same source as standings panels — always accurate)
if (HAS_SPORTS && HAS_SOCIO) {
    // Intrams: sum sports + socio live points
    $chartTeams = array_map(function($t) {
        return ['team_name'=>$t['team_name'],'team_color'=>$t['team_color'],'combined_pts'=>(int)$t['tp']];
    }, $teams);
    $_socioMap = array_column($socioTeams, null, 'team_id');
    foreach ($chartTeams as &$ct) {
        // find team_id match
        foreach ($teams as $tt) {
            if ($tt['team_name'] === $ct['team_name']) {
                $tid2 = $tt['team_id'];
                $ct['combined_pts'] += (int)(($_socioMap[$tid2]['tp'] ?? 0));
                break;
            }
        }
    }
    unset($ct);
    usort($chartTeams, fn($a,$b) => $b['combined_pts'] - $a['combined_pts']);
} elseif (HAS_SPORTS) {
    $chartTeams = array_map(function($t) {
        return ['team_name'=>$t['team_name'],'team_color'=>$t['team_color'],'combined_pts'=>(int)$t['tp']];
    }, $teams);
} else {
    // Socio + Pageant: use socioTeams live data
    $chartTeams = array_map(function($t) {
        return ['team_name'=>$t['team_name'],'team_color'=>$t['team_color'],'combined_pts'=>(int)$t['tp']];
    }, $socioTeams);
}

// Contestants for carousel
$contestants = db()->all("
    SELECT st.*, t.team_name, t.team_color,
        COALESCE(st.gender, 'Female') AS gender,
        COALESCE(sc.rank_place, 0) AS final_rank,
        COALESCE(sc.raw_score, 0) AS final_score
    FROM students st
    LEFT JOIN teams t ON st.team_id = t.team_id
    LEFT JOIN event_registrations er ON er.student_id = st.student_id
    LEFT JOIN events ev ON er.event_id = ev.event_id AND ev.category = 'Pageant'
    LEFT JOIN scores sc ON sc.student_id = st.student_id AND sc.event_id = ev.event_id
    WHERE er.reg_id IS NOT NULL AND ev.event_id IS NOT NULL
    GROUP BY st.student_id
    ORDER BY gender ASC, final_rank ASC, st.full_name ASC
");
$femaleContestants = array_values(array_filter($contestants, function($c){ return ($c['gender']??'Female')==='Female'; }));
$maleContestants   = array_values(array_filter($contestants, function($c){ return ($c['gender']??'Female')==='Male'; }));

$maxPts = $teams ? max(array_column($teams,'tp')) : 1;
if (!$maxPts) $maxPts = 1;

// ── Overall leader = combined Sports + Socio points ─────────────────────────
// Build a merged map keyed by team_id
$_overallMap = [];
foreach ($teams as $t) {
    $tid = $t['team_id'];
    $_overallMap[$tid] = [
        'team'   => $t,
        'sports' => (int)$t['tp'],
        'socio'  => 0,
        'total'  => (int)$t['tp'],
        'gm'     => (int)$t['gm'],
        'sm'     => (int)$t['sm'],
        'bm'     => (int)$t['bm'],
    ];
}
foreach ($socioTeams as $t) {
    $tid = $t['team_id'];
    if (!isset($_overallMap[$tid])) {
        $_overallMap[$tid] = [
            'team'   => $t,
            'sports' => 0,
            'socio'  => (int)$t['tp'],
            'total'  => (int)$t['tp'],
            'gm'     => (int)$t['gm'],
            'sm'     => (int)$t['sm'],
            'bm'     => (int)$t['bm'],
        ];
    } else {
        $_overallMap[$tid]['socio']  = (int)$t['tp'];
        $_overallMap[$tid]['total'] += (int)$t['tp'];
        $_overallMap[$tid]['gm']    += (int)$t['gm'];
        $_overallMap[$tid]['sm']    += (int)$t['sm'];
        $_overallMap[$tid]['bm']    += (int)$t['bm'];
    }
}
// Sort by total combined points (gold → silver → bronze → pts)
usort($_overallMap, function($a, $b) {
    if ($b['gm'] !== $a['gm']) return $b['gm'] - $a['gm'];
    if ($b['sm'] !== $a['sm']) return $b['sm'] - $a['sm'];
    if ($b['bm'] !== $a['bm']) return $b['bm'] - $a['bm'];
    return $b['total'] - $a['total'];
});
$_overallLeader = $_overallMap[0] ?? null;

// $leader now = team with the highest COMBINED sports+socio standing
$leader = $_overallLeader ? array_merge($_overallLeader['team'], [
    'tp' => $_overallLeader['total'],
    'gm' => $_overallLeader['gm'],
    'sm' => $_overallLeader['sm'],
    'bm' => $_overallLeader['bm'],
    '_sports_pts' => $_overallLeader['sports'],
    '_socio_pts'  => $_overallLeader['socio'],
]) : null;

// Only show pageant scores publicly when ALL pageant events are marked Done
$pageantEventCount = db()->one("SELECT COUNT(*) c FROM events WHERE category='Pageant'")['c'] ?? 0;
$pageantDoneCount  = db()->one("SELECT COUNT(*) c FROM events WHERE category='Pageant' AND status='Done'")['c'] ?? 0;
$pageantScoringComplete = ($pageantEventCount > 0 && $pageantDoneCount >= $pageantEventCount);

require_once 'includes/header.php';
$isAdmin = isSuperAdmin();
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,400;0,600;0,700;0,800;0,900;1,800&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
/* ══════════════════════════════════════
   INDEX — Dark Cinematic Sports HQ
   ══════════════════════════════════════ */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
  --bg:      #080b12; --bg2:#0d1120; --bg3:#111827;
  --card:    #131928; --card2:#182030;
  --glass:   rgba(255,255,255,.04); --glass2:rgba(255,255,255,.07);
  --bd:      rgba(255,255,255,.08); --bd2:rgba(255,255,255,.13); --bd3:rgba(255,255,255,.18);
  --t1: #f0f4ff; --t2:#8b95b0; --t3:#4a5568; --t4:#2d3748;
  --gold:#f5a623; --gold2:#fbbf24; --gold-d:#92400e; --amber:#d97706;
  --blue:#3b82f6; --blue2:#60a5fa; --pink:#ec4899; --pink2:#f9a8d4; --violet:#8b5cf6;
  --live:#10b981; --done:#6ee7b7; --upcoming:#94a3b8;
  --ff-head:'Barlow Condensed',sans-serif; --ff-body:'DM Sans',sans-serif;
  font-family:var(--ff-body);
}

body { background:var(--bg);color:var(--t1);min-height:100vh;overflow-x:hidden; }
body::after { content:'';position:fixed;inset:0;background-image:url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='0.03'/%3E%3C/svg%3E");pointer-events:none;z-index:0;opacity:.4; }

@keyframes fadeDown  { from{opacity:0;transform:translateY(-18px)} to{opacity:1;transform:none} }
@keyframes fadeUp    { from{opacity:0;transform:translateY(22px)}  to{opacity:1;transform:none} }
@keyframes fadeIn    { from{opacity:0} to{opacity:1} }
@keyframes scaleIn   { from{opacity:0;transform:scale(.88)} to{opacity:1;transform:scale(1)} }
@keyframes slideR    { from{opacity:0;transform:translateX(-18px)} to{opacity:1;transform:none} }
@keyframes float     { 0%,100%{transform:translateY(0)} 50%{transform:translateY(-10px)} }
@keyframes pulse-live{ 0%,100%{box-shadow:0 0 0 0 rgba(16,185,129,.6)} 60%{box-shadow:0 0 0 9px rgba(16,185,129,0)} }
@keyframes pulse-gold{ 0%,100%{box-shadow:0 0 0 0 rgba(245,166,35,.5)} 60%{box-shadow:0 0 0 9px rgba(245,166,35,0)} }
@keyframes ticker    { 0%{transform:translateX(0)} 100%{transform:translateX(-50%)} }
@keyframes cardSlideIn{ from{opacity:0;transform:translateY(28px) scale(.9)} 70%{opacity:1;transform:translateY(-3px) scale(1.01)} to{opacity:1;transform:none} }
@keyframes countUp   { from{opacity:0;transform:translateY(8px) scale(.8)} to{opacity:1;transform:none} }
/* NEW — polished stat card entrance */
@keyframes statCardIn {
  0%   { opacity:0; transform:translateY(32px) scale(.92) rotateX(8deg); }
  60%  { opacity:1; transform:translateY(-4px) scale(1.02) rotateX(-1deg); }
  100% { opacity:1; transform:none; }
}
/* Shimmer sweep on stat cards */
@keyframes shimmerSweep {
  0%   { left:-80%; }
  100% { left:140%; }
}
/* Hero text reveal */
@keyframes heroReveal {
  0%   { opacity:0; transform:translateY(12px) skewX(-2deg); }
  100% { opacity:1; transform:none; }
}

.idx-wrap { position:relative;z-index:1;max-width:1440px;margin:0 auto;padding:24px 28px 60px; }

/* HERO */
.idx-hero { position:relative;border-radius:24px;overflow:hidden;margin-bottom:20px;min-height:260px;display:flex;align-items:center;animation:fadeDown .6s cubic-bezier(.16,1,.3,1) both; }
.idx-hero::before { content:'';position:absolute;inset:0;background:radial-gradient(ellipse 80% 120% at 10% 50%,rgba(245,166,35,.18) 0%,transparent 55%),radial-gradient(ellipse 60% 80% at 90% 20%,rgba(59,130,246,.14) 0%,transparent 50%),radial-gradient(ellipse 50% 60% at 50% 100%,rgba(139,92,246,.1) 0%,transparent 50%),linear-gradient(135deg,#080b12 0%,#0d1120 40%,#131928 100%);z-index:0; }
.idx-hero::after { content:'';position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,.03) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.03) 1px,transparent 1px);background-size:40px 40px;z-index:0; }
.idx-hero-inner { position:relative;z-index:1;width:100%;padding:36px;display:flex;align-items:center;justify-content:space-between;gap:28px;flex-wrap:wrap; }
.idx-live-chip { display:inline-flex;align-items:center;gap:8px;padding:5px 14px;border-radius:999px;border:1.5px solid rgba(16,185,129,.3);background:rgba(16,185,129,.1);font-family:var(--ff-head);font-size:10px;font-weight:800;letter-spacing:2.5px;text-transform:uppercase;color:#6ee7b7;margin-bottom:18px; }
.idx-live-dot { width:7px;height:7px;border-radius:50%;background:#10b981;animation:pulse-live 1.8s ease-in-out infinite; }
.idx-hero-title {
  font-family:var(--ff-head);font-size:64px;font-weight:900;letter-spacing:5px;
  line-height:.88;text-transform:uppercase;color:var(--t1);margin-bottom:8px;
  animation:heroReveal .7s cubic-bezier(.16,1,.3,1) .2s both;
}
.idx-hero-title-gold { background:linear-gradient(90deg,var(--gold) 0%,var(--gold2) 50%,#fff 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text; }
.idx-hero-year { font-family:var(--ff-head);font-size:18px;font-weight:700;letter-spacing:6px;color:rgba(245,166,35,.55);margin-bottom:6px; }
.idx-hero-school { font-size:13px;font-weight:500;color:var(--t3);letter-spacing:.3px; }
.idx-hero-actions { display:flex;gap:9px;flex-wrap:wrap;margin-top:22px; }
.idx-btn-primary { display:inline-flex;align-items:center;gap:8px;padding:11px 22px;border-radius:12px;font-family:var(--ff-head);font-size:14px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;text-decoration:none;background:linear-gradient(135deg,var(--gold) 0%,var(--amber) 100%);color:#1a0a00;border:none;cursor:pointer;box-shadow:0 6px 24px rgba(245,166,35,.35);transition:all .18s ease; }
.idx-btn-primary:hover { transform:translateY(-2px);box-shadow:0 10px 32px rgba(245,166,35,.45); }
.idx-btn-ghost { display:inline-flex;align-items:center;gap:8px;padding:11px 20px;border-radius:12px;font-family:var(--ff-head);font-size:14px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;text-decoration:none;background:var(--glass2);color:var(--t2);border:1.5px solid var(--bd2);transition:all .18s ease; }
.idx-btn-ghost:hover { background:rgba(255,255,255,.1);border-color:var(--bd3);color:var(--t1); }

/* Leader */
.idx-leader { background:rgba(245,166,35,.06);border:1.5px solid rgba(245,166,35,.18);border-radius:20px;padding:22px 28px;text-align:center;backdrop-filter:blur(12px);flex-shrink:0;animation:scaleIn .6s cubic-bezier(.16,1,.3,1) .3s both;min-width:200px; }
.idx-leader-trophy { font-size:40px;display:inline-block;animation:float 3.5s ease-in-out infinite;margin-bottom:8px;filter:drop-shadow(0 0 14px rgba(245,166,35,.5)); }
.idx-leader-eyebrow { font-size:9px;font-weight:800;letter-spacing:2.5px;text-transform:uppercase;color:rgba(245,166,35,.6);margin-bottom:10px; }
.idx-leader-name { font-family:var(--ff-head);font-size:18px;font-weight:900;color:var(--t1);letter-spacing:.3px;margin-bottom:4px; }
.idx-leader-pts { font-family:var(--ff-head);font-size:14px;font-weight:700;color:var(--gold);margin-bottom:12px; }
.idx-leader-medals { display:flex;justify-content:center;gap:5px; }
.idx-medal-chip { display:inline-flex;align-items:center;gap:3px;padding:3px 10px;border-radius:999px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.1);font-size:11px;font-weight:800;color:var(--t2); }

/* Ticker — always dark/black regardless of theme */
.idx-ticker { position:relative;overflow:hidden;border-radius:12px;margin-bottom:20px;background:#080d18;border:1px solid rgba(255,255,255,.1); }
.idx-ticker::before,.idx-ticker::after { content:'';position:absolute;top:0;bottom:0;width:80px;z-index:2;pointer-events:none; }
.idx-ticker::before { left:0;background:linear-gradient(to right,#080d18,transparent); }
.idx-ticker::after  { right:0;background:linear-gradient(to left,#080d18,transparent); }
.idx-ticker-label { position:absolute;left:16px;top:50%;transform:translateY(-50%);z-index:3;font-family:var(--ff-head);font-size:9px;font-weight:900;letter-spacing:2px;text-transform:uppercase;color:#f5a623;background:#080d18;padding:0 8px; }
.idx-ticker-inner { display:flex;white-space:nowrap;animation:ticker 16s linear infinite;padding:11px 0; }
.idx-ticker-inner:hover { animation-play-state:paused; }
.idx-ticker-item { display:inline-flex;align-items:center;gap:9px;padding:0 28px;font-size:12px;font-weight:600;color:#ffffff; }
.idx-ticker-num { display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;font-size:10px;font-weight:900;color:#fff;flex-shrink:0;border:1.5px solid rgba(255,255,255,.25); }
.idx-ticker-sep { color:#f5a623;opacity:.8;font-size:10px; }

/* Stats */
.idx-stats { display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:20px;animation:fadeUp .5s cubic-bezier(.16,1,.3,1) .1s both; }
.idx-stat {
  background:var(--card);border:1px solid var(--bd);border-radius:16px;padding:18px 20px;
  text-decoration:none;transition:all .25s cubic-bezier(.16,1,.3,1);position:relative;overflow:hidden;
  animation:statCardIn .6s cubic-bezier(.16,1,.3,1) both;
  perspective:800px;
}
.idx-stat::before {
  content:'';position:absolute;bottom:0;left:0;right:0;height:3px;
  background:var(--accent,var(--gold));opacity:.7;
  transition:height .25s ease, opacity .25s ease;
}
/* shimmer */
.idx-stat::after {
  content:'';position:absolute;top:0;bottom:0;width:50%;
  background:linear-gradient(105deg,transparent 20%,rgba(255,255,255,.1) 50%,transparent 80%);
  animation:shimmerSweep 3.5s ease-in-out infinite;
  pointer-events:none;
}
.idx-stat:hover {
  border-color:var(--bd2);
  transform:translateY(-6px) scale(1.02);
  box-shadow:0 20px 48px rgba(0,0,0,.28), 0 0 0 1px var(--accent,var(--gold));
  background:var(--card2);
}
.idx-stat:hover::before { height:4px; opacity:1; }
.idx-stat-icon { width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;margin-bottom:14px;font-size:18px; }
.idx-stat-val {
  font-family:var(--ff-head);font-size:38px;font-weight:900;color:var(--t1);line-height:1;
  animation:countUp .7s ease both;
  transition:transform .2s ease;
}
.idx-stat:hover .idx-stat-val { transform:scale(1.08); }
.idx-stat-lbl { font-size:10px;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.8px;margin-top:4px; }

/* Countdown */
.idx-countdown { position:relative;border-radius:18px;overflow:hidden;margin-bottom:20px;background:var(--card);border:1px solid var(--bd);animation:fadeUp .5s cubic-bezier(.16,1,.3,1) .15s both; }
.idx-countdown::before { content:'';position:absolute;top:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,var(--gold),transparent); }
.idx-countdown-inner { display:flex;align-items:center;justify-content:space-between;gap:20px;padding:20px 26px;flex-wrap:wrap; }
.idx-cd-label { font-family:var(--ff-head);font-size:9px;font-weight:900;letter-spacing:2.5px;text-transform:uppercase;color:var(--gold);margin-bottom:5px; }
.idx-cd-name { font-family:var(--ff-head);font-size:20px;font-weight:900;color:var(--t1);margin-bottom:4px; }
.idx-cd-meta { font-size:11px;color:var(--t3);font-weight:500; }
.idx-cd-digits { display:flex;align-items:center;gap:8px; }
.idx-cd-sep { font-size:28px;color:var(--bd2);font-weight:200;line-height:1; }
.idx-cd-block { text-align:center;background:var(--bg3);border:1.5px solid var(--bd2);border-radius:12px;padding:12px 16px;min-width:64px; }
.idx-cd-num { font-family:var(--ff-head);font-size:38px;font-weight:900;color:var(--t1);line-height:1; }
.idx-cd-unit { font-size:8px;font-weight:800;color:var(--gold);letter-spacing:2px;margin-top:3px;text-transform:uppercase; }

/* Grid & Cards */
.idx-grid { display:grid;grid-template-columns:1fr 360px;gap:20px;align-items:start;animation:fadeUp .5s cubic-bezier(.16,1,.3,1) .2s both; }
.idx-card {
  background:var(--card);border:1px solid var(--bd);border-radius:18px;
  overflow:hidden;position:relative;
  transition:box-shadow .22s ease, border-color .22s ease, transform .22s ease;
}
.idx-card:hover {
  box-shadow:0 10px 36px rgba(0,0,0,.18);
  border-color:var(--bd2);
  transform:translateY(-2px);
}
.idx-card-head { display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-bottom:1px solid var(--bd);background:rgba(255,255,255,.02); }
.idx-card-title { font-family:var(--ff-head);font-size:13px;font-weight:900;letter-spacing:1px;text-transform:uppercase;color:var(--t1); }
.idx-card-sub { font-size:10px;color:var(--t3);margin-top:1px; }
.idx-card-link { font-size:11px;font-weight:700;color:var(--gold);text-decoration:none;transition:color .13s; }
.idx-card-link:hover { color:var(--gold2); }
.idx-tabs { display:flex;gap:0;border-bottom:1px solid var(--bd); }
.idx-tab { flex:1;padding:10px 14px;font-family:var(--ff-head);font-size:12px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;border:none;cursor:pointer;background:transparent;color:var(--t3);border-bottom:2.5px solid transparent;margin-bottom:-1px;transition:all .15s; }
.idx-tab.active { color:var(--gold);border-bottom-color:var(--gold);background:rgba(245,166,35,.05); }
.idx-tab:hover:not(.active) { color:var(--t2);background:var(--glass); }

/* Stand rows */
.idx-stand-body { padding:12px 16px;display:flex;flex-direction:column;gap:6px; }
.idx-stand-row {
  display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:12px;
  background:var(--glass);border:1px solid var(--bd);
  transition:all .18s cubic-bezier(.16,1,.3,1);
  animation:slideR .4s ease both;cursor:default;
}
.idx-stand-row:hover {
  background:rgba(245,166,35,.06);border-color:rgba(245,166,35,.22);
  transform:translateX(4px) scale(1.01);
  box-shadow:0 4px 16px rgba(0,0,0,.1);
}
.idx-rank { width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:var(--ff-head);font-weight:900;font-size:13px;flex-shrink:0; }
.rank-1 { background:rgba(245,166,35,.2);color:var(--gold); }
.rank-2 { background:rgba(148,163,184,.15);color:#94a3b8; }
.rank-3 { background:rgba(205,127,50,.15);color:#cd7f32; }
.rank-n { background:var(--glass);color:var(--t3);font-size:11px; }
.idx-stand-name { font-family:var(--ff-head);font-size:14px;font-weight:800;color:var(--t1);flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
.idx-stand-pts { font-family:var(--ff-head);font-size:17px;font-weight:900;flex-shrink:0; }
.idx-prog { height:4px;border-radius:999px;background:var(--bd);overflow:hidden;flex:1; }
.idx-prog-fill { height:100%;border-radius:999px;transition:width 1s cubic-bezier(.16,1,.3,1); }
.idx-medals { font-size:10px;font-weight:700;color:var(--t3);white-space:nowrap;flex-shrink:0; }

/* Chart */
.idx-chart-wrap { padding:18px 20px;position:relative; }

/* Score rows */
.idx-score-row { display:flex;align-items:center;gap:10px;padding:10px 20px;border-bottom:1px solid var(--bd);transition:background .1s;animation:fadeIn .4s ease both; }
.idx-score-row:last-child { border-bottom:0; }
.idx-score-row:hover { background:var(--glass); }
.idx-score-name { font-family:var(--ff-head);font-size:13px;font-weight:800;color:var(--t1);flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
.idx-score-event { font-size:11px;color:var(--t3);margin-top:1px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
.idx-score-pts { font-family:var(--ff-head);font-size:18px;font-weight:900;flex-shrink:0; }

/* Schedule */
.idx-sched-row { display:flex;align-items:center;justify-content:space-between;gap:10px;padding:11px 20px;border-bottom:1px solid var(--bd);transition:background .1s; }
.idx-sched-row:last-child { border-bottom:0; }
.idx-sched-row:hover { background:var(--glass); }
.idx-sched-name { font-size:12.5px;font-weight:700;color:var(--t1); }
.idx-sched-meta { font-size:10.5px;color:var(--t3);margin-top:2px; }
.idx-status { display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;font-size:10px;font-weight:800;white-space:nowrap;flex-shrink:0; }
.st-ongoing  { background:rgba(59,130,246,.15);color:#60a5fa;border:1px solid rgba(59,130,246,.25); }
.st-upcoming { background:rgba(148,163,184,.1);color:#94a3b8;border:1px solid rgba(148,163,184,.18); }
.st-done     { background:rgba(16,185,129,.12);color:#6ee7b7;border:1px solid rgba(16,185,129,.2); }
.st-ongoing::before { content:'';width:5px;height:5px;border-radius:50%;background:#60a5fa;animation:pulse-live 1.5s infinite; }

/* Live chip */
.idx-live-chip { display:inline-flex;align-items:center;gap:6px;padding:4px 11px;border-radius:999px;background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.25);font-family:var(--ff-head);font-size:9px;font-weight:900;letter-spacing:1.5px;text-transform:uppercase;color:#6ee7b7; }
.idx-live-dot2 { width:6px;height:6px;border-radius:50%;background:#10b981;animation:pulse-live 1.5s infinite; }

/* Quick actions */
.idx-qa-grid { display:grid;grid-template-columns:1fr 1fr;gap:7px;padding:14px 16px; }
.idx-qa-btn { display:flex;align-items:center;gap:9px;padding:11px 13px;border-radius:12px;border:1.5px solid var(--bd2);background:var(--glass);text-decoration:none;transition:all .15s ease; }
.idx-qa-btn:hover { border-color:rgba(245,166,35,.3);background:rgba(245,166,35,.06);transform:translateY(-1px); }
.idx-qa-icon { width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:15px;flex-shrink:0; }
.idx-qa-label { font-size:12px;font-weight:700;color:var(--t2); }

/* Carousel */
.idx-carousel-section { margin-bottom:20px;animation:fadeUp .5s cubic-bezier(.16,1,.3,1) .25s both; }
.idx-carousel-head { display:flex;align-items:center;justify-content:space-between;margin-bottom:14px; }
.idx-carousel-title { font-family:var(--ff-head);font-size:22px;font-weight:900;color:var(--t1);letter-spacing:1px;text-transform:uppercase; }
.idx-carousel-sub { font-size:11px;color:var(--t3);margin-top:2px; }
.idx-carousel-nav { display:flex;align-items:center;gap:6px; }
.idx-nav-btn { width:36px;height:36px;border-radius:50%;border:1.5px solid var(--bd2);background:var(--glass);display:flex;align-items:center;justify-content:center;cursor:pointer;color:var(--t2);transition:all .15s; }
.idx-nav-btn:hover { border-color:rgba(245,166,35,.4);background:rgba(245,166,35,.08);color:var(--gold); }
.idx-dots { display:flex;gap:5px;align-items:center; }
.idx-dot { width:7px;height:7px;border-radius:50%;background:var(--bd2);cursor:pointer;transition:all .22s; }
.idx-dot.active { background:var(--gold);width:20px;border-radius:999px; }
.idx-gender-filter { display:flex;gap:3px;background:var(--glass);border:1.5px solid var(--bd2);border-radius:10px;padding:3px; }
.idx-gf-btn { padding:4px 12px;border-radius:7px;border:none;font-family:var(--ff-head);font-size:11px;font-weight:800;cursor:pointer;transition:all .15s;background:transparent;color:var(--t3); }
.idx-gf-btn.active { background:var(--gold);color:#1a0a00; }
.idx-carousel-wrap { overflow:hidden;border-radius:16px;perspective:1200px; }
.idx-carousel-track { display:flex;gap:14px;transition:transform .45s cubic-bezier(.25,.46,.45,.94);will-change:transform; }

/* Candidate Card */
.idx-cand {
  flex-shrink:0;width:200px;border-radius:18px;overflow:hidden;
  background:var(--card);border:1.5px solid var(--bd);
  transition:all .32s cubic-bezier(.16,1,.3,1);
  position:relative;cursor:pointer;
}
.idx-cand::after {
  content:'';position:absolute;inset:0;border-radius:18px;
  background:linear-gradient(135deg,rgba(255,255,255,.06) 0%,transparent 60%);
  pointer-events:none;opacity:0;transition:opacity .28s ease;
}
.idx-cand:hover {
  transform:translateY(-10px) scale(1.04);
  box-shadow:0 28px 60px rgba(0,0,0,.45), 0 0 0 2px var(--c,var(--pink));
  border-color:var(--c,var(--pink));z-index:2;
}
.idx-cand:hover::after { opacity:1; }
.idx-cand-photo { width:100%;aspect-ratio:3/4;background:var(--bg3);overflow:hidden;position:relative; }
.idx-cand-photo img { width:100%;height:100%;object-fit:cover;object-position:top center;transition:transform .4s ease; }
.idx-cand:hover .idx-cand-photo img { transform:scale(1.08); }
.idx-cand-init { width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-family:var(--ff-head);font-size:72px;font-weight:900; }
.idx-cand-grad { position:absolute;bottom:0;left:0;right:0;height:60%;background:linear-gradient(to top,rgba(0,0,0,.85) 0%,rgba(0,0,0,.3) 60%,transparent 100%);pointer-events:none; }
.idx-cand-info { position:absolute;bottom:0;left:0;right:0;padding:10px 12px; }
.idx-cand-name { font-family:var(--ff-head);font-size:14px;font-weight:900;color:#fff;line-height:1.2;text-shadow:0 1px 5px rgba(0,0,0,.6); }
.idx-cand-org { font-size:10.5px;font-weight:600;color:rgba(255,255,255,.7);margin-top:2px; }
.idx-cand-num { position:absolute;top:10px;left:10px;min-width:26px;height:26px;padding:0 7px;border-radius:13px;display:flex;align-items:center;justify-content:center;font-family:var(--ff-head);font-size:12px;font-weight:900;color:#fff;backdrop-filter:blur(8px); }
.idx-cand-rank { position:absolute;top:10px;right:10px;width:26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:14px;background:rgba(255,255,255,.9);backdrop-filter:blur(6px); }
.idx-cand-foot { padding:10px 12px 12px;display:flex;align-items:center;justify-content:space-between; }
.idx-cand-score { display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:999px;font-size:10.5px;font-weight:800; }
.idx-cand-status { font-size:10px;color:var(--t3);font-weight:600; }

/* Toast */
.idx-toast { display:flex;align-items:center;gap:9px;padding:12px 18px;border-radius:12px;background:rgba(16,185,129,.1);border:1.5px solid rgba(16,185,129,.25);color:#6ee7b7;font-weight:600;font-size:13.5px;margin-bottom:18px;animation:fadeDown .3s ease both; }

/* ══════════════════════════════════════
   MOBILE RESPONSIVE — index.php
══════════════════════════════════════ */
/* Tablet */
@media(max-width:1024px) {
  .idx-grid { grid-template-columns:1fr; }
  .idx-stats { grid-template-columns:repeat(2,1fr); }
  .idx-hero-title { font-size:52px; }
}

/* Mobile */
@media(max-width:768px) {
  .idx-wrap { padding:12px 12px 48px; }
  .idx-hero { min-height:auto; margin-bottom:14px; }
  .idx-hero-inner { padding:22px 18px; flex-direction:column; gap:16px; }
  .idx-hero-title { font-size:42px; letter-spacing:3px; }
  .idx-hero-actions { gap:8px; }
  .idx-btn-primary, .idx-btn-ghost { font-size:13px; padding:10px 16px; }
  .idx-leader { width:100%; min-width:auto; }
  .idx-stats { grid-template-columns:repeat(2,1fr); gap:10px; margin-bottom:14px; }
  .idx-stat { padding:14px 16px; border-radius:14px; }
  .idx-stat-val { font-size:32px; }
  .idx-stat-icon { width:32px; height:32px; margin-bottom:10px; }
  .idx-countdown-inner { flex-direction:column; align-items:flex-start; gap:14px; padding:16px 18px; }
  .idx-cd-digits { align-self:stretch; justify-content:center; }
  .idx-cd-num { font-size:30px; }
  .idx-cd-block { padding:10px 12px; min-width:56px; }
  .idx-grid { grid-template-columns:1fr; gap:14px; }
  .idx-carousel-head { flex-wrap:wrap; gap:10px; }
  .idx-carousel-title { font-size:18px; }
  .idx-cand { width:160px; }
  .idx-qa-grid { grid-template-columns:1fr 1fr; }
  .idx-chart-wrap { padding:14px; }
  .idx-card-head { padding:12px 16px; flex-wrap:wrap; gap:6px; }
  .idx-stand-body { padding:10px 12px; }
}

/* Small mobile */
@media(max-width:480px) {
  .idx-wrap { padding:10px 10px 40px; }
  .idx-hero-title { font-size:34px; letter-spacing:2px; }
  .idx-hero-year { font-size:14px; letter-spacing:4px; }
  .idx-stats { grid-template-columns:repeat(2,1fr); gap:8px; }
  .idx-stat-val { font-size:28px; }
  .idx-cand { width:148px; }
  .idx-carousel-head { gap:8px; }
  /* Stack hero buttons vertically */
  .idx-hero-actions { flex-direction:column; align-items:flex-start; }
  .idx-btn-primary, .idx-btn-ghost { width:100%; justify-content:center; }
  /* Ticker text smaller */
  .idx-ticker-item { padding:0 18px; font-size:11px; }
  /* Countdown blocks smaller */
  .idx-cd-block { min-width:52px; padding:9px 10px; }
  .idx-cd-num { font-size:26px; }
  .idx-cd-unit { font-size:7px; }
}

@media print { .no-print { display:none!important; } }
/* ══════════════════════════════════════
   LIGHT MODE OVERRIDES — Green/White
══════════════════════════════════════ */
[data-theme="light"] { --t1:#0f172a; --t2:#374151; --t3:#64748b; --t4:#94a3b8; --gold:#16a34a; --gold2:#15803d; --amber:#059669; --glass:rgba(0,0,0,.02); --glass2:rgba(0,0,0,.04); --bd:rgba(0,0,0,.08); --bd2:rgba(0,0,0,.12); --bd3:rgba(0,0,0,.18); --card:#ffffff; --card2:#f8fafc; --bg3:#f1f5f9; }
[data-theme="light"] body { background: #f0fdf4; color: #0f172a; }
[data-theme="light"] body::after { display: none; }
[data-theme="light"] .idx-hero::before { background: radial-gradient(ellipse 80% 120% at 10% 50%,rgba(22,163,74,.15) 0%,transparent 55%),radial-gradient(ellipse 60% 80% at 90% 20%,rgba(5,150,105,.1) 0%,transparent 50%),linear-gradient(135deg,#064e3b 0%,#065f46 40%,#059669 100%); }
[data-theme="light"] .idx-hero::after { background-image:linear-gradient(rgba(255,255,255,.07) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.07) 1px,transparent 1px); }
[data-theme="light"] .idx-hero-title { color:#fff; }
[data-theme="light"] .idx-hero-title-gold { background:linear-gradient(90deg,#34d399,#fff);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text; }
[data-theme="light"] .idx-hero-year { color:rgba(52,211,153,.7); }
[data-theme="light"] .idx-hero-school { color:rgba(255,255,255,.6); }
[data-theme="light"] .idx-live-chip { background:rgba(52,211,153,.15);border-color:rgba(52,211,153,.4);color:#34d399; }
[data-theme="light"] .idx-live-dot { background:#34d399; }
[data-theme="light"] .idx-btn-primary { background:linear-gradient(135deg,#34d399,#16a34a);color:#fff;box-shadow:0 6px 24px rgba(22,163,74,.35); }
[data-theme="light"] .idx-btn-ghost { background:rgba(255,255,255,.15);color:rgba(255,255,255,.9);border-color:rgba(255,255,255,.3); }
[data-theme="light"] .idx-btn-ghost:hover { background:rgba(255,255,255,.25);color:#fff; }
[data-theme="light"] .idx-leader { background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.3); }
[data-theme="light"] .idx-leader-eyebrow { color:rgba(52,211,153,.85); }
[data-theme="light"] .idx-leader-name { color:#fff; }
[data-theme="light"] .idx-leader-pts { color:#34d399; }
[data-theme="light"] .idx-medal-chip { background:rgba(255,255,255,.15);border-color:rgba(255,255,255,.2);color:rgba(255,255,255,.85); }
/* ticker is always dark — no light mode override needed */
[data-theme="light"] .idx-stat { background:#fff;border-color:#e2e8f0;box-shadow:0 1px 4px rgba(0,0,0,.06); }
[data-theme="light"] .idx-stat::after { background:linear-gradient(105deg,transparent 20%,rgba(255,255,255,.7) 50%,transparent 80%); }
[data-theme="light"] .idx-stat:hover { background:#f0fdf4;border-color:#bbf7d0;box-shadow:0 16px 40px rgba(0,0,0,.1), 0 0 0 1px #16a34a33; }
[data-theme="light"] .idx-stat-val { color:#0f172a; }
[data-theme="light"] .idx-stat-lbl { color:#64748b; }
[data-theme="light"] .idx-countdown { background:#fff;border-color:#e2e8f0; }
[data-theme="light"] .idx-countdown::before { background:linear-gradient(90deg,transparent,#16a34a,transparent); }
[data-theme="light"] .idx-cd-label { color:#16a34a; }
[data-theme="light"] .idx-cd-name { color:#0f172a; }
[data-theme="light"] .idx-cd-meta { color:#64748b; }
[data-theme="light"] .idx-cd-block { background:#f8fafc;border-color:#e2e8f0; }
[data-theme="light"] .idx-cd-num { color:#0f172a; }
[data-theme="light"] .idx-cd-unit { color:#16a34a; }
[data-theme="light"] .idx-cd-sep { color:#cbd5e1; }
[data-theme="light"] .idx-card { background:#fff;border-color:#e2e8f0;box-shadow:0 1px 4px rgba(0,0,0,.06); }
[data-theme="light"] .idx-card-head { background:#f8fafc;border-color:#e2e8f0; }
[data-theme="light"] .idx-card-title { color:#0f172a; }
[data-theme="light"] .idx-card-sub { color:#94a3b8; }
[data-theme="light"] .idx-card-link { color:#16a34a; }
[data-theme="light"] .idx-card-link:hover { color:#15803d; }
[data-theme="light"] .idx-live-chip { background:#f0fdf4;border-color:#bbf7d0;color:#16a34a; }
[data-theme="light"] .idx-live-dot2 { background:#16a34a; }
[data-theme="light"] .idx-tabs { border-color:#e2e8f0; }
[data-theme="light"] .idx-tab { color:#64748b; }
[data-theme="light"] .idx-tab.active { color:#16a34a;border-bottom-color:#16a34a;background:#f0fdf4; }
[data-theme="light"] .idx-tab:hover:not(.active) { color:#374151;background:#f8fafc; }
[data-theme="light"] .idx-stand-row { background:#f8fafc;border-color:#e2e8f0; }
[data-theme="light"] .idx-stand-row:hover { background:#f0fdf4;border-color:#bbf7d0; }
[data-theme="light"] .rank-1 { background:#fef9c3;color:#92400e; }
[data-theme="light"] .rank-2 { background:#f1f5f9;color:#475569; }
[data-theme="light"] .rank-3 { background:#fff7ed;color:#9a3412; }
[data-theme="light"] .rank-n { background:#f1f5f9;color:#94a3b8; }
[data-theme="light"] .idx-stand-name { color:#0f172a; }
[data-theme="light"] .idx-prog { background:#e2e8f0; }
[data-theme="light"] .idx-medals { color:#64748b; }
[data-theme="light"] .idx-score-row { border-color:#f1f5f9; }
[data-theme="light"] .idx-score-row:hover { background:#f8fafc; }
[data-theme="light"] .idx-score-name { color:#0f172a; }
[data-theme="light"] .idx-score-event { color:#94a3b8; }
[data-theme="light"] .idx-sched-row { border-color:#f1f5f9; }
[data-theme="light"] .idx-sched-row:hover { background:#f8fafc; }
[data-theme="light"] .idx-sched-name { color:#0f172a; }
[data-theme="light"] .idx-sched-meta { color:#94a3b8; }
[data-theme="light"] .st-ongoing  { background:#dbeafe;color:#1d4ed8;border-color:#bfdbfe; }
[data-theme="light"] .st-upcoming { background:#f1f5f9;color:#475569;border-color:#e2e8f0; }
[data-theme="light"] .st-done     { background:#dcfce7;color:#15803d;border-color:#bbf7d0; }
[data-theme="light"] .st-ongoing::before { background:#1d4ed8; }
[data-theme="light"] .idx-qa-btn { background:#f8fafc;border-color:#e2e8f0; }
[data-theme="light"] .idx-qa-btn:hover { background:#f0fdf4;border-color:#bbf7d0; }
[data-theme="light"] .idx-qa-label { color:#374151; }
[data-theme="light"] .idx-carousel-title { color:#0f172a; }
[data-theme="light"] .idx-carousel-sub { color:#64748b; }
[data-theme="light"] .idx-nav-btn { background:#fff;border-color:#e2e8f0;color:#64748b; }
[data-theme="light"] .idx-nav-btn:hover { border-color:#bbf7d0;background:#f0fdf4;color:#16a34a; }
[data-theme="light"] .idx-dot { background:#cbd5e1; }
[data-theme="light"] .idx-dot.active { background:#16a34a;width:20px; }
[data-theme="light"] .idx-gender-filter { background:#f8fafc;border-color:#e2e8f0; }
[data-theme="light"] .idx-gf-btn { color:#64748b; }
[data-theme="light"] .idx-gf-btn.active { background:#16a34a;color:#fff; }
[data-theme="light"] .idx-cand { background:#fff;border-color:#e2e8f0; }
[data-theme="light"] .idx-cand-foot { background:#fff; }
[data-theme="light"] .idx-cand-status { color:#64748b; }
[data-theme="light"] .idx-cand-init { }
[data-theme="light"] .idx-cand-score { }
[data-theme="light"] .idx-toast { background:#f0fdf4;border-color:#bbf7d0;color:#15803d; }


</style>

<div class="idx-wrap">

<?php if(isset($_GET['recalc'])): ?>
<div class="idx-toast">
  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
  Points recalculated successfully!
</div>
<?php endif; ?>

<!-- HERO -->
<div class="idx-hero">
  <div class="idx-hero-inner">
    <div class="idx-hero-left">
      <div class="idx-live-chip">
        <div class="idx-live-dot"></div>
        Live Tabulation System
      </div>
      <h1 class="idx-hero-title">
        <?php
          $words = explode(' ', strtoupper(EVENT_TITLE));
          echo '<span class="idx-hero-title-gold">' . htmlspecialchars($words[0]) . '</span>';
          if(count($words) > 1) echo ' ' . htmlspecialchars(implode(' ', array_slice($words, 1)));
        ?>
      </h1>
      <div class="idx-hero-year"><?= SITE_YEAR ?></div>
      <div class="idx-hero-school"><?= htmlspecialchars(SCHOOL_NAME) ?></div>
      <div class="idx-hero-actions">
        <?php if(IS_PAGEANT_MODE): ?>
          <a href="pageant.php" class="idx-btn-primary">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
            Pageant Scoring
          </a>
          <a href="results.php" class="idx-btn-ghost">Results</a>
        <?php else: ?>
          <a href="leaderboard.php" class="idx-btn-primary">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
            Standings
          </a>
          <a href="tabulation.php" class="idx-btn-ghost">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 9h18M3 15h18M9 3v18"/></svg>
            Tabulation
          </a>
          <?php if($isAdmin): ?>
          <a href="scores.php" class="idx-btn-ghost">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
            Scores
          </a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <?php if($leader && !IS_PAGEANT_MODE): ?>
    <div class="idx-leader">
      <div class="idx-leader-trophy">🏆</div>
      <div class="idx-leader-eyebrow">Overall Leader</div>
      <?php
        $logoSize = 52;
        if(!empty($leader['logo_path']) && file_exists(UPLOAD_DIR.$leader['logo_path'])) {
            echo "<div style='display:flex;justify-content:center;margin-bottom:8px;'><img src='".UPLOAD_URL.htmlspecialchars($leader['logo_path'])."' style='width:{$logoSize}px;height:{$logoSize}px;border-radius:50%;object-fit:cover;border:2px solid rgba(245,166,35,.3);'></div>";
        } else {
            $init = strtoupper(substr($leader['team_name'],0,1));
            $col = htmlspecialchars($leader['team_color'] ?? '#f5a623');
            echo "<div style='display:flex;justify-content:center;margin-bottom:8px;'><div style='width:{$logoSize}px;height:{$logoSize}px;border-radius:50%;background:{$col}22;border:2px solid {$col}44;display:flex;align-items:center;justify-content:center;font-family:var(--ff-head);font-size:20px;font-weight:900;color:{$col};'>{$init}</div></div>";
        }
      ?>
      <div class="idx-leader-name"><?= htmlspecialchars($leader['team_name']) ?></div>
      <div class="idx-leader-pts"><?= $leader['tp'] ?> pts combined</div>
      <?php if (($leader['_sports_pts'] ?? 0) > 0 || ($leader['_socio_pts'] ?? 0) > 0): ?>
      <div style="display:flex;justify-content:center;gap:8px;margin-bottom:8px;font-size:10.5px;font-weight:700;">
        <?php if(HAS_SPORTS && ($leader['_sports_pts'] ?? 0) > 0): ?>
        <span style="background:rgba(29,78,216,.12);color:#1d4ed8;border:1px solid rgba(29,78,216,.2);border-radius:20px;padding:2px 8px;">🏃 <?= $leader['_sports_pts'] ?> Sports</span>
        <?php endif; ?>
        <?php if(HAS_SOCIO && ($leader['_socio_pts'] ?? 0) > 0): ?>
        <span style="background:rgba(6,95,70,.12);color:#065f46;border:1px solid rgba(6,95,70,.2);border-radius:20px;padding:2px 8px;">🎨 <?= $leader['_socio_pts'] ?> Socio</span>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      <div class="idx-leader-medals">
        <div class="idx-medal-chip">🥇 <?= $leader['gm'] ?></div>
        <div class="idx-medal-chip">🥈 <?= $leader['sm'] ?></div>
        <div class="idx-medal-chip">🥉 <?= $leader['bm'] ?></div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- TICKER -->
<?php if($contestants): ?>
<div class="idx-ticker no-print">
  <div class="idx-ticker-inner">
    <?php
    $allTick = array_merge($femaleContestants, $maleContestants);
    for($ti = 0; $ti < 2; $ti++): foreach($allTick as $tc):
      $isFemale = ($tc['gender'] ?? 'Female') === 'Female';
      $tNum = $isFemale
        ? (array_search($tc, $femaleContestants) + 1)
        : (array_search($tc, $maleContestants) + 1);
    ?>
    <span class="idx-ticker-item">
      <span class="idx-ticker-num" style="background:<?= $isFemale ? '#ec4899' : '#3b82f6' ?>; box-shadow:0 0 0 2px rgba(255,255,255,.2);"><?= $tNum ?></span>
      <span style="color:#ffffff;font-weight:700;"><?= htmlspecialchars($tc['full_name'] ?? '') ?></span>
      <span style="color:rgba(255,255,255,.55);font-size:10.5px;"><?= htmlspecialchars($tc['team_name'] ?? '') ?></span>
      <span class="idx-ticker-sep">◆</span>
    </span>
    <?php endforeach; endfor; ?>
  </div>
</div>
<?php endif; ?>

<!-- STAT CARDS -->
<div class="idx-stats">
  <?php
  $statDef = [
    [IS_PAGEANT_MODE ? TERM_TEAMS : 'Colleges',     $stats['teams'],    '🏫', 'rgba(245,166,35,.15)',  '#f5a623',   IS_PAGEANT_MODE?'admin/teams':'leaderboard', '--gold',   0],
    [IS_PAGEANT_MODE ? 'Pageant Events' : 'Events', $stats['events'],   '📅', 'rgba(59,130,246,.15)',  '#60a5fa',   IS_PAGEANT_MODE?'pageant':'events',          '--blue',   1],
    ['Completed',                                    $stats['done'],     '✅', 'rgba(16,185,129,.15)',  '#6ee7b7',   'results',                                   '--live',   2],
    [IS_PAGEANT_MODE ? TERM_CONTESTANT.'s' : 'Participants', $stats['athletes'], '🎽', 'rgba(139,92,246,.15)', '#c4b5fd', 'admin/registrations', '--violet', 3],
  ];
  foreach($statDef as [$lbl,$val,$icon,$ibg,$ic,$link,$accent,$delay]): ?>
  <a href="<?= $link ?>" class="idx-stat" style="--accent:<?= $ic ?>;animation-delay:<?= $delay*.06 ?>s;text-decoration:none;">
    <div class="idx-stat-icon" style="background:<?= $ibg ?>;font-size:17px;"><?= $icon ?></div>
    <div class="idx-stat-val" style="animation-delay:<?= $delay*.06+.1 ?>s;"><?= $val ?></div>
    <div class="idx-stat-lbl"><?= $lbl ?></div>
  </a>
  <?php endforeach; ?>
</div>

<!-- COUNTDOWN -->
<?php if($nextEvt): ?>
<div class="idx-countdown no-print">
  <div class="idx-countdown-inner">
    <div>
      <div class="idx-cd-label">⚡ Next Event</div>
      <div class="idx-cd-name"><?= htmlspecialchars($nextEvt['event_name']) ?></div>
      <div class="idx-cd-meta">
        <?= date('F d, Y', strtotime($nextEvt['event_date'])) ?>
        <?php if($nextEvt['event_time']): ?>&nbsp;·&nbsp;<?= date('h:i A', strtotime($nextEvt['event_time'])) ?><?php endif; ?>
        <?php if(!empty($nextEvt['venue'])): ?>&nbsp;·&nbsp;<?= htmlspecialchars($nextEvt['venue']) ?><?php endif; ?>
      </div>
    </div>
    <div class="idx-cd-digits">
      <div class="idx-cd-block">
        <div class="idx-cd-num" id="cd-d">--</div>
        <div class="idx-cd-unit">DAYS</div>
      </div>
      <div class="idx-cd-sep">:</div>
      <div class="idx-cd-block">
        <div class="idx-cd-num" id="cd-h">--</div>
        <div class="idx-cd-unit">HRS</div>
      </div>
      <div class="idx-cd-sep">:</div>
      <div class="idx-cd-block">
        <div class="idx-cd-num" id="cd-m">--</div>
        <div class="idx-cd-unit">MIN</div>
      </div>
      <div class="idx-cd-sep">:</div>
      <div class="idx-cd-block">
        <div class="idx-cd-num" id="cd-s">--</div>
        <div class="idx-cd-unit">SEC</div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- CAROUSEL -->
<?php if($contestants): ?>
<div class="idx-carousel-section no-print">
  <div class="idx-carousel-head">
    <div>
      <div class="idx-carousel-title">👑 <?= TERM_CONTESTANT ?>s</div>
      <div class="idx-carousel-sub"><?= count($contestants) ?> registered &nbsp;·&nbsp;
        <a href="pageant.php" style="color:var(--gold);font-weight:700;text-decoration:none;">View Pageant →</a>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:10px;">
      <?php if($femaleContestants && $maleContestants): ?>
      <div class="idx-gender-filter">
        <button onclick="filterGender('all')"    id="gbAll"    class="idx-gf-btn active">All</button>
        <button onclick="filterGender('Female')" id="gbFemale" class="idx-gf-btn">♀ F</button>
        <button onclick="filterGender('Male')"   id="gbMale"   class="idx-gf-btn">♂ M</button>
      </div>
      <?php endif; ?>
      <div class="idx-carousel-nav">
        <button class="idx-nav-btn" onclick="slideCarousel(-1)">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
        </button>
        <div class="idx-dots" id="carouselDots"></div>
        <button class="idx-nav-btn" onclick="slideCarousel(1)">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
        </button>
      </div>
    </div>
  </div>
  <div class="idx-carousel-wrap">
    <div class="idx-carousel-track" id="carouselTrack">
      <?php
      $fn = 0;
      foreach($femaleContestants as $c):
        $fn++;
        $col   = htmlspecialchars($c['team_color'] ?? '#ec4899');
        $init  = strtoupper(mb_substr($c['full_name']??'?',0,1));
        $photo = !empty($c['photo_path']) && file_exists(UPLOAD_DIR.$c['photo_path'])
                 ? UPLOAD_URL.htmlspecialchars($c['photo_path']) : null;
        $rank  = (int)$c['final_rank'];
        $re    = $rank===1?'🥇':($rank===2?'🥈':($rank===3?'🥉':null));
      ?>
      <div class="idx-cand" style="--c:<?= $col ?>;" data-gender="Female" onclick="window.location='pageant'">
        <div class="idx-cand-photo">
          <?php if($photo): ?><img src="<?= $photo ?>" alt="<?= htmlspecialchars($c['full_name']) ?>">
          <?php else: ?><div class="idx-cand-init" style="background:<?= $col ?>18;color:<?= $col ?>;"><?= $init ?></div><?php endif; ?>
          <div class="idx-cand-grad"></div>
          <div class="idx-cand-info">
            <div class="idx-cand-name"><?= htmlspecialchars($c['full_name']??'-') ?></div>
            <div class="idx-cand-org"><?= htmlspecialchars($c['team_name']??'') ?></div>
          </div>
          <div class="idx-cand-num" style="background:rgba(236,72,153,.88);"><?= $fn ?></div>
          <?php if($re): ?><div class="idx-cand-rank"><?= $re ?></div><?php endif; ?>
        </div>
        <div class="idx-cand-foot">
          <?php if($pageantScoringComplete && $c['final_score'] > 0): ?>
          <div class="idx-cand-score" style="background:<?= $col ?>18;color:<?= $col ?>;">⭐ <?= number_format((float)$c['final_score'],2) ?></div>
          <?php else: ?><div class="idx-cand-status">In progress</div><?php endif; ?>
          <div style="font-size:10px;font-weight:800;color:#ec4899;">♀ F</div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php
      $mn = 0;
      foreach($maleContestants as $c):
        $mn++;
        $col   = htmlspecialchars($c['team_color'] ?? '#3b82f6');
        $init  = strtoupper(mb_substr($c['full_name']??'?',0,1));
        $photo = !empty($c['photo_path']) && file_exists(UPLOAD_DIR.$c['photo_path'])
                 ? UPLOAD_URL.htmlspecialchars($c['photo_path']) : null;
        $rank  = (int)$c['final_rank'];
        $re    = $rank===1?'🥇':($rank===2?'🥈':($rank===3?'🥉':null));
      ?>
      <div class="idx-cand" style="--c:<?= $col ?>;" data-gender="Male" onclick="window.location='pageant'">
        <div class="idx-cand-photo">
          <?php if($photo): ?><img src="<?= $photo ?>" alt="<?= htmlspecialchars($c['full_name']) ?>">
          <?php else: ?><div class="idx-cand-init" style="background:<?= $col ?>18;color:<?= $col ?>;"><?= $init ?></div><?php endif; ?>
          <div class="idx-cand-grad"></div>
          <div class="idx-cand-info">
            <div class="idx-cand-name"><?= htmlspecialchars($c['full_name']??'-') ?></div>
            <div class="idx-cand-org"><?= htmlspecialchars($c['team_name']??'') ?></div>
          </div>
          <div class="idx-cand-num" style="background:rgba(59,130,246,.88);"><?= $mn ?></div>
          <?php if($re): ?><div class="idx-cand-rank"><?= $re ?></div><?php endif; ?>
        </div>
        <div class="idx-cand-foot">
          <?php if($pageantScoringComplete && $c['final_score'] > 0): ?>
          <div class="idx-cand-score" style="background:<?= $col ?>18;color:<?= $col ?>;">⭐ <?= number_format((float)$c['final_score'],2) ?></div>
          <?php else: ?><div class="idx-cand-status">In progress</div><?php endif; ?>
          <div style="font-size:10px;font-weight:800;color:#3b82f6;">♂ M</div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- MAIN GRID -->
<div class="idx-grid">
  <div style="display:flex;flex-direction:column;gap:16px;">

    <!-- Standings -->
    <div class="idx-card">
      <div class="idx-card-head">
        <div>
          <div class="idx-card-title"><?= IS_PAGEANT_MODE ? 'Pageant Schedule' : 'Live Standings' ?></div>
          <div class="idx-card-sub"><?= IS_PAGEANT_MODE ? 'Upcoming events' : 'Gold-based ranking' ?></div>
        </div>
        <div style="display:flex;align-items:center;gap:8px;">
          <?php if(!IS_PAGEANT_MODE): ?>
          <div class="idx-live-chip"><div class="idx-live-dot2"></div>Live</div>
          <?php endif; ?>
          <?php if($isAdmin && !IS_PAGEANT_MODE): ?>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="action" value="recalc">
            <button type="submit" style="display:inline-flex;align-items:center;gap:5px;padding:5px 11px;border-radius:8px;font-size:11px;font-weight:700;cursor:pointer;border:1.5px solid var(--bd2);background:var(--glass);color:var(--t2);transition:all .13s;" onmouseover="this.style.borderColor='rgba(245,166,35,.4)';this.style.color='var(--gold)'" onmouseout="this.style.borderColor='var(--bd2)';this.style.color='var(--t2)'">
              <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21.5 2v6h-6"/><path d="M2.5 12a10 10 0 0 1 18.5-6l.5 2"/><path d="M2.5 22v-6h6"/><path d="M21.5 12a10 10 0 0 1-18.5 6l-.5-2"/></svg>
              Recalc
            </button>
          </form>
          <?php endif; ?>
        </div>
      </div>

      <?php if(IS_PAGEANT_MODE): ?>
      <div style="padding:12px 16px;display:flex;flex-direction:column;gap:6px;">
        <?php if($sched): foreach($sched as $ev):
          $sc = $ev['status']==='Ongoing'?'st-ongoing':($ev['status']==='Done'?'st-done':'st-upcoming');
        ?>
        <div class="idx-sched-row" style="border:1px solid var(--bd);border-radius:12px;margin-bottom:2px;">
          <div style="min-width:0;">
            <div class="idx-sched-name"><?= htmlspecialchars($ev['event_name']) ?></div>
            <div class="idx-sched-meta"><?= $ev['event_date'] ?><?php if($ev['event_time']): ?> · <?= substr($ev['event_time'],0,5) ?><?php endif; ?><?php if(!empty($ev['venue'])): ?> · <?= htmlspecialchars($ev['venue']) ?><?php endif; ?></div>
          </div>
          <span class="idx-status <?= $sc ?>"><?= $ev['status'] ?></span>
        </div>
        <?php endforeach; else: ?>
        <p style="text-align:center;color:var(--t3);padding:24px;font-size:13px;">No pageant events scheduled.</p>
        <?php endif; ?>
      </div>

      <?php else: ?>
      <?php if(IS_INTRAMS_MODE): ?>
      <div class="idx-tabs">
        <button onclick="dbTab('sports',this)" id="dbTabSports" class="idx-tab active">🏃 Sports</button>
        <button onclick="dbTab('socio',this)"  id="dbTabSocio"  class="idx-tab">🎨 Socio &amp; Pageant</button>
      </div>
      <?php elseif(IS_SOCIO_PAGEANT_MODE): ?>
      <div class="idx-tabs">
        <button onclick="dbTab('socio',this)" id="dbTabSocio" class="idx-tab active">🎨 Socio &amp; Pageant</button>
      </div>
      <?php elseif(IS_SPORTS_PAGEANT_MODE): ?>
      <div class="idx-tabs">
        <button onclick="dbTab('sports',this)" id="dbTabSports" class="idx-tab active">🏃 Sports</button>
      </div>
      <?php endif; ?>

      <?php if(HAS_SPORTS): ?>
      <div id="dbPanelSports" class="idx-stand-body" <?= IS_SOCIO_PAGEANT_MODE ? 'style="display:none;"' : '' ?>>
        <?php foreach($teams as $i => $t):
          $mx = max(array_column($teams,'tp')); if(!$mx) $mx=1;
          $pct = round(($t['tp']/$mx)*100);
          $rcls = $i===0?'rank-1':($i===1?'rank-2':($i===2?'rank-3':'rank-n'));
          $medal = $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':$i+1));
          $col = htmlspecialchars($t['team_color'] ?? '#f5a623');
        ?>
        <div class="idx-stand-row" style="animation-delay:<?= $i*.04 ?>s;">
          <div class="idx-rank <?= $rcls ?>"><?= $medal ?></div>
          <?php
            if(!empty($t['logo_path']) && file_exists(UPLOAD_DIR.$t['logo_path'])) {
                echo "<img src='".UPLOAD_URL.htmlspecialchars($t['logo_path'])."' style='width:34px;height:34px;border-radius:50%;object-fit:cover;border:2px solid {$col}44;flex-shrink:0;'>";
            } else {
                $init = strtoupper(substr($t['team_name'],0,1));
                echo "<div style='width:34px;height:34px;border-radius:50%;background:{$col}18;border:2px solid {$col}33;display:flex;align-items:center;justify-content:center;font-family:var(--ff-head);font-size:14px;font-weight:900;color:{$col};flex-shrink:0;'>{$init}</div>";
            }
          ?>
          <div style="flex:1;min-width:0;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px;">
              <span class="idx-stand-name"><?= htmlspecialchars($t['team_name']) ?></span>
              <span class="idx-stand-pts" style="color:<?= $col ?>;"><?= $t['tp'] ?><span style="font-size:10px;color:var(--t3);margin-left:2px;">pts</span></span>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
              <div class="idx-prog"><div class="idx-prog-fill" style="width:<?= $pct ?>%;background:<?= $col ?>;"></div></div>
              <span class="idx-medals">🥇<?= $t['gm'] ?> 🥈<?= $t['sm'] ?> 🥉<?= $t['bm'] ?></span>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
        <?php if(!$teams): ?><p style="text-align:center;color:var(--t3);padding:24px;font-size:13px;">No sports scores yet.</p><?php endif; ?>
      </div>
      <?php endif; /* HAS_SPORTS */ ?>

      <?php if(HAS_SOCIO): ?>
      <div id="dbPanelSocio" style="<?= IS_INTRAMS_MODE ? 'display:none;' : '' ?>" class="idx-stand-body">
        <?php foreach($socioTeams as $i => $t):
          $mx = max(array_column($socioTeams,'tp')); if(!$mx) $mx=1;
          $pct = round(($t['tp']/$mx)*100);
          $rcls = $i===0?'rank-1':($i===1?'rank-2':($i===2?'rank-3':'rank-n'));
          $medal = $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':$i+1));
          $col = htmlspecialchars($t['team_color'] ?? '#f5a623');
        ?>
        <div class="idx-stand-row" style="animation-delay:<?= $i*.04 ?>s;">
          <div class="idx-rank <?= $rcls ?>"><?= $medal ?></div>
          <?php
            if(!empty($t['logo_path']) && file_exists(UPLOAD_DIR.$t['logo_path'])) {
                echo "<img src='".UPLOAD_URL.htmlspecialchars($t['logo_path'])."' style='width:34px;height:34px;border-radius:50%;object-fit:cover;border:2px solid {$col}44;flex-shrink:0;'>";
            } else {
                $init = strtoupper(substr($t['team_name'],0,1));
                echo "<div style='width:34px;height:34px;border-radius:50%;background:{$col}18;border:2px solid {$col}33;display:flex;align-items:center;justify-content:center;font-family:var(--ff-head);font-size:14px;font-weight:900;color:{$col};flex-shrink:0;'>{$init}</div>";
            }
          ?>
          <div style="flex:1;min-width:0;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px;">
              <span class="idx-stand-name"><?= htmlspecialchars($t['team_name']) ?></span>
              <span class="idx-stand-pts" style="color:<?= $col ?>;"><?= $t['tp'] ?><span style="font-size:10px;color:var(--t3);margin-left:2px;">pts</span></span>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
              <div class="idx-prog"><div class="idx-prog-fill" style="width:<?= $pct ?>%;background:<?= $col ?>;"></div></div>
              <span class="idx-medals">🥇<?= $t['gm'] ?> 🥈<?= $t['sm'] ?> 🥉<?= $t['bm'] ?></span>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
        <?php if(!$socioTeams): ?><p style="text-align:center;color:var(--t3);padding:24px;font-size:13px;">No socio scores yet.</p><?php endif; ?>
      </div>
      <?php endif; /* HAS_SOCIO */ ?>
      <?php endif; /* not pageant mode */ ?>

      <div style="padding:10px 20px 13px;border-top:1px solid var(--bd);">
        <?php if(IS_PAGEANT_MODE): ?>
        <a href="pageant.php" class="idx-card-link">Pageant Scoring</a>
        &nbsp;&nbsp;<a href="results.php" class="idx-card-link">Results</a>
        <?php elseif(IS_SOCIO_PAGEANT_MODE): ?>
        <a href="leaderboard.php?tab=socio" class="idx-card-link">Socio Standings</a>
        &nbsp;&nbsp;<a href="pageant.php" class="idx-card-link">Pageant</a>
        <?php elseif(IS_SPORTS_PAGEANT_MODE): ?>
        <a href="leaderboard.php?tab=sports" class="idx-card-link">Sports Standings</a>
        &nbsp;&nbsp;<a href="pageant.php" class="idx-card-link">Pageant</a>
        <?php else: ?>
        <a href="leaderboard.php?tab=sports" class="idx-card-link">Sports</a>
        &nbsp;&nbsp;<a href="leaderboard.php?tab=socio" class="idx-card-link">Socio</a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Chart -->
    <?php if(!IS_PAGEANT_MODE): ?>
    <div class="idx-card">
      <div class="idx-card-head">
        <div>
          <div class="idx-card-title">Points by <?= TERM_TEAM ?></div>
          <div class="idx-card-sub"><?= HAS_SPORTS && HAS_SOCIO ? 'Sports + Socio combined' : (HAS_SPORTS ? 'Sports points' : 'Socio points') ?></div>
        </div>
        <div style="display:flex;gap:5px;">
          <button onclick="swCh('bar')"      id="btnBar" style="padding:4px 11px;border-radius:7px;border:1.5px solid rgba(245,166,35,.4);background:rgba(245,166,35,.1);font-size:11px;font-weight:700;color:var(--gold);cursor:pointer;font-family:var(--ff-body);">Bar</button>
          <button onclick="swCh('doughnut')" id="btnPie" style="padding:4px 11px;border-radius:7px;border:1.5px solid var(--bd2);background:var(--glass);font-size:11px;font-weight:700;color:var(--t3);cursor:pointer;font-family:var(--ff-body);">Pie</button>
        </div>
      </div>
      <div class="idx-chart-wrap">
        <div style="position:relative;height:190px;"><canvas id="teamChart"></canvas></div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- RIGHT COLUMN -->
  <div style="display:flex;flex-direction:column;gap:14px;">

    <!-- Recent Scores -->
    <div class="idx-card">
      <div class="idx-card-head">
        <div><div class="idx-card-title">Recent Scores</div></div>
        <a href="results.php" class="idx-card-link" style="font-size:11px;">All →</a>
      </div>
      <?php if($recent): foreach($recent as $idx => $s):
        $m = $s['rank_place']==1?'🥇':($s['rank_place']==2?'🥈':($s['rank_place']==3?'🥉':''));
        $pc = htmlspecialchars($s['pc'] ?? '#f5a623');
      ?>
      <div class="idx-score-row" style="animation-delay:<?= $idx*.04 ?>s;">
        <?php
          if(!empty($s['pl']) && file_exists(UPLOAD_DIR.$s['pl'])) {
              echo "<img src='".UPLOAD_URL.htmlspecialchars($s['pl'])."' style='width:32px;height:32px;border-radius:50%;object-fit:cover;border:2px solid {$pc}44;flex-shrink:0;'>";
          } else {
              $sinit = strtoupper(substr($s['pn']??'?',0,1));
              echo "<div style='width:32px;height:32px;border-radius:50%;background:{$pc}18;border:2px solid {$pc}33;display:flex;align-items:center;justify-content:center;font-family:var(--ff-head);font-size:12px;font-weight:900;color:{$pc};flex-shrink:0;'>{$sinit}</div>";
          }
        ?>
        <div style="flex:1;min-width:0;">
          <div class="idx-score-name"><?= $m ?> <?= htmlspecialchars($s['pn']??'-') ?></div>
          <div class="idx-score-event"><?= htmlspecialchars($s['event_name']??'') ?></div>
        </div>
        <span class="idx-score-pts" style="color:<?= $pc ?>;"><?= $s['points_awarded'] ?></span>
      </div>
      <?php endforeach; else: ?>
      <p style="text-align:center;color:var(--t3);padding:24px;font-size:13px;">No scores yet.</p>
      <?php endif; ?>
    </div>

    <!-- Schedule -->
    <div class="idx-card">
      <div class="idx-card-head">
        <div><div class="idx-card-title">Schedule</div></div>
        <a href="<?= IS_PAGEANT_MODE ? 'pageant' : 'events' ?>" class="idx-card-link" style="font-size:11px;">All →</a>
      </div>
      <?php foreach($sched as $ev):
        $sc = $ev['status']==='Ongoing'?'st-ongoing':($ev['status']==='Done'?'st-done':'st-upcoming');
      ?>
      <div class="idx-sched-row">
        <div style="min-width:0;">
          <div class="idx-sched-name"><?= htmlspecialchars($ev['event_name']) ?></div>
          <div class="idx-sched-meta"><?= $ev['event_date'] ?><?php if($ev['event_time']): ?> · <?= substr($ev['event_time'],0,5) ?><?php endif; ?></div>
        </div>
        <span class="idx-status <?= $sc ?>"><?= $ev['status'] ?></span>
      </div>
      <?php endforeach; ?>
      <?php if(!$sched): ?><p style="text-align:center;color:var(--t3);padding:16px;font-size:12px;">All done! 🎉</p><?php endif; ?>
    </div>

    <!-- Quick Actions (admin only) -->
    <?php if($isAdmin): ?>
    <div class="idx-card">
      <div class="idx-card-head">
        <div class="idx-card-title">Quick Actions</div>
      </div>
      <div class="idx-qa-grid">
        <?php foreach(IS_PAGEANT_MODE ? [
          ['pageant','🎭','Pageant Scoring'],['results','📊','Results'],
          ['admin/registrations','📋','Register'],['admin/users','👤','Users'],
        ] : [
          ['events','📅','Events'],['scores','⚡','Scores'],
          ['admin/registrations','📋','Register'],['admin/settings','⚙️','Settings'],
        ] as [$href,$icon,$lbl]): ?>
        <a href="<?= $href ?>" class="idx-qa-btn" style="text-decoration:none;">
          <div class="idx-qa-icon"><?= $icon ?></div>
          <span class="idx-qa-label"><?= $lbl ?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div>

</div><!-- /idx-wrap -->

<script>
/* Gender filter */
var currentGender = 'all';
function filterGender(g) {
  currentGender = g;
  document.querySelectorAll('#carouselTrack .idx-cand').forEach(function(c) {
    c.style.display = (g === 'all' || c.dataset.gender === g) ? '' : 'none';
  });
  ['all','Female','Male'].forEach(function(x) {
    var el = document.getElementById('gb' + (x === 'all' ? 'All' : x));
    if(el) el.classList.toggle('active', x === g);
  });
  carouselPos = 0; initCarousel(); goCarousel(0);
}

/* Standings tab */
function dbTab(type, el) {
  var ps = document.getElementById('dbPanelSports');
  var pc = document.getElementById('dbPanelSocio');
  if (ps) ps.style.display = type === 'sports' ? 'flex' : 'none';
  if (pc) pc.style.display = type === 'socio'  ? 'flex' : 'none';
  document.querySelectorAll('.idx-tab').forEach(function(t){ t.classList.remove('active'); });
  el.classList.add('active');
}

/* Chart */
<?php if(!IS_PAGEANT_MODE): ?>
var cL = <?= json_encode(array_column($chartTeams,'team_name')) ?>;
var cD = <?= json_encode(array_map(function($t){ return (int)$t['combined_pts']; }, $chartTeams)) ?>;
var cC = <?= json_encode(array_map(function($t){ return $t['team_color'] ?: '#f5a623'; }, $chartTeams)) ?>;
var chart;
function buildChart(type) {
  var el = document.getElementById('teamChart');
  if(!el) return;
  // Don't render if no data at all
  if(!cL || cL.length === 0) return;
  if(chart) chart.destroy();
  var isBar = type === 'bar';
  var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
  var axisColor = isDark ? '#4a5568' : '#94a3b8';
  var gridColor = isDark ? 'rgba(255,255,255,.04)' : 'rgba(0,0,0,.05)';
  document.getElementById('btnBar').style.cssText = isBar
    ? 'padding:4px 11px;border-radius:7px;border:1.5px solid rgba(245,166,35,.4);background:rgba(245,166,35,.1);font-size:11px;font-weight:700;color:var(--gold);cursor:pointer;'
    : 'padding:4px 11px;border-radius:7px;border:1.5px solid var(--bd2);background:var(--glass);font-size:11px;font-weight:700;color:var(--t3);cursor:pointer;';
  document.getElementById('btnPie').style.cssText = !isBar
    ? 'padding:4px 11px;border-radius:7px;border:1.5px solid rgba(245,166,35,.4);background:rgba(245,166,35,.1);font-size:11px;font-weight:700;color:var(--gold);cursor:pointer;'
    : 'padding:4px 11px;border-radius:7px;border:1.5px solid var(--bd2);background:var(--glass);font-size:11px;font-weight:700;color:var(--t3);cursor:pointer;';
  chart = new Chart(el, {
    type: type,
    data: { labels: cL, datasets: [{
      data: cD, backgroundColor: cC,
      borderRadius: isBar ? 8 : 0, borderWidth: isBar ? 0 : 2,
      borderColor: isDark ? '#080b12' : '#fff',
      label: 'Points', barThickness: 24,
    }]},
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: {
        legend: { display: !isBar, position: 'bottom', labels: { font:{size:11}, boxWidth:12, padding:10, color: axisColor }},
        tooltip: { callbacks: { label: function(ctx){ return ' ' + (ctx.parsed.y !== undefined ? ctx.parsed.y : ctx.parsed) + ' pts'; }}}
      },
      scales: isBar ? {
        x: { ticks:{color:axisColor,font:{size:11}}, grid:{color:gridColor}, border:{color:isDark?'rgba(255,255,255,.08)':'rgba(0,0,0,.08)'} },
        y: { ticks:{color:axisColor,font:{size:11}}, grid:{color:gridColor}, border:{color:isDark?'rgba(255,255,255,.08)':'rgba(0,0,0,.08)'} },
      } : {}
    }
  });
}
function swCh(t) { buildChart(t); }
buildChart('bar');

/* Rebuild chart on theme change */
var _origToggle = window.toggleTheme;
window.toggleTheme = function() {
  if(_origToggle) _origToggle();
  setTimeout(function(){ if(chart) buildChart(chart.config.type); }, 280);
};
<?php endif; ?>

/* Carousel */
var carouselPos = 0, carouselItems = 0, carouselVisible = 0, autoTimer;
function initCarousel() {
  var track = document.getElementById('carouselTrack');
  var dotsEl = document.getElementById('carouselDots');
  if(!track) return;
  var cards = Array.prototype.filter.call(track.querySelectorAll('.idx-cand'), function(c){ return c.style.display !== 'none'; });
  if(!cards.length) return;
  carouselItems = cards.length;
  var tw = track.parentElement.offsetWidth;
  var cw = cards[0].offsetWidth + 14;
  carouselVisible = Math.max(1, Math.floor(tw / cw));
  var pages = Math.ceil(carouselItems / carouselVisible);
  if(dotsEl) {
    dotsEl.innerHTML = '';
    for(var i = 0; i < pages; i++) {
      (function(idx) {
        var d = document.createElement('div');
        d.className = 'idx-dot' + (idx === 0 ? ' active' : '');
        d.onclick = function(){ goCarousel(idx); };
        dotsEl.appendChild(d);
      })(i);
    }
  }
  goCarousel(0);
  clearInterval(autoTimer);
  autoTimer = setInterval(function(){
    var pages = Math.ceil(carouselItems / carouselVisible);
    goCarousel(carouselPos >= pages - 1 ? 0 : carouselPos + 1);
  }, 4200);
}
function goCarousel(page) {
  var track = document.getElementById('carouselTrack');
  if(!track) return;
  var cards = Array.prototype.filter.call(track.querySelectorAll('.idx-cand'), function(c){ return c.style.display !== 'none'; });
  if(!cards.length) return;
  var pages = Math.ceil(carouselItems / carouselVisible);
  carouselPos = Math.max(0, Math.min(page, pages - 1));
  var offset = 0;
  for(var i = 0; i < carouselPos * carouselVisible && i < cards.length; i++) {
    offset += cards[i].offsetWidth + 14;
  }
  track.style.transform = 'translateX(-' + offset + 'px)';
  document.querySelectorAll('.idx-dot').forEach(function(d,i){ d.classList.toggle('active', i === carouselPos); });
  var start = carouselPos * carouselVisible;
  cards.forEach(function(card, i) {
    card.style.animation = 'none'; void card.offsetHeight;
    if(i >= start && i < start + carouselVisible) {
      card.style.animation = 'cardSlideIn .5s cubic-bezier(.16,1,.3,1) ' + ((i-start)*.07) + 's both';
    }
  });
}
function slideCarousel(dir) {
  var pages = Math.ceil(carouselItems / carouselVisible);
  var np = carouselPos + dir;
  if(np < 0) np = pages - 1;
  if(np >= pages) np = 0;
  goCarousel(np);
}
var track = document.getElementById('carouselTrack');
if(track) {
  track.addEventListener('mouseenter', function(){ clearInterval(autoTimer); });
  track.addEventListener('mouseleave', function(){
    autoTimer = setInterval(function(){
      var pages = Math.ceil(carouselItems / carouselVisible);
      goCarousel(carouselPos >= pages - 1 ? 0 : carouselPos + 1);
    }, 4200);
  });
}

/* Countdown */
function startCD(ds) {
  function tick() {
    var diff = new Date(ds) - new Date();
    if(diff <= 0){
      clearInterval(iv);
      var de=document.getElementById('cd-d'),he=document.getElementById('cd-h'),me=document.getElementById('cd-m'),se=document.getElementById('cd-s');
      if(de) de.textContent='00'; if(he) he.textContent='00';
      if(me) me.textContent='00'; if(se) se.textContent='00';
      return;
    }
    var d=Math.floor(diff/86400000);
    var h=Math.floor((diff%86400000)/3600000);
    var m=Math.floor((diff%3600000)/60000);
    var s=Math.floor((diff%60000)/1000);
    var de=document.getElementById('cd-d'),he=document.getElementById('cd-h'),me=document.getElementById('cd-m'),se=document.getElementById('cd-s');
    if(de) de.textContent = String(d).padStart(2,'0');
    if(he) he.textContent = String(h).padStart(2,'0');
    if(me) me.textContent = String(m).padStart(2,'0');
    if(se) se.textContent = String(s).padStart(2,'0');
  }
  tick(); var iv = setInterval(tick, 1000);
}
<?php if($nextEvt && !empty($nextEvt['event_date']) && !empty($nextEvt['event_time'])): ?>
startCD('<?= htmlspecialchars($nextEvt['event_date']) ?>T<?= htmlspecialchars($nextEvt['event_time']) ?>');
<?php endif; ?>

window.addEventListener('load', initCarousel);
window.addEventListener('resize', function(){ initCarousel(); });
/* Smart auto-refresh: reload when admin reveals results (reveal_hash changes) */
(function() {
  <?php
  $idxRevealHash = md5(json_encode(array_column(
      db()->all("SELECT event_id, COALESCE(reveal_locked,0) rl FROM events ORDER BY event_id"),
      'rl', 'event_id'
  )));
  ?>
  let lastHash = <?= json_encode($idxRevealHash) ?>;
  setInterval(function() {
    if (document.hidden) return;
    fetch('api/tabulation_status.php?t=' + Date.now())
      .then(function(r){ return r.json(); })
      .then(function(d) {
        if (!d.ok) return;
        if (d.reveal_hash && d.reveal_hash !== lastHash) {
          lastHash = d.reveal_hash;
          location.reload();
        }
      })
      .catch(function(){});
  }, 8000);
})();
document.addEventListener('keydown', function(e) {
  if(document.querySelector('.idx-carousel-wrap')) {
    if(e.key === 'ArrowLeft')  slideCarousel(-1);
    if(e.key === 'ArrowRight') slideCarousel(1);
  }
});
</script>

<?php require_once 'includes/footer.php'; ?>
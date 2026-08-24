<?php
require_once 'includes/auth.php'; 
startSession();

if (IS_PAGEANT_MODE) {
    header('Location: ' . BASE_URL . '/pageant'); exit;
}

// Maintenance check for leaderboard cache
$zeroCheck  = db()->one("SELECT SUM(lc.total_points) tot FROM leaderboard_cache lc");
$scoreCheck = db()->one("SELECT COUNT(*) c FROM scores WHERE points_awarded > 0");
if (($zeroCheck['tot'] ?? 0) == 0 && ($scoreCheck['c'] ?? 0) > 0) {
    updateLeaderboard();
}

$defaultTab = HAS_SPORTS ? 'sports' : 'socio';
$activeTab  = $_GET['tab'] ?? $defaultTab;
if ($activeTab === 'sports' && !HAS_SPORTS) { $activeTab = 'socio'; }
if ($activeTab === 'socio'  && !HAS_SOCIO)  { $activeTab = 'sports'; }

if ($activeTab === 'socio') {
    $teams      = getTeamStandings('socio');
    $titleLabel = "Socio-Cultural";
    $subLabel   = "Socio-Cultural · Pageant";
} else {
    $activeTab  = 'sports';
    $teams      = getTeamStandings('sports');
    $titleLabel = "Sports Standing";
    $subLabel   = "Sports Events";
}

$isSports = ($activeTab === 'sports');

require_once 'includes/header.php';
?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Rajdhani:wght@400;500;600;700&family=Roboto+Mono:wght@400;700&family=Montserrat:wght@700;900&display=swap');
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

/* ── Light Mode ── */
:root, [data-theme="light"] {
  --lb-gold:       #d97706;  --lb-silver:  #64748b;  --lb-bronze: #b45309;
  --lb-accent:     #16a34a;  --lb-accent2: #059669;
  --lb-bg:         #f0fdf4;  --lb-bg2:     #ffffff;
  --lb-border:     #e2e8f0;  --lb-border-hi:#cbd5e1;
  --lb-text:       #0f172a;  --lb-text-dim:#64748b;
  --lb-card:       #ffffff;  --lb-card2:   #f8fafc;
  --lb-ff-head:    'Bebas Neue', sans-serif;
  --lb-ff-display: 'Montserrat', sans-serif;
  --lb-ff-body:    'Rajdhani', 'DM Sans', sans-serif;
  --lb-ff-mono:    'Roboto Mono', monospace;
}
/* ── Dark Mode ── */
[data-theme="dark"] {
  --lb-gold:       #FFD700;  --lb-silver:  #C0C8D8;  --lb-bronze: #CD7F32;
  --lb-accent:     #00FF87;  --lb-accent2: #00D4FF;
  --lb-bg:         #060B14;  --lb-bg2:     #0D1525;
  --lb-border:     rgba(255,255,255,.07);  --lb-border-hi:rgba(255,255,255,.15);
  --lb-text:       #F0F4FF;  --lb-text-dim:#8898AA;
  --lb-card:       #0D1525;  --lb-card2:   #111827;
  --lb-ff-head:    'Bebas Neue', sans-serif;
  --lb-ff-display: 'Montserrat', sans-serif;
  --lb-ff-body:    'Rajdhani', 'DM Sans', sans-serif;
  --lb-ff-mono:    'Roboto Mono', monospace;
}

[data-theme="dark"] body::before {
  content:''; position:fixed; inset:0; pointer-events:none; z-index:0;
  background: radial-gradient(ellipse 70% 50% at 15% 0%,rgba(0,255,135,.06) 0%,transparent 60%),
              radial-gradient(ellipse 50% 40% at 85% 100%,rgba(0,212,255,.05) 0%,transparent 60%);
}
[data-theme="dark"] body::after {
  content:''; position:fixed; inset:0; pointer-events:none; z-index:1000;
  background: repeating-linear-gradient(0deg,transparent,transparent 2px,rgba(0,0,0,.03) 2px,rgba(0,0,0,.03) 4px);
}

/* ── Animations ── */
@keyframes slideDown     { from{opacity:0;transform:translateY(-20px)} to{opacity:1;transform:none} }
@keyframes riseUp        { from{opacity:0;transform:translateY(30px) scale(.98)} to{opacity:1;transform:none} }
@keyframes rowSlide      { from{opacity:0;transform:translateX(-10px)} to{opacity:1;transform:none} }
@keyframes livePulse     { 0%,100%{box-shadow:0 0 0 0 rgba(16,185,129,.6)} 60%{box-shadow:0 0 0 7px rgba(16,185,129,0)} }
@keyframes floatBob      { 0%,100%{transform:translateY(0)} 50%{transform:translateY(-6px)} }
@keyframes spinRing      { from{transform:rotate(0deg)} to{transform:rotate(360deg)} }
@keyframes logoFloat     { 0%,100%{transform:translateY(0) scale(1)} 50%{transform:translateY(-5px) scale(1.04)} }
@keyframes shimmerText   { 0%{background-position:200% center} 100%{background-position:-200% center} }
@keyframes snakeSweepAnim{
  0%{left:100%;width:0%;opacity:0} 8%{opacity:1} 45%{left:10%;width:70%;opacity:1} 92%{opacity:1} 100%{left:-70%;width:70%;opacity:0}
}

/* ── Wrapper ── */
.lb-wrap {
  position:relative; z-index:1; max-width:1400px; margin:0 auto;
  padding:24px 20px 48px; color:var(--lb-text); font-family:var(--lb-ff-body);
}

/* ══ HEADER ══ */
.lb-head {
  display:flex; align-items:center; justify-content:space-between;
  margin-bottom:28px; flex-wrap:wrap; gap:16px;
  animation:slideDown .7s cubic-bezier(.16,1,.3,1) both;
}
.lb-brand { display:flex; align-items:center; gap:20px; }

/* Logo box */
.lb-logo-wrap {
  width:80px; height:80px; border-radius:20px;
  display:flex; align-items:center; justify-content:center;
  flex-shrink:0; position:relative; overflow:hidden;
}
[data-theme="light"] .lb-logo-wrap {
  background:linear-gradient(135deg,#16a34a,#059669);
  box-shadow:0 6px 24px rgba(22,163,74,.35),0 2px 8px rgba(0,0,0,.12);
}
[data-theme="dark"] .lb-logo-wrap {
  background:linear-gradient(135deg,#00c96a,#00a8cc);
  box-shadow:0 0 40px rgba(0,255,135,.35),0 0 80px rgba(0,212,255,.15);
}
/* Image logo */
.lb-logo-wrap img {
  width:100%; height:100%; object-fit:cover; border-radius:18px; display:block;
  animation:logoFloat 4s ease-in-out infinite;
}
/* Emoji fallback */
.lb-logo-emoji {
  font-size:38px; line-height:1;
  animation:logoFloat 4s ease-in-out infinite;
  filter:drop-shadow(0 2px 8px rgba(0,0,0,.3));
}
/* Shine overlay on logo */
.lb-logo-wrap::after {
  content:''; position:absolute; inset:0; border-radius:20px; pointer-events:none;
  background:linear-gradient(135deg,rgba(255,255,255,.28) 0%,transparent 55%);
}

/* Title group */
.lb-title-group { display:flex; flex-direction:column; gap:0; }

.lb-eyebrow {
  font-family:var(--lb-ff-mono); font-size:10px;
  letter-spacing:3px; text-transform:uppercase; margin-bottom:3px;
}
[data-theme="light"] .lb-eyebrow { color:#16a34a; }
[data-theme="dark"]  .lb-eyebrow { color:#00FF87; }

/* ── Main event title — pulls from EVENT_TITLE, styled ── */
.lb-event-title {
  font-family:'Montserrat', sans-serif;
  font-weight:900; font-size:44px;
  line-height:1; letter-spacing:-1px;
  text-transform:uppercase;
}
[data-theme="light"] .lb-event-title {
  color:#0f172a;
  text-shadow:0 2px 0 rgba(0,0,0,.08), 0 4px 20px rgba(22,163,74,.08);
}
/* Last word of EVENT_TITLE gets green accent in light mode */
[data-theme="light"] .lb-event-title .title-accent { color:#16a34a; }

/* Full shimmer gradient in dark mode */
[data-theme="dark"] .lb-event-title {
  background:linear-gradient(90deg,#ffffff 0%,#00FF87 30%,#00D4FF 55%,#ffffff 75%,#00FF87 100%);
  background-size:200% auto;
  -webkit-background-clip:text;
  -webkit-text-fill-color:transparent;
  background-clip:text;
  animation:shimmerText 4s linear infinite;
}

/* STANDINGS sub-label */
.lb-standings-sub {
  font-family:var(--lb-ff-mono); font-size:11px;
  letter-spacing:6px; text-transform:uppercase; font-weight:700;
  margin-top:6px;
  display:flex; align-items:center; gap:8px;
}
.lb-standings-sub::before {
  content:''; display:inline-block; width:22px; height:2px; border-radius:2px;
}
[data-theme="light"] .lb-standings-sub { color:#94a3b8; }
[data-theme="light"] .lb-standings-sub::before { background:#16a34a; }
[data-theme="dark"]  .lb-standings-sub { color:var(--lb-text-dim); }
[data-theme="dark"]  .lb-standings-sub::before { background:#00FF87; }

.lb-head-right { display:flex; flex-direction:column; align-items:flex-end; gap:10px; }
.live-chip {
  display:inline-flex; align-items:center; gap:8px; padding:6px 16px;
  border-radius:999px; font-family:var(--lb-ff-mono); font-size:11px;
  font-weight:700; letter-spacing:2px; text-transform:uppercase;
}
[data-theme="light"] .live-chip { background:#f0fdf4; border:1.5px solid #bbf7d0; color:#16a34a; }
[data-theme="dark"]  .live-chip { background:rgba(0,255,135,.1); border:1.5px solid rgba(0,255,135,.3); color:#00FF87; }
.live-dot { width:8px; height:8px; border-radius:50%; background:#10b981; animation:livePulse 1.8s ease-in-out infinite; }
.lb-timestamp { font-family:var(--lb-ff-mono); font-size:11px; color:var(--lb-text-dim); letter-spacing:1px; }

.admin-bar { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
.adm-btn {
  display:inline-flex; align-items:center; gap:6px; padding:7px 14px;
  border-radius:9px; cursor:pointer; font-family:var(--lb-ff-body);
  font-size:13px; font-weight:600; text-decoration:none; transition:all .15s;
}
[data-theme="light"] .adm-btn { background:#f8fafc; border:1px solid #e2e8f0; color:#64748b; }
[data-theme="light"] .adm-btn:hover { background:#f1f5f9; color:#0f172a; }
[data-theme="dark"]  .adm-btn { background:rgba(255,255,255,.05); border:1px solid rgba(255,255,255,.15); color:var(--lb-text-dim); }
[data-theme="dark"]  .adm-btn:hover { background:rgba(255,255,255,.1); color:var(--lb-text); }

/* ══ TAB BAR ══ */
.tab-bar {
  display:flex; gap:4px; margin-bottom:24px; border-radius:14px; padding:5px;
  animation:slideDown .7s cubic-bezier(.16,1,.3,1) .05s both;
  width:fit-content; max-width:100%; overflow-x:auto;
}
[data-theme="light"] .tab-bar { background:#fff; border:1px solid #e2e8f0; box-shadow:0 1px 4px rgba(0,0,0,.06); }
[data-theme="dark"]  .tab-bar { background:var(--lb-bg2); border:1px solid var(--lb-border); }
.tab-btn {
  display:inline-flex; align-items:center; gap:10px; padding:10px 20px;
  border-radius:10px; font-family:var(--lb-ff-body); font-size:15px; font-weight:700;
  text-decoration:none; border:none; cursor:pointer;
  transition:all .22s ease; background:transparent; white-space:nowrap;
}
[data-theme="light"] .tab-btn { color:#64748b; }
[data-theme="dark"]  .tab-btn { color:var(--lb-text-dim); }
.tab-btn .tab-icon { font-size:20px; }
[data-theme="light"] .tab-btn.active { background:#f0fdf4; border:1px solid #bbf7d0; color:#16a34a; }
[data-theme="dark"]  .tab-btn.active { background:linear-gradient(135deg,rgba(0,255,135,.15),rgba(0,212,255,.1)); border:1px solid rgba(0,255,135,.3); color:#F0F4FF; box-shadow:0 0 20px rgba(0,255,135,.1); }
[data-theme="light"] .tab-btn:not(.active):hover { color:#0f172a; background:#f8fafc; }
[data-theme="dark"]  .tab-btn:not(.active):hover { color:var(--lb-text); background:rgba(255,255,255,.04); }
.tab-sub { font-size:11px; opacity:.65; font-weight:500; display:block; margin-top:-2px; }

/* ══ PODIUM ══ */
.podium-section { margin-bottom:24px; animation:riseUp .8s cubic-bezier(.16,1,.3,1) .1s both; }
.podium-section-header { text-align:center; margin-bottom:20px; }

/* Big section title above podium — dynamic $titleLabel */
.podium-section-title {
  font-family:'Bebas Neue', sans-serif;
  font-size:50px; letter-spacing:7px;
  text-transform:uppercase; line-height:1; display:block;
}
[data-theme="light"] .podium-section-title {
  color:#0f172a;
  text-shadow:0 2px 0 rgba(0,0,0,.06), 0 6px 20px rgba(22,163,74,.1);
}
[data-theme="dark"] .podium-section-title {
  background:linear-gradient(90deg,#ffffff 0%,#C0C8D8 100%);
  -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text;
}

.podium-section-divider {
  display:flex; align-items:center; justify-content:center; gap:12px; margin-top:7px;
}
.podium-section-divider span { font-family:var(--lb-ff-mono); font-size:10px; letter-spacing:3px; text-transform:uppercase; }
.podium-section-divider::before,
.podium-section-divider::after { content:''; flex:1; max-width:80px; height:1px; }
[data-theme="light"] .podium-section-divider span { color:#16a34a; }
[data-theme="light"] .podium-section-divider::before,
[data-theme="light"] .podium-section-divider::after { background:#bbf7d0; }
[data-theme="dark"]  .podium-section-divider span { color:#00FF87; }
[data-theme="dark"]  .podium-section-divider::before,
[data-theme="dark"]  .podium-section-divider::after { background:rgba(0,255,135,.25); }

.podium-stage { display:flex; justify-content:center; align-items:flex-end; gap:0; overflow-x:auto; padding:0 4px 4px; }
.pod-col { display:flex; flex-direction:column; align-items:center; }
.pod-top { display:flex; flex-direction:column; align-items:center; gap:8px; padding-bottom:12px; }
.pod-crown { font-size:32px; line-height:1; animation:floatBob 3s ease-in-out infinite; }
.pod-col:nth-child(2) .pod-crown { font-size:26px; animation-delay:.5s; }
.pod-col:nth-child(3) .pod-crown { font-size:22px; animation-delay:1s; }
[data-theme="dark"] .pod-crown { filter:drop-shadow(0 0 12px rgba(255,215,0,.6)); }
.pod-logo { border-radius:50%; overflow:hidden; display:flex; align-items:center; justify-content:center; position:relative; transition:transform .3s; }
.pod-logo::after { content:''; position:absolute; inset:-3px; border-radius:50%; background:conic-gradient(var(--lb-gold) 0deg,transparent 120deg,var(--lb-gold) 240deg,transparent 360deg); z-index:-1; animation:spinRing 8s linear infinite; }
.pod-col:nth-child(2) .pod-logo::after { background:conic-gradient(var(--lb-silver) 0deg,transparent 120deg,var(--lb-silver) 240deg,transparent 360deg); }
.pod-col:nth-child(3) .pod-logo::after { background:conic-gradient(var(--lb-bronze) 0deg,transparent 120deg,var(--lb-bronze) 240deg,transparent 360deg); }
.pod-logo:hover { transform:scale(1.06); }
.pod-name { font-family:var(--lb-ff-head); font-size:17px; letter-spacing:1px; color:var(--lb-text); text-align:center; max-width:130px; line-height:1.1; }
.pod-pts  { font-family:var(--lb-ff-mono); font-size:13px; font-weight:700; letter-spacing:1px; }
.pod-medals { display:flex; gap:5px; align-items:center; flex-wrap:wrap; justify-content:center; }
.pod-medal-tag { font-family:var(--lb-ff-mono); font-size:10px; font-weight:700; padding:2px 8px; border-radius:6px; }
[data-theme="light"] .pod-medal-tag { background:#f8fafc; border:1px solid #e2e8f0; color:#374151; }
[data-theme="dark"]  .pod-medal-tag { background:rgba(255,255,255,.07); border:1px solid rgba(255,255,255,.1); color:#ccc; }
.pod-block { border-radius:12px 12px 0 0; position:relative; overflow:hidden; display:flex; align-items:flex-start; justify-content:center; padding-top:12px; }
.pod-block::before { content:''; position:absolute; inset:0; background:linear-gradient(180deg,rgba(255,255,255,.08) 0%,transparent 40%); }
.pod-block-num { font-family:var(--lb-ff-head); font-size:34px; letter-spacing:3px; opacity:.2; position:relative; z-index:1; color:var(--lb-text); }

[data-theme="light"] .pod-col:nth-child(1) .pod-block { width:150px; height:120px; background:linear-gradient(160deg,#dbeafe,#bfdbfe); border:1px solid #93c5fd; }
[data-theme="light"] .pod-col:nth-child(2) .pod-block { width:170px; height:168px; background:linear-gradient(160deg,#fef9c3,#fde68a); border:1px solid #fcd34d; box-shadow:0 4px 20px rgba(217,119,6,.15); }
[data-theme="light"] .pod-col:nth-child(3) .pod-block { width:130px; height:90px;  background:linear-gradient(160deg,#fff7ed,#fed7aa); border:1px solid #fdba74; }
[data-theme="dark"]  .pod-col:nth-child(1) .pod-block { width:150px; height:120px; background:linear-gradient(160deg,#1A2840,#0D1A2E); border:1px solid rgba(0,212,255,.2); }
[data-theme="dark"]  .pod-col:nth-child(2) .pod-block { width:170px; height:168px; background:linear-gradient(160deg,#2A1F10,#1A1208); border:1px solid rgba(255,215,0,.25); box-shadow:0 0 30px rgba(255,215,0,.1); }
[data-theme="dark"]  .pod-col:nth-child(3) .pod-block { width:130px; height:90px;  background:linear-gradient(160deg,#1A1510,#110E08); border:1px solid rgba(205,127,50,.2); }

/* ══ STANDINGS CARD ══ */
.standings-card { border-radius:18px; overflow:hidden; animation:riseUp .8s cubic-bezier(.16,1,.3,1) .2s both; }
[data-theme="light"] .standings-card { background:#ffffff; border:1px solid #e2e8f0; box-shadow:0 1px 4px rgba(0,0,0,.06); }
[data-theme="dark"]  .standings-card { background:var(--lb-bg2); border:1px solid var(--lb-border); }
.standings-head { display:flex; align-items:center; justify-content:space-between; padding:16px 22px; border-bottom:1px solid var(--lb-border); flex-wrap:wrap; gap:8px; }
[data-theme="light"] .standings-head { background:#f8fafc; }
[data-theme="dark"]  .standings-head { background:linear-gradient(90deg,rgba(0,255,135,.04),transparent); }
.standings-head-title { font-family:var(--lb-ff-head); font-size:20px; letter-spacing:3px; color:var(--lb-text); }
.standings-count { font-family:var(--lb-ff-mono); font-size:12px; color:var(--lb-text-dim); letter-spacing:1px; }
[data-theme="light"] .standings-count span { color:#16a34a; }
[data-theme="dark"]  .standings-count span { color:#00FF87; }

/* Desktop table */
.tbl-cols { display:grid; grid-template-columns:64px 1fr 72px 72px 72px 120px; padding:9px 22px; border-bottom:1px solid var(--lb-border); }
[data-theme="light"] .tbl-cols { background:#f8fafc; }
[data-theme="dark"]  .tbl-cols { background:rgba(255,255,255,.02); }
.col-label { font-family:var(--lb-ff-mono); font-size:9px; font-weight:700; letter-spacing:2px; text-transform:uppercase; color:var(--lb-text-dim); }
[data-theme="light"] .col-label.pts-col { color:#16a34a; }
[data-theme="dark"]  .col-label.pts-col { color:#00FF87; }
.col-label.center { text-align:center; } .col-label.right { text-align:right; }

.tbl-row { display:grid; grid-template-columns:64px 1fr 72px 72px 72px 120px; align-items:center; padding:0 22px; border-bottom:1px solid var(--lb-border); position:relative; overflow:hidden; transition:background .15s; min-height:70px; }
.tbl-row-animate { animation:rowSlide .5s cubic-bezier(.16,1,.3,1) both; }
.tbl-row::before { content:''; position:absolute; left:0; top:0; bottom:0; width:3px; background:transparent; transition:background .15s; }
[data-theme="light"] .tbl-row:hover { background:#f0fdf4; } [data-theme="light"] .tbl-row:hover::before { background:#16a34a; }
[data-theme="dark"]  .tbl-row:hover { background:rgba(255,255,255,.025); } [data-theme="dark"] .tbl-row:hover::before { background:#00FF87; }
[data-theme="light"] .tbl-row.rank-1 { background:#fefce8; } [data-theme="light"] .tbl-row.rank-1::before { background:#d97706; }
[data-theme="light"] .tbl-row.rank-2 { background:#f8fafc; } [data-theme="light"] .tbl-row.rank-2::before { background:#64748b; }
[data-theme="light"] .tbl-row.rank-3 { background:#fff7ed; } [data-theme="light"] .tbl-row.rank-3::before { background:#b45309; }
[data-theme="dark"]  .tbl-row.rank-1 { background:rgba(255,215,0,.04); }  [data-theme="dark"] .tbl-row.rank-1::before { background:var(--lb-gold); }
[data-theme="dark"]  .tbl-row.rank-2 { background:rgba(192,200,216,.03); }[data-theme="dark"] .tbl-row.rank-2::before { background:var(--lb-silver); }
[data-theme="dark"]  .tbl-row.rank-3 { background:rgba(205,127,50,.03); } [data-theme="dark"] .tbl-row.rank-3::before { background:var(--lb-bronze); }
.tbl-row:last-child { border-bottom:none; }

.rank-badge { width:36px; height:36px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-family:var(--lb-ff-head); font-size:18px; margin:0 auto; }
[data-theme="light"] .rank-badge.r1 { background:#fef9c3; color:#d97706; border:1px solid #fde68a; }
[data-theme="light"] .rank-badge.r2 { background:#f1f5f9; color:#64748b; border:1px solid #cbd5e1; }
[data-theme="light"] .rank-badge.r3 { background:#fff7ed; color:#b45309; border:1px solid #fed7aa; }
[data-theme="light"] .rank-badge.rn { background:#f8fafc; color:#94a3b8; border:1px solid #e2e8f0; font-size:14px; }
[data-theme="dark"]  .rank-badge.r1 { background:rgba(255,215,0,.15);   color:#FFD700; border:1px solid rgba(255,215,0,.3);   box-shadow:0 0 12px rgba(255,215,0,.15); }
[data-theme="dark"]  .rank-badge.r2 { background:rgba(192,200,216,.12); color:#C0C8D8; border:1px solid rgba(192,200,216,.25); }
[data-theme="dark"]  .rank-badge.r3 { background:rgba(205,127,50,.12);  color:#CD7F32; border:1px solid rgba(205,127,50,.25); }
[data-theme="dark"]  .rank-badge.rn { background:rgba(255,255,255,.05); color:var(--lb-text-dim); border:1px solid rgba(255,255,255,.08); font-size:15px; }

.team-col { display:flex; align-items:center; gap:14px; }
.team-logo-circle { border-radius:50%; overflow:hidden; flex-shrink:0; display:flex; align-items:center; justify-content:center; transition:transform .2s; }
.tbl-row:hover .team-logo-circle { transform:scale(1.05); }
.tm-name  { font-family:var(--lb-ff-head); font-size:18px; letter-spacing:.8px; color:var(--lb-text); line-height:1.2; }
.tm-coach { font-size:11px; color:var(--lb-text-dim); margin-top:2px; font-weight:500; }

.medal-cell { display:flex; align-items:center; justify-content:center; }
.medal-num  { font-family:var(--lb-ff-head); font-size:24px; letter-spacing:1px; line-height:1; text-align:center; }
[data-theme="light"] .medal-num.gold   { color:#d97706; }
[data-theme="light"] .medal-num.silver { color:#64748b; }
[data-theme="light"] .medal-num.bronze { color:#b45309; }
[data-theme="dark"]  .medal-num.gold   { color:#FFD700; }
[data-theme="dark"]  .medal-num.silver { color:#C0C8D8; }
[data-theme="dark"]  .medal-num.bronze { color:#CD7F32; }

.pts-cell  { display:flex; flex-direction:column; align-items:flex-end; justify-content:center; }
.pts-num   { font-family:var(--lb-ff-head); font-size:30px; letter-spacing:1px; line-height:1; }

/* ══ MOBILE CARDS ══ */
.lb-mobile-cards { display:none; flex-direction:column; gap:10px; padding:14px; }
.lb-mc-item { display:flex; align-items:center; gap:12px; padding:14px 16px; border-radius:14px; border:1.5px solid var(--lb-border); position:relative; overflow:hidden; animation:rowSlide .4s ease both; }
[data-theme="light"] .lb-mc-item { background:#ffffff; }
[data-theme="dark"]  .lb-mc-item { background:rgba(255,255,255,.03); }
.lb-mc-item::before { content:''; position:absolute; left:0; top:0; bottom:0; width:3px; border-radius:3px 0 0 3px; background:var(--lb-text-dim); }
.lb-mc-item.mc-1::before { background:#d97706; } [data-theme="dark"] .lb-mc-item.mc-1::before { background:#FFD700; }
.lb-mc-item.mc-2::before { background:#64748b; } [data-theme="dark"] .lb-mc-item.mc-2::before { background:#C0C8D8; }
.lb-mc-item.mc-3::before { background:#b45309; } [data-theme="dark"] .lb-mc-item.mc-3::before { background:#CD7F32; }
.lb-mc-rank { font-family:var(--lb-ff-head); font-size:22px; line-height:1; min-width:32px; text-align:center; flex-shrink:0; }
.lb-mc-logo { width:44px; height:44px; border-radius:50%; flex-shrink:0; display:flex; align-items:center; justify-content:center; overflow:hidden; }
.lb-mc-info { flex:1; min-width:0; }
.lb-mc-name { font-family:var(--lb-ff-head); font-size:18px; letter-spacing:.5px; color:var(--lb-text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.lb-mc-medals { display:flex; gap:8px; margin-top:3px; }
.lb-mc-medal { font-size:12px; font-weight:700; color:var(--lb-text-dim); }
.lb-mc-right { display:flex; flex-direction:column; align-items:flex-end; gap:2px; flex-shrink:0; }
.lb-mc-pts { font-family:var(--lb-ff-head); font-size:26px; letter-spacing:1px; line-height:1; }
.lb-mc-pts-lbl { font-family:var(--lb-ff-mono); font-size:9px; color:var(--lb-text-dim); }

/* ══ RESPONSIVE ══ */
@media(max-width:1100px) { .tbl-cols,.tbl-row { grid-template-columns:56px 1fr 64px 64px 64px 110px; } }
@media(max-width:900px) {
  .tbl-cols,.tbl-row { display:none !important; }
  .lb-mobile-cards { display:flex !important; }
  .podium-stage { gap:3px; }
  .pod-col:nth-child(1) .pod-block { width:110px !important; height:90px !important; }
  .pod-col:nth-child(2) .pod-block { width:130px !important; height:130px !important; }
  .pod-col:nth-child(3) .pod-block { width:100px !important; height:72px !important; }
  .pod-name { font-size:13px; max-width:105px; }
  .podium-section-title { font-size:36px; letter-spacing:4px; }
}
@media(max-width:600px) {
  .lb-wrap { padding:14px 10px 36px; }
  .lb-event-title { font-size:28px; letter-spacing:-0.5px; }
  .lb-logo-wrap { width:58px; height:58px; border-radius:14px; }
  .lb-logo-emoji { font-size:28px; }
  .lb-head { margin-bottom:16px; }
  .lb-head-right { align-items:flex-start; }
  .tab-bar { width:100%; }
  .tab-btn { padding:9px 14px; font-size:13px; flex:1; justify-content:center; gap:6px; }
  .tab-btn .tab-icon { font-size:16px; }
  .tab-sub { display:none; }
  .pod-medals,.pod-pts { display:none; }
  .lb-mc-name { font-size:15px; }
  .lb-mc-pts  { font-size:22px; }
  .podium-section-title { font-size:26px; letter-spacing:2px; }
}
@media print { body::after,.no-print,.tab-bar,.adm-btn,.live-chip { display:none !important; } }
</style>

<div class="lb-wrap">

  <!-- ══ HEADER ══ -->
  <div class="lb-head no-print">
    <div class="lb-brand">

      <!-- Logo: hardcoded to event logo image -->
      <div class="lb-logo-wrap">
        <img src="images/students week logo.jpg" alt="Students Week Logo">
      </div>

      <div class="lb-title-group">
        <div class="lb-eyebrow">Live Results · <?= htmlspecialchars(EVENT_TITLE) ?></div>

        <?php
          // Split EVENT_TITLE: first words normal, last word gets accent color in light mode
          $words    = explode(' ', strtoupper(EVENT_TITLE));
          $lastWord = array_pop($words);
          $rest     = implode(' ', $words);
        ?>
        <h1 class="lb-event-title">
          <?php if ($rest): ?>
            <span class="title-main"><?= htmlspecialchars($rest) ?> </span>
          <?php endif; ?>
          <span class="title-accent"><?= htmlspecialchars($lastWord) ?></span>
        </h1>

        <div class="lb-standings-sub">Standings</div>
      </div>

    </div>
    <div class="lb-head-right">
      <div class="live-chip"><div class="live-dot"></div>Live</div>
      <div class="lb-timestamp" id="lc">–</div>
      <?php if(isSuperAdmin()): ?>
      <div class="admin-bar">
        <button onclick="window.print()" class="adm-btn">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <polyline points="6 9 6 2 18 2 18 9"/>
            <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
            <rect width="12" height="8" x="6" y="14"/>
          </svg>
          Print
        </button>
        <button onclick="xcsv('lbTable','standings.csv')" class="adm-btn">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
            <polyline points="7 10 12 15 17 10"/>
            <line x1="12" x2="12" y1="15" y2="3"/>
          </svg>
          CSV
        </button>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ══ TAB BAR ══ -->
  <div class="tab-bar no-print">
    <?php if(HAS_SPORTS): ?>
    <a href="leaderboard?tab=sports" class="tab-btn <?= $activeTab==='sports'?'active':'' ?>">
      <span class="tab-icon">🏃</span>
      <div>
        <span>Sports Standing</span>
        <span class="tab-sub">Sports Events</span>
      </div>
    </a>
    <?php endif; ?>
    <?php if(HAS_SOCIO): ?>
    <a href="leaderboard?tab=socio" class="tab-btn <?= $activeTab==='socio'?'active':'' ?>">
      <span class="tab-icon">🎨</span>
      <div>
        <span>Socio-Cultural</span>
        <span class="tab-sub">Socio-Cultural · Pageant</span>
      </div>
    </a>
    <?php endif; ?>
  </div>

  <!-- ══ PODIUM ══ -->
  <?php if(count($teams) >= 1): ?>
  <div class="podium-section">

    <div class="podium-section-header">
      <span class="podium-section-title"><?= htmlspecialchars($titleLabel) ?></span>
      <div class="podium-section-divider"><span>Top 3</span></div>
    </div>

    <div class="podium-stage">
      <?php
      $podOrder = [1, 0, 2];
      foreach ($podOrder as $pi):
        $t = $teams[$pi] ?? null;
        if (!$t) continue;
        $isFirst = $pi === 0;
        $logo_sz = $isFirst ? 72 : ($pi===1?58:50);
        $font_sz = (int)($logo_sz / 2.8);
        $crown   = $pi===0 ? '🏆' : ($pi===1 ? '🥈' : '🥉');
        $ptcolor = $pi===0 ? 'var(--lb-gold)' : ($pi===1 ? 'var(--lb-silver)' : 'var(--lb-bronze)');
        $place   = $pi===0 ? '1ST' : ($pi===1 ? '2ND' : '3RD');
      ?>
      <div class="pod-col">
        <div class="pod-top">
          <div class="pod-crown"><?= $crown ?></div>
          <div class="pod-logo" style="width:<?=$logo_sz+6?>px;height:<?=$logo_sz+6?>px;background:<?=htmlspecialchars($t['team_color'])?>22;border:2px solid <?=htmlspecialchars($t['team_color'])?>55;">
            <?= teamLogo($t, $logo_sz, $font_sz) ?>
          </div>
          <div class="pod-name"><?= htmlspecialchars($t['team_name']) ?></div>
          <div class="pod-pts" style="color:<?=$ptcolor?>"><?= $isSports ? ($t['gm']+$t['sm']+$t['bm']) : $t['tp'] ?> <span style="font-size:10px;opacity:.6;"><?= $isSports ? 'MEDALS' : 'POINTS' ?></span></div>
          <div class="pod-medals">
            <span class="pod-medal-tag" style="color:var(--lb-gold);">🥇 <?= $t['gm'] ?></span>
            <span class="pod-medal-tag" style="color:var(--lb-silver);">🥈 <?= $t['sm'] ?></span>
            <span class="pod-medal-tag" style="color:var(--lb-bronze);">🥉 <?= $t['bm'] ?></span>
          </div>
        </div>
        <div class="pod-block">
          <div class="pod-block-num"><?= $place ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- ══ FULL STANDINGS TABLE ══ -->
  <div class="standings-card">
    <div class="standings-head">
      <div class="standings-head-title"><?= strtoupper($titleLabel) ?> FULL STANDINGS</div>
      <div class="standings-count" id="teamCount">
        <span><?= count($teams) ?></span> COLLEGES
      </div>
    </div>

    <div class="tbl-cols">
      <div class="col-label center">RANK</div>
      <div class="col-label"><?= htmlspecialchars(defined('TERM_TEAMS') ? TERM_TEAMS : 'COLLEGES') ?></div>
      <div class="col-label center">🥇</div>
      <div class="col-label center">🥈</div>
      <div class="col-label center col-bronze">🥉</div>
      <div class="col-label pts-col right"><?= $isSports ? 'TOTAL MEDALS' : 'TOTAL POINTS' ?></div>
    </div>

    <div id="lbBody">

      <!-- Mobile cards -->
      <div class="lb-mobile-cards" id="lbMobileCards">
      <?php foreach($teams as $i=>$t):
        $medal = $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':$i+1));
        $mcCls = $i===0?'mc-1':($i===1?'mc-2':($i===2?'mc-3':''));
        $col   = htmlspecialchars($t['team_color']??'#16a34a');
      ?>
      <div class="lb-mc-item <?= $mcCls ?>" style="animation-delay:<?= $i*.04 ?>s;">
        <div class="lb-mc-rank"><?= $medal ?></div>
        <div class="lb-mc-logo" style="background:<?= $col ?>1a;border:2px solid <?= $col ?>44;">
          <?= teamLogo($t, 40, 15) ?>
        </div>
        <div class="lb-mc-info">
          <div class="lb-mc-name"><?= htmlspecialchars($t['team_name']) ?></div>
          <div class="lb-mc-medals">
            <span class="lb-mc-medal">🥇 <?= $t['gm'] ?></span>
            <span class="lb-mc-medal">🥈 <?= $t['sm'] ?></span>
            <span class="lb-mc-medal">🥉 <?= $t['bm'] ?></span>
          </div>
        </div>
        <div class="lb-mc-right">
          <div class="lb-mc-pts" style="color:<?= $col ?>;"><?= $isSports ? ($t['gm']+$t['sm']+$t['bm']) : $t['tp'] ?></div>
          <div class="lb-mc-pts-lbl"><?= $isSports ? 'MEDALS' : 'POINTS' ?></div>
        </div>
      </div>
      <?php endforeach; ?>
      </div>

      <!-- Desktop rows -->
      <?php foreach($teams as $i=>$t):
        $rkCls = $i===0?'r1':($i===1?'r2':($i===2?'r3':'rn'));
        $trCls = $i===0?'rank-1':($i===1?'rank-2':($i===2?'rank-3':''));
        $medal = $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':$i+1));
        $delay = $i * 0.05;
      ?>
      <div class="tbl-row tbl-row-animate <?= $trCls ?>" style="animation-delay:<?= $delay ?>s;">

        <div style="display:flex;justify-content:center;align-items:center;">
          <div class="rank-badge <?= $rkCls ?>"><?= $medal ?></div>
        </div>

        <div class="team-col">
          <div class="team-logo-circle" style="width:50px;height:50px;background:<?=htmlspecialchars($t['team_color'])?>1a;border:2px solid <?=htmlspecialchars($t['team_color'])?>44;box-shadow:0 0 14px <?=htmlspecialchars($t['team_color'])?>22;">
            <?= teamLogo($t, 46, 17) ?>
          </div>
          <div>
            <div class="tm-name"><?= htmlspecialchars($t['team_name']) ?></div>
            <?php if($t['coach_name']): ?>
            <div class="tm-coach"><?= htmlspecialchars($t['coach_name']) ?></div>
            <?php endif; ?>
          </div>
        </div>

        <div class="medal-cell"><div class="medal-num gold"><?= $t['gm'] ?></div></div>
        <div class="medal-cell"><div class="medal-num silver"><?= $t['sm'] ?></div></div>
        <div class="medal-cell cell-bronze"><div class="medal-num bronze"><?= $t['bm'] ?></div></div>

        <div class="pts-cell">
          <span class="pts-num" style="color:<?= htmlspecialchars($t['team_color']) ?>"><?= $isSports ? ($t['gm']+$t['sm']+$t['bm']) : $t['tp'] ?></span>
        </div>

      </div>
      <?php endforeach; ?>
    </div>
  </div>

</div>

<script>
(function(){
  var el = document.getElementById('lc');
  if (el) el.textContent = 'Updated ' + new Date().toLocaleTimeString([], {hour:'2-digit', minute:'2-digit'});
})();

function snakeSweep(container) {
  container.querySelectorAll('.tbl-row').forEach(function(row, i) {
    row.querySelectorAll('.snake-sweeper').forEach(function(s){ s.remove(); });
    var sweep = document.createElement('span');
    sweep.className = 'snake-sweeper';
    sweep.style.cssText = [
      'position:absolute','top:0','bottom:0','pointer-events:none',
      'left:100%','width:70%',
      'background:linear-gradient(90deg,transparent 0%,rgba(0,255,135,0.10) 35%,rgba(0,212,255,0.16) 55%,transparent 100%)',
      'animation:snakeSweepAnim 0.9s cubic-bezier(.4,0,.2,1) ' + (i * 0.08) + 's forwards'
    ].join(';');
    row.appendChild(sweep);
    sweep.addEventListener('animationend', function(){ sweep.remove(); });
  });
}

<?php
$lbRevealHash = md5(json_encode(array_column(
    db()->all("SELECT event_id, COALESCE(reveal_locked,0) rl FROM events ORDER BY event_id"),
    'rl', 'event_id'
)));
?>
var lbLastRevealHash = <?= json_encode($lbRevealHash) ?>;

setInterval(function() {
  fetch('api/tabulation_status.php?t=' + Date.now())
    .then(function(r){ return r.json(); })
    .then(function(d) {
      if (d.ok && d.reveal_hash && d.reveal_hash !== lbLastRevealHash) {
        lbLastRevealHash = d.reveal_hash;
        location.reload();
      }
    }).catch(function(){});
}, 7000);

setInterval(function() {
  fetch('api/leaderboard.php?tab=<?= $activeTab ?>&t=' + Date.now())
    .then(function(r){ return r.json(); })
    .then(function(d) {
      if (!d.rows) return;
      var tmp = document.createElement('div');
      tmp.innerHTML = d.rows;
      tmp.querySelectorAll('.tbl-row').forEach(function(row) {
        row.classList.remove('tbl-row-animate');
        row.style.removeProperty('animation-delay');
      });
      var lbBody = document.getElementById('lbBody');
      lbBody.querySelectorAll('.tbl-row').forEach(function(r){ r.remove(); });
      var frag = document.createDocumentFragment();
      tmp.querySelectorAll('.tbl-row').forEach(function(r){ frag.appendChild(r); });
      lbBody.appendChild(frag);
      snakeSweep(lbBody);
      if (d.mobile) {
        var mobileWrap = document.getElementById('lbMobileCards');
        if (mobileWrap) mobileWrap.innerHTML = d.mobile;
      }
      var el = document.getElementById('lc');
      if (el) el.textContent = 'Updated ' + new Date().toLocaleTimeString([], {hour:'2-digit', minute:'2-digit'});
    }).catch(function(){});
}, 10000);
</script>

<?php require_once 'includes/footer.php'; ?>
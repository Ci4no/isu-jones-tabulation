<?php
require_once 'includes/auth.php'; startSession();

// In pageant-only mode, no tabulation needed — redirect to pageant results
if (IS_PAGEANT_MODE) {
    header('Location: ' . BASE_URL . '/pageant?tab=results'); exit;
}

// Default tab based on mode: socio_pageant → socio; sports_pageant/intrams → sports
$defaultStanding = HAS_SPORTS ? 'sports' : 'socio';
$tabType = $_GET['standing'] ?? $defaultStanding;
// Guard: redirect to valid tab if mode doesn't support it
if ($tabType === 'sports' && !HAS_SPORTS) { $tabType = 'socio'; }
if ($tabType === 'socio'  && !HAS_SOCIO)  { $tabType = 'sports'; }

$sportsCats  = ['Sports'];
$socioCats   = ['Socio-Cultural', 'Pageant'];
$allowedCats = $tabType === 'socio' ? $socioCats : $sportsCats;

$teams  = getTeamStandings($tabType);
$events = db()->all("SELECT * FROM events ORDER BY category ASC,event_date ASC,event_time ASC");

// ── Superadmin can always see everything early ───────────────────────────────
$canSeePageantEarly = isSuperAdmin() || isPageantJudge();
$canSeeAllEarly     = isSuperAdmin(); // superadmin bypasses all reveal locks

// ── Load reveal_locked state for ALL events ───────────────────────────────────
// reveal_locked=0 → visible to public; 1 → hidden until admin reveals
$revealRows = db()->all("SELECT event_id, reveal_locked FROM events");
$revealMap  = array_column($revealRows, 'reveal_locked', 'event_id');

// ── Check which pageant events are fully judged AND revealed ─────────────────
$pageantEventsDone = [];
$pageantEvents     = array_filter($events, fn($e) => $e['category'] === 'Pageant');
$finalizedPageantIds = getPageantFinalizedEventIds();

foreach ($pageantEvents as $pev) {
    $peid          = (int)$pev['event_id'];
    $scoringDone   = in_array($peid, $finalizedPageantIds, true) || $pev['status'] === 'Done';
    $adminRevealed = isset($revealMap[$peid]) ? (int)$revealMap[$peid] === 0 : true;
    $pageantEventsDone[$peid] = $scoringDone && $adminRevealed;
}

// ── Helper: is this event's score visible to the current user? ───────────────
function eventScoreVisible(int $eid, string $cat, bool $canSeeAll, bool $canSeePageantEarly, array $pageantDoneMap, array $revealMap): bool {
    // Superadmin sees everything
    if ($canSeeAll) return true;

    if ($cat === 'Pageant') {
        // Pageant judges can see pageant scores early; public needs both done + revealed
        if ($canSeePageantEarly) return true;
        return $pageantDoneMap[$eid] ?? false;
    }

    // Sports & Socio-Cultural: check reveal_locked
    // Default visible (true) if column doesn't exist yet
    $locked = isset($revealMap[$eid]) ? (int)$revealMap[$eid] : 0;
    return $locked === 0;
}

// Keep old alias for any code that still calls the old function name
function pageantScoreVisible(int $eid, string $cat, bool $canEarly, array $doneMap): bool {
    if ($cat !== 'Pageant') return true;
    if ($canEarly)          return true;
    return $doneMap[$eid] ?? false;
}

// ── Load scores (filter out locked pageant scores for public) ────────────────
$allScores = db()->all("
    SELECT s.*,
        e.category AS event_category,
        CASE WHEN s.participant_type='team' THEN s.team_id ELSE tm.team_id END AS for_team_id,
        op.team_name op_n, op.team_color op_c
    FROM scores s
    LEFT JOIN events e ON s.event_id = e.event_id
    LEFT JOIN students st ON s.student_id = st.student_id
    LEFT JOIN teams tm ON st.team_id = tm.team_id
    LEFT JOIN teams op ON s.opponent_id = op.team_id
");

$scoreMap = [];
foreach ($allScores as $sc) {
    if (!$sc['for_team_id']) continue;
    if (!eventScoreVisible((int)$sc['event_id'], $sc['event_category'], $canSeeAllEarly, $canSeePageantEarly, $pageantEventsDone, $revealMap)) continue;
    // Use array to support multiple dept_slot entries (2 teams per college/dept)
    $scoreMap[$sc['event_id']][$sc['for_team_id']][] = $sc;
}

// ── Category / filter ────────────────────────────────────────────────────────
$catFilter = $_GET['cat'] ?? 'all';
if ($catFilter !== 'all' && !in_array($catFilter, $allowedCats)) $catFilter = 'all';

$standingEvents = array_filter($events, fn($e) => in_array($e['category'], $allowedCats));
$filteredEvents = $catFilter === 'all'
    ? $standingEvents
    : array_filter($standingEvents, fn($e) => $e['category'] === $catFilter);

// ── Hidden event names for banner (public only) ──────────────────────────────
$hiddenPageantNames   = []; // pageant: scoring not done yet
$hiddenRevealedEvents = []; // any event: done but admin hasn't revealed yet
if (!$canSeeAllEarly) {
    foreach ($events as $pev) {
        $peid = (int)$pev['event_id'];
        $cat  = $pev['category'];
        if (!eventScoreVisible($peid, $cat, $canSeeAllEarly, $canSeePageantEarly, $pageantEventsDone, $revealMap)) {
            $locked = isset($revealMap[$peid]) ? (int)$revealMap[$peid] : 0;
            if ($cat === 'Pageant' && $locked === 0) {
                // Pageant: visible flag is false because scoring isn't done (not because admin locked it)
                $hiddenPageantNames[] = $pev['event_name'];
            } elseif ($locked === 1) {
                // Admin explicitly hidden this event
                $hiddenRevealedEvents[] = $pev['event_name'];
            }
        }
    }
}

require_once 'includes/header.php';
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800;900&family=Barlow:wght@400;500;600;700&display=swap');

:root {
  --ink:      #0f172a;
  --ink-2:    #1e293b;
  --ink-3:    #475569;
  --ink-4:    #94a3b8;
  --ink-5:    #cbd5e1;
  --surface:  #ffffff;
  --sf2:      #f8fafc;
  --sf3:      #f1f5f9;
  --border:   #e2e8f0;
  --border-2: #cbd5e1;
  --green:    #16a34a;
  --green-lt: #f0fdf4;
  --green-bd: #bbf7d0;
  --r:        14px;
  --r-sm:     9px;
  --shadow:   0 1px 3px rgba(0,0,0,.06);
  --shadow-md:0 4px 16px rgba(0,0,0,.08),0 2px 6px rgba(0,0,0,.04);
  font-family:'Barlow',sans-serif;
}

@keyframes fadeDown { from{opacity:0;transform:translateY(-10px)} to{opacity:1;transform:translateY(0)} }
@keyframes fadeUp   { from{opacity:0;transform:translateY(14px)}  to{opacity:1;transform:translateY(0)} }
@keyframes rowIn    { from{opacity:0;transform:translateX(-5px)}  to{opacity:1;transform:translateX(0)} }
@keyframes pulse    { 0%,100%{opacity:1;box-shadow:0 0 0 0 rgba(22,163,74,.4)} 50%{opacity:.7;box-shadow:0 0 0 5px rgba(22,163,74,0)} }
@keyframes pulsePink{ 0%,100%{box-shadow:0 0 0 0 rgba(190,24,93,.4)} 50%{box-shadow:0 0 0 6px rgba(190,24,93,0)} }

/* ── Header ── */
.tab-header  { display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px;animation:fadeDown .4s ease both; }
.tab-title   { font-family:'Barlow Condensed',sans-serif;font-size:34px;font-weight:900;letter-spacing:3px;color:var(--ink);line-height:1;text-transform:uppercase; }
.tab-title span { color:var(--green); }
.tab-sub     { font-size:13px;color:var(--ink-4);margin-top:5px; }
.tab-sub strong { color:var(--green);font-weight:700; }
.tab-actions { display:flex;gap:8px;flex-wrap:wrap;align-items:center; }
.tab-btn     { display:inline-flex;align-items:center;gap:6px;padding:7px 13px;border-radius:var(--r-sm);font-size:12px;font-weight:700;cursor:pointer;border:1.5px solid var(--border-2);background:var(--surface);color:var(--ink-3);transition:all .13s;text-decoration:none; }
.tab-btn:hover { border-color:var(--green);color:var(--green);background:var(--green-lt); }
.live-pill   { display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:999px;background:var(--green-lt);border:1.5px solid var(--green-bd);font-size:10px;font-weight:800;color:var(--green);letter-spacing:.8px;text-transform:uppercase; }
.live-dot    { width:7px;height:7px;border-radius:50%;background:var(--green);animation:pulse 1.6s ease-in-out infinite; }

/* ── Pageant pending banner ── */
.pageant-pending-banner {
  display:flex;align-items:center;gap:14px;
  padding:14px 18px;border-radius:var(--r);
  background:linear-gradient(135deg,#1a0533,#4a0072);
  border:1px solid rgba(249,168,212,.2);
  margin-bottom:14px;animation:fadeUp .4s ease both;
}
.pending-dot { width:10px;height:10px;border-radius:50%;background:#f9a8d4;flex-shrink:0;animation:pulsePink 1.5s infinite; }

/* ── Standing switcher ── */
.standing-switcher { display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px; }
.standing-btn { display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:999px;font-size:12px;font-weight:800;text-decoration:none;border:2px solid var(--border-2);background:var(--surface);color:var(--ink-3);transition:all .15s; }
.standing-btn.active-sports { border-color:var(--green);background:var(--green);color:#fff; }
.standing-btn.active-socio  { border-color:#065f46;background:#065f46;color:#fff; }
.standing-hint { font-size:11px;color:var(--ink-4); }

/* ── Filter pills ── */
.tab-filters-wrap { overflow-x:auto;-webkit-overflow-scrolling:touch;margin-bottom:18px;padding-bottom:4px;animation:fadeDown .4s ease .05s both; }
.tab-filters-wrap::-webkit-scrollbar { height:3px; }
.tab-filters-wrap::-webkit-scrollbar-thumb { background:var(--border-2);border-radius:3px; }
.tab-filters { display:flex;gap:6px;flex-wrap:nowrap;width:max-content; }
.tab-pill { display:inline-flex;align-items:center;padding:6px 14px;border-radius:999px;font-size:12px;font-weight:700;text-decoration:none;border:1.5px solid var(--border-2);background:var(--surface);color:var(--ink-3);transition:all .13s;white-space:nowrap; }
.tab-pill:hover  { border-color:var(--green);color:var(--green);background:var(--green-lt); }
.tab-pill.active { background:var(--ink);color:#fff;border-color:var(--ink); }

/* ── Card ── */
.tab-card { background:var(--surface);border:1px solid var(--border);border-radius:var(--r);box-shadow:var(--shadow-md);overflow:hidden;margin-bottom:18px;animation:fadeUp .4s ease .1s both;position:relative; }
.tab-card::before { content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,transparent,var(--green),transparent);pointer-events:none; }
.tab-card-head { display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border);background:var(--sf2); }
.tab-card-title { font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:15px;color:var(--ink);letter-spacing:.5px;text-transform:uppercase; }
.tab-card-meta  { font-size:11px;color:var(--ink-4);margin-top:2px; }

/* ── Master table ── */
.master-table { width:100%;border-collapse:separate;border-spacing:0;font-size:13px; }
.master-table thead th { background:var(--sf3);color:var(--ink-3);font-family:'Barlow Condensed',sans-serif;font-size:10.5px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;padding:10px 12px;border-bottom:2px solid var(--border-2);border-right:1px solid var(--border);white-space:nowrap;position:sticky;top:0;z-index:2; }
.master-table thead th:first-child { text-align:left;min-width:160px;position:sticky;left:0;z-index:3;background:var(--sf3);border-right:2px solid var(--border-2); }
.master-table thead th.col-total         { background:var(--green-lt);color:var(--green);border-bottom-color:var(--green-bd); }
.master-table thead th.col-pageant-locked{ background:#fdf2f8;color:#9d174d; }
.master-table tbody tr { transition:background .1s; }
.master-table tbody tr:hover td            { background:var(--green-lt) !important; }
.master-table tbody tr:hover td.sticky-col { background:#dcfce7 !important; }
.master-table tbody td { padding:10px 12px;border-bottom:1px solid var(--border);border-right:1px solid var(--border);vertical-align:middle;background:var(--surface); }
.master-table tbody td:last-child { border-right:0; }
.master-table tbody tr:last-child td { border-bottom:0; }
.master-table tbody td.sticky-col { position:sticky;left:0;z-index:1;background:var(--surface);border-right:2px solid var(--border-2); }
.master-table tbody tr.rank-1 td            { background:#fffdf0; }
.master-table tbody tr.rank-1 td.sticky-col { background:#fffdf0;border-left:3px solid #f59e0b; }
.master-table tbody tr.rank-2 td.sticky-col { border-left:3px solid #94a3b8; }
.master-table tbody tr.rank-3 td.sticky-col { border-left:3px solid #cd7c2f; }
.master-table tbody td.cell-participated    { background:#f0fdf4; }
.master-table tbody td.cell-total           { background:#f0fdf4;border-left:2px solid var(--green-bd); }
.master-table tbody td.cell-pageant-locked  { background:#fdf2f8 !important;text-align:center; }

.p-cell { display:flex;align-items:center;gap:10px; }
.logo-ring-sm { border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 2px 6px rgba(0,0,0,.09);transition:transform .15s; }
.logo-ring-sm:hover { transform:scale(1.08); }
.p-name { font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:14px;color:var(--ink);white-space:nowrap; }
.p-sub  { font-size:11px;color:var(--ink-4);margin-top:1px; }

.score-cell { display:flex;flex-direction:column;align-items:center;gap:3px; }
.medal-icon { font-size:17px;line-height:1; }
.h2h-row    { display:flex;align-items:center;gap:3px; }
.sbox-sm    { display:inline-flex;align-items:center;justify-content:center;min-width:26px;padding:2px 5px;border-radius:5px;font-size:11px;font-weight:800; }
.sbox-win   { background:#dcfce7;color:#166534; }
.sbox-lose  { background:#fee2e2;color:#991b1b; }
.sbox-draw  { background:#fef9c3;color:#854d0e; }
.vs-lbl     { font-size:8px;font-weight:900;color:var(--ink-4);letter-spacing:1px;background:var(--sf3);padding:1px 3px;border-radius:3px; }
.pts-pill   { display:inline-block;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:800;color:#fff; }
.total-val  { font-family:'Barlow Condensed',sans-serif;font-size:20px;font-weight:900;line-height:1; }
.rank-badge { width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:13px;margin:0 auto; }
.rank-1 .rank-badge { background:#fef9c3;color:#92400e;border:1.5px solid #fde68a; }
.rank-2 .rank-badge { background:#f1f5f9;color:#475569;border:1.5px solid #cbd5e1; }
.rank-3 .rank-badge { background:#fff7ed;color:#9a3412;border:1.5px solid #fed7aa; }
.rank-n .rank-badge { background:var(--sf3);color:var(--ink-4);border:1.5px solid var(--border);font-size:11px; }

/* ── Category section ── */
.cat-section { margin-bottom:18px;animation:fadeUp .4s ease .15s both; }
.cat-head { display:flex;align-items:center;gap:10px;padding:12px 18px;border-bottom:1px solid var(--border); }
.cat-icon  { font-size:17px; }
.cat-label { font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:15px;letter-spacing:.4px; }
.cat-count { font-size:11.5px;font-weight:600;opacity:.6; }

/* locked pageant section inside breakdown */
.pageant-locked-block {
  display:flex;align-items:center;gap:14px;
  padding:20px 18px;
  background:linear-gradient(135deg,#1a0533,#4a0072);
}
.pageant-locked-block .lock-dot { width:10px;height:10px;border-radius:50%;background:#f9a8d4;flex-shrink:0;animation:pulsePink 1.5s infinite; }

.ev-subhead { display:flex;flex-wrap:wrap;align-items:center;gap:7px;padding:10px 18px;background:var(--sf2);border-bottom:1px solid var(--border); }
.ev-name    { font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:14px;color:var(--ink);letter-spacing:.3px; }
.ev-meta    { font-size:11px;color:var(--ink-4);margin-left:auto; }

.detail-tbl { width:100%;border-collapse:separate;border-spacing:0;font-size:13px; }
.detail-tbl thead th { background:var(--sf2);color:var(--ink-4);font-family:'Barlow Condensed',sans-serif;font-size:11px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;padding:9px 14px;border-bottom:1px solid var(--border-2);white-space:nowrap; }
.detail-tbl tbody td { padding:12px 14px;border-bottom:1px solid var(--border);vertical-align:middle; }
.detail-tbl tbody tr:last-child td { border-bottom:0; }
.detail-tbl tbody tr { animation:rowIn .35s ease both; }
<?php for($x=1;$x<=30;$x++) echo ".detail-tbl tbody tr:nth-child($x){animation-delay:".($x*.03)."s}\n"; ?>
.detail-tbl tbody tr:hover td { background:var(--sf2); }
.rank-circle { width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:13px;margin:0 auto; }

.badge-cat    { display:inline-flex;align-items:center;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700; }
.badge-team   { background:#dbeafe;color:#1e40af; }
.badge-ind    { background:#fef3c7;color:#92400e; }
.badge-perf   { background:#f3e8ff;color:#6b21a8; }
.badge-socio  { background:#d1fae5;color:#065f46; }
.badge-pageant{ background:#fce7f3;color:#9d174d; }
.badge-status { display:inline-flex;align-items:center;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700; }
.badge-done   { background:#dcfce7;color:#166634; }
.badge-ongoing{ background:#dbeafe;color:#1e40af; }
.badge-pending{ background:var(--sf3);color:#64748b; }
.result-badge { display:inline-flex;align-items:center;padding:3px 9px;border-radius:6px;font-size:11px;font-weight:800;letter-spacing:.5px; }
.result-win   { background:#dcfce7;color:#166634; }
.result-draw  { background:#fef9c3;color:#854d0e; }
.result-loss  { background:#fee2e2;color:#991b1b; }

.detail-mobile { display:none;flex-direction:column;gap:0; }
.dm-row { display:flex;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid var(--border);transition:background .1s; }
.dm-row:last-child { border-bottom:0; }
.dm-row:active { background:var(--green-lt); }
.dm-rank { width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0; }
.dm-logo { border-radius:50%;overflow:hidden;flex-shrink:0;display:flex;align-items:center;justify-content:center;box-shadow:0 2px 6px rgba(0,0,0,.1); }
.dm-info { flex:1;min-width:0; }
.dm-name { font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:15px;color:var(--ink);overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
.dm-score{ display:flex;align-items:center;gap:4px;margin-top:4px; }
.dm-vs   { font-size:8px;font-weight:800;color:var(--ink-4);background:var(--sf3);padding:1px 4px;border-radius:3px;letter-spacing:1px; }
.dm-right{ display:flex;flex-direction:column;align-items:flex-end;gap:3px;flex-shrink:0; }
.dm-pts  { font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:20px;line-height:1; }
.dm-pts-lbl { font-size:10px;font-weight:500;color:var(--ink-4); }

.empty-state { text-align:center;padding:48px 16px; }
.empty-state .e-icon { font-size:44px;margin-bottom:10px; }
.empty-state .e-msg  { font-weight:700;color:var(--ink-3);font-size:15px; }
.empty-state .e-sub  { font-size:13px;color:var(--ink-4);margin-top:4px; }

/* ══ RESPONSIVE ══ */
@media(max-width:640px) {
  .tab-header  { margin-bottom:14px; }
  .tab-title   { font-size:26px;letter-spacing:2px; }
  .tab-sub     { font-size:12px; }
  .tab-actions { flex-wrap:wrap; }
  .tab-btn     { padding:6px 11px;font-size:11.5px; }
  .live-pill   { font-size:9.5px;padding:4px 10px; }
  .standing-switcher { gap:6px; }
  .standing-btn{ padding:6px 12px;font-size:11px; }
  .master-table thead th   { font-size:9px;padding:8px 7px;letter-spacing:.3px; }
  .master-table tbody td   { padding:8px 7px; }
  .master-table thead th:first-child,
  .master-table tbody td.sticky-col { min-width:110px; }
  .logo-ring-sm{ width:30px !important;height:30px !important; }
  .p-name { font-size:11.5px; }
  .p-sub  { display:none; }
  .medal-icon { font-size:14px; }
  .sbox-sm { font-size:9.5px;min-width:22px;padding:1px 3px; }
  .pts-pill{ font-size:9.5px;padding:1px 6px; }
  .total-val { font-size:16px; }
  .rank-badge{ width:24px;height:24px;font-size:11px; }
  .cat-head  { padding:10px 14px; }
  .cat-label { font-size:13px; }
  .ev-subhead{ flex-direction:column;align-items:flex-start;gap:5px;padding:9px 14px; }
  .ev-meta   { margin-left:0;font-size:10.5px; }
  .detail-desktop { display:none !important; }
  .detail-mobile  { display:flex !important; }
}
@media(max-width:380px) {
  .tab-title { font-size:22px; }
  .master-table thead th:first-child,
  .master-table tbody td.sticky-col { min-width:95px; }
  .p-name { font-size:10.5px; }
}
@media(min-width:641px) and (max-width:1024px) {
  .detail-tbl thead th:nth-child(5),
  .detail-tbl tbody td:nth-child(5) { display:none; }
  .detail-tbl thead th:nth-child(7),
  .detail-tbl tbody td:nth-child(7) { display:none; }
}
@media print { .no-print{display:none!important;} .tab-card{box-shadow:none;} .tab-card::before{display:none;} }

/* DARK MODE OVERRIDES */
[data-theme="dark"] { --ink:#f0f4ff; --ink-2:#8b95b0; --ink-3:#8b95b0; --ink-4:#4a5568; --ink-5:#2d3748; --surface:#131928; --sf2:#182030; --sf3:#111827; --border:rgba(255,255,255,.08); --border-2:rgba(255,255,255,.13); --green:#f5a623; --green-lt:rgba(245,166,35,.08); --green-bd:rgba(245,166,35,.22); }
[data-theme="dark"] body { background: #080b12; }
[data-theme="dark"] .tab-card { background: #131928; border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .tab-card::before { background: linear-gradient(90deg,transparent,#f5a623,transparent); }
[data-theme="dark"] .tab-card-head { background: rgba(255,255,255,.02); }
[data-theme="dark"] .tab-title { color: #f0f4ff; }
[data-theme="dark"] .tab-title span { color: #f5a623; }
[data-theme="dark"] .tab-sub { color: #4a5568; }
[data-theme="dark"] .tab-sub strong { color: #f5a623; }
[data-theme="dark"] .tab-btn { background: #131928; border-color: rgba(255,255,255,.13); color: #8b95b0; }
[data-theme="dark"] .tab-btn:hover { border-color: rgba(245,166,35,.4); color: #f5a623; background: rgba(245,166,35,.06); }
[data-theme="dark"] .tab-pill { background: #131928; border-color: rgba(255,255,255,.13); color: #4a5568; }
[data-theme="dark"] .tab-pill:hover { border-color: rgba(255,255,255,.2); color: #f0f4ff; }
[data-theme="dark"] .tab-pill.active { background: rgba(245,166,35,.1); border-color: rgba(245,166,35,.3); color: #f5a623; }
[data-theme="dark"] .standing-btn { background: #131928; border-color: rgba(255,255,255,.13); color: #4a5568; }
[data-theme="dark"] .standing-btn.active-sports { border-color: #f5a623; background: rgba(245,166,35,.1); color: #f5a623; }
[data-theme="dark"] .standing-btn.active-socio { border-color: rgba(16,185,129,.5); background: rgba(16,185,129,.1); color: #6ee7b7; }
[data-theme="dark"] .master-table thead th { background: #111827; color: #4a5568; border-color: rgba(255,255,255,.13); }
[data-theme="dark"] .master-table thead th:first-child { background: #111827; border-color: rgba(255,255,255,.13); }
[data-theme="dark"] .master-table thead th.col-total { background: rgba(245,166,35,.1); color: #f5a623; }
[data-theme="dark"] .master-table tbody td { background: #131928; border-color: rgba(255,255,255,.08); color: #f0f4ff; }
[data-theme="dark"] .master-table tbody td.sticky-col { background: #131928; }
[data-theme="dark"] .master-table tbody tr.rank-1 td { background: rgba(245,166,35,.04); }
[data-theme="dark"] .master-table tbody tr.rank-1 td.sticky-col { border-left-color: #f5a623; }
[data-theme="dark"] .master-table tbody tr:hover td { background: rgba(245,166,35,.04) !important; }
[data-theme="dark"] .master-table tbody td.cell-total { background: rgba(245,166,35,.07); border-color: rgba(245,166,35,.2); }
[data-theme="dark"] .master-table tbody td.cell-participated { background: rgba(245,166,35,.04); }
[data-theme="dark"] .p-name { color: #f0f4ff; }
[data-theme="dark"] .p-sub { color: #4a5568; }
[data-theme="dark"] .detail-tbl thead th { background: #111827; color: #4a5568; border-color: rgba(255,255,255,.13); }
[data-theme="dark"] .detail-tbl tbody td { background: #131928; border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .detail-tbl tbody tr:hover td { background: #182030; }
[data-theme="dark"] .cat-head { background: rgba(255,255,255,.02); }
[data-theme="dark"] .ev-subhead { background: rgba(255,255,255,.02); border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .dm-row { background: #131928; border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .dm-row:hover { background: #182030; }
[data-theme="dark"] .dm-name { color: #f0f4ff; }
[data-theme="dark"] .pageant-pending-banner { background: linear-gradient(135deg,rgba(74,0,114,.6),rgba(157,23,77,.4)); }
[data-theme="dark"] .pageant-locked-block { background: linear-gradient(135deg,rgba(74,0,114,.4),rgba(157,23,77,.3)); }

</style>

<!-- PAGE HEADER -->
<div class="tab-header no-print">
  <div>
    <h1 class="tab-title">TAB <span>SHEET</span></h1>
    <p class="tab-sub">Official results · <strong id="lc"></strong></p>
  </div>
  <div class="tab-actions">
    <div class="live-pill"><div class="live-dot"></div>Live</div>
    <button onclick="window.print()" class="tab-btn">🖨️ Print</button>
    <?php if(isSuperAdmin()):?>
    <button onclick="exportCSV('tabTable','tabulation.csv')" class="tab-btn">📊 CSV</button>
    <a href="export?type=pdf" target="_blank" class="tab-btn">📄 PDF</a>
    <?php endif;?>
  </div>
</div>

<!-- PAGEANT PENDING BANNERS — show only on socio tab for public viewers -->
<?php if (!$canSeePageantEarly && !empty($hiddenPageantNames) && $tabType === 'socio'): ?>
  <?php foreach ($hiddenPageantNames as $hName): ?>
  <div class="pageant-pending-banner no-print">
    <div class="pending-dot"></div>
    <div>
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#fff;letter-spacing:.3px;">
        👑 <?=htmlspecialchars($hName)?> — Scoring in Progress
      </div>
      <div style="font-size:11px;color:rgba(255,255,255,.55);margin-top:3px;">
        Results will be revealed once all judges have finished scoring.
      </div>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<!-- ADMIN-HIDDEN EVENTS BANNER -->
<?php if (!$canSeeAllEarly && !empty($hiddenRevealedEvents)): ?>
  <div class="pageant-pending-banner no-print" style="background:linear-gradient(135deg,#1e293b,#0f172a);border-color:rgba(148,163,184,.15);">
    <div class="pending-dot" style="background:#f59e0b;"></div>
    <div>
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#fff;letter-spacing:.3px;">
        ⏳ <?= count($hiddenRevealedEvents) ?> event<?= count($hiddenRevealedEvents) !== 1 ? 's' : '' ?> pending reveal
      </div>
      <div style="font-size:11px;color:rgba(255,255,255,.55);margin-top:3px;">
        Results are ready but will be published by the admin soon. Stay tuned! 🎉
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- STANDING SWITCHER -->
<div class="standing-switcher no-print">
  <?php if(HAS_SPORTS): ?>
  <a href="tabulation?standing=sports&cat=all"
     class="standing-btn <?=$tabType==='sports'?'active-sports':''?>">🏃 Sports Standing</a>
  <?php endif; ?>
  <?php if(HAS_SOCIO): ?>
  <a href="tabulation?standing=socio&cat=all"
     class="standing-btn <?=$tabType==='socio'?'active-socio':''?>">🎨 Socio-Cultural Standing</a>
  <?php endif; ?>
  <span class="standing-hint">
    <?=$tabType==='socio' ? 'Showing: Performance · Socio-Cultural · Pageant' : 'Showing: Team · Individual'?>
  </span>
</div>

<!-- FILTER PILLS -->
<div class="tab-filters-wrap no-print">
  <div class="tab-filters">
    <?php
    $pillMap = $tabType === 'socio'
      ? ['all'=>'All','Socio-Cultural'=>'🎨 Socio-Cultural','Pageant'=>'👑 Pageant']
      : ['all'=>'All','Sports'=>'🏃 Sports'];
    foreach ($pillMap as $k => $v):
    ?>
    <a href="tabulation?standing=<?=$tabType?>&cat=<?=$k?>"
       class="tab-pill <?=$catFilter===$k?'active':''?>"><?=$v?></a>
    <?php endforeach; ?>
  </div>
</div>

<!-- MASTER TABLE -->
<div class="tab-card">
  <div class="tab-card-head">
    <div>
      <div class="tab-card-title">Master Tabulation — <?=$tabType==='socio'?'Socio-Cultural Standing':'Sports Standing'?></div>
      <div class="tab-card-meta">Points per college · green = participated · swipe →</div>
    </div>
    <div class="live-pill" style="font-size:10px;padding:3px 10px;">
      <div class="live-dot" style="width:6px;height:6px;"></div>LIVE
    </div>
  </div>
  <div style="overflow-x:auto;-webkit-overflow-scrolling:touch;">
    <table class="master-table" id="tabTable">
      <thead>
        <tr>
          <th style="text-align:left;">College</th>
          <?php foreach($filteredEvents as $ev):
            $cMap = ['Sports'=>'badge-team','Socio-Cultural'=>'badge-socio','Pageant'=>'badge-pageant'];
            $cl   = $cMap[$ev['category']] ?? 'badge-team';
            $isLockedCol = !eventScoreVisible(
                (int)$ev['event_id'], $ev['category'],
                $canSeeAllEarly, $canSeePageantEarly,
                $pageantEventsDone, $revealMap
              );
          ?>
          <th style="text-align:center;font-size:10px;" class="<?=$isLockedCol?'col-pageant-locked':''?>">
            <div style="max-width:80px;line-height:1.3;white-space:normal;"><?=htmlspecialchars($ev['event_name'])?></div>
            <div style="margin-top:2px;">
              <span class="badge-cat <?=$cl?>" style="font-size:8.5px;padding:1px 6px;"><?=$ev['category']?></span>
              <?php if($isLockedCol):
                $isAdminLocked = isset($revealMap[(int)$ev['event_id']]) && (int)$revealMap[(int)$ev['event_id']] === 1;
              ?><div style="font-size:9px;color:#9d174d;margin-top:2px;"><?=$isAdminLocked ? '🔒 Hidden' : '⏳ Scoring…'?></div><?php endif;?>
            </div>
          </th>
          <?php endforeach;?>
          <th class="col-total" style="text-align:center;">TOTAL</th>
          <th style="text-align:center;">RANK</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach($teams as $i=>$team):
          $rowTotal  = 0;
          $rankClass = $i===0?'rank-1':($i===1?'rank-2':($i===2?'rank-3':'rank-n'));
        ?>
        <tr class="<?=$rankClass?>">
          <td class="sticky-col">
            <div class="p-cell">
              <div class="logo-ring-sm" style="width:38px;height:38px;background:<?=htmlspecialchars($team['team_color'])?>18;border:2px solid <?=htmlspecialchars($team['team_color'])?>44;">
                <?=teamLogo($team,34,13)?>
              </div>
              <div>
                <div class="p-name"><?=htmlspecialchars($team['team_name'])?></div>
                <div class="p-sub"><?=htmlspecialchars($team['coach_name']??'')?></div>
              </div>
            </div>
          </td>
          <?php foreach($filteredEvents as $ev):
            $isLockedCell = !eventScoreVisible(
                (int)$ev['event_id'], $ev['category'],
                $canSeeAllEarly, $canSeePageantEarly,
                $pageantEventsDone, $revealMap
              );
            // scoreMap stores an array of scores (supports 2 teams per dept)
            $scList = $scoreMap[$ev['event_id']][$team['team_id']] ?? [];
            // Only count towards total if not locked
            if (!$isLockedCell) foreach($scList as $sc) $rowTotal += $sc['points_awarded'];
            // Aggregate medals & total pts for display (show combined for multi-slot)
            $cellMedals = []; $cellPts = 0;
            foreach($scList as $sc) {
                if ($sc['rank_place'] >= 1 && $sc['rank_place'] <= 3) $cellMedals[] = $sc['rank_place'];
                $cellPts += (int)$sc['points_awarded'];
            }
          ?>
          <td class="<?=$isLockedCell ? 'cell-pageant-locked' : (!empty($scList) ? 'cell-participated' : '')?>"
              style="text-align:center;vertical-align:middle;">
            <?php if($isLockedCell): ?>
              <span style="font-size:18px;" title="Scoring in progress">🔒</span>
            <?php elseif(!empty($scList)): ?>
              <div class="score-cell">
                <?php if(count($cellMedals) === 1): ?>
                  <div class="medal-icon"><?=$cellMedals[0]==1?'🥇':($cellMedals[0]==2?'🥈':'🥉')?></div>
                <?php elseif(count($cellMedals) > 1): ?>
                  <div style="display:flex;gap:1px;justify-content:center;">
                    <?php foreach($cellMedals as $m): ?>
                      <span style="font-size:14px;line-height:1;"><?=$m==1?'🥇':($m==2?'🥈':'🥉')?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <span class="pts-pill" style="background:<?=htmlspecialchars($team['team_color'])?>">+<?=$cellPts?></span>
              </div>
            <?php else: ?>
              <span style="color:var(--ink-5);font-size:15px;">—</span>
            <?php endif;?>
          </td>
          <?php endforeach;?>
          <td class="cell-total" style="text-align:center;">
            <span class="total-val" style="color:<?=htmlspecialchars($team['team_color'])?>"><?=$rowTotal?></span>
          </td>
          <td style="text-align:center;">
            <div class="rank-badge"><?=$i===0?'🥇':($i===1?'🥈':($i===2?'🥉':$i+1))?></div>
          </td>
        </tr>
        <?php endforeach;?>
      </tbody>
    </table>
  </div>
</div>

<!-- PER CATEGORY BREAKDOWN -->
<?php foreach($allowedCats as $cat):
  if ($catFilter !== 'all' && $catFilter !== $cat) continue;
  $catEvents = array_filter($events, fn($e) => $e['category'] === $cat);
  if (!$catEvents) continue;
  $catMeta = [
    'Sports'         =>['icon'=>'🏃','color'=>'#1e40af','bg'=>'#eff6ff','border'=>'#bfdbfe'],
    'Socio-Cultural' =>['icon'=>'🎨','color'=>'#065f46','bg'=>'#ecfdf5','border'=>'#6ee7b7'],
    'Pageant'        =>['icon'=>'👑','color'=>'#9d174d','bg'=>'#fdf2f8','border'=>'#f9a8d4'],
  ];
  $cm = $catMeta[$cat];
?>
<div class="tab-card cat-section">
  <div class="cat-head" style="background:<?=$cm['bg']?>;border-bottom-color:<?=$cm['border']?>">
    <span class="cat-icon"><?=$cm['icon']?></span>
    <span class="cat-label" style="color:<?=$cm['color']?>"><?=$cat?> Events</span>
    <span class="cat-count" style="color:<?=$cm['color']?>">(<?=count($catEvents)?> events)</span>
  </div>

  <?php foreach($catEvents as $ev):
    $evid = (int)$ev['event_id'];

    // Public viewers: show locked block instead of results if not all judges done
    $isPageantLocked = !eventScoreVisible(
        $evid, $cat,
        $canSeeAllEarly, $canSeePageantEarly,
        $pageantEventsDone, $revealMap
      );

    if ($isPageantLocked): 
      $isAdminLocked = isset($revealMap[$evid]) && (int)$revealMap[$evid] === 1;
    ?>
    <div style="border-bottom:1px solid var(--border);">
      <div class="ev-subhead">
        <span class="ev-name"><?=htmlspecialchars($ev['event_name'])?></span>
        <span class="badge-cat badge-pageant"><?=$cat?></span>
        <span class="badge-status badge-ongoing"><?=$isAdminLocked ? 'Pending Reveal' : 'Scoring in Progress'?></span>
        <span class="ev-meta">📅 <?=$ev['event_date']?></span>
      </div>
      <div class="pageant-locked-block" <?=$isAdminLocked ? 'style="background:linear-gradient(135deg,#1e293b,#0f172a);"' : ''?>>
        <div class="lock-dot" <?=$isAdminLocked ? 'style="background:#f59e0b;"' : ''?>></div>
        <div>
          <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#fff;letter-spacing:.3px;">
            <?php if($isAdminLocked): ?>
              ⏳ Results are ready — will be published by admin soon.
            <?php else: ?>
              Results will be revealed once all judges have finished scoring.
            <?php endif; ?>
          </div>
          <div style="font-size:11px;color:rgba(255,255,255,.55);margin-top:3px;"><?=$isAdminLocked ? 'Stay tuned! 🎉' : 'Check back soon! 👑'?></div>
        </div>
      </div>
    </div>
    <?php continue; endif;

    $evScores = db()->all("
        SELECT s.*,
            CASE WHEN s.participant_type='team' THEN t.team_name ELSE st.full_name END pn,
            CASE WHEN s.participant_type='team' THEN t.team_color ELSE tm.team_color END pc,
            CASE WHEN s.participant_type='team' THEN t.logo_path ELSE tm.logo_path END pl,
            op.team_name op_n,op.team_color op_c,op.logo_path op_l
        FROM scores s
        LEFT JOIN teams t ON s.team_id=t.team_id
        LEFT JOIN students st ON s.student_id=st.student_id
        LEFT JOIN teams tm ON st.team_id=tm.team_id
        LEFT JOIN teams op ON s.opponent_id=op.team_id
        WHERE s.event_id=? ORDER BY s.rank_place ASC
    ", [$evid]);
    if (!$evScores) continue;

    $stCls      = $ev['status']==='Done'?'badge-done':($ev['status']==='Ongoing'?'badge-ongoing':'badge-pending');
    $catBadgeCls= match($cat){'Sports'=>'badge-team','Socio-Cultural'=>'badge-socio','Pageant'=>'badge-pageant',default=>'badge-team'};
    $evJudges   = db()->all("SELECT u.full_name FROM judge_events je JOIN users u ON je.judge_id=u.user_id WHERE je.event_id=?", [$evid]);
    $evJNames   = array_column($evJudges, 'full_name');
  ?>
  <div style="border-bottom:1px solid var(--border);">
    <div class="ev-subhead">
      <span class="ev-name"><?=htmlspecialchars($ev['event_name'])?></span>
      <span class="badge-cat <?=$catBadgeCls?>"><?=$cat?></span>
      <span class="badge-status <?=$stCls?>"><?=$ev['status']?></span>
      <span class="ev-meta">
        📅 <?=$ev['event_date']?>
        <?php if($ev['event_time']):?> · 🕐 <?=substr($ev['event_time'],0,5)?><?php endif;?>
        <?php if($ev['venue']):?> · 📍 <?=htmlspecialchars($ev['venue'])?><?php endif;?>
        · 👨‍⚖️ <?=$evJNames ? htmlspecialchars(implode(', ',$evJNames)) : 'TBA'?>
      </span>
    </div>

    <!-- DESKTOP -->
    <div class="detail-desktop" style="overflow-x:auto;">
      <table class="detail-tbl">
        <thead><tr>
          <th style="text-align:center;width:50px;">Rank</th>
          <th style="text-align:left;">Participant</th>
          <?php if($cat==='Sports'):?>
          <th style="text-align:center;">Score</th>
          <th style="text-align:center;">Opponent</th>
          <th style="text-align:center;">Result</th>
          <?php else:?>
          <th style="text-align:center;">Score / Time</th>
          <?php endif;?>
          <th style="text-align:center;">Points</th>
          <th style="text-align:left;">Remarks</th>
        </tr></thead>
        <tbody>
          <?php foreach($evScores as $sc):
            $ri   = $sc['rank_place']==1?'🥇':($sc['rank_place']==2?'🥈':($sc['rank_place']==3?'🥉':''));
            $pr   = ['team_name'=>$sc['pn'],'team_color'=>$sc['pc'],'logo_path'=>$sc['pl']];
            $or   = ['team_name'=>$sc['op_n'],'team_color'=>$sc['op_c']??'#16a34a','logo_path'=>$sc['op_l']];
            $win  = $sc['opponent_id'] && $sc['raw_score'] > $sc['opponent_score'];
            $draw = $sc['opponent_id'] && $sc['raw_score'] == $sc['opponent_score'];
            $rcBg = $sc['rank_place']==1?'#fef9c3':($sc['rank_place']==2?'#f1f5f9':($sc['rank_place']==3?'#fff7ed':'var(--sf3)'));
          ?>
          <tr>
            <td style="text-align:center;"><div class="rank-circle" style="background:<?=$rcBg?>;"><?=$ri?:$sc['rank_place']?></div></td>
            <td>
              <div class="p-cell">
                <div class="logo-ring-sm" style="width:40px;height:40px;background:<?=htmlspecialchars($sc['pc']??'#16a34a')?>18;border:2px solid <?=htmlspecialchars($sc['pc']??'#16a34a')?>44;"><?=teamLogo($pr,36,13)?></div>
                <div><div class="p-name"><?=htmlspecialchars($sc['pn']??'-')?></div><div class="p-sub"><?=ucfirst($sc['participant_type'])?></div></div>
              </div>
            </td>
            <?php if($cat==='Sports'):?>
            <td style="text-align:center;">
              <?php if($sc['opponent_id']):?><span class="sbox-sm <?=$win?'sbox-win':($draw?'sbox-draw':'sbox-lose')?>" style="font-size:13px;min-width:32px;"><?=(int)$sc['raw_score']?></span>
              <?php else:?><span style="font-weight:700;color:var(--ink);"><?=$sc['raw_score']?></span><?php endif;?>
            </td>
            <td style="text-align:center;">
              <?php if($sc['opponent_id']&&$sc['op_n']):?>
              <div style="display:flex;align-items:center;gap:8px;justify-content:center;">
                <div class="logo-ring-sm" style="width:30px;height:30px;background:<?=htmlspecialchars($sc['op_c']??'#16a34a')?>18;border:1.5px solid <?=htmlspecialchars($sc['op_c']??'#16a34a')?>44;"><?=teamLogo($or,26,10)?></div>
                <div>
                  <div style="font-size:12px;font-weight:700;color:var(--ink-2);"><?=htmlspecialchars($sc['op_n'])?></div>
                  <span class="sbox-sm <?=$win?'sbox-lose':($draw?'sbox-draw':'sbox-win')?>" style="font-size:11px;min-width:28px;"><?=(int)$sc['opponent_score']?></span>
                </div>
              </div>
              <?php else:?><span style="color:var(--ink-5);">—</span><?php endif;?>
            </td>
            <td style="text-align:center;">
              <?php if($sc['opponent_id']):?><span class="result-badge <?=$win?'result-win':($draw?'result-draw':'result-loss')?>"><?=$win?'WIN':($draw?'DRAW':'LOSS')?></span>
              <?php else:?><span style="color:var(--ink-5);">—</span><?php endif;?>
            </td>
            <?php else:?>
            <td style="text-align:center;font-weight:700;color:var(--ink);"><?=$sc['raw_score']?></td>
            <?php endif;?>
            <td style="text-align:center;"><span class="pts-pill" style="background:<?=htmlspecialchars($sc['pc']??'#16a34a');?>;font-size:12px;padding:3px 11px;"><?=$sc['points_awarded']?></span></td>
            <td style="font-size:12px;color:var(--ink-3);"><?=htmlspecialchars($sc['remarks']??'-')?></td>
          </tr>
          <?php endforeach;?>
        </tbody>
      </table>
    </div>

    <!-- MOBILE -->
    <div class="detail-mobile">
      <?php foreach($evScores as $idx=>$sc):
        $ri      = $sc['rank_place']==1?'🥇':($sc['rank_place']==2?'🥈':($sc['rank_place']==3?'🥉':''));
        $rankTxt = $ri ?: ($sc['rank_place'] ? '#'.$sc['rank_place'] : '-');
        $pr      = ['team_name'=>$sc['pn'],'team_color'=>$sc['pc'],'logo_path'=>$sc['pl']];
        $win     = $sc['opponent_id'] && $sc['raw_score'] > $sc['opponent_score'];
        $draw    = $sc['opponent_id'] && $sc['raw_score'] == $sc['opponent_score'];
        $rowBg   = $idx===0?'background:#fffdf0':($idx===1?'background:#fafbfc':($idx===2?'background:#fff9f5':''));
      ?>
      <div class="dm-row" style="<?=$rowBg?>">
        <div class="dm-rank"><?=$rankTxt?></div>
        <div class="dm-logo" style="width:42px;height:42px;background:<?=htmlspecialchars($sc['pc']??'#16a34a')?>18;border:2px solid <?=htmlspecialchars($sc['pc']??'#16a34a')?>44;">
          <?=teamLogo($pr,38,14)?>
        </div>
        <div class="dm-info">
          <div class="dm-name"><?=htmlspecialchars($sc['pn']??'-')?></div>
          <?php if($sc['opponent_id']&&$sc['op_n']):?>
          <div style="font-size:11px;color:var(--ink-4);margin-top:1px;">vs <?=htmlspecialchars($sc['op_n'])?></div>
          <?php endif;?>
          <?php if($sc['remarks']):?><div style="font-size:11px;color:var(--green);font-weight:600;margin-top:1px;"><?=htmlspecialchars($sc['remarks'])?></div><?php endif;?>
          <?php if($sc['opponent_id']):?>
          <div class="dm-score" style="margin-top:5px;">
            <span class="sbox-sm <?=$win?'sbox-win':($draw?'sbox-draw':'sbox-lose')?>"><?=(int)$sc['raw_score']?></span>
            <span class="dm-vs">VS</span>
            <span class="sbox-sm <?=$win?'sbox-lose':($draw?'sbox-draw':'sbox-win')?>"><?=(int)$sc['opponent_score']?></span>
            <span class="result-badge <?=$win?'result-win':($draw?'result-draw':'result-loss')?>" style="margin-left:4px;font-size:10px;padding:2px 7px;"><?=$win?'WIN':($draw?'DRAW':'LOSS')?></span>
          </div>
          <?php elseif($sc['raw_score']):?>
          <div style="font-size:12px;font-weight:700;color:var(--ink-3);margin-top:4px;">Score: <?=$sc['raw_score']?></div>
          <?php endif;?>
        </div>
        <div class="dm-right">
          <div class="dm-pts" style="color:<?=htmlspecialchars($sc['pc']??'#16a34a')?>;"><?=$sc['points_awarded']?></div>
          <div class="dm-pts-lbl">pts</div>
        </div>
      </div>
      <?php endforeach;?>
    </div>
  </div>
  <?php endforeach;?>
</div>
<?php endforeach;?>

<?php if(empty($allScores)):?>
<div class="tab-card">
  <div class="empty-state">
    <div class="e-icon">📋</div>
    <div class="e-msg">No results yet.</div>
    <div class="e-sub">Input scores to see the tabulation.</div>
  </div>
</div>
<?php endif;?>

<script>
(function(){
  const el = document.getElementById('lc');
  if(el){ const n = new Date(); el.textContent = 'Updated ' + n.toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'}); }
})();

// ── Auto-refresh: detect reveal changes for ALL event types ──────────────────
// Polls api/tabulation_status.php every 8s.
// Reloads if: (a) any locked pageant event becomes done+revealed, OR
//             (b) the reveal_hash changes (admin revealed/hid any event).
(function() {
  <?php
  $lockedPageantEids = [];
  foreach ($events as $pev) {
      $peid = (int)$pev['event_id'];
      if (!eventScoreVisible($peid, $pev['category'], $canSeeAllEarly, $canSeePageantEarly, $pageantEventsDone, $revealMap)) {
          $lockedPageantEids[] = $peid;
      }
  }
  // Snapshot of current reveal hash so JS knows when it changes
  $currentRevealHash = md5(json_encode(array_column(
      db()->all("SELECT event_id, COALESCE(reveal_locked,0) rl FROM events ORDER BY event_id"),
      'rl', 'event_id'
  )));
  ?>
  const lockedEids       = <?= json_encode($lockedPageantEids) ?>;
  let   lastRevealHash   = <?= json_encode($currentRevealHash) ?>;

  const POLL_MS = 6000; // check every 6 seconds
  let   timer   = null;

  async function checkDone() {
    try {
      const res  = await fetch('api/tabulation_status.php?t=' + Date.now());
      const data = await res.json();
      if (!data.ok) return;

      // Detect reveal_hash change — covers ALL event types (Sports, Socio, Pageant)
      if (data.reveal_hash && data.reveal_hash !== lastRevealHash) {
        lastRevealHash = data.reveal_hash;
        const lc = document.getElementById('lc');
        if (lc) lc.textContent = 'Results updated! Refreshing…';
        setTimeout(() => location.reload(), 800);
        return;
      }

      // Also check: previously-locked pageant events now done+revealed
      if (lockedEids.length) {
        const nowDone = lockedEids.some(eid => data.done[eid] === true);
        if (nowDone) {
          clearInterval(timer);
          const lc = document.getElementById('lc');
          if (lc) lc.textContent = 'Results unlocked! Refreshing…';
          setTimeout(() => location.reload(), 800);
          return;
        }
      }

      // Update timestamp label
      const lc = document.getElementById('lc');
      if (lc) {
        const n = new Date();
        lc.textContent = 'Live · ' + n.toLocaleTimeString([], {hour:'2-digit', minute:'2-digit'});
      }
    } catch(_) { /* silent fail */ }
  }

  function startPoll() { if (!timer) timer = setInterval(checkDone, POLL_MS); }
  function stopPoll()  { clearInterval(timer); timer = null; }

  document.addEventListener('visibilitychange', () => {
    document.hidden ? stopPoll() : startPoll();
  });

  startPoll();
  checkDone();
})();
</script>

<?php require_once 'includes/footer.php';?>
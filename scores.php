<?php
require_once 'includes/auth.php';
startSession();
requireLogin();
if (IS_PAGEANT_MODE) { header('Location: ' . BASE_URL . '/pageant'); exit; }
if (isPageantJudge()) { header('Location: ' . BASE_URL . '/pageant'); exit; }
if (!isSuperAdmin() && !isJudge()) { header('Location: ' . BASE_URL . '/unauthorized'); exit; }

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';
    if ($a === 'save_score') {
        $eid      = (int)($_POST['event_id']        ?? 0);
        $ptype    = trim($_POST['participant_type']  ?? 'team');
        $pid      = (int)($_POST['participant_id']   ?? 0);
        $deptSlot = max(1, (int)($_POST['dept_slot'] ?? 1));
        $raw      = (float)($_POST['raw_score']      ?? 0);
        $rank     = max(1, (int)($_POST['rank_place'] ?? 1));
        $rem      = trim($_POST['remarks']            ?? '');

        $ptMap = getEventPoints($eid);
        $pts   = (int)($ptMap[$rank] ?? 0);
        $uid   = me()['id'];

        $evRow    = db()->one("SELECT category, max_participants_per_dept FROM events WHERE event_id=?", [$eid]);
        $evCat    = $evRow['category'] ?? '';
        $maxPPD   = (int)($evRow['max_participants_per_dept'] ?? 1);
        $isTeamEvt = ($evCat === 'Sports' && $maxPPD === 1);
        $oppId    = $isTeamEvt ? (int)($_POST['opponent_id'] ?? 0) : 0;
        $oppSc    = ($isTeamEvt && isset($_POST['opponent_score']) && $_POST['opponent_score'] !== '')
                    ? (float)$_POST['opponent_score'] : null;

        if ($isTeamEvt && $oppId && $oppId === $pid) {
            $err = 'A team cannot be its own opponent.';
        } elseif (!isSuperAdmin() && !canAccessEvent($eid)) {
            $err = 'You are not assigned to this event.';
        } elseif (!$eid || !$pid) {
            $err = 'Please select an event and participant.';
        } else {
            upsertScore([
                'event_id'         => $eid,
                'team_id'          => $ptype === 'team'    ? $pid : null,
                'student_id'       => $ptype === 'student' ? $pid : null,
                'dept_slot'        => $deptSlot,
                'participant_type' => $ptype,
                'raw_score'        => $raw,
                'opponent_id'      => $oppId ?: null,
                'opponent_score'   => $oppSc,
                'rank_place'       => $rank,
                'points_awarded'   => $pts,
                'remarks'          => $rem,
                'recorded_by'      => $uid,
            ]);
            updateLeaderboard();
            header('Location: scores?ok=1'); exit;
        }
    }
    if ($a === 'delete_score' && isSuperAdmin()) {
        db()->run("DELETE FROM scores WHERE score_id=?", [(int)$_POST['score_id']]);
        updateLeaderboard();
        header('Location: scores?ok=2'); exit;
    }
    if ($a === 'update_status') {
        $eid = (int)$_POST['event_id'];
        if (isSuperAdmin() || canAccessEvent($eid)) {
            db()->run("UPDATE events SET status=? WHERE event_id=?", [trim($_POST['status']), $eid]);
            header('Location: scores?ok=3'); exit;
        }
    }
}

if (isPageantJudge()) { header('Location: ' . BASE_URL . '/pageant'); exit; }

if (isSuperAdmin()) {
    $events = db()->all("SELECT e.*, COUNT(r.reg_id) rc FROM events e LEFT JOIN event_registrations r ON e.event_id=r.event_id WHERE e.category != 'Pageant' GROUP BY e.event_id ORDER BY e.category ASC, e.event_date ASC");
} else {
    $myIds = myEventIds();
    if (empty($myIds)) { $events = []; }
    else {
        $in = implode(',', array_map('intval', $myIds));
        $events = db()->all("SELECT e.*, COUNT(r.reg_id) rc FROM events e LEFT JOIN event_registrations r ON e.event_id=r.event_id WHERE e.event_id IN ($in) AND e.category != 'Pageant' GROUP BY e.event_id ORDER BY e.category ASC, e.event_date ASC");
    }
}

$allTeams = db()->all("SELECT * FROM teams ORDER BY team_name");
$ptMap    = [1=>10, 2=>7, 3=>5, 4=>3, 5=>1];

if (isSuperAdmin()) {
    $log = db()->all("SELECT s.*, e.event_name, e.category,
        CASE WHEN s.participant_type='team' THEN t.team_name ELSE st.full_name END pn,
        CASE WHEN s.participant_type='team' THEN t.team_color ELSE tm.team_color END pc,
        CASE WHEN s.participant_type='team' THEN t.logo_path ELSE tm.logo_path END pl,
        op.team_name op_n, op.team_color op_c, op.logo_path op_l
        FROM scores s LEFT JOIN events e ON s.event_id=e.event_id
        LEFT JOIN teams t ON s.team_id=t.team_id LEFT JOIN students st ON s.student_id=st.student_id
        LEFT JOIN teams tm ON st.team_id=tm.team_id LEFT JOIN teams op ON s.opponent_id=op.team_id
        ORDER BY s.updated_at DESC LIMIT 60");
} else {
    $myIds = myEventIds() ?: [0];
    $in = implode(',', array_map('intval', $myIds));
    $log = db()->all("SELECT s.*, e.event_name, e.category,
        CASE WHEN s.participant_type='team' THEN t.team_name ELSE st.full_name END pn,
        CASE WHEN s.participant_type='team' THEN t.team_color ELSE tm.team_color END pc,
        CASE WHEN s.participant_type='team' THEN t.logo_path ELSE tm.logo_path END pl,
        op.team_name op_n, op.team_color op_c, op.logo_path op_l
        FROM scores s LEFT JOIN events e ON s.event_id=e.event_id
        LEFT JOIN teams t ON s.team_id=t.team_id LEFT JOIN students st ON s.student_id=st.student_id
        LEFT JOIN teams tm ON st.team_id=tm.team_id LEFT JOIN teams op ON s.opponent_id=op.team_id
        WHERE s.event_id IN ($in)
        ORDER BY s.updated_at DESC LIMIT 40");
}

$msgs = [1=>'Score saved!', 2=>'Score deleted.', 3=>'Status updated.'];
require_once 'includes/header.php';
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
* { box-sizing: border-box; }

:root {
  --ink:    #0f172a;
  --ink2:   #334155;
  --ink3:   #64748b;
  --ink4:   #94a3b8;
  --ink5:   #cbd5e1;
  --sf:     #ffffff;
  --sf2:    #f8fafc;
  --sf3:    #f1f5f9;
  --border: #e2e8f0;
  --green:  #059669;
  --green-l:#f0fdf4;
  --green-b:#bbf7d0;
  --r:      14px;
  --r-sm:   10px;
  --shadow: 0 1px 4px rgba(0,0,0,.06);
  --shadow-md: 0 4px 16px rgba(0,0,0,.08), 0 2px 6px rgba(0,0,0,.04);
}

@keyframes fadeDown { from{opacity:0;transform:translateY(-10px)} to{opacity:1;transform:translateY(0)} }
@keyframes fadeUp   { from{opacity:0;transform:translateY(12px)}  to{opacity:1;transform:translateY(0)} }
@keyframes rowIn    { from{opacity:0;transform:translateX(-4px)}  to{opacity:1;transform:translateX(0)} }
@keyframes spin     { to{transform:rotate(360deg)} }
@keyframes shimmer  { 0%{background-position:200% center} 100%{background-position:-200% center} }
@keyframes pulseDot { 0%,100%{opacity:1;transform:scale(1)} 50%{opacity:.5;transform:scale(.75)} }

/* ── Typography base ── */
body { font-family: 'DM Sans', sans-serif; }

/* ── Page header ── */
.sc-header {
  display: flex; align-items: flex-start; justify-content: space-between;
  flex-wrap: wrap; gap: 12px; margin-bottom: 20px;
  animation: fadeDown .4s ease both;
}
.sc-title {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 28px; font-weight: 900; letter-spacing: -1px;
  color: var(--ink); line-height: 1; text-transform: uppercase;
}
.sc-title em { font-style: normal; color: var(--green); }
.sc-sub { font-size: 13px; color: var(--ink4); margin-top: 5px; }

/* ── Toast ── */
.sc-toast {
  display: flex; align-items: center; gap: 9px;
  padding: 12px 16px; border-radius: var(--r-sm);
  font-weight: 600; font-size: 13px; margin-bottom: 16px;
  animation: fadeDown .3s ease both;
}
.sc-toast.ok  { background: var(--green-l); border: 1.5px solid var(--green-b); color: #15803d; }
.sc-toast.err { background: #fef2f2; border: 1.5px solid #fca5a5; color: #b91c1c; }

/* ── Step bar ── */
.step-bar { display: flex; align-items: center; margin-bottom: 18px; animation: fadeDown .4s ease .05s both; }
.step-item { display: flex; align-items: center; gap: 7px; flex: 1; }
.step-num  {
  width: 28px; height: 28px; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-weight: 900; font-size: 13px; flex-shrink: 0;
  transition: all .2s ease;
}
.step-num.active  { background: var(--green); color: #fff; box-shadow: 0 0 0 4px rgba(5,150,105,.15); }
.step-num.done    { background: var(--green-l); color: var(--green); border: 2px solid var(--green-b); }
.step-num.pending { background: var(--sf3); color: var(--ink4); border: 2px solid var(--border); }
.step-label { font-size: 12px; font-weight: 700; color: var(--ink3); white-space: nowrap; }
.step-label.active { color: var(--green); }
.step-connector { flex: 1; height: 2px; background: var(--border); margin: 0 8px; }
.step-connector.done { background: var(--green-b); }

/* ── Back button ── */
.back-btn {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 6px 13px; border-radius: 8px; border: 1.5px solid var(--border);
  background: var(--sf); color: var(--ink3);
  font-family: 'DM Sans', sans-serif; font-size: 12px; font-weight: 700;
  cursor: pointer; text-decoration: none; transition: all .13s;
}
.back-btn:hover { border-color: var(--green-b); color: var(--green); background: var(--green-l); }

/* ── Event cards (Step 1) ── */
.evt-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
  gap: 12px;
}
.evt-card {
  background: var(--sf); border: 2px solid var(--border);
  border-radius: var(--r); cursor: pointer;
  transition: all .15s ease; animation: fadeUp .4s ease both;
  box-shadow: var(--shadow); position: relative; overflow: hidden;
}
.evt-card::after {
  content: '';
  position: absolute; top: 0; left: 0; right: 0; height: 3px;
  background: linear-gradient(90deg, #10b981, #059669);
  transform: scaleX(0); transition: transform .2s ease;
}
.evt-card:hover { border-color: var(--green-b); background: var(--green-l); transform: translateY(-2px); box-shadow: var(--shadow-md); }
.evt-card:hover::after { transform: scaleX(1); }
.evt-card.selected { border-color: var(--green); background: var(--green-l); }
.evt-card.selected::after { transform: scaleX(1); }

/* Event card image */
.evt-card-img {
  width: 100%; height: 90px; object-fit: cover; display: block;
  border-bottom: 1px solid var(--border);
}
.evt-card-img-placeholder {
  width: 100%; height: 60px;
  display: flex; align-items: center; justify-content: center;
  font-size: 28px; opacity: .3;
}
.evt-card-body { padding: 14px; }

.evt-name {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-weight: 800; font-size: 14.5px; color: var(--ink);
  letter-spacing: -.2px; margin-bottom: 4px; line-height: 1.25;
}

/* ── Section card ── */
.sc-card {
  background: var(--sf); border: 1px solid var(--border);
  border-radius: var(--r); box-shadow: var(--shadow-md);
  overflow: hidden; animation: fadeUp .35s ease both; position: relative;
}
.sc-card::before {
  content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
  background: linear-gradient(90deg, transparent, var(--green), transparent);
}
.sc-card-head {
  display: flex; align-items: center; justify-content: space-between;
  padding: 15px 18px; border-bottom: 1px solid var(--border); background: var(--sf2);
}
.sc-card-title {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-weight: 800; font-size: 14px; color: var(--ink); letter-spacing: .3px; text-transform: uppercase;
}

/* ── Participant cards ── */
.part-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 9px; padding: 14px; }
.part-card {
  display: flex; align-items: center; gap: 11px;
  padding: 12px; border-radius: var(--r-sm);
  border: 2px solid var(--border); background: var(--sf);
  cursor: pointer; transition: all .15s; position: relative;
}
.part-card:hover  { border-color: var(--green-b); background: var(--green-l); transform: translateY(-1px); }
.part-card.has-score { border-color: var(--green-b); }
.part-logo { border-radius: 50%; overflow: hidden; flex-shrink: 0; box-shadow: var(--shadow); transition: transform .15s; display: flex; align-items: center; justify-content: center; }
.part-card:hover .part-logo { transform: scale(1.08); }
.part-name { font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 800; font-size: 14px; color: var(--ink); }
.part-sub  { font-size: 11.5px; color: var(--ink4); margin-top: 1px; }
.has-score-badge {
  display: inline-flex; align-items: center; gap: 3px;
  background: var(--green-l); color: #15803d; border: 1px solid var(--green-b);
  padding: 2px 8px; border-radius: 6px; font-size: 10px; font-weight: 700; margin-top: 5px;
}

/* ── Selected bars ── */
.sel-bar {
  display: flex; align-items: center; gap: 11px;
  padding: 13px 18px; border-bottom: 1px solid var(--border); background: var(--sf2);
}
.sel-bar-title { font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 800; font-size: 14px; color: var(--ink); }
.sel-bar-sub   { font-size: 12px; color: var(--ink4); margin-top: 1px; }

/* ── H2H Score UI ── */
.h2h-wrap { padding: 18px; background: linear-gradient(135deg, var(--sf2), var(--sf)); border-bottom: 1px solid var(--border); }
.h2h-row  { display: grid; grid-template-columns: 1fr 52px 1fr; gap: 8px; align-items: end; margin-bottom: 14px; }
.h2h-team-label { text-align: center; font-size: 10.5px; font-weight: 700; color: var(--ink4); letter-spacing: .8px; text-transform: uppercase; margin-bottom: 5px; }
.inp-score {
  width: 100%; padding: 14px 10px;
  border: 2px solid var(--ink5); border-radius: var(--r-sm);
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 34px; font-weight: 900; color: var(--ink);
  text-align: center; background: var(--sf);
  transition: border-color .15s, box-shadow .15s; box-sizing: border-box;
}
.inp-score:focus { outline: none; border-color: var(--green); box-shadow: 0 0 0 3px rgba(5,150,105,.1); }
.vs-badge {
  height: 52px; display: flex; align-items: center; justify-content: center;
  background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
  border-radius: var(--r-sm); border: 1.5px solid var(--border);
  font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 900; font-size: 15px; color: var(--ink4);
}

/* ── Opp grid ── */
.opp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(80px, 1fr)); gap: 7px; }
.opp-card {
  display: flex; flex-direction: column; align-items: center; gap: 5px;
  padding: 10px 6px; border-radius: var(--r-sm);
  border: 2px solid var(--border); background: var(--sf);
  cursor: pointer; transition: all .13s;
  font-size: 11px; font-weight: 700; color: var(--ink3); text-align: center;
}
.opp-card:hover   { border-color: var(--green-b); background: var(--green-l); transform: translateY(-1px); }
.opp-card.selected{ border-color: var(--green); background: var(--green-l); }
.opp-card.disabled{ opacity: .35; cursor: not-allowed; pointer-events: none; }
.opp-logo { width: 46px; height: 46px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 900; font-size: 15px; }

/* ── Score form wrap ── */
.sc-form-wrap { padding: 18px; display: flex; flex-direction: column; gap: 16px; }
.f-label { display: block; font-size: 10.5px; font-weight: 700; color: var(--ink4); letter-spacing: .6px; text-transform: uppercase; margin-bottom: 6px; }
.f-input {
  width: 100%; padding: 9px 13px; border: 1.5px solid var(--ink5); border-radius: var(--r-sm);
  font-family: 'DM Sans', sans-serif; font-size: 13.5px; color: var(--ink);
  background: var(--sf); transition: border-color .15s, box-shadow .15s;
}
.f-input:focus { outline: none; border-color: var(--green); box-shadow: 0 0 0 3px rgba(5,150,105,.1); }
.f-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

/* ── Rank grid ── */
.rank-grid { display: grid; grid-template-columns: repeat(5,1fr); gap: 7px; }
.rank-opt {
  display: flex; flex-direction: column; align-items: center; gap: 3px;
  padding: 10px 4px; border-radius: var(--r-sm);
  border: 2px solid var(--border); background: var(--sf);
  cursor: pointer; transition: all .12s; text-align: center;
}
.rank-opt:hover   { border-color: var(--green-b); background: var(--green-l); }
.rank-opt.selected{ border-color: var(--green); background: var(--green-l); }
.rank-icon  { font-size: 20px; line-height: 1; }
.rank-pts   { font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 900; font-size: 13px; color: var(--green); }
.rank-label { font-size: 10px; font-weight: 700; color: var(--ink4); }

/* ── Update notice ── */
.update-notice {
  display: flex; align-items: center; gap: 8px;
  padding: 10px 14px; border-radius: var(--r-sm);
  background: #eff6ff; border: 1.5px solid #bfdbfe; color: #1d4ed8;
  font-size: 12.5px; font-weight: 600;
}

/* ── Submit button ── */
.sc-submit {
  width: 100%; padding: 13px; border-radius: 12px; border: none; cursor: pointer;
  font-family: 'Plus Jakarta Sans', sans-serif; font-size: 15px; font-weight: 800;
  color: #fff; background: linear-gradient(135deg, #059669, #047857);
  display: flex; align-items: center; justify-content: center; gap: 8px;
  box-shadow: 0 4px 16px rgba(5,150,105,.3), inset 0 1px 0 rgba(255,255,255,.15);
  transition: all .2s;
}
.sc-submit:hover { background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 8px 24px rgba(5,150,105,.4); transform: translateY(-1px); }

/* ── Score log ── */
.log-card {
  margin-top: 24px; background: var(--sf); border: 1px solid var(--border);
  border-radius: var(--r); box-shadow: var(--shadow-md); overflow: hidden;
}
.log-tbl { width: 100%; border-collapse: collapse; min-width: 520px; }
.log-tbl thead th {
  background: var(--sf3); color: var(--ink4);
  font-family: 'Plus Jakarta Sans', sans-serif; font-size: 10.5px; font-weight: 700;
  letter-spacing: .9px; text-transform: uppercase;
  padding: 10px 14px; border-bottom: 2px solid var(--ink5); white-space: nowrap;
}
.log-tbl tbody tr { animation: rowIn .35s ease both; transition: background .1s; }
<?php for($i=1;$i<=60;$i++) echo ".log-tbl tbody tr:nth-child($i){animation-delay:".($i*.02)."s}\n"; ?>
.log-tbl tbody tr:hover td { background: var(--green-l); }
.log-tbl tbody td { padding: 12px 14px; border-bottom: 1px solid var(--border); vertical-align: middle; font-size: 13px; }
.log-tbl tbody tr:last-child td { border-bottom: 0; }

/* Score boxes */
.sbox { display:inline-flex;align-items:center;justify-content:center;min-width:30px;padding:2px 7px;border-radius:6px;font-weight:800;font-size:12.5px; }
.sw { background:#dcfce7;color:#166534; }
.sl { background:#fee2e2;color:#991b1b; }
.sd { background:#fef9c3;color:#854d0e; }

/* Pills */
.pill-sc { display:inline-flex;align-items:center;gap:3px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap; }

/* Spinner */
.spinner { animation: spin 1s linear infinite; display: inline-block; }

/* Status dot */
.sdot { width: 6px; height: 6px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
.sdot-ongoing { background: #3b82f6; animation: pulseDot 2s ease-in-out infinite; }
.sdot-done    { background: #22c55e; }
.sdot-upcoming{ background: #f59e0b; }

@media (max-width: 640px) {
  .sc-header { flex-direction: column; align-items: flex-start; gap: 8px; }
  .sc-title  { font-size: 22px; }
  .step-label{ display: none; }
  .evt-grid  { grid-template-columns: 1fr; }
  .part-grid { grid-template-columns: 1fr; }
  .h2h-row   { grid-template-columns: 1fr 38px 1fr; }
  .inp-score { font-size: 28px; padding: 12px 8px; }
  .vs-badge  { height: 44px; font-size: 12px; }
  .opp-grid  { grid-template-columns: repeat(auto-fill, minmax(72px, 1fr)); }
  .rank-grid { grid-template-columns: repeat(5, 1fr); }
  .f-grid-2  { grid-template-columns: 1fr; }
  .log-card  { margin-top: 18px; }
}
@media print { .no-print { display:none!important; } }
</style>

<!-- PAGE HEADER -->
<div class="sc-header no-print">
  <div>
    <h1 class="sc-title"><?=isSuperAdmin()?'SCORE <em>INPUT</em>':'MY <em>EVENTS</em>'?></h1>
    <p class="sc-sub"><?=isSuperAdmin()?'All events — score any event as Super Admin':'Your assigned events — tap to score'?></p>
  </div>
  <?php if(isSuperAdmin()):?>
  <a href="admin/registrations" class="back-btn">
    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/></svg>
    Registrations
  </a>
  <?php endif;?>
</div>

<?php if(isset($_GET['ok'])):?>
<div class="sc-toast ok no-print">
  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
  <?=$msgs[(int)$_GET['ok']]??'Done!'?>
</div>
<?php endif;?>
<?php if($err):?>
<div class="sc-toast err">
  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
  <?=htmlspecialchars($err)?>
</div>
<?php endif;?>

<?php if(empty($events)): ?>
<div class="sc-card" style="padding:60px 24px;text-align:center;">
  <div style="font-size:44px;margin-bottom:12px;">📋</div>
  <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:17px;color:#334155;margin-bottom:6px;">No Events Assigned</div>
  <p style="color:#94a3b8;font-size:13px;">Contact the Super Admin to assign events to your account.</p>
</div>
<?php require_once 'includes/footer.php'; exit; ?>
<?php endif; ?>

<!-- STEP BAR -->
<div class="step-bar no-print" id="stepBar">
  <div class="step-item">
    <div class="step-num active" id="sn1">1</div>
    <span class="step-label active" id="sl1">Select Event</span>
  </div>
  <div class="step-connector" id="sc1"></div>
  <div class="step-item">
    <div class="step-num pending" id="sn2">2</div>
    <span class="step-label" id="sl2">Participant</span>
  </div>
  <div class="step-connector" id="sc2"></div>
  <div class="step-item">
    <div class="step-num pending" id="sn3">3</div>
    <span class="step-label" id="sl3">Enter Score</span>
  </div>
</div>

<!-- ══ STEP 1: EVENT CARDS ══ -->
<div id="step1">
  <div class="evt-grid">
    <?php
    $catIco = ['Sports'=>'🏃','Socio-Cultural'=>'🎨','Pageant'=>'👑'];
    foreach($events as $idx=>$ev):
      $scored = db()->one("SELECT COUNT(*) c FROM scores WHERE event_id=?", [$ev['event_id']])['c'];
      $stDot  = ['Done'=>'sdot-done','Ongoing'=>'sdot-ongoing','Upcoming'=>'sdot-upcoming'][$ev['status']] ?? 'sdot-upcoming';
      $catCls = ['Sports'=>'background:#dbeafe;color:#1d4ed8','Socio-Cultural'=>'background:#d1fae5;color:#065f46','Pageant'=>'background:#fce7f3;color:#9d174d'][$ev['category']] ?? 'background:#dbeafe;color:#1d4ed8';
      $stCls  = ['Done'=>'background:#dcfce7;color:#166534','Ongoing'=>'background:#dbeafe;color:#1e40af','Upcoming'=>'background:#f1f5f9;color:#64748b'][$ev['status']] ?? 'background:#f1f5f9;color:#64748b';
    ?>
    <div class="evt-card" id="evtCard_<?=$ev['event_id']?>"
         style="animation-delay:<?=($idx*.04)?>s"
         onclick="selectEvent(<?=$ev['event_id']?>,<?=htmlspecialchars(json_encode($ev))?>,<?=$ev['rc']?>)">

      <!-- Event banner image if available -->
      <?php if(!empty($ev['image_path'])): ?>
      <img src="<?=BASE_URL?>/uploads/events/<?=htmlspecialchars($ev['image_path'])?>"
           alt="<?=htmlspecialchars($ev['event_name'])?>"
           class="evt-card-img"
           onerror="this.style.display='none'">
      <?php else: ?>
      <div class="evt-card-img-placeholder" style="background:linear-gradient(135deg,#f1f5f9,#e8f0fe);">
        <?=$catIco[$ev['category']]??'📋'?>
      </div>
      <?php endif; ?>

      <div class="evt-card-body">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:6px;margin-bottom:8px;">
          <span style="font-size:20px;line-height:1;flex-shrink:0;"><?=$catIco[$ev['category']]??'📋'?></span>
          <div style="display:flex;gap:4px;flex-wrap:wrap;justify-content:flex-end;">
            <span style="padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:700;<?=$stCls?>"><?=$ev['status']?></span>
            <?php if($scored>0):?><span style="background:var(--green-l);color:var(--green);border:1px solid var(--green-b);padding:2px 7px;border-radius:999px;font-size:10px;font-weight:700;">✓ <?=$scored?></span><?php endif;?>
          </div>
        </div>

        <div class="evt-name"><?=htmlspecialchars($ev['event_name'])?></div>

        <div style="display:flex;flex-wrap:wrap;gap:4px;align-items:center;margin:6px 0 9px;">
          <span style="padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:700;<?=$catCls?>"><?=$ev['category']?></span>
          <?php if($ev['event_date']):?><span style="font-size:11.5px;color:var(--ink4);"><?=date('M d',strtotime($ev['event_date']))?></span><?php endif;?>
        </div>

        <div style="display:flex;align-items:center;justify-content:space-between;font-size:12px;">
          <span style="color:var(--ink3);">📍 <?=htmlspecialchars($ev['venue']??'TBA')?></span>
          <span style="color:var(--green);font-weight:700;"><?=$ev['rc']?> reg →</span>
        </div>

        <!-- Status quick-change -->
        <?php if(isSuperAdmin() || canAccessEvent($ev['event_id'])):?>
        <form method="POST" style="margin-top:10px;padding-top:10px;border-top:1px solid var(--border);" onclick="event.stopPropagation()">
          <input type="hidden" name="action" value="update_status">
          <input type="hidden" name="event_id" value="<?=$ev['event_id']?>">
          <div style="display:flex;align-items:center;gap:8px;">
            <span style="font-size:10.5px;font-weight:700;color:var(--ink4);text-transform:uppercase;letter-spacing:.5px;">Status</span>
            <select name="status" onchange="this.form.submit()" class="f-input" style="flex:1;padding:5px 9px;font-size:12px;">
              <option <?=$ev['status']==='Upcoming'?'selected':''?>>Upcoming</option>
              <option <?=$ev['status']==='Ongoing'?'selected':''?>>Ongoing</option>
              <option <?=$ev['status']==='Done'?'selected':''?>>Done</option>
            </select>
          </div>
        </form>
        <?php endif;?>
      </div>
    </div>
    <?php endforeach;?>
  </div>
</div>

<!-- ══ STEP 2: PARTICIPANT SELECTION ══ -->
<div id="step2" style="display:none;">
  <div class="sc-card">
    <div class="sc-card-head">
      <span class="sc-card-title">Select Participant</span>
      <button onclick="goStep(1)" class="back-btn">
        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
        Back
      </button>
    </div>
    <div class="sel-bar" id="selEvtBar"></div>
    <div id="partLoading" style="display:none;text-align:center;padding:40px;color:var(--ink4);">
      <svg class="spinner" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
      <div style="margin-top:8px;font-size:13px;">Loading participants…</div>
    </div>
    <div id="noReg" style="display:none;padding:18px;">
      <div style="padding:14px;border-radius:var(--r-sm);background:#fef3c7;border:1.5px solid #fde68a;color:#92400e;font-size:13px;font-weight:600;text-align:center;">
        No participants registered for this event.
        <?php if(isSuperAdmin()):?><br><a href="admin/registrations" style="color:#92400e;font-weight:700;text-decoration:underline;margin-top:4px;display:inline-block;">Register participants →</a><?php endif;?>
      </div>
    </div>
    <div class="part-grid" id="partGrid" style="display:none;"></div>
  </div>
</div>

<!-- ══ STEP 3: SCORE FORM ══ -->
<div id="step3" style="display:none;">
  <div class="sc-card">
    <div class="sc-card-head">
      <span class="sc-card-title">Enter Score</span>
      <button onclick="goStep(2)" class="back-btn">
        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
        Back
      </button>
    </div>

    <div class="sel-bar" id="selPartBar"></div>

    <div id="updateNotice" style="display:none;padding:0 18px;padding-top:14px;">
      <div class="update-notice">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.5 2v6h-6"/><path d="M2.5 12a10 10 0 0 1 18.5-6l.5 2"/></svg>
        Existing score found — pre-filled. Submit to update.
      </div>
    </div>

    <form method="POST" id="scoreForm">
      <input type="hidden" name="action" value="save_score">
      <input type="hidden" name="event_id" id="f_event_id">
      <input type="hidden" name="participant_type" id="f_ptype">
      <input type="hidden" name="participant_id" id="f_pid">
      <input type="hidden" name="dept_slot" id="f_dept_slot" value="1">
      <input type="hidden" name="raw_score" id="f_raw_score" value="0">
      <input type="hidden" name="opponent_id" id="f_opp_id" value="">

      <!-- H2H Section -->
      <div id="h2hSection" style="display:none;">
        <div class="h2h-wrap">
          <div style="font-size:10.5px;font-weight:700;color:var(--ink4);text-transform:uppercase;letter-spacing:.8px;margin-bottom:12px;">⚡ Head-to-Head Score</div>
          <div class="h2h-row">
            <div>
              <div class="h2h-team-label" id="myTeamLabel">My Team</div>
              <input type="number" id="vis_my_score" inputmode="decimal" min="0" step="0.01"
                     placeholder="0" class="inp-score" oninput="syncRaw(this.value)" onchange="syncRaw(this.value)">
            </div>
            <div>
              <div class="h2h-team-label">&nbsp;</div>
              <div class="vs-badge">VS</div>
            </div>
            <div>
              <div class="h2h-team-label" id="oppTeamLabel">Opponent</div>
              <input type="number" name="opponent_score" id="vis_opp_score" inputmode="decimal" min="0" step="0.01"
                     placeholder="0" class="inp-score">
            </div>
          </div>

          <div>
            <div style="font-size:10.5px;font-weight:700;color:var(--ink4);text-transform:uppercase;letter-spacing:.8px;margin-bottom:7px;">Select Opponent</div>
            <div class="opp-grid" id="oppGrid">
              <?php foreach($allTeams as $t):?>
              <div class="opp-card" id="oppCard_<?=$t['team_id']?>"
                   data-id="<?=$t['team_id']?>" data-name="<?=htmlspecialchars($t['team_name'])?>"
                   onclick="selectOpponent(<?=$t['team_id']?>, <?=htmlspecialchars(json_encode($t['team_name']))?>, this)">
                <div class="opp-logo" style="width:44px;height:44px;background:<?=htmlspecialchars($t['team_color'])?>1a;border:2px solid <?=htmlspecialchars($t['team_color'])?>44;">
                  <?php if($t['logo_path']):?>
                  <img src="<?=htmlspecialchars(UPLOAD_URL.$t['logo_path'])?>" style="width:40px;height:40px;border-radius:50%;object-fit:cover;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                  <span style="display:none;color:<?=htmlspecialchars($t['team_color']);?>;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:13px;"><?=strtoupper(substr($t['team_name'],0,2))?></span>
                  <?php else:?>
                  <span style="color:<?=htmlspecialchars($t['team_color']);?>;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:13px;"><?=strtoupper(substr($t['team_name'],0,2))?></span>
                  <?php endif;?>
                </div>
                <?=htmlspecialchars($t['team_name'])?>
              </div>
              <?php endforeach;?>
              <div class="opp-card" id="oppCard_0" data-id="0" data-name="N/A" onclick="selectOpponent(0,'N/A',this)">
                <div class="opp-logo" style="width:44px;height:44px;background:var(--sf3);border:2px solid var(--border);">
                  <span style="color:var(--ink4);font-size:14px;">—</span>
                </div>
                No Opponent
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Individual Section -->
      <div id="indivSection" style="display:none;">
        <div id="pageantNotice" style="display:none;padding:16px 18px;background:#fdf2f8;border-bottom:1px solid #f9a8d4;">
          <div style="display:flex;align-items:center;gap:10px;">
            <span style="font-size:22px;">👑</span>
            <div>
              <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:14px;color:#9d174d;">This is a Pageant event</div>
              <div style="font-size:12px;color:#be185d;margin-top:2px;">Use the Pageant Scoring page for criteria-based scoring.</div>
            </div>
            <a href="pageant" style="margin-left:auto;display:inline-flex;align-items:center;gap:5px;padding:6px 12px;border-radius:9px;background:#be185d;color:#fff;font-size:12px;font-weight:700;text-decoration:none;white-space:nowrap;flex-shrink:0;">Go to Pageant →</a>
          </div>
        </div>
        <div style="padding:18px;border-bottom:1px solid var(--border);">
          <div style="font-size:10.5px;font-weight:700;color:var(--ink4);text-transform:uppercase;letter-spacing:.8px;margin-bottom:10px;" id="indivSectionLabel">⏱ Score / Time</div>
          <label class="f-label" id="indivScoreLabel">Score / Time / Result</label>
          <input type="number" id="vis_indiv_score" inputmode="decimal" min="0" step="0.01"
                 placeholder="e.g. 10.25" class="inp-score" style="font-size:38px;padding:16px;"
                 oninput="syncRaw(this.value)" onchange="syncRaw(this.value)">
        </div>
      </div>

      <!-- Rank + Points + Submit -->
      <div class="sc-form-wrap">
        <div>
          <label class="f-label">Rank / Place</label>
          <div class="rank-grid" id="rankGrid">
            <?php
            $rIcons  = ['🥇','🥈','🥉','4th','5th'];
            $rLabels = ['1st','2nd','3rd','4th','5th'];
            foreach($ptMap as $r=>$p):?>
            <div class="rank-opt <?=$r===1?'selected':''?>" onclick="selectRank(<?=$r?>,this)">
              <div class="rank-icon"><?=$rIcons[$r-1]?></div>
              <div class="rank-pts" id="rankPts_<?=$r?>"><?=$p?></div>
              <div class="rank-label"><?=$rLabels[$r-1]?></div>
            </div>
            <?php endforeach;?>
          </div>
          <input type="hidden" name="rank_place" id="f_rank" value="1">
        </div>

        <div>
          <label class="f-label">Remarks / Notes</label>
          <input type="text" name="remarks" id="f_remarks" class="f-input" placeholder="e.g. Finals, Semi-final, 10.2s…">
        </div>

        <button type="submit" class="sc-submit">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
          Save Score
        </button>
      </div>
    </form>
  </div>
</div>

<!-- ══ SCORE LOG ══ -->
<?php if($log):?>
<div class="log-card">
  <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border);background:var(--sf2);">
    <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:14px;color:var(--ink);letter-spacing:.3px;text-transform:uppercase;">Score Log <?=isModerator()?'· My Events':''?></span>
    <span style="font-size:12px;color:var(--ink4);background:var(--sf3);padding:2px 10px;border-radius:20px;font-weight:700;"><?=count($log)?></span>
  </div>
  <div style="overflow-x:auto;">
    <table class="log-tbl">
      <thead><tr>
        <th style="text-align:left;">Participant / Event</th>
        <th style="text-align:center;">Rank</th>
        <th style="text-align:center;">Score</th>
        <th style="text-align:center;">Opponent</th>
        <th style="text-align:right;">Pts</th>
        <?php if(isSuperAdmin()):?><th></th><?php endif;?>
      </tr></thead>
      <tbody>
        <?php foreach($log as $s):
          $win  = $s['opponent_id'] && $s['raw_score'] > $s['opponent_score'];
          $draw = $s['opponent_id'] && $s['raw_score'] == $s['opponent_score'];
        ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:10px;">
              <div style="width:36px;height:36px;border-radius:50%;overflow:hidden;flex-shrink:0;
                   background:<?=htmlspecialchars($s['pc']??'#16a34a')?>1a;
                   border:2px solid <?=htmlspecialchars($s['pc']??'#16a34a')?>44;
                   display:flex;align-items:center;justify-content:center;box-shadow:0 2px 6px rgba(0,0,0,.07);">
                <?php if($s['pl']):?>
                <img src="<?=htmlspecialchars(UPLOAD_URL.$s['pl'])?>" style="width:32px;height:32px;object-fit:cover;border-radius:50%;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                <span style="display:none;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:13px;color:<?=htmlspecialchars($s['pc']??'#16a34a')?>"><?=strtoupper(substr($s['pn']??'?',0,2))?></span>
                <?php else:?>
                <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:13px;color:<?=htmlspecialchars($s['pc']??'#16a34a')?>"><?=strtoupper(substr($s['pn']??'?',0,2))?></span>
                <?php endif;?>
              </div>
              <div>
                <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:13.5px;color:var(--ink);"><?=htmlspecialchars($s['pn']??'-')?></div>
                <div style="font-size:11px;color:var(--ink4);"><?=htmlspecialchars($s['event_name']??'')?></div>
                <?php if($s['remarks']):?><div style="font-size:10.5px;color:var(--green);font-weight:600;"><?=htmlspecialchars($s['remarks'])?></div><?php endif;?>
              </div>
            </div>
          </td>
          <td style="text-align:center;font-size:20px;"><?=$s['rank_place']==1?'🥇':($s['rank_place']==2?'🥈':($s['rank_place']==3?'🥉':($s['rank_place']??'-')))?></td>
          <td style="text-align:center;">
            <?php if($s['opponent_id']):?>
            <div style="display:flex;align-items:center;justify-content:center;gap:4px;">
              <span class="sbox <?=$win?'sw':($draw?'sd':'sl')?>"><?=(int)$s['raw_score']?></span>
              <span style="font-size:9px;font-weight:800;color:var(--ink4);background:var(--sf3);padding:1px 5px;border-radius:4px;">VS</span>
              <span class="sbox <?=$win?'sl':($draw?'sd':'sw')?>"><?=(int)$s['opponent_score']?></span>
            </div>
            <?php else:?><span style="font-weight:700;color:var(--ink);"><?=$s['raw_score']?></span><?php endif;?>
          </td>
          <td style="text-align:center;">
            <?php if($s['op_n']):?>
            <div style="display:flex;align-items:center;justify-content:center;gap:6px;">
              <div style="width:26px;height:26px;border-radius:50%;overflow:hidden;flex-shrink:0;
                   background:<?=htmlspecialchars($s['op_c']??'#64748b')?>1a;
                   border:1.5px solid <?=htmlspecialchars($s['op_c']??'#64748b')?>44;
                   display:flex;align-items:center;justify-content:center;">
                <?php if($s['op_l']):?>
                <img src="<?=htmlspecialchars(UPLOAD_URL.$s['op_l'])?>" style="width:22px;height:22px;object-fit:cover;border-radius:50%;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                <span style="display:none;font-weight:900;font-size:10px;color:<?=htmlspecialchars($s['op_c']??'#64748b')?>"><?=strtoupper(substr($s['op_n'],0,2))?></span>
                <?php else:?>
                <span style="font-weight:900;font-size:10px;color:<?=htmlspecialchars($s['op_c']??'#64748b')?>"><?=strtoupper(substr($s['op_n'],0,2))?></span>
                <?php endif;?>
              </div>
              <span style="font-size:12px;font-weight:700;color:var(--ink2);"><?=htmlspecialchars($s['op_n'])?></span>
            </div>
            <?php else:?><span style="color:var(--ink5);">—</span><?php endif;?>
          </td>
          <td style="text-align:right;">
            <span style="display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:800;color:#fff;background:<?=htmlspecialchars($s['pc']??'#059669')?>;"><?=$s['points_awarded']?></span>
          </td>
          <?php if(isSuperAdmin()):?>
          <td>
            <form method="POST" onsubmit="return confirm('Delete this score?')">
              <input type="hidden" name="action" value="delete_score">
              <input type="hidden" name="score_id" value="<?=$s['score_id']?>">
              <button style="display:inline-flex;align-items:center;justify-content:center;width:29px;height:29px;border-radius:7px;border:1.5px solid #fecaca;background:#fff0f0;color:#dc2626;cursor:pointer;transition:all .13s;" onmouseover="this.style.background='#fee2e2'" onmouseout="this.style.background='#fff0f0'">
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
              </button>
            </form>
          </td>
          <?php endif;?>
        </tr>
        <?php endforeach;?>
      </tbody>
    </table>
  </div>
</div>
<?php endif;?>

<script>
const allTeams     = <?=json_encode($allTeams)?>;
const defaultPtMap = <?=json_encode($ptMap)?>;
let currentPtMap   = {...defaultPtMap};
let currentEvt     = null;
let currentCat     = '';
let selectedPid    = null;

function goStep(n) {
  document.getElementById('step1').style.display = n===1 ? '' : 'none';
  document.getElementById('step2').style.display = n===2 ? '' : 'none';
  document.getElementById('step3').style.display = n===3 ? '' : 'none';
  for (let i=1;i<=3;i++) {
    const num = document.getElementById('sn'+i);
    const lbl = document.getElementById('sl'+i);
    const con = document.getElementById('sc'+i);
    if (i < n)  { num.className='step-num done';    lbl.className='step-label'; }
    if (i===n)  { num.className='step-num active';  lbl.className='step-label active'; }
    if (i > n)  { num.className='step-num pending'; lbl.className='step-label'; }
    if (con && i < n) con.className='step-connector done';
    if (con && i >= n) con.className='step-connector';
  }
  window.scrollTo({top:0,behavior:'smooth'});
}

function syncRaw(v) {
  document.getElementById('f_raw_score').value = parseFloat(v) >= 0 ? v : '0';
}

document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('scoreForm');
  if (form) {
    form.addEventListener('submit', function() {
      const isTeam = document.getElementById('h2hSection').style.display !== 'none';
      const v = isTeam
        ? (document.getElementById('vis_my_score')?.value ?? '')
        : (document.getElementById('vis_indiv_score')?.value ?? '');
      document.getElementById('f_raw_score').value = v !== '' ? v : '0';
      const rankEl = document.getElementById('f_rank');
      if (!rankEl.value) rankEl.value = '1';
    });
  }
});

function selectRank(r, el) {
  document.querySelectorAll('.rank-opt').forEach(o=>o.classList.remove('selected'));
  el.classList.add('selected');
  document.getElementById('f_rank').value = r;
}

function updateRankGrid() {
  for (let r=1;r<=5;r++) {
    const el = document.getElementById('rankPts_'+r);
    if (el) el.textContent = currentPtMap[r] ?? 0;
  }
}

function selectOpponent(id, name, el) {
  document.querySelectorAll('.opp-card').forEach(c=>c.classList.remove('selected'));
  el.classList.add('selected');
  document.getElementById('f_opp_id').value = id || '';
  document.getElementById('oppTeamLabel').textContent = id ? name : 'Opponent';
}

function filterOpponentCards(participantTeamId) {
  document.querySelectorAll('.opp-card').forEach(card => {
    const cid = parseInt(card.dataset.id);
    if (cid && cid === participantTeamId) { card.classList.add('disabled'); card.classList.remove('selected'); }
    else card.classList.remove('disabled');
  });
  const currentOpp = parseInt(document.getElementById('f_opp_id').value);
  if (currentOpp && currentOpp === participantTeamId) {
    document.getElementById('f_opp_id').value = '';
    document.getElementById('oppTeamLabel').textContent = 'Opponent';
  }
}

async function selectEvent(eid, evtData, regCount) {
  currentEvt = evtData;
  currentCat = evtData.category;
  document.querySelectorAll('[id^="evtCard_"]').forEach(c=>c.classList.remove('selected'));
  const card = document.getElementById('evtCard_'+eid);
  if (card) card.classList.add('selected');

  try {
    const res  = await fetch(`api/event_points.php?event_id=${eid}&t=${Date.now()}`);
    const data = await res.json();
    if (data.points) {
      currentPtMap = {};
      for (const [k,v] of Object.entries(data.points)) currentPtMap[parseInt(k)] = parseInt(v);
    } else { currentPtMap = {...defaultPtMap}; }
  } catch(e) { currentPtMap = {...defaultPtMap}; }
  updateRankGrid();

  const catIco = {Sports:'🏃','Socio-Cultural':'🎨',Pageant:'👑'};
  const stStyle = evtData.status==='Done'?'background:#dcfce7;color:#166534':
                  evtData.status==='Ongoing'?'background:#dbeafe;color:#1e40af':'background:#f1f5f9;color:#64748b';
  document.getElementById('selEvtBar').innerHTML = `
    <div style="font-size:20px;line-height:1;">${catIco[evtData.category]||'📋'}</div>
    <div style="flex:1;min-width:0;">
      <div class="sel-bar-title">${evtData.event_name}</div>
      <div class="sel-bar-sub">${evtData.venue||'TBA'}${evtData.event_date?' · '+evtData.event_date:''}${evtData.event_time?' · '+(evtData.event_time||'').substring(0,5):''}</div>
    </div>
    <span style="padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;${stStyle}">${evtData.status}</span>
  `;

  goStep(2);
  loadParticipants(eid);
}

async function loadParticipants(eid) {
  const grid    = document.getElementById('partGrid');
  const loading = document.getElementById('partLoading');
  const noReg   = document.getElementById('noReg');
  grid.style.display = 'none'; noReg.style.display = 'none'; loading.style.display = 'block'; grid.innerHTML = '';

  try {
    const res  = await fetch(`api/get_registered.php?event_id=${eid}&t=${Date.now()}`);
    const data = await res.json();
    loading.style.display = 'none';
    if (!data.participants?.length) { noReg.style.display='block'; return; }
    grid.style.display = 'grid';
    data.participants.forEach(p => {
      const div = document.createElement('div');
      div.className = 'part-card' + (p.existing_score?.score_id ? ' has-score' : '');
      const logoHtml = p.logo
        ? `<div class="part-logo" style="width:50px;height:50px;background:${p.color}1a;border:2px solid ${p.color}44;">
             <img src="${p.logo}" style="width:46px;height:46px;border-radius:50%;object-fit:cover;">
           </div>`
        : `<div class="part-logo" style="width:50px;height:50px;background:${p.color}1a;border:2px solid ${p.color}44;">
             <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:18px;color:${p.color};">${p.initial}</span>
           </div>`;
      div.innerHTML = `
        ${logoHtml}
        <div style="min-width:0;flex:1;">
          <div class="part-name">${p.name}</div>
          <div class="part-sub">${p.sub||''}</div>
          ${p.existing_score?.score_id ? '<div class="has-score-badge">✓ Has score</div>' : ''}
        </div>
      `;
      div.addEventListener('click', ()=>selectParticipant(p));
      grid.appendChild(div);
    });
  } catch(e) {
    loading.style.display = 'none';
    noReg.style.display = 'block';
  }
}

function selectParticipant(p) {
  selectedPid = p.id;
  document.getElementById('f_event_id').value  = currentEvt.event_id;
  document.getElementById('f_ptype').value     = p.type;
  document.getElementById('f_pid').value       = p.id;
  document.getElementById('f_dept_slot').value = p.dept_slot || 1;

  const logoHtml = p.logo
    ? `<div style="width:42px;height:42px;border-radius:50%;overflow:hidden;flex-shrink:0;box-shadow:0 2px 8px rgba(0,0,0,.1);">
         <img src="${p.logo}" style="width:42px;height:42px;object-fit:cover;">
       </div>`
    : `<div style="width:42px;height:42px;border-radius:50%;background:${p.color}1a;border:2px solid ${p.color}44;flex-shrink:0;display:flex;align-items:center;justify-content:center;">
         <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:16px;color:${p.color};">${p.initial}</span>
       </div>`;
  document.getElementById('selPartBar').innerHTML = `
    ${logoHtml}
    <div style="min-width:0;flex:1;">
      <div class="sel-bar-title">${p.name}</div>
      <div class="sel-bar-sub">${p.sub||''} · ${currentEvt.event_name}</div>
    </div>
  `;

  const isTeam   = currentCat === 'Sports' && (currentEvt.max_participants_per_dept || 1) == 1;
  const isSocio  = currentCat === 'Socio-Cultural';
  const isPageant= currentCat === 'Pageant';

  document.getElementById('h2hSection').style.display   = isTeam ? '' : 'none';
  document.getElementById('indivSection').style.display = isTeam ? 'none' : '';

  if (isTeam) {
    document.getElementById('myTeamLabel').textContent = p.name;
    filterOpponentCards(p.id);
  }

  const pageantNotice = document.getElementById('pageantNotice');
  if (pageantNotice) pageantNotice.style.display = isPageant ? '' : 'none';

  const sectionLabel = document.getElementById('indivSectionLabel');
  const scoreLabel   = document.getElementById('indivScoreLabel');
  const scoreInput   = document.getElementById('vis_indiv_score');
  if (isSocio) {
    if (sectionLabel) sectionLabel.textContent = '⭐ Judged Score';
    if (scoreLabel)   scoreLabel.textContent   = 'Score Given by Judges';
    if (scoreInput)   scoreInput.placeholder   = 'e.g. 92.5';
  } else if (isPageant) {
    if (sectionLabel) sectionLabel.textContent = '👑 Pageant — Use Pageant Scoring Page';
    if (scoreLabel)   scoreLabel.textContent   = 'Override Final Score (optional)';
    if (scoreInput)   scoreInput.placeholder   = 'Auto-computed from Pageant page';
  } else {
    if (sectionLabel) sectionLabel.textContent = '⏱ Score / Time';
    if (scoreLabel)   scoreLabel.textContent   = 'Score / Time / Result';
    if (scoreInput)   scoreInput.placeholder   = 'e.g. 10.25';
  }

  const ex = p.existing_score;
  const notice = document.getElementById('updateNotice');
  const myS    = document.getElementById('vis_my_score');
  const oppS   = document.getElementById('vis_opp_score');
  const indS   = document.getElementById('vis_indiv_score');
  const rawH   = document.getElementById('f_raw_score');

  if (ex?.score_id) {
    notice.style.display = 'block';
    const sv = ex.raw_score || '';
    if (myS)  myS.value  = sv;
    if (indS) indS.value = sv;
    rawH.value = sv || '0';
    if (oppS && ex.opponent_score != null) oppS.value = ex.opponent_score;
    if (ex.opponent_id) {
      const oppCard = document.getElementById('oppCard_'+ex.opponent_id);
      if (oppCard && !oppCard.classList.contains('disabled')) selectOpponent(ex.opponent_id, oppCard.dataset.name, oppCard);
    }
    const rankEl = document.querySelector(`.rank-opt[onclick*="selectRank(${ex.rank_place||1},"]`);
    if (rankEl) selectRank(ex.rank_place||1, rankEl);
    document.getElementById('f_rank').value = ex.rank_place || 1;
    document.getElementById('f_remarks').value = ex.remarks || '';
  } else {
    notice.style.display = 'none';
    if (myS)  myS.value  = '';
    if (indS) indS.value = '';
    if (oppS) oppS.value = '';
    rawH.value = '0';
    document.getElementById('f_opp_id').value = '';
    const firstRank = document.querySelector('.rank-opt');
    if (firstRank) selectRank(1, firstRank);
    document.getElementById('f_remarks').value = '';
    document.querySelectorAll('.opp-card').forEach(c=>c.classList.remove('selected'));
    document.getElementById('oppTeamLabel').textContent = 'Opponent';
  }

  goStep(3);
}

document.addEventListener('DOMContentLoaded', () => {
  const autoId = sessionStorage.getItem('autoEvent');
  if (autoId) {
    sessionStorage.removeItem('autoEvent');
    const card = document.getElementById('evtCard_'+autoId);
    if (card) card.click();
  }
});
</script>

<?php require_once 'includes/footer.php'; ?>
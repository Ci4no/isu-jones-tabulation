<?php
require_once 'includes/auth.php'; startSession();
$fe=(int)($_GET['event']??0); $fc=$_GET['cat']??'';
$w='WHERE COALESCE(e.reveal_locked,0)=0'; $p=[];
if($fe){$w.=' AND s.event_id=?';$p[]=$fe;}
if($fc){$w.=' AND e.category=?';$p[]=$fc;}
// In pageant mode, only show Pageant results
if(IS_PAGEANT_MODE && !$fe && !$fc){$w.=" AND e.category='Pageant'";}
$scores=db()->all("SELECT s.*,e.event_name,e.category,e.event_date, CASE WHEN s.participant_type='team' THEN t.team_name ELSE st.full_name END pn, CASE WHEN s.participant_type='team' THEN t.team_color ELSE tm.team_color END pc, CASE WHEN s.participant_type='team' THEN t.logo_path ELSE tm.logo_path END pl, op.team_name op_n, op.team_color op_c, op.logo_path op_l FROM scores s LEFT JOIN events e ON s.event_id=e.event_id LEFT JOIN teams t ON s.team_id=t.team_id LEFT JOIN students st ON s.student_id=st.student_id LEFT JOIN teams tm ON st.team_id=tm.team_id LEFT JOIN teams op ON s.opponent_id=op.team_id $w ORDER BY e.category ASC,e.event_date ASC,s.rank_place ASC",$p);
// In pageant mode, only show pageant events in filter pills
$evts=db()->all("SELECT * FROM events WHERE event_id IN (SELECT DISTINCT event_id FROM scores) AND COALESCE(reveal_locked,0)=0".(IS_PAGEANT_MODE?" AND category='Pageant'":"")." ORDER BY category ASC,event_date ASC");

// ── Pageant judge completion check ──────────────────────────────────────────
// For each pageant event in the results, check if ALL judges have fully scored ALL participants.
// If not all judges are done, hide that event's results from public viewers.
$isViewer = !isLoggedIn() || (!isSuperAdmin() && !isPageantJudge());

$pageantEventsDone = []; // event_id => bool (true = all judges done)
$pageantEventIds = array_unique(array_filter(array_map(function($s){
    return $s['category']==='Pageant' ? (int)$s['event_id'] : null;
}, $scores)));

// Use the same canonical check as leaderboard/tabulation for consistency
$finalizedPageantIds = getPageantFinalizedEventIds();
// Also fetch event statuses so manually-set 'Done' counts too
$pageantStatusRows = $pageantEventIds
    ? db()->all(
        "SELECT event_id, status FROM events WHERE event_id IN (" . implode(',', array_map('intval', $pageantEventIds)) . ")"
      )
    : [];
$pageantStatusMap = [];
foreach ($pageantStatusRows as $r) { $pageantStatusMap[(int)$r['event_id']] = $r['status']; }

foreach($pageantEventIds as $peid) {
    $pageantEventsDone[$peid] = in_array($peid, $finalizedPageantIds, true)
                             || ($pageantStatusMap[$peid] ?? '') === 'Done';
}

// Filter out pageant scores that aren't fully judged yet (for viewers only)
// Also filter out any event that is reveal_locked=1 (already filtered in SQL, this is a safety net)
if($isViewer) {
    $scores = array_filter($scores, function($s) use($pageantEventsDone) {
        if($s['category'] === 'Pageant') {
            $eid = (int)$s['event_id'];
            return $pageantEventsDone[$eid] ?? false; // only show if all judges done
        }
        return true; // non-pageant: SQL already filtered reveal_locked
    });
    $scores = array_values($scores);
}

require_once 'includes/header.php';

// Group scores by event for mobile cards
$grouped = [];
foreach($scores as $s) {
    $key = $s['event_name'];
    if(!isset($grouped[$key])) $grouped[$key] = ['meta'=>$s,'rows'=>[]];
    $grouped[$key]['rows'][] = $s;
}

// Check if there are any pageant events being filtered out (to show a message)
$hiddenPageantEvents = [];
if($isViewer) {
    foreach($pageantEventsDone as $peid => $done) {
        if(!$done) {
            $evInfo = db()->one("SELECT event_name FROM events WHERE event_id=?", [$peid]);
            if($evInfo) $hiddenPageantEvents[] = $evInfo['event_name'];
        }
    }
}
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800;900&family=Barlow:wght@400;500;600;700&display=swap');

:root {
  --green:    #16a34a;
  --green-lt: #f0fdf4;
  --green-bd: #bbf7d0;
  --pink:     #be185d;
  --pink-lt:  #fdf2f8;
  --ink:      #0f172a;
  --ink-3:    #475569;
  --ink-4:    #94a3b8;
  --ink-5:    #cbd5e1;
  --surface:  #ffffff;
  --sf2:      #f8fafc;
  --sf3:      #f1f5f9;
  --border:   #e2e8f0;
  --border-2: #cbd5e1;
  --shadow:   0 1px 3px rgba(0,0,0,.06);
  --shadow-md:0 4px 16px rgba(0,0,0,.08),0 2px 6px rgba(0,0,0,.04);
  --r:        14px;
  --r-sm:     9px;
  font-family:'Barlow',sans-serif;
}

@keyframes fadeDown { from{opacity:0;transform:translateY(-10px)} to{opacity:1;transform:translateY(0)} }
@keyframes fadeUp   { from{opacity:0;transform:translateY(12px)}  to{opacity:1;transform:translateY(0)} }
@keyframes rowIn    { from{opacity:0;transform:translateX(-5px)}  to{opacity:1;transform:translateX(0)} }
@keyframes pulse    { 0%,100%{box-shadow:0 0 0 0 rgba(190,24,93,.4)} 50%{box-shadow:0 0 0 6px rgba(190,24,93,0)} }

/* ── Header ── */
.res-header {
  display:flex; align-items:flex-start; justify-content:space-between;
  flex-wrap:wrap; gap:12px; margin-bottom:20px;
  animation:fadeDown .4s ease both;
}
.res-title { font-family:'Barlow Condensed',sans-serif; font-size:34px; font-weight:900; letter-spacing:3px; color:var(--ink); line-height:1; text-transform:uppercase; }
.res-title span { color:var(--green); }
.res-sub   { font-size:13px; color:var(--ink-4); margin-top:5px; }

/* ── Filter pills ── */
.res-filters { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:18px; animation:fadeDown .4s ease .05s both; }
.res-pill {
  display:inline-flex; align-items:center; padding:6px 14px;
  border-radius:999px; font-size:12.5px; font-weight:700;
  text-decoration:none; border:1.5px solid var(--border-2);
  background:var(--surface); color:var(--ink-3);
  transition:all .13s ease; white-space:nowrap;
}
.res-pill:hover  { border-color:var(--green); color:var(--green); background:var(--green-lt); }
.res-pill.active { background:var(--ink); color:#fff; border-color:var(--ink); }

/* ── Desktop table card ── */
.res-card {
  background:var(--surface); border:1px solid var(--border);
  border-radius:var(--r); box-shadow:var(--shadow-md);
  overflow:hidden; animation:fadeUp .4s ease .1s both;
  position:relative;
}
.res-card::before {
  content:''; position:absolute; top:0; left:0; right:0; height:3px;
  background:linear-gradient(90deg,transparent,var(--green),transparent);
  pointer-events:none;
}

/* Desktop table */
.res-tbl { width:100%; border-collapse:separate; border-spacing:0; min-width:680px; }
.res-tbl thead th {
  background:var(--sf3); color:var(--ink-4);
  font-family:'Barlow Condensed',sans-serif; font-size:11px; font-weight:700;
  letter-spacing:.8px; text-transform:uppercase;
  padding:10px 14px; border-bottom:2px solid var(--border-2); white-space:nowrap;
}
.res-tbl tbody tr { animation:rowIn .35s ease both; transition:background .1s; }
<?php for($i=1;$i<=80;$i++) echo ".res-tbl tbody tr:nth-child($i){animation-delay:".($i*.02)."s}\n"; ?>
.res-tbl tbody tr:hover td { background:var(--green-lt) !important; }
.res-tbl tbody td { padding:12px 14px; border-bottom:1px solid var(--border); vertical-align:middle; }
.res-tbl tbody tr:last-child td { border-bottom:0; }

/* score boxes */
.sb  { display:inline-flex;align-items:center;justify-content:center;min-width:30px;padding:3px 7px;border-radius:6px;font-weight:800;font-size:12px; }
.sw  { background:#dcfce7;color:#166534; }
.sl  { background:#fee2e2;color:#991b1b; }
.sd  { background:#fef9c3;color:#854d0e; }

/* cat tags */
.tag-blue   { background:#dbeafe;color:#1e40af; }
.tag-amber  { background:#fef3c7;color:#92400e; }
.tag-purple { background:#f3e8ff;color:#6b21a8; }
.tag-green  { background:#d1fae5;color:#065f46; }
.tag-pink   { background:#fce7f3;color:#9d174d; }
.ctag { display:inline-flex;align-items:center;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700; }

/* ── Mobile event cards ── */
.res-mobile { display:none; flex-direction:column; gap:14px; animation:fadeUp .4s ease .1s both; }

.ev-card {
  background:var(--surface); border:1px solid var(--border);
  border-radius:var(--r); box-shadow:var(--shadow-md);
  overflow:hidden; position:relative;
}
.ev-card::before {
  content:''; position:absolute; top:0; left:0; right:0; height:3px;
  background:linear-gradient(90deg,transparent,var(--green),transparent);
  pointer-events:none;
}
.ev-card-head {
  padding:12px 16px; border-bottom:1px solid var(--border);
  background:var(--sf2);
}
.ev-card-name { font-family:'Barlow Condensed',sans-serif; font-weight:800; font-size:16px; color:var(--ink); letter-spacing:.3px; }
.ev-card-meta { font-size:11px; color:var(--ink-4); margin-top:3px; display:flex; align-items:center; gap:5px; }

/* score row inside mobile event card */
.ev-score-row {
  display:flex; align-items:center; gap:12px;
  padding:12px 16px; border-bottom:1px solid var(--border);
  transition:background .1s;
}
.ev-score-row:last-child { border-bottom:0; }
.ev-score-row:active { background:var(--green-lt); }

.ev-rank { width:32px; height:32px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:18px; flex-shrink:0; }
.ev-logo { border-radius:50%; overflow:hidden; flex-shrink:0; box-shadow:0 2px 6px rgba(0,0,0,.1); display:flex; align-items:center; justify-content:center; }
.ev-info { flex:1; min-width:0; }
.ev-pname { font-family:'Barlow Condensed',sans-serif; font-weight:800; font-size:15px; color:var(--ink); letter-spacing:.2px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.ev-ptype { font-size:11px; color:var(--ink-4); }
.ev-right { display:flex; flex-direction:column; align-items:flex-end; gap:4px; flex-shrink:0; }
.ev-pts   { font-family:'Barlow Condensed',sans-serif; font-weight:900; font-size:20px; line-height:1; }
.ev-pts span { font-size:10px; font-weight:500; color:var(--ink-4); margin-left:1px; }

/* H2H score display */
.ev-h2h { display:flex; align-items:center; gap:4px; }
.ev-h2h .sb { font-size:13px; min-width:28px; }
.ev-vs { font-size:8px; font-weight:800; color:var(--ink-4); letter-spacing:1px; background:var(--sf3); padding:1px 4px; border-radius:3px; }

/* remarks */
.ev-remark { font-size:11px; color:var(--green); font-weight:600; margin-top:2px; }

/* Pending scoring notice */
.scoring-pending {
  display:flex; align-items:center; gap:12px;
  padding:16px 20px; border-radius:var(--r);
  background:linear-gradient(135deg,#1a0533,#4a0072);
  border:1px solid rgba(249,168,212,.2);
  margin-bottom:14px; animation:fadeUp .4s ease both;
}
.scoring-pending-dot {
  width:10px; height:10px; border-radius:50%;
  background:#f9a8d4; flex-shrink:0;
  animation:pulse 1.5s infinite;
}

/* Empty state */
.res-empty { text-align:center; padding:56px 16px; }
.res-empty .icon { font-size:44px; margin-bottom:12px; }
.res-empty .msg  { font-weight:700; color:var(--ink-3); font-size:15px; }
.res-empty .sub  { font-size:13px; color:var(--ink-4); margin-top:4px; }

/* ══ RESPONSIVE ══ */
@media(max-width:640px) {
  .res-header  { margin-bottom:14px; }
  .res-title   { font-size:26px; letter-spacing:2px; }
  .res-sub     { font-size:12px; }
  .res-filters { gap:5px; margin-bottom:14px; }
  .res-pill    { padding:5px 11px; font-size:11.5px; }
  .res-desktop { display:none !important; }
  .res-mobile  { display:flex !important; }
}
@media(max-width:380px) {
  .res-title   { font-size:22px; }
  .res-pill    { padding:4px 9px; font-size:11px; }
  .ev-pname    { font-size:13px; }
}
@media(min-width:641px) and (max-width:1024px) {
  .res-tbl thead th:nth-child(5),
  .res-tbl tbody td:nth-child(5) { display:none; }
  .res-tbl thead th:nth-child(8),
  .res-tbl tbody td:nth-child(8) { display:none; }
  .res-tbl tbody td { padding:10px 12px; }
}
@media print { .no-print{display:none!important;} }

/* DARK MODE OVERRIDES */
[data-theme="dark"] { --ink:#f0f4ff; --ink-3:#8b95b0; --ink-4:#4a5568; --ink-5:#2d3748; --surface:#131928; --sf2:#182030; --sf3:#111827; --border:rgba(255,255,255,.08); --border-2:rgba(255,255,255,.13); --green:#f5a623; --green-lt:rgba(245,166,35,.08); --green-bd:rgba(245,166,35,.22); }
[data-theme="dark"] body { background: #080b12; }
[data-theme="dark"] .res-card { background: #131928; border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .res-card::before { background: linear-gradient(90deg,transparent,#f5a623,transparent); }
[data-theme="dark"] .res-title span { color: #f5a623; }
[data-theme="dark"] .res-title { color: #f0f4ff; }
[data-theme="dark"] .res-sub { color: #4a5568; }
[data-theme="dark"] .res-pill { background: #131928; border-color: rgba(255,255,255,.13); color: #4a5568; }
[data-theme="dark"] .res-pill:hover { border-color: rgba(255,255,255,.2); color: #f0f4ff; }
[data-theme="dark"] .res-pill.active { background: rgba(245,166,35,.1); border-color: rgba(245,166,35,.3); color: #f5a623; }
[data-theme="dark"] .res-tbl thead th { background: #111827; color: #4a5568; border-color: rgba(255,255,255,.13); }
[data-theme="dark"] .res-tbl tbody td { background: #131928; border-color: rgba(255,255,255,.08); color: #f0f4ff; }
[data-theme="dark"] .res-tbl tbody tr:hover td { background: rgba(245,166,35,.04) !important; }
[data-theme="dark"] .ev-card { background: #131928; border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .ev-card::before { background: linear-gradient(90deg,transparent,#f5a623,transparent); }
[data-theme="dark"] .ev-card-head { background: rgba(255,255,255,.02); }
[data-theme="dark"] .ev-card-name { color: #f0f4ff; }
[data-theme="dark"] .ev-score-row { background: #131928; border-color: rgba(255,255,255,.08); }
[data-theme="dark"] .ev-score-row:hover { background: #182030; }
[data-theme="dark"] .ev-pname { color: #f0f4ff; }
[data-theme="dark"] .scoring-pending { background: linear-gradient(135deg,rgba(74,0,114,.5),rgba(157,23,77,.35)); border-color: rgba(236,72,153,.2); }
[data-theme="dark"] .res-empty { color: #4a5568; }

</style>

<!-- PAGE HEADER -->
<div class="res-header no-print">
  <div>
    <h1 class="res-title">RE<span>SULTS</span></h1>
    <p class="res-sub">All event scores and placements</p>
  </div>
  <?php if(isSuperAdmin()): ?>
  <button onclick="xcsv('resTable','results.csv')"
          style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:var(--r-sm);font-size:12px;font-weight:700;cursor:pointer;border:1.5px solid var(--border-2);background:var(--surface);color:var(--ink-3);transition:all .13s;text-decoration:none;">
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
    Export CSV
  </button>
  <?php endif; ?>
</div>

<!-- FILTER PILLS -->
<div class="res-filters no-print">
  <?php if(!IS_PAGEANT_MODE): ?>
  <?php
  $filters = ['' => 'All'];
  if(HAS_SPORTS) $filters['Sports']         = '🏃 Sports';
  if(HAS_SOCIO)  $filters['Socio-Cultural'] = '🎨 Socio-Cultural';
  $filters['Pageant'] = '👑 Pageant';
  foreach($filters as $k=>$v):
    $on = ($k==='' && !$fe && !$fc) || ($k!='' && $fc===$k);
  ?>
  <a href="results<?=$k?'?cat='.$k:''?>" class="res-pill <?=$on?'active':''?>"><?=$v?></a>
  <?php endforeach; ?>
  <?php endif; ?>
  <?php foreach($evts as $e):$on=$fe==$e['event_id'];?>
  <a href="results?event=<?=$e['event_id']?>" class="res-pill <?=$on?'active':''?>"><?=htmlspecialchars($e['event_name'])?></a>
  <?php endforeach;?>
</div>

<?php
// Show pending notice for hidden pageant events (viewers only)
if($isViewer && !empty($hiddenPageantEvents)):
?>
<?php foreach($hiddenPageantEvents as $hevName): ?>
<div class="scoring-pending">
  <div class="scoring-pending-dot"></div>
  <div>
    <div style="font-family:'Barlow Condensed',sans-serif;font-size:15px;font-weight:900;color:#fff;letter-spacing:.3px;">
      👑 <?=htmlspecialchars($hevName)?> — Scoring in Progress
    </div>
    <div style="font-size:11px;color:rgba(255,255,255,.55);margin-top:3px;">
      Results will be revealed once all judges have finished scoring.
    </div>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if(!$scores): ?>
<div class="res-card">
  <div class="res-empty">
    <div class="icon"><?=(!empty($hiddenPageantEvents) && $isViewer) ? '👑' : '📋'?></div>
    <div class="msg"><?=(!empty($hiddenPageantEvents) && $isViewer) ? 'Results coming soon!' : 'No results yet.'?></div>
    <div class="sub"><?=(!empty($hiddenPageantEvents) && $isViewer) ? 'Judges are still scoring. Check back soon!' : 'Scores will appear here after events are recorded.'?></div>
  </div>
</div>

<?php else: ?>

<!-- ══ DESKTOP TABLE ══ -->
<div class="res-card res-desktop">
  <div style="overflow-x:auto;">
    <table class="res-tbl" id="resTable">
      <thead>
        <tr>
          <th style="width:180px;">Event</th>
          <th>Participant</th>
          <th style="text-align:center;">Category</th>
          <th style="text-align:center;">Score</th>
          <th style="text-align:center;">Opponent</th>
          <th style="text-align:center;">Rank</th>
          <th style="text-align:center;">Points</th>
          <th>Remarks</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $prevEvt='';
        foreach($scores as $s):
          $win  = $s['opponent_id'] && $s['raw_score'] > $s['opponent_score'];
          $draw = $s['opponent_id'] && $s['raw_score'] == $s['opponent_score'];
          $pr   = ['team_name'=>$s['pn'],'team_color'=>$s['pc'],'logo_path'=>$s['pl']];
          $opr  = ['team_name'=>$s['op_n'],'team_color'=>$s['op_c']??'#64748b','logo_path'=>$s['op_l']??null];
          $rankIcon = $s['rank_place']==1?'🥇':($s['rank_place']==2?'🥈':($s['rank_place']==3?'🥉':''));
          $catTag   = match($s['category']){'Sports'=>'tag-blue','Socio-Cultural'=>'tag-green','Pageant'=>'tag-pink',default=>'tag-blue'};
          $catLabel = match($s['category']){'Sports'=>'Sports','Socio-Cultural'=>'Socio-Cultural','Pageant'=>'Pageant',default=>$s['category']};
          $isNewEvt = $s['event_name'] !== $prevEvt;
          $prevEvt  = $s['event_name'];
        ?>
        <?php if($isNewEvt && $s !== $scores[0]):?>
        <tr><td colspan="8" style="padding:0;height:1px;background:var(--sf3);"></td></tr>
        <?php endif;?>
        <tr>
          <td>
            <?php if($isNewEvt):?>
            <div style="font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:14px;color:var(--ink);"><?=htmlspecialchars($s['event_name']??'-')?></div>
            <div style="font-size:11px;color:var(--ink-4);margin-top:2px;display:flex;align-items:center;gap:3px;">
              <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="4" rx="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
              <?=$s['event_date']?>
            </div>
            <?php else:?>
            <div style="width:3px;height:28px;background:var(--border);border-radius:2px;margin-left:6px;"></div>
            <?php endif;?>
          </td>
          <td>
            <div style="display:flex;align-items:center;gap:9px;">
              <?=teamLogo($pr,34,13)?>
              <div>
                <div style="font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:14px;color:var(--ink);"><?=htmlspecialchars($s['pn']??'-')?></div>
                <div style="font-size:11px;color:var(--ink-4);"><?=ucfirst($s['participant_type'])?></div>
              </div>
            </div>
          </td>
          <td style="text-align:center;"><span class="ctag <?=$catTag?>"><?=$catLabel?></span></td>
          <td style="text-align:center;">
            <?php if($s['opponent_id']):?>
            <div style="display:flex;align-items:center;justify-content:center;gap:4px;">
              <span class="sb <?=$win?'sw':($draw?'sd':'sl')?>"><?=(int)$s['raw_score']?></span>
              <span style="font-size:8px;font-weight:800;color:var(--ink-4);background:var(--sf3);padding:1px 4px;border-radius:3px;">VS</span>
              <span class="sb <?=$win?'sl':($draw?'sd':'sw')?>"><?=(int)$s['opponent_score']?></span>
            </div>
            <?php else:?><span style="font-weight:700;font-size:14px;color:var(--ink);"><?=$s['raw_score']?></span><?php endif;?>
          </td>
          <td style="text-align:center;">
            <?php if($s['op_n']):?>
            <div style="display:flex;flex-direction:column;align-items:center;gap:3px;">
              <?=teamLogo($opr,30,11)?>
              <span style="font-size:11px;font-weight:600;color:var(--ink-3);"><?=htmlspecialchars($s['op_n'])?></span>
            </div>
            <?php else:?><span style="color:var(--ink-5);">—</span><?php endif;?>
          </td>
          <td style="text-align:center;">
            <?php if($rankIcon):?><span style="font-size:20px;line-height:1;"><?=$rankIcon?></span>
            <?php elseif($s['rank_place']):?><span style="display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:50%;background:var(--sf3);color:var(--ink-3);font-size:12px;font-weight:700;"><?=$s['rank_place']?></span>
            <?php else:?><span style="color:var(--ink-5);">—</span><?php endif;?>
          </td>
          <td style="text-align:center;">
            <span style="display:inline-flex;align-items:center;justify-content:center;min-width:34px;padding:4px 9px;border-radius:8px;font-size:13px;font-weight:800;color:#fff;background:<?=htmlspecialchars($s['pc']??'#16a34a')?>;"><?=$s['points_awarded']?></span>
          </td>
          <td style="font-size:12px;color:var(--ink-3);"><?=htmlspecialchars($s['remarks']??'-')?></td>
        </tr>
        <?php endforeach;?>
      </tbody>
    </table>
  </div>
</div>

<!-- ══ MOBILE CARDS ══ -->
<div class="res-mobile">
  <?php foreach($grouped as $evtName => $evtData):
    $meta = $evtData['meta'];
    $rows = $evtData['rows'];
    $catTag   = match($meta['category']){'Sports'=>'tag-blue','Socio-Cultural'=>'tag-green','Pageant'=>'tag-pink',default=>'tag-blue'};
    $catLabel = match($meta['category']){'Sports'=>'🏃 Sports','Socio-Cultural'=>'🎨 Socio-Cultural','Pageant'=>'👑 Pageant',default=>$meta['category']};
  ?>
  <div class="ev-card">
    <div class="ev-card-head">
      <div class="ev-card-name"><?=htmlspecialchars($evtName)?></div>
      <div class="ev-card-meta">
        <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="4" rx="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
        <?=$meta['event_date']?>
        <span class="ctag <?=$catTag?>" style="margin-left:4px;font-size:10px;padding:1px 7px;"><?=$catLabel?></span>
      </div>
    </div>
    <?php foreach($rows as $idx=>$s):
      $win  = $s['opponent_id'] && $s['raw_score'] > $s['opponent_score'];
      $draw = $s['opponent_id'] && $s['raw_score'] == $s['opponent_score'];
      $pr   = ['team_name'=>$s['pn'],'team_color'=>$s['pc'],'logo_path'=>$s['pl']];
      $rankIcon = $s['rank_place']==1?'🥇':($s['rank_place']==2?'🥈':($s['rank_place']==3?'🥉':''));
      $rankTxt  = $rankIcon ?: ($s['rank_place'] ? '#'.$s['rank_place'] : '-');
      $rowBg = $idx===0?'#fffdf0':($idx===1?'#fafbfc':($idx===2?'#fff9f5':''));
    ?>
    <div class="ev-score-row" style="<?=$rowBg?'background:'.$rowBg.';':''?>">
      <div class="ev-rank"><?=$rankTxt?></div>
      <div class="ev-logo" style="width:40px;height:40px;background:<?=htmlspecialchars($s['pc']??'#16a34a')?>18;border:2px solid <?=htmlspecialchars($s['pc']??'#16a34a')?>44;">
        <?=teamLogo($pr,36,14)?>
      </div>
      <div class="ev-info">
        <div class="ev-pname"><?=htmlspecialchars($s['pn']??'-')?></div>
        <?php if($s['opponent_id'] && $s['op_n']):?>
        <div style="font-size:11px;color:var(--ink-4);margin-top:1px;">vs <?=htmlspecialchars($s['op_n'])?></div>
        <?php endif;?>
        <?php if($s['remarks']):?><div class="ev-remark"><?=htmlspecialchars($s['remarks'])?></div><?php endif;?>
        <?php if($s['opponent_id']):?>
        <div class="ev-h2h" style="margin-top:5px;">
          <span class="sb <?=$win?'sw':($draw?'sd':'sl')?>"><?=(int)$s['raw_score']?></span>
          <span class="ev-vs">VS</span>
          <span class="sb <?=$win?'sl':($draw?'sd':'sw')?>"><?=(int)$s['opponent_score']?></span>
        </div>
        <?php elseif($s['raw_score']):?>
        <div style="font-size:12px;font-weight:700;color:var(--ink-3);margin-top:4px;">Score: <?=$s['raw_score']?></div>
        <?php endif;?>
      </div>
      <div class="ev-right">
        <div class="ev-pts" style="color:<?=htmlspecialchars($s['pc']??'#16a34a')?>;"><?=$s['points_awarded']?><span>pts</span></div>
      </div>
    </div>
    <?php endforeach;?>
  </div>
  <?php endforeach;?>
</div>

<?php endif;?>


<script>
/* Auto-refresh results when admin reveals — reveal_hash polling */
(function() {
  <?php
  $resRevealHash = md5(json_encode(array_column(
      db()->all("SELECT event_id, COALESCE(reveal_locked,0) rl FROM events ORDER BY event_id"),
      'rl', 'event_id'
  )));
  ?>
  let lastHash = <?= json_encode($resRevealHash) ?>;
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
  }, 7000);
})();
</script>

<?php require_once 'includes/footer.php';?>
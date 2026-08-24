<?php
require_once 'includes/auth.php'; startSession();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';

    if ($a === 'add_event' && isSuperAdmin()) {
        $reqCat = trim($_POST['category'] ?? '');
        if ($reqCat === 'Pageant') {
            $existingPageant = db()->one("SELECT event_id FROM events WHERE category='Pageant' LIMIT 1");
            if ($existingPageant) {
                header('Location: events?err=pageant_exists&existing=' . $existingPageant['event_id']); exit;
            }
        }
    }

    if (($a === 'add_event' || $a === 'edit_event') && isSuperAdmin()) {
        $name     = trim($_POST['event_name'] ?? '');
        $cat      = trim($_POST['category']   ?? 'Sports');
        if (!in_array($cat, ['Sports','Socio-Cultural','Pageant'])) $cat = 'Sports';
        $evType   = trim($_POST['event_type'] ?? 'team');
        if ($cat === 'Pageant') $evType = 'pageant';
        if (!in_array($evType, ['team','team+members','individual','pageant'])) $evType = 'team';
        $date     = $_POST['event_date'] ?: null;
        $time     = $_POST['event_time'] ?: null;
        $pts      = (int)($_POST['max_points'] ?? 100);
        $venue    = trim($_POST['venue']  ?? '');
        $status   = trim($_POST['status'] ?? 'Upcoming');
        $maxPPD   = max(1, min(10, (int)($_POST['max_participants_per_dept'] ?? 1)));
        $judgeIds = $_POST['judge_ids'] ?? [];
        $rankPts  = $_POST['rank_pts']  ?? [];

        $imgPath = null;
        if (!empty($_FILES['event_image']['tmp_name']) && $_FILES['event_image']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['event_image']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','webp'])) {
                $evtImgDir = __DIR__ . '/uploads/events/';
                if (!is_dir($evtImgDir)) mkdir($evtImgDir, 0755, true);
                $fn = 'event_' . time() . '_' . rand(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['event_image']['tmp_name'], $evtImgDir . $fn)) {
                    $imgPath = $fn;
                }
            }
        }

        if ($a === 'add_event') {
            $eid = db()->ins(
                "INSERT INTO events(event_name,category,event_type,event_date,event_time,max_points,venue,status,max_participants_per_dept,image_path) VALUES(?,?,?,?,?,?,?,?,?,?)",
                [$name, $cat, $evType, $date, $time, $pts, $venue, $status, $maxPPD, $imgPath]
            );
        } else {
            $eid = (int)$_POST['event_id'];
            if ($imgPath) {
                $old = db()->one("SELECT image_path FROM events WHERE event_id=?", [$eid]);
                if ($old && $old['image_path'] && file_exists(__DIR__ . '/uploads/events/' . $old['image_path'])) {
                    @unlink(__DIR__ . '/uploads/events/' . $old['image_path']);
                }
                db()->run(
                    "UPDATE events SET event_name=?,category=?,event_type=?,event_date=?,event_time=?,max_points=?,venue=?,status=?,max_participants_per_dept=?,image_path=? WHERE event_id=?",
                    [$name, $cat, $evType, $date, $time, $pts, $venue, $status, $maxPPD, $imgPath, $eid]
                );
            } else {
                db()->run(
                    "UPDATE events SET event_name=?,category=?,event_type=?,event_date=?,event_time=?,max_points=?,venue=?,status=?,max_participants_per_dept=? WHERE event_id=?",
                    [$name, $cat, $evType, $date, $time, $pts, $venue, $status, $maxPPD, $eid]
                );
            }
        }

        if (!empty($rankPts)) {
            saveEventPoints($eid, $rankPts);
        } elseif ($a === 'add_event') {
            saveEventPoints($eid, [1=>10, 2=>7, 3=>5, 4=>3, 5=>1]);
        }

        db()->run("DELETE FROM judge_events WHERE event_id=?", [$eid]);
        foreach ($judgeIds as $jid) {
            $jid = (int)$jid;
            if (!$jid) continue;
            try { db()->ins("INSERT INTO judge_events(judge_id,event_id) VALUES(?,?)", [$jid, $eid]); }
            catch (Exception $e) {}
        }

        if ($a === 'add_event') {
            $teams = db()->all("SELECT team_id FROM teams");
            if ($evType === 'team' || $evType === 'team+members' || $evType === 'pageant') {
                foreach ($teams as $t) {
                    try {
                        db()->ins("INSERT INTO event_registrations(event_id,team_id,dept_slot,participant_type) VALUES(?,?,1,'team')", [$eid, $t['team_id']]);
                    } catch (Exception $e) {}
                }
            }
        }

        header('Location: events?ok=' . ($a === 'add_event' ? '1' : '2')); exit;
    }

    if ($a === 'delete_event' && isSuperAdmin()) {
        db()->run("DELETE FROM events WHERE event_id=?", [(int)$_POST['event_id']]);
        header('Location: events?ok=3'); exit;
    }

    if ($a === 'update_status' && (isJudge() || isSuperAdmin())) {
        $eid = (int)$_POST['event_id'];
        if (isSuperAdmin() || canAccessEvent($eid)) {
            db()->run("UPDATE events SET status=? WHERE event_id=?", [trim($_POST['status']), $eid]);
        }
        header('Location: events?ok=2'); exit;
    }
}

$fc   = $_GET['cat'] ?? 'all';
$sql  = "SELECT e.* FROM events e";
if (in_array($fc, ['Sports','Socio-Cultural','Pageant'])) $sql .= " WHERE e.category='$fc'";
$sql .= " ORDER BY e.category ASC, e.event_date ASC, e.event_time ASC";
$events = db()->all($sql);

$judges = db()->all("SELECT user_id, full_name, username FROM users WHERE role='moderator' ORDER BY full_name");

$eventJudges = [];
foreach ($events as $ev) {
    $jrows = db()->all("SELECT u.full_name FROM judge_events je JOIN users u ON je.judge_id=u.user_id WHERE je.event_id=?", [$ev['event_id']]);
    $eventJudges[$ev['event_id']] = array_column($jrows, 'full_name');
}

$regCounts = [];
foreach ($events as $ev) {
    $regCounts[$ev['event_id']] = db()->one("SELECT COUNT(*) c FROM event_registrations WHERE event_id=?", [$ev['event_id']])['c'];
}

$msgs = [1=>'Event added! All colleges auto-registered.', 2=>'Updated successfully!', 3=>'Event deleted.'];

$existingPageantEvt = db()->one("SELECT * FROM events WHERE category='Pageant' LIMIT 1");

$pageantExistsErr  = isset($_GET['err']) && $_GET['err'] === 'pageant_exists';
$pageantExistingId = isset($_GET['existing']) ? (int)$_GET['existing'] : 0;

$existingPageantJson = 'null';
if ($existingPageantEvt) {
    $epJudgeIds = array_column(db()->all("SELECT judge_id FROM judge_events WHERE event_id=?", array($existingPageantEvt['event_id'])), 'judge_id');
    $epPtsRows  = db()->all("SELECT rank_place,points FROM event_points WHERE event_id=? ORDER BY rank_place", array($existingPageantEvt['event_id']));
    $epPtsMap   = array();
    foreach ($epPtsRows as $r) { $epPtsMap[(int)$r['rank_place']] = (int)$r['points']; }
    $epMaxPPD   = isset($existingPageantEvt['max_participants_per_dept']) ? (int)$existingPageantEvt['max_participants_per_dept'] : 1;
    $existingPageantJson = json_encode(array(
        'event_id'                  => $existingPageantEvt['event_id'],
        'event_name'                => $existingPageantEvt['event_name'],
        'category'                  => $existingPageantEvt['category'],
        'event_type'                => $existingPageantEvt['event_type'] ?? 'pageant',
        'event_date'                => $existingPageantEvt['event_date'],
        'event_time'                => $existingPageantEvt['event_time'],
        'max_points'                => $existingPageantEvt['max_points'],
        'max_participants_per_dept' => $epMaxPPD,
        'venue'                     => $existingPageantEvt['venue'],
        'status'                    => $existingPageantEvt['status'],
        'judge_ids'                 => $epJudgeIds,
        'event_points'              => $epPtsMap,
    ));
}

require_once 'includes/header.php';
?>

<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = {
  theme: {
    extend: {
      fontFamily: {
        display: ['Plus Jakarta Sans', 'sans-serif'],
        body:    ['DM Sans', 'sans-serif'],
      },
      colors: {
        brand: { 500: '#10b981', 600: '#059669', 700: '#047857' }
      }
    }
  }
}
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
* { box-sizing: border-box; }

.ev-page {
  width: 100%;
  max-width: 100%;
  padding: 0;
  font-family: 'DM Sans', sans-serif;
}

@keyframes fadeDown { from{opacity:0;transform:translateY(-10px)} to{opacity:1;transform:translateY(0)} }
@keyframes fadeUp   { from{opacity:0;transform:translateY(14px)}  to{opacity:1;transform:translateY(0)} }
@keyframes cardIn   { from{opacity:0;transform:translateY(18px) scale(.98)} to{opacity:1;transform:translateY(0) scale(1)} }
@keyframes shimmer  { 0%{background-position:200% center} 100%{background-position:-200% center} }
@keyframes pulseDot { 0%,100%{opacity:1;transform:scale(1)} 50%{opacity:.5;transform:scale(.75)} }

.anim-fd  { animation: fadeDown .4s cubic-bezier(.22,1,.36,1) both; }
.anim-fu  { animation: fadeUp   .4s cubic-bezier(.22,1,.36,1) both; }

/* ─── Hero ─── */
.ev-hero {
  background: linear-gradient(135deg, #0b1120 0%, #0d1a0e 60%, #0b1120 100%);
  border-radius: 18px;
  position: relative;
  overflow: hidden;
  margin-bottom: 22px;
}
.ev-hero::before {
  content: '';
  position: absolute; inset: 0;
  background: radial-gradient(ellipse 60% 80% at 90% 50%, rgba(16,185,129,.14) 0%, transparent 70%),
              radial-gradient(ellipse 40% 60% at 5% 80%,  rgba(59,130,246,.08) 0%, transparent 65%);
  pointer-events: none;
}
.ev-hero-shimmer {
  position: absolute; top: 0; left: 0; right: 0; height: 3px;
  background: linear-gradient(90deg, #10b981, #3b82f6, #a855f7, #10b981);
  background-size: 200% 100%;
  animation: shimmer 3s linear infinite;
}
.ev-hero-inner {
  position: relative; z-index: 1;
  display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
  gap: 16px; padding: 22px 20px;
}
.ev-hero-title {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: clamp(22px, 5vw, 32px); font-weight: 900; color: #fff;
  letter-spacing: -1px; line-height: 1;
}
.ev-hero-title em { font-style: normal; color: #10b981; }
.ev-hero-sub { color: #94a3b8; font-size: 13px; margin-top: 6px; }
.ev-hero-badge {
  display: inline-flex; align-items: center; gap: 6px;
  color: #10b981; font-size: 11px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase;
  margin-bottom: 10px;
}
.pulse-dot { width: 8px; height: 8px; background: #10b981; border-radius: 50%; display: inline-block; animation: pulseDot 2s ease-in-out infinite; }

/* ─── Add button ─── */
.btn-add {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 10px 18px; border-radius: 12px; border: none; cursor: pointer;
  font-family: 'Plus Jakarta Sans', sans-serif; font-size: 13px; font-weight: 700; color: #fff;
  background: linear-gradient(135deg, #059669, #047857);
  box-shadow: 0 4px 20px rgba(5,150,105,.35), inset 0 1px 0 rgba(255,255,255,.15);
  transition: transform .15s, box-shadow .15s;
  white-space: nowrap;
}
.btn-add:hover { transform: translateY(-2px); box-shadow: 0 8px 28px rgba(5,150,105,.45); }

/* ─── Stat cards ─── */
.stat-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 10px; margin-bottom: 18px;
}
@media (max-width: 640px) { .stat-grid { grid-template-columns: repeat(2, 1fr); gap: 8px; } }

.stat-card {
  background: #fff; border-radius: 12px; padding: 13px 14px;
  display: flex; align-items: center; gap: 12px;
  border: 1.5px solid #e2e8f0;
  box-shadow: 0 1px 4px rgba(0,0,0,.04);
}
.stat-icon { width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
.stat-val  { font-family: 'Plus Jakarta Sans', sans-serif; font-size: 24px; font-weight: 900; line-height: 1; }
.stat-lbl  { font-size: 11px; font-weight: 600; color: #94a3b8; margin-top: 3px; }

/* ─── Filter pills ─── */
.filter-row {
  display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
  gap: 10px; margin-bottom: 16px;
}
.filter-pills { display: flex; flex-wrap: wrap; gap: 6px; }
.filter-pill {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 7px 13px; border-radius: 999px;
  font-size: 12.5px; font-weight: 700; border: 1.5px solid #e2e8f0;
  background: #fff; color: #64748b; cursor: pointer; text-decoration: none;
  transition: all .15s;
}
.filter-pill:hover  { border-color: #10b981; color: #059669; background: #f0fdf4; }
.filter-pill.active { background: #0f172a; color: #fff; border-color: #0f172a; }
.search-wrap { position: relative; flex: 1; min-width: 180px; max-width: 280px; }
.search-wrap svg { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; pointer-events: none; }
.search-inp {
  padding: 9px 14px 9px 38px; border: 1.5px solid #e2e8f0; border-radius: 12px;
  font-family: 'DM Sans', sans-serif; font-size: 13px; color: #0f172a; background: #fff;
  width: 100%; transition: border-color .15s, box-shadow .15s;
}
.search-inp:focus { outline: none; border-color: #10b981; box-shadow: 0 0 0 3px rgba(16,185,129,.1); }

/* ─── Pills ─── */
.pill {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 3px 9px; border-radius: 999px;
  font-size: 11px; font-weight: 700; white-space: nowrap;
}
.pill-sports  { background: #dbeafe; color: #1d4ed8; }
.pill-socio   { background: #d1fae5; color: #065f46; }
.pill-pageant { background: #fce7f3; color: #9d174d; }
.pill-done    { background: #dcfce7; color: #166534; }
.pill-ongoing { background: #dbeafe; color: #1e40af; }
.pill-upcoming{ background: #fef3c7; color: #92400e; }
.pill-green   { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
.pill-amber   { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
.pill-violet  { background: #ede9fe; color: #5b21b6; }

.sdot { width: 6px; height: 6px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
.sdot-ongoing { background: #3b82f6; animation: pulseDot 2s ease-in-out infinite; }
.sdot-done    { background: #22c55e; }
.sdot-upcoming{ background: #f59e0b; }

/* ─── Action buttons ─── */
.btn-sm {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 5px 10px; border-radius: 8px; border: 1.5px solid;
  font-family: 'DM Sans', sans-serif; font-size: 11.5px; font-weight: 700;
  cursor: pointer; text-decoration: none; transition: all .12s; white-space: nowrap;
}
.btn-edit   { background: #f0fdf4; color: #15803d; border-color: #bbf7d0; }
.btn-edit:hover { background: #dcfce7; }
.btn-score  { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
.btn-score:hover { background: #dbeafe; }
.btn-del    { background: #fff1f2; color: #be123c; border-color: #fecdd3; }
.btn-del:hover { background: #ffe4e6; }

.status-sel {
  border: 1.5px solid #e2e8f0; border-radius: 8px;
  font-family: 'DM Sans', sans-serif; font-size: 12px; font-weight: 600;
  padding: 5px 8px; background: #fff; color: #1e293b; cursor: pointer;
  width: 100%; transition: border-color .15s;
}
.status-sel:focus { outline: none; border-color: #10b981; box-shadow: 0 0 0 3px rgba(16,185,129,.1); }

/* ════════════════════════════════════════
   DESKTOP TABLE (hidden on mobile)
════════════════════════════════════════ */
.tbl-wrap {
  background: #fff; border-radius: 16px; border: 1.5px solid #e2e8f0;
  box-shadow: 0 2px 10px rgba(0,0,0,.05);
  overflow: hidden; width: 100%;
}
.tbl-shimmer {
  height: 3px;
  background: linear-gradient(90deg, #10b981, #3b82f6, #a855f7, #10b981);
  background-size: 200% 100%;
  animation: shimmer 3s linear infinite;
}
.tbl-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }

.ev-tbl {
  width: 100%; border-collapse: collapse;
  font-family: 'DM Sans', sans-serif; font-size: 13px;
  min-width: 800px;
}
.ev-tbl thead th {
  background: #f8fafc; text-align: left;
  padding: 11px 12px; font-size: 10.5px; font-weight: 700;
  color: #94a3b8; letter-spacing: .8px; text-transform: uppercase;
  border-bottom: 1.5px solid #e2e8f0; white-space: nowrap;
}
.ev-tbl thead th:first-child { padding-left: 18px; }
.ev-tbl thead th:last-child  { padding-right: 18px; }
.ev-tbl tbody td {
  padding: 12px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle;
}
.ev-tbl tbody td:first-child { padding-left: 18px; }
.ev-tbl tbody td:last-child  { padding-right: 18px; }
.ev-tbl tbody tr:last-child td { border-bottom: 0; }
.ev-tbl tbody tr { transition: background .1s; }
.ev-tbl tbody tr:hover td { background: #f0fdf4; }

.ev-thumb {
  width: 38px; height: 38px; border-radius: 9px; object-fit: cover;
  border: 1.5px solid #e2e8f0; flex-shrink: 0;
}
.ev-thumb-placeholder {
  width: 38px; height: 38px; border-radius: 9px;
  background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
  display: flex; align-items: center; justify-content: center;
  font-size: 16px; flex-shrink: 0;
}
.ev-name-cell { display: flex; align-items: center; gap: 10px; }
.ev-name-text { font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 700; color: #0f172a; font-size: 13px; line-height: 1.3; }

/* Show table on desktop, hide on mobile */
@media (min-width: 769px) {
  .desktop-tbl  { display: block; }
  .mobile-cards { display: none; }
}
@media (max-width: 768px) {
  .desktop-tbl  { display: none; }
  .mobile-cards { display: flex; flex-direction: column; gap: 12px; }
}

/* ════════════════════════════════════════
   MOBILE EVENT CARDS (admin view)
════════════════════════════════════════ */
.adm-card {
  background: #fff;
  border-radius: 16px;
  border: 1.5px solid #e2e8f0;
  box-shadow: 0 2px 8px rgba(0,0,0,.05);
  overflow: hidden;
}
.adm-card-header {
  display: flex; align-items: center; gap: 12px;
  padding: 14px 16px;
  border-bottom: 1px solid #f1f5f9;
}
.adm-card-thumb {
  width: 46px; height: 46px; border-radius: 12px;
  object-fit: cover; flex-shrink: 0;
  border: 1.5px solid #e2e8f0;
}
.adm-card-thumb-ph {
  width: 46px; height: 46px; border-radius: 12px;
  background: linear-gradient(135deg,#f1f5f9,#e2e8f0);
  display: flex; align-items: center; justify-content: center;
  font-size: 20px; flex-shrink: 0;
}
.adm-card-title {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-weight: 800; font-size: 14.5px; color: #0f172a;
  line-height: 1.3; flex: 1; min-width: 0;
}
.adm-card-body {
  padding: 12px 16px;
  display: flex; flex-direction: column; gap: 10px;
}
.adm-card-row {
  display: flex; align-items: flex-start; gap: 8px;
  font-size: 12.5px;
}
.adm-card-row-label {
  font-size: 10.5px; font-weight: 700; color: #94a3b8;
  text-transform: uppercase; letter-spacing: .6px;
  min-width: 72px; padding-top: 1px; flex-shrink: 0;
}
.adm-card-row-val {
  color: #334155; font-weight: 500; flex: 1;
}
.adm-card-footer {
  padding: 12px 16px;
  border-top: 1px solid #f1f5f9;
  background: #f8fafc;
  display: flex; flex-wrap: wrap; gap: 8px; align-items: center;
}
.adm-card-status-form {
  flex: 1; min-width: 130px;
}
.adm-card-actions {
  display: flex; gap: 6px; flex-wrap: wrap;
}

/* ─── Viewer cards ─── */
.ev-card-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 16px;
}
.ev-viewer-card {
  background: #fff; border-radius: 16px; border: 1.5px solid #e2e8f0;
  box-shadow: 0 2px 8px rgba(0,0,0,.05);
  overflow: hidden; display: flex; flex-direction: column;
  transition: transform .2s cubic-bezier(.22,1,.36,1), box-shadow .2s;
}
.ev-viewer-card:hover { transform: translateY(-4px); box-shadow: 0 16px 36px rgba(0,0,0,.1); }

<?php for($i=1;$i<=12;$i++) echo ".cd-{$i}{animation:cardIn .5s cubic-bezier(.22,1,.36,1) ".($i*.06)."s both}\n"; ?>

/* ─── Modals ─── */
.ev-modal { display:none; position:fixed; inset:0; background:rgba(10,15,30,.6); backdrop-filter:blur(6px); z-index:9000; align-items:flex-end; justify-content:center; padding:0; }
.ev-modal.open { display:flex; }

/* Modal box — slides up from bottom on mobile, centered on desktop */
.ev-mbox {
  background:#fff; width:100%; max-width:560px; max-height:92vh;
  display:flex; flex-direction:column; overflow:hidden;
  animation:fadeUp .26s cubic-bezier(.22,1,.36,1) both;
  border-radius: 20px 20px 0 0; /* bottom sheet on mobile */
}
@media (min-width: 640px) {
  .ev-modal { align-items: center; padding: 16px; }
  .ev-mbox  { border-radius: 20px; max-height: 90vh; }
}

.ev-mhead { display:flex; align-items:center; justify-content:space-between; padding:16px 20px; border-bottom:1px solid #e2e8f0; background:linear-gradient(135deg,#f8fafc,#f1f5f9); flex-shrink:0; }
.ev-mtitle { font-family:'Plus Jakarta Sans',sans-serif; font-weight:800; font-size:16px; color:#0f172a; }
.ev-mclose { width:30px; height:30px; border-radius:8px; border:1.5px solid #cbd5e1; background:#fff; color:#64748b; display:flex; align-items:center; justify-content:center; cursor:pointer; transition:all .15s; }
.ev-mclose:hover { background:#fff1f2; border-color:#fecdd3; color:#e11d48; }
.ev-mbox form { display:flex; flex-direction:column; flex:1; overflow:hidden; min-height:0; }
.ev-mbody { padding:18px 20px; overflow-y:auto; display:flex; flex-direction:column; gap:14px; flex:1; min-height:0; -webkit-overflow-scrolling: touch; }
.ev-mfoot { padding:14px 20px; border-top:1px solid #e2e8f0; background:#f8fafc; flex-shrink:0; }

/* Modal drag handle (mobile UX) */
.modal-handle {
  display: none;
  width: 36px; height: 4px; background: #e2e8f0;
  border-radius: 99px; margin: 10px auto 0; flex-shrink: 0;
}
@media (max-width: 639px) { .modal-handle { display: block; } }

.f-label { display:block; font-size:11px; font-weight:700; color:#64748b; letter-spacing:.6px; text-transform:uppercase; margin-bottom:6px; }
.f-input { width:100%; padding:9px 12px; border:1.5px solid #cbd5e1; border-radius:10px; font-family:'DM Sans',sans-serif; font-size:13.5px; color:#0f172a; background:#fff; transition:border-color .15s,box-shadow .15s; box-sizing:border-box; }
.f-input:focus { outline:none; border-color:#059669; box-shadow:0 0 0 3px rgba(5,150,105,.1); }
.f-grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
@media (max-width:480px) { .f-grid-2 { grid-template-columns:1fr; } }

.cat-hint { padding:11px 14px; border-radius:10px; font-size:12.5px; font-weight:500; margin-top:-4px; line-height:1.5; }
.judge-list { border:1.5px solid #e2e8f0; border-radius:12px; overflow:hidden; }
.judge-row { display:flex; align-items:center; gap:12px; padding:11px 14px; border-bottom:1px solid #f1f5f9; cursor:pointer; transition:background .12s; }
.judge-row:last-child { border-bottom:0; }
.judge-row:hover { background:#f8fafc; }
.judge-row.checked { background:#f0fdf4; }
.judge-avatar-lg { width:34px; height:34px; border-radius:50%; background:linear-gradient(135deg,#dbeafe,#bfdbfe); color:#1d4ed8; font-family:'Plus Jakarta Sans',sans-serif; font-size:13px; font-weight:800; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
.pts-grid { background:#f8fafc; border:1.5px solid #e2e8f0; border-radius:12px; overflow:hidden; }
.pts-row { display:grid; grid-template-columns:80px 1fr 40px; align-items:center; border-bottom:1px solid #e2e8f0; }
.pts-row:last-child { border-bottom:0; }
.pts-lbl { padding:10px 14px; font-size:12px; font-weight:600; color:#64748b; }
.pts-inp { padding:6px 10px; }
.pts-unit { padding:10px 6px; font-size:12px; color:#94a3b8; text-align:center; }
.pts-inp .f-input { text-align:center; font-weight:800; font-size:15px; padding:6px; border-radius:8px; }
.pts-preview { display:flex; gap:6px; flex-wrap:wrap; margin-top:10px; }
.preview-pill { display:inline-flex; align-items:center; gap:4px; padding:4px 10px; border-radius:20px; background:#f0fdf4; border:1px solid #bbf7d0; font-size:11.5px; font-weight:700; color:#15803d; }
.ev-submit { width:100%; padding:13px; border-radius:12px; font-family:'Plus Jakarta Sans',sans-serif; font-size:14px; font-weight:800; cursor:pointer; border:none; background:linear-gradient(135deg,#059669,#047857); color:#fff; display:flex; align-items:center; justify-content:center; gap:8px; box-shadow:0 4px 16px rgba(5,150,105,.3),inset 0 1px 0 rgba(255,255,255,.15); transition:all .2s; }
.ev-submit:hover:not(:disabled) { background:linear-gradient(135deg,#10b981,#059669); box-shadow:0 8px 24px rgba(5,150,105,.4); transform:translateY(-1px); }
.ev-submit:disabled { opacity:.4; cursor:not-allowed; }

.upload-zone {
  display:flex; align-items:center; gap:10px;
  padding:12px 14px; border:2px dashed #cbd5e1; border-radius:10px;
  cursor:pointer; transition:border-color .2s; background:#f8fafc;
}
.upload-zone:hover { border-color:#10b981; background:#f0fdf4; }

.ev-type-opt {
  display:flex; align-items:flex-start; gap:10px;
  padding:10px 12px; border-radius:12px; border:2px solid #e2e8f0;
  cursor:pointer; transition:all .15s; background:#fff;
}
.ev-type-opt:hover { border-color:#10b981; background:#f0fdf4; }
.ev-type-opt input[type=radio] { position:absolute; opacity:0; pointer-events:none; }
.ev-type-opt:has(input:checked) { border-color:#059669; background:#f0fdf4; box-shadow:0 0 0 3px rgba(5,150,105,.12); }
.ev-type-icon { font-size:17px; line-height:1; flex-shrink:0; margin-top:2px; }
.ev-type-body { font-size:12px; color:#334155; line-height:1.4; }
.ev-type-body strong { font-weight:700; color:#0f172a; font-size:12.5px; }
.ev-type-body small { color:#64748b; font-size:11px; }

@media print { .no-print { display:none !important; } }
</style>

<div class="ev-page">

<!-- ══ HERO ══ -->
<div class="ev-hero anim-fd no-print" style="margin-bottom:18px;">
  <div class="ev-hero-shimmer"></div>
  <div class="ev-hero-inner">
    <div>
      <div class="ev-hero-badge">
        <span class="pulse-dot"></span>
        Event Management
      </div>
      <h1 class="ev-hero-title">EV<em>ENTS</em></h1>
      <p class="ev-hero-sub">Schedule · Venues · Moderators · Registrations</p>
    </div>
    <?php if(isSuperAdmin()):?>
    <button type="button" onclick="openAddEvtModal()" class="btn-add no-print">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" x2="12" y1="5" y2="19"/><line x1="5" x2="19" y1="12" y2="12"/></svg>
      Add Event
    </button>
    <?php endif;?>
  </div>
</div>

<?php if(isset($_GET['ok'])):?>
<script>
document.addEventListener('DOMContentLoaded', function(){
  var msgs  = {1:'<?= addslashes($msgs[1]) ?>',2:'<?= addslashes($msgs[2]) ?>',3:'<?= addslashes($msgs[3]) ?>'};
  var icons = {1:'success',2:'success',3:'warning'};
  var ok    = <?=(int)$_GET['ok']?>;
  if (typeof Swal !== 'undefined' && msgs[ok]) {
    Swal.fire({ title: ok===3?'Deleted!':'Success!', text:msgs[ok], icon:icons[ok]||'success', confirmButtonColor:'#059669', confirmButtonText:'OK', timer:ok===3?2500:3000, timerProgressBar:true });
  }
});
</script>
<?php endif;?>

<?php if($pageantExistsErr):?>
<script>
document.addEventListener('DOMContentLoaded', function(){
  if (typeof Swal !== 'undefined') {
    Swal.fire({
      title: '👑 Pageant Event Already Exists!',
      html: `Only <strong>1 Pageant event</strong> is allowed at a time.<br><br>Edit the existing one to change its details.`,
      icon: 'warning', confirmButtonColor: '#059669', confirmButtonText: 'OK, Got It',
      showCancelButton: <?= $pageantExistingId ? 'true' : 'false' ?>,
      cancelButtonText: 'Edit Existing Pageant', cancelButtonColor: '#9d174d',
    }).then(function(result){
      <?php if($pageantExistingId && $existingPageantEvt): ?>
      if (result.isDismissed && result.dismiss === Swal.DismissReason.cancel) { openEditEvt(<?= $existingPageantJson ?>); }
      <?php endif; ?>
    });
  }
});
</script>
<?php endif;?>

<!-- ══ STATS ══ -->
<?php
  $totalEvents   = count($events);
  $ongoingCount  = count(array_filter($events, fn($e)=> $e['status']==='Ongoing'));
  $upcomingCount = count(array_filter($events, fn($e)=> $e['status']==='Upcoming'));
  $doneCount     = count(array_filter($events, fn($e)=> $e['status']==='Done'));
  $stats = [
    ['val'=>$totalEvents,   'lbl'=>'Total Events', 'icon'=>'📋', 'bg'=>'#f1f5f9', 'color'=>'#334155'],
    ['val'=>$ongoingCount,  'lbl'=>'Ongoing',      'icon'=>'🔵', 'bg'=>'#dbeafe', 'color'=>'#1d4ed8'],
    ['val'=>$upcomingCount, 'lbl'=>'Upcoming',     'icon'=>'🟡', 'bg'=>'#fef3c7', 'color'=>'#b45309'],
    ['val'=>$doneCount,     'lbl'=>'Completed',    'icon'=>'✅', 'bg'=>'#dcfce7', 'color'=>'#15803d'],
  ];
?>
<div class="stat-grid anim-fd no-print" style="animation-delay:.05s">
  <?php foreach($stats as $s): ?>
  <div class="stat-card">
    <div class="stat-icon" style="background:<?=$s['bg']?>"><?=$s['icon']?></div>
    <div>
      <div class="stat-val" style="color:<?=$s['color']?>"><?=$s['val']?></div>
      <div class="stat-lbl"><?=$s['lbl']?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- ══ FILTERS + SEARCH ══ -->
<div class="filter-row anim-fu no-print" style="animation-delay:.08s">
  <div class="filter-pills">
    <?php
      $evFilters = ['all'=>'All Events'];
      if(HAS_SPORTS) $evFilters['Sports']='🏃 Sports';
      if(HAS_SOCIO)  $evFilters['Socio-Cultural']='🎨 Socio-Cultural';
      $evFilters['Pageant']='👑 Pageant';
      foreach($evFilters as $k=>$v): $on=$fc===$k; ?>
    <a href="events?cat=<?=$k?>" class="filter-pill<?=$on?' active':''?>"><?=$v?></a>
    <?php endforeach; ?>
  </div>
  <div class="search-wrap">
    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
    <input type="text" id="evSearch" class="search-inp" placeholder="Search events…" oninput="filterEvents(this.value)">
  </div>
</div>
<div id="evSearchCount" style="font-size:12px;font-weight:600;color:#94a3b8;margin-bottom:12px;display:none;"></div>

<?php
/* ══ VIEWER VIEW ══ */
if(!isSuperAdmin() && !isJudge()): ?>

<?php if(!$events): ?>
<div style="text-align:center;padding:80px 24px;">
  <div style="font-size:48px;margin-bottom:12px;">📋</div>
  <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:20px;color:#334155;margin-bottom:6px;">No events yet</div>
  <p style="color:#94a3b8;font-size:13.5px;">Events will appear here once they're added.</p>
</div>
<?php else: ?>
<div class="ev-card-grid">
<?php foreach($events as $i=>$ev):
  $delay = min($i+1, 12);
  $jassigned = $eventJudges[$ev['event_id']] ?? [];
  $regCount  = $regCounts[$ev['event_id']] ?? 0;
  $catCfg = [
    'Sports'         => ['emoji'=>'🏃','bg'=>'#dbeafe','color'=>'#1d4ed8','border'=>'#bfdbfe','accent'=>'#2563eb'],
    'Socio-Cultural' => ['emoji'=>'🎨','bg'=>'#d1fae5','color'=>'#065f46','border'=>'#6ee7b7','accent'=>'#059669'],
    'Pageant'        => ['emoji'=>'👑','bg'=>'#fce7f3','color'=>'#9d174d','border'=>'#fbcfe8','accent'=>'#be185d'],
  ];
  $cfg = $catCfg[$ev['category']] ?? $catCfg['Sports'];
  $stCfg = [
    'Ongoing'  => ['dot'=>'sdot-ongoing',  'label'=>'🔴 Live Now'],
    'Done'     => ['dot'=>'sdot-done',     'label'=>'✅ Completed'],
    'Upcoming' => ['dot'=>'sdot-upcoming', 'label'=>'📅 Upcoming'],
  ];
  $sc = $stCfg[$ev['status']] ?? $stCfg['Upcoming'];
?>
<div class="ev-viewer-card cd-<?=$delay?>">
  <?php if(!empty($ev['image_path'])): ?>
  <div style="position:relative;height:156px;overflow:hidden;">
    <img src="<?=BASE_URL?>/uploads/events/<?=htmlspecialchars($ev['image_path'])?>" alt="<?=htmlspecialchars($ev['event_name'])?>" style="width:100%;height:100%;object-fit:cover;">
    <div style="position:absolute;inset:0;background:linear-gradient(to bottom,transparent 30%,rgba(15,23,42,.8) 100%);"></div>
    <div style="position:absolute;top:10px;right:10px;">
      <span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:rgba(255,255,255,.9);color:#334155;backdrop-filter:blur(4px);">
        <span class="sdot <?=$sc['dot']?>"></span><?=$ev['status']?>
      </span>
    </div>
    <div style="position:absolute;bottom:10px;left:10px;">
      <span style="display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;background:<?=$cfg['bg']?>;color:<?=$cfg['color']?>;">
        <?=$cfg['emoji']?> <?=$ev['category']?>
      </span>
    </div>
  </div>
  <?php else: ?>
  <div style="position:relative;height:100px;overflow:hidden;background:linear-gradient(135deg,<?=$cfg['accent']?>22,<?=$cfg['accent']?>08);display:flex;align-items:center;justify-content:center;">
    <span style="font-size:46px;opacity:.2;"><?=$cfg['emoji']?></span>
    <div style="position:absolute;top:10px;right:10px;">
      <span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:#fff;color:#334155;border:1px solid #e2e8f0;">
        <span class="sdot <?=$sc['dot']?>"></span><?=$ev['status']?>
      </span>
    </div>
    <div style="position:absolute;bottom:10px;left:10px;">
      <span style="display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;background:<?=$cfg['bg']?>;color:<?=$cfg['color']?>;border:1px solid <?=$cfg['border']?>;">
        <?=$cfg['emoji']?> <?=$ev['category']?>
      </span>
    </div>
  </div>
  <?php endif; ?>
  <div style="padding:14px 16px;flex:1;display:flex;flex-direction:column;gap:8px;">
    <h3 style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:15px;color:#0f172a;line-height:1.3;margin:0;">
      <?=htmlspecialchars($ev['event_name'])?>
    </h3>
    <div style="display:flex;flex-direction:column;gap:6px;font-size:12.5px;color:#64748b;">
      <?php if($ev['event_date']): ?>
      <div style="display:flex;align-items:center;gap:6px;">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
        <span style="font-weight:600;color:#334155;"><?=date('F j, Y', strtotime($ev['event_date']))?></span>
        <?php if($ev['event_time']): ?><span style="color:#cbd5e1;">·</span><span><?=date('g:i A', strtotime($ev['event_time']))?></span><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if($ev['venue']??''): ?>
      <div style="display:flex;align-items:center;gap:6px;">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
        <span><?=htmlspecialchars($ev['venue'])?></span>
      </div>
      <?php endif; ?>
    </div>
    <div style="border-top:1px solid #f1f5f9;padding-top:8px;margin-top:auto;display:flex;align-items:center;justify-content:space-between;">
      <span style="font-size:11.5px;font-weight:600;color:#94a3b8;"><?=$regCount?> college<?=$regCount!=1?'s':''?> registered</span>
      <?php if(!$jassigned): ?>
      <span style="font-size:11px;font-weight:600;color:#d97706;padding:2px 7px;border-radius:6px;background:#fef3c7;border:1px solid #fde68a;">⚠ Unassigned</span>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php else: // ══ ADMIN / JUDGE VIEW ══ ?>

<?php if(!$events): ?>
<div style="background:#fff;border-radius:16px;border:1.5px solid #e2e8f0;padding:56px 24px;text-align:center;">
  <div style="font-size:40px;margin-bottom:10px;">📋</div>
  <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:16px;color:#334155;margin-bottom:4px;">No events yet</div>
  <div style="font-size:13px;color:#94a3b8;">Add your first event to get started.</div>
</div>
<?php else: ?>

<!-- ══ DESKTOP TABLE ══ -->
<div class="desktop-tbl tbl-wrap anim-fu" style="animation-delay:.1s">
  <div class="tbl-shimmer"></div>
  <div class="tbl-scroll">
    <table class="ev-tbl">
      <thead>
        <tr>
          <th>Event</th>
          <th style="text-align:center;">Category</th>
          <th>Date &amp; Time</th>
          <th>Venue</th>
          <th style="text-align:center;">Type</th>
          <th>Moderators</th>
          <th style="text-align:center;">Reg</th>
          <th style="text-align:center;">Status</th>
          <?php if(isJudge()||isSuperAdmin()):?><th style="text-align:center;">Update</th><?php endif;?>
          <?php if(isSuperAdmin()):?><th style="text-align:center;">Actions</th><?php endif;?>
        </tr>
      </thead>
      <tbody>
        <?php foreach($events as $ev):
          $catPill = ['Sports'=>'pill pill-sports','Socio-Cultural'=>'pill pill-socio','Pageant'=>'pill pill-pageant'][$ev['category']] ?? 'pill pill-sports';
          $catEmoji = ['Sports'=>'🏃','Socio-Cultural'=>'🎨','Pageant'=>'👑'][$ev['category']] ?? '📋';
          $stPill   = ['Done'=>'pill pill-done','Ongoing'=>'pill pill-ongoing','Upcoming'=>'pill pill-upcoming'][$ev['status']] ?? 'pill pill-upcoming';
          $stDot    = ['Done'=>'sdot-done','Ongoing'=>'sdot-ongoing','Upcoming'=>'sdot-upcoming'][$ev['status']] ?? 'sdot-upcoming';
          $jassigned= $eventJudges[$ev['event_id']] ?? [];
          $regCount = $regCounts[$ev['event_id']] ?? 0;

          $evJudgeIds = array_column(db()->all("SELECT judge_id FROM judge_events WHERE event_id=?", [$ev['event_id']]), 'judge_id');
          $evPtsRows  = db()->all("SELECT rank_place,points FROM event_points WHERE event_id=? ORDER BY rank_place", [$ev['event_id']]);
          $evPtsMap   = [];
          foreach($evPtsRows as $r) { $evPtsMap[(int)$r['rank_place']] = (int)$r['points']; }
          $evMaxPPD   = (int)($ev['max_participants_per_dept'] ?? 1);
          $evEditData = htmlspecialchars(json_encode([
            'event_id'=>$ev['event_id'],'event_name'=>$ev['event_name'],'category'=>$ev['category'],
            'event_type'=>$ev['event_type'] ?? 'team',
            'event_date'=>$ev['event_date'],'event_time'=>$ev['event_time'],'max_points'=>$ev['max_points'],
            'max_participants_per_dept'=>$evMaxPPD,'venue'=>$ev['venue'],'status'=>$ev['status'],
            'judge_ids'=>$evJudgeIds,'event_points'=>$evPtsMap,'image_path'=>$ev['image_path']??null,
          ]), ENT_QUOTES);
          $evT = $ev['event_type'] ?? 'team';
          $typeLabels = [
            'team'         => ['icon'=>'👥','label'=>'Team','cls'=>'pill-green'],
            'team+members' => ['icon'=>'👥+','label'=>'T+Members','cls'=>'pill-violet'],
            'individual'   => ['icon'=>'🧑','label'=>'Individual','cls'=>'pill-amber'],
            'pageant'      => ['icon'=>'👑','label'=>'Pageant','cls'=>'pill-pageant'],
          ];
          $tl = $typeLabels[$evT] ?? $typeLabels['team'];
        ?>
        <tr data-ev-name="<?=htmlspecialchars(strtolower($ev['event_name']))?>" data-ev-cat="<?=htmlspecialchars(strtolower($ev['category']))?>">
          <td>
            <div class="ev-name-cell">
              <?php if(!empty($ev['image_path'])): ?>
              <img src="<?=BASE_URL?>/uploads/events/<?=htmlspecialchars($ev['image_path'])?>" alt="" class="ev-thumb">
              <?php else: ?>
              <div class="ev-thumb-placeholder"><?=$catEmoji?></div>
              <?php endif; ?>
              <div>
                <div class="ev-name-text"><?=htmlspecialchars($ev['event_name'])?></div>
              </div>
            </div>
          </td>
          <td style="text-align:center;"><span class="<?=$catPill?>"><?=$catEmoji?> <?=$ev['category']?></span></td>
          <td style="white-space:nowrap;">
            <?php if($ev['event_date']): ?>
            <div style="font-weight:600;color:#334155;font-size:12px;"><?=date('M d, Y', strtotime($ev['event_date']))?></div>
            <?php if($ev['event_time']): ?>
            <div style="color:#94a3b8;font-size:11px;margin-top:2px;"><?=date('g:i A', strtotime($ev['event_time']))?></div>
            <?php endif; ?>
            <?php else: ?><span style="color:#cbd5e1;font-size:12px;font-style:italic;">TBA</span><?php endif; ?>
          </td>
          <td>
            <?php if($ev['venue']??''): ?>
            <span style="color:#64748b;font-size:12px;display:block;max-width:110px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?=htmlspecialchars($ev['venue'])?></span>
            <?php else: ?><span style="color:#e2e8f0;">—</span><?php endif; ?>
          </td>
          <td style="text-align:center;">
            <span class="pill <?=$tl['cls']?>"><?=$tl['icon']?> <?=$tl['label']?></span>
          </td>
          <td>
            <?php if($jassigned): ?>
            <div style="display:flex;flex-direction:column;gap:3px;">
              <?php foreach($jassigned as $jn): ?>
              <div style="display:flex;align-items:center;gap:5px;">
                <div style="width:20px;height:20px;border-radius:50%;background:linear-gradient(135deg,#dbeafe,#bfdbfe);display:flex;align-items:center;justify-content:center;color:#1d4ed8;font-weight:800;font-size:8px;flex-shrink:0;"><?=strtoupper(substr($jn,0,1))?></div>
                <span style="font-size:11.5px;color:#64748b;"><?=htmlspecialchars($jn)?></span>
              </div>
              <?php endforeach; ?>
            </div>
            <?php else: ?>
            <span class="pill pill-amber" style="font-size:10px;">⚠ Unassigned</span>
            <?php endif; ?>
          </td>
          <td style="text-align:center;">
            <?php if($regCount>0): ?><span class="pill pill-green"><?=$regCount?></span>
            <?php else: ?><span style="color:#e2e8f0;">—</span><?php endif; ?>
          </td>
          <td style="text-align:center;">
            <span class="<?=$stPill?>" style="display:inline-flex;align-items:center;gap:4px;">
              <span class="sdot <?=$stDot?>"></span><?=$ev['status']?>
            </span>
          </td>
          <?php if(isJudge()||isSuperAdmin()):?>
          <td style="text-align:center;">
            <?php if(isSuperAdmin() || canAccessEvent($ev['event_id'])):?>
            <form method="POST">
              <input type="hidden" name="action" value="update_status">
              <input type="hidden" name="event_id" value="<?=$ev['event_id']?>">
              <select name="status" onchange="this.form.submit()" class="status-sel" style="min-width:100px;">
                <?php foreach(['Upcoming','Ongoing','Done'] as $s): ?>
                <option <?=$ev['status']===$s?'selected':''?>><?=$s?></option>
                <?php endforeach; ?>
              </select>
            </form>
            <?php else:?><span style="color:#e2e8f0;">—</span><?php endif;?>
          </td>
          <?php endif;?>
          <?php if(isSuperAdmin()):?>
          <td>
            <div style="display:flex;align-items:center;gap:5px;justify-content:center;flex-wrap:wrap;">
              <button type="button" onclick="openEditEvt(<?=$evEditData?>)" class="btn-sm btn-edit">
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                Edit
              </button>
              <a href="scores" onclick="sessionStorage.setItem('autoEvent','<?=$ev['event_id']?>')" class="btn-sm btn-score">
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                Score
              </a>
              <form id="delEvtForm_<?=$ev['event_id']?>" method="POST" style="display:none;">
                <input type="hidden" name="action" value="delete_event">
                <input type="hidden" name="event_id" value="<?=$ev['event_id']?>">
              </form>
              <button type="button" onclick="confirmDeleteEvent(<?=$ev['event_id']?>,'<?=htmlspecialchars($ev['event_name'],ENT_QUOTES)?>')" class="btn-sm btn-del">
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
              </button>
            </div>
          </td>
          <?php endif;?>
        </tr>
        <?php endforeach;?>
      </tbody>
    </table>
  </div>
</div>

<!-- ══ MOBILE CARDS ══ -->
<div class="mobile-cards anim-fu" style="animation-delay:.1s">
  <?php foreach($events as $i=>$ev):
    $catEmoji = ['Sports'=>'🏃','Socio-Cultural'=>'🎨','Pageant'=>'👑'][$ev['category']] ?? '📋';
    $catPill  = ['Sports'=>'pill pill-sports','Socio-Cultural'=>'pill pill-socio','Pageant'=>'pill pill-pageant'][$ev['category']] ?? 'pill pill-sports';
    $stDot    = ['Done'=>'sdot-done','Ongoing'=>'sdot-ongoing','Upcoming'=>'sdot-upcoming'][$ev['status']] ?? 'sdot-upcoming';
    $stBg     = ['Done'=>'#dcfce7','Ongoing'=>'#dbeafe','Upcoming'=>'#fef3c7'][$ev['status']] ?? '#fef3c7';
    $stClr    = ['Done'=>'#166534','Ongoing'=>'#1e40af','Upcoming'=>'#92400e'][$ev['status']] ?? '#92400e';
    $jassigned= $eventJudges[$ev['event_id']] ?? [];
    $regCount = $regCounts[$ev['event_id']] ?? 0;
    $evT      = $ev['event_type'] ?? 'team';
    $typeLabels = [
      'team'         => ['icon'=>'👥','label'=>'Team'],
      'team+members' => ['icon'=>'👥+','label'=>'Team+Members'],
      'individual'   => ['icon'=>'🧑','label'=>'Individual'],
      'pageant'      => ['icon'=>'👑','label'=>'Pageant'],
    ];
    $tl = $typeLabels[$evT] ?? $typeLabels['team'];

    $evJudgeIds = array_column(db()->all("SELECT judge_id FROM judge_events WHERE event_id=?", [$ev['event_id']]), 'judge_id');
    $evPtsRows  = db()->all("SELECT rank_place,points FROM event_points WHERE event_id=? ORDER BY rank_place", [$ev['event_id']]);
    $evPtsMap   = [];
    foreach($evPtsRows as $r) { $evPtsMap[(int)$r['rank_place']] = (int)$r['points']; }
    $evMaxPPD   = (int)($ev['max_participants_per_dept'] ?? 1);
    $evEditData = htmlspecialchars(json_encode([
      'event_id'=>$ev['event_id'],'event_name'=>$ev['event_name'],'category'=>$ev['category'],
      'event_type'=>$ev['event_type'] ?? 'team',
      'event_date'=>$ev['event_date'],'event_time'=>$ev['event_time'],'max_points'=>$ev['max_points'],
      'max_participants_per_dept'=>$evMaxPPD,'venue'=>$ev['venue'],'status'=>$ev['status'],
      'judge_ids'=>$evJudgeIds,'event_points'=>$evPtsMap,'image_path'=>$ev['image_path']??null,
    ]), ENT_QUOTES);
  ?>
  <div class="adm-card" data-ev-name="<?=htmlspecialchars(strtolower($ev['event_name']))?>" data-ev-cat="<?=htmlspecialchars(strtolower($ev['category']))?>">
    <!-- Card Header -->
    <div class="adm-card-header">
      <?php if(!empty($ev['image_path'])): ?>
      <img src="<?=BASE_URL?>/uploads/events/<?=htmlspecialchars($ev['image_path'])?>" alt="" class="adm-card-thumb">
      <?php else: ?>
      <div class="adm-card-thumb-ph"><?=$catEmoji?></div>
      <?php endif; ?>
      <div style="flex:1;min-width:0;">
        <div class="adm-card-title"><?=htmlspecialchars($ev['event_name'])?></div>
        <div style="display:flex;gap:6px;margin-top:5px;flex-wrap:wrap;">
          <span class="<?=$catPill?>"><?=$catEmoji?> <?=$ev['category']?></span>
          <span class="pill" style="background:<?=$stBg?>;color:<?=$stClr?>;">
            <span class="sdot <?=$stDot?>"></span><?=$ev['status']?>
          </span>
        </div>
      </div>
    </div>

    <!-- Card Body -->
    <div class="adm-card-body">
      <!-- Date & Venue row -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div>
          <div class="adm-card-row-label" style="margin-bottom:3px;">📅 Date</div>
          <div style="font-size:12.5px;font-weight:600;color:#334155;">
            <?php if($ev['event_date']): ?>
            <?=date('M d, Y', strtotime($ev['event_date']))?>
            <?php if($ev['event_time']): ?><br><span style="font-weight:400;color:#94a3b8;font-size:11.5px;"><?=date('g:i A', strtotime($ev['event_time']))?></span><?php endif; ?>
            <?php else: ?><span style="color:#94a3b8;font-style:italic;">TBA</span><?php endif; ?>
          </div>
        </div>
        <div>
          <div class="adm-card-row-label" style="margin-bottom:3px;">📍 Venue</div>
          <div style="font-size:12.5px;font-weight:500;color:#334155;">
            <?=($ev['venue']??'') ? htmlspecialchars($ev['venue']) : '<span style="color:#94a3b8;font-style:italic;">—</span>'?>
          </div>
        </div>
      </div>

      <!-- Type & Reg row -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div>
          <div class="adm-card-row-label" style="margin-bottom:3px;">🏷 Type</div>
          <div style="font-size:12.5px;font-weight:600;color:#334155;"><?=$tl['icon']?> <?=$tl['label']?></div>
        </div>
        <div>
          <div class="adm-card-row-label" style="margin-bottom:3px;">🏫 Registered</div>
          <div style="font-size:12.5px;font-weight:600;color:#334155;">
            <?=$regCount?> college<?=$regCount!=1?'s':''?>
          </div>
        </div>
      </div>

      <!-- Moderators -->
      <div>
        <div class="adm-card-row-label" style="margin-bottom:5px;">👤 Moderators</div>
        <?php if($jassigned): ?>
        <div style="display:flex;flex-wrap:wrap;gap:6px;">
          <?php foreach($jassigned as $jn): ?>
          <div style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:20px;font-size:12px;font-weight:600;color:#1d4ed8;">
            <div style="width:18px;height:18px;border-radius:50%;background:#2563eb;color:#fff;font-size:9px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?=strtoupper(substr($jn,0,1))?></div>
            <?=htmlspecialchars($jn)?>
          </div>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <span class="pill pill-amber" style="font-size:11px;">⚠ Unassigned</span>
        <?php endif; ?>
      </div>
    </div>

    <!-- Card Footer: Status + Actions -->
    <div class="adm-card-footer">
      <?php if(isJudge()||isSuperAdmin()): ?>
      <?php if(isSuperAdmin() || canAccessEvent($ev['event_id'])): ?>
      <form method="POST" class="adm-card-status-form">
        <input type="hidden" name="action" value="update_status">
        <input type="hidden" name="event_id" value="<?=$ev['event_id']?>">
        <select name="status" onchange="this.form.submit()" class="status-sel">
          <?php foreach(['Upcoming','Ongoing','Done'] as $s): ?>
          <option <?=$ev['status']===$s?'selected':''?>><?=$s?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <?php endif; ?>
      <?php endif; ?>

      <?php if(isSuperAdmin()): ?>
      <div class="adm-card-actions">
        <button type="button" onclick="openEditEvt(<?=$evEditData?>)" class="btn-sm btn-edit">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          Edit
        </button>
        <a href="scores" onclick="sessionStorage.setItem('autoEvent','<?=$ev['event_id']?>')" class="btn-sm btn-score">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
          Score
        </a>
        <form id="delEvtForm_<?=$ev['event_id']?>" method="POST" style="display:none;">
          <input type="hidden" name="action" value="delete_event">
          <input type="hidden" name="event_id" value="<?=$ev['event_id']?>">
        </form>
        <button type="button" onclick="confirmDeleteEvent(<?=$ev['event_id']?>,'<?=htmlspecialchars($ev['event_name'],ENT_QUOTES)?>')" class="btn-sm btn-del">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
          Delete
        </button>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php endif; // events exist ?>
<?php endif; // admin vs viewer ?>

</div><!-- .ev-page -->


<?php if(isSuperAdmin()):?>
<?php $rankLabels = ['🥇 1st','🥈 2nd','🥉 3rd','4th','5th']; $rankDefs = [10,7,5,3,1]; ?>

<!-- ══ ADD EVENT MODAL ══ -->
<div class="ev-modal" id="mAddEvt">
  <div class="ev-mbox">
    <div class="modal-handle"></div>
    <div class="ev-mhead">
      <span class="ev-mtitle">➕ Add New Event</span>
      <button type="button" class="ev-mclose" onclick="closeEvModal('mAddEvt')">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg>
      </button>
    </div>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="action" value="add_event">
      <div class="ev-mbody">

        <div>
          <label class="f-label">Event Name *</label>
          <input type="text" name="event_name" required class="f-input" placeholder="e.g. Basketball 5v5">
        </div>

        <div class="f-grid-2">
          <div>
            <label class="f-label">Category *</label>
            <select name="category" class="f-input" id="addCat" onchange="syncEventType('add'); updAddCatHint()">
              <?php if(HAS_SPORTS): ?><option value="Sports">🏃 Sports</option><?php endif; ?>
              <?php if(HAS_SOCIO):  ?><option value="Socio-Cultural">🎨 Socio-Cultural</option><?php endif; ?>
              <option value="Pageant">👑 Pageant</option>
            </select>
          </div>
          <div>
            <label class="f-label">Max Points</label>
            <input type="number" name="max_points" value="100" min="1" class="f-input">
          </div>
        </div>

        <div id="addEventTypeWrap">
          <label class="f-label">Registration Type *</label>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <label class="ev-type-opt">
              <input type="radio" name="event_type" value="team" checked onchange="updAddCatHint(); updAddMaxPPDVis()">
              <span class="ev-type-icon">👥</span>
              <span class="ev-type-body"><strong>Team</strong><br><small>Whole college as one unit</small></span>
            </label>
            <label class="ev-type-opt">
              <input type="radio" name="event_type" value="team+members" onchange="updAddCatHint(); updAddMaxPPDVis()">
              <span class="ev-type-icon">👥+</span>
              <span class="ev-type-body"><strong>Team + Members</strong><br><small>Team + individual members</small></span>
            </label>
            <label class="ev-type-opt">
              <input type="radio" name="event_type" value="individual" onchange="updAddCatHint(); updAddMaxPPDVis()">
              <span class="ev-type-icon">🧑</span>
              <span class="ev-type-body"><strong>Individual</strong><br><small>Students only, no team entry</small></span>
            </label>
          </div>
        </div>

        <div id="addMaxPPDWrap">
          <label class="f-label" id="addMaxPPDLabel">Max Participants per College</label>
          <select name="max_participants_per_dept" class="f-input" id="addMaxPPD">
            <?php for($n=1;$n<=10;$n++): ?><option value="<?=$n?>"><?=$n?> per college</option><?php endfor; ?>
          </select>
        </div>

        <div id="addCatHint" class="cat-hint"></div>

        <div class="f-grid-2">
          <div>
            <label class="f-label">Date</label>
            <input type="date" name="event_date" class="f-input">
          </div>
          <div>
            <label class="f-label">Time</label>
            <input type="time" name="event_time" class="f-input">
          </div>
        </div>

        <div class="f-grid-2">
          <div>
            <label class="f-label">Venue</label>
            <input type="text" name="venue" class="f-input" placeholder="Main Gym">
          </div>
          <div>
            <label class="f-label">Status</label>
            <select name="status" class="f-input">
              <option>Upcoming</option><option>Ongoing</option><option>Done</option>
            </select>
          </div>
        </div>

        <div>
          <label class="f-label">Event Banner <span style="font-size:10px;color:#94a3b8;text-transform:none;font-weight:500;">(JPG / PNG / WEBP · optional)</span></label>
          <div id="addImgPreviewWrap" style="display:none;margin-bottom:8px;border-radius:10px;overflow:hidden;max-height:120px;">
            <img id="addImgPreview" style="width:100%;height:120px;object-fit:cover;display:block;">
          </div>
          <label class="upload-zone">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            <span id="addImgLabel" style="font-size:13px;color:#64748b;">Tap to upload banner…</span>
            <input type="file" name="event_image" id="addImgInput" accept="image/jpeg,image/png,image/webp" style="display:none;"
              onchange="previewImg(this,'addImgPreview','addImgPreviewWrap','addImgLabel')">
          </label>
        </div>

        <div>
          <label class="f-label">Assign Moderator/s</label>
          <?php if($judges):?>
          <div class="judge-list">
            <?php foreach($judges as $j):?>
            <label class="judge-row" id="ajLabel_<?=$j['user_id']?>" onclick="toggleJudgeRow(this)">
              <input type="checkbox" name="judge_ids[]" value="<?=$j['user_id']?>" style="width:16px;height:16px;accent-color:#059669;flex-shrink:0;">
              <div class="judge-avatar-lg"><?=strtoupper(substr($j['full_name'],0,1))?></div>
              <div>
                <div style="font-weight:700;font-size:13px;color:#0f172a;"><?=htmlspecialchars($j['full_name'])?></div>
                <div style="font-size:11px;color:#94a3b8;">@<?=htmlspecialchars($j['username'])?></div>
              </div>
            </label>
            <?php endforeach;?>
          </div>
          <?php else:?>
          <div style="padding:14px;border:1.5px dashed #e2e8f0;border-radius:10px;text-align:center;color:#94a3b8;font-size:13px;">
            No moderators yet. <a href="admin/users" style="color:#059669;font-weight:700;">Add moderators →</a>
          </div>
          <?php endif;?>
        </div>

        <div>
          <label class="f-label">Points per Rank</label>
          <div class="pts-grid">
            <?php foreach($rankLabels as $ri=>$rl): $ri1=$ri+1; ?>
            <div class="pts-row">
              <div class="pts-lbl"><?=$rl?></div>
              <div class="pts-inp">
                <input type="number" name="rank_pts[<?=$ri1?>]" value="<?=$rankDefs[$ri]?>" min="0" max="9999"
                       class="f-input" onchange="previewPts('add')" oninput="previewPts('add')">
              </div>
              <div class="pts-unit">pts</div>
            </div>
            <?php endforeach;?>
          </div>
          <div class="pts-preview" id="addPtsPreview"></div>
        </div>

      </div>
      <div class="ev-mfoot">
        <button type="submit" id="addEvtSubmitBtn" class="ev-submit">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" x2="12" y1="5" y2="19"/><line x1="5" x2="19" y1="12" y2="12"/></svg>
          Create Event
        </button>
      </div>
    </form>
  </div>
</div>

<!-- ══ EDIT EVENT MODAL ══ -->
<div class="ev-modal" id="mEditEvt">
  <div class="ev-mbox">
    <div class="modal-handle"></div>
    <div class="ev-mhead">
      <span class="ev-mtitle">✏️ Edit Event</span>
      <button type="button" class="ev-mclose" onclick="closeEvModal('mEditEvt')">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg>
      </button>
    </div>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="action" value="edit_event">
      <input type="hidden" name="event_id" id="eeId">
      <div class="ev-mbody">

        <div>
          <label class="f-label">Event Name *</label>
          <input type="text" name="event_name" required class="f-input" id="eeName">
        </div>

        <div class="f-grid-2">
          <div>
            <label class="f-label">Category *</label>
            <select name="category" class="f-input" id="eeCat" onchange="updEditCatHint()">
              <?php if(HAS_SPORTS): ?><option value="Sports">🏃 Sports</option><?php endif; ?>
              <?php if(HAS_SOCIO):  ?><option value="Socio-Cultural">🎨 Socio-Cultural</option><?php endif; ?>
              <option value="Pageant">👑 Pageant</option>
            </select>
          </div>
          <div>
            <label class="f-label">Max Points</label>
            <input type="number" name="max_points" class="f-input" id="eePts" min="1">
          </div>
        </div>

        <div id="editEventTypeWrap">
          <label class="f-label">Registration Type *</label>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <label class="ev-type-opt" id="editOpt_team">
              <input type="radio" name="event_type" value="team" onchange="updEditCatHint(); updEditMaxPPDVis()">
              <span class="ev-type-icon">👥</span>
              <span class="ev-type-body"><strong>Team</strong><br><small>Whole college as one unit</small></span>
            </label>
            <label class="ev-type-opt" id="editOpt_team_members">
              <input type="radio" name="event_type" value="team+members" onchange="updEditCatHint(); updEditMaxPPDVis()">
              <span class="ev-type-icon">👥+</span>
              <span class="ev-type-body"><strong>Team + Members</strong><br><small>Team + individual members</small></span>
            </label>
            <label class="ev-type-opt" id="editOpt_individual">
              <input type="radio" name="event_type" value="individual" onchange="updEditCatHint(); updEditMaxPPDVis()">
              <span class="ev-type-icon">🧑</span>
              <span class="ev-type-body"><strong>Individual</strong><br><small>Students only</small></span>
            </label>
          </div>
        </div>

        <div id="editMaxPPDWrap">
          <label class="f-label" id="editMaxPPDLabel">Max Participants per College</label>
          <select name="max_participants_per_dept" class="f-input" id="eeMaxPPD">
            <?php for($n=1;$n<=10;$n++): ?><option value="<?=$n?>"><?=$n?> per college</option><?php endfor; ?>
          </select>
        </div>

        <div id="eeCatHint" class="cat-hint"></div>

        <div class="f-grid-2">
          <div>
            <label class="f-label">Date</label>
            <input type="date" name="event_date" class="f-input" id="eeDate">
          </div>
          <div>
            <label class="f-label">Time</label>
            <input type="time" name="event_time" class="f-input" id="eeTime">
          </div>
        </div>

        <div class="f-grid-2">
          <div>
            <label class="f-label">Venue</label>
            <input type="text" name="venue" class="f-input" id="eeVenue">
          </div>
          <div>
            <label class="f-label">Status</label>
            <select name="status" class="f-input" id="eeStatus">
              <option>Upcoming</option><option>Ongoing</option><option>Done</option>
            </select>
          </div>
        </div>

        <div>
          <label class="f-label">Event Banner <span style="font-size:10px;color:#94a3b8;text-transform:none;font-weight:500;">(leave blank to keep current)</span></label>
          <div id="editCurrentImg" style="display:none;margin-bottom:8px;border-radius:10px;overflow:hidden;max-height:120px;position:relative;">
            <img id="editCurrentImgEl" style="width:100%;height:120px;object-fit:cover;display:block;">
            <div style="position:absolute;top:6px;left:8px;padding:2px 8px;border-radius:6px;background:rgba(0,0,0,.6);color:#fff;font-size:10px;font-weight:700;">Current Banner</div>
          </div>
          <div id="editImgPreviewWrap" style="display:none;margin-bottom:8px;border-radius:10px;overflow:hidden;max-height:120px;">
            <img id="editImgPreview" style="width:100%;height:120px;object-fit:cover;display:block;">
          </div>
          <label class="upload-zone">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            <span id="editImgLabel" style="font-size:13px;color:#64748b;">Tap to replace banner…</span>
            <input type="file" name="event_image" id="editImgInput" accept="image/jpeg,image/png,image/webp" style="display:none;"
              onchange="previewImg(this,'editImgPreview','editImgPreviewWrap','editImgLabel')">
          </label>
        </div>

        <div>
          <label class="f-label">Assign Moderator/s</label>
          <?php if($judges):?>
          <div class="judge-list">
            <?php foreach($judges as $j):?>
            <label class="judge-row" id="ejLabel_<?=$j['user_id']?>" onclick="toggleJudgeRow(this)">
              <input type="checkbox" name="judge_ids[]" value="<?=$j['user_id']?>" id="ejCb_<?=$j['user_id']?>" style="width:16px;height:16px;accent-color:#059669;flex-shrink:0;">
              <div class="judge-avatar-lg"><?=strtoupper(substr($j['full_name'],0,1))?></div>
              <div>
                <div style="font-weight:700;font-size:13px;color:#0f172a;"><?=htmlspecialchars($j['full_name'])?></div>
                <div style="font-size:11px;color:#94a3b8;">@<?=htmlspecialchars($j['username'])?></div>
              </div>
            </label>
            <?php endforeach;?>
          </div>
          <?php else:?>
          <div style="padding:14px;border:1.5px dashed #e2e8f0;border-radius:10px;text-align:center;color:#94a3b8;font-size:13px;">
            No moderators yet.
          </div>
          <?php endif;?>
        </div>

        <div>
          <label class="f-label">Points per Rank</label>
          <div class="pts-grid">
            <?php foreach($rankLabels as $ri=>$rl): $ri1=$ri+1; ?>
            <div class="pts-row">
              <div class="pts-lbl"><?=$rl?></div>
              <div class="pts-inp">
                <input type="number" name="rank_pts[<?=$ri1?>]" value="<?=$rankDefs[$ri]?>" min="0" max="9999"
                       class="f-input" id="eePts<?=$ri1?>" onchange="previewPts('edit')" oninput="previewPts('edit')">
              </div>
              <div class="pts-unit">pts</div>
            </div>
            <?php endforeach;?>
          </div>
          <div class="pts-preview" id="editPtsPreview"></div>
        </div>

      </div>
      <div class="ev-mfoot">
        <button type="submit" class="ev-submit">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
          Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

<script>
var _existingPageantName = <?= $existingPageantEvt ? json_encode($existingPageantEvt['event_name']) : 'null' ?>;
var _existingPageantData = <?= $existingPageantJson ?>;

var _typeHints = {
  'team':         { bg:'#eff6ff', color:'#1e40af', text:'👥 <strong>Team:</strong> The entire college competes as one unit. Auto-registered for all colleges.' },
  'team+members': { bg:'#f0fdf4', color:'#065f46', text:'👥+ <strong>Team + Members:</strong> Team is registered first, then individual members can be added per college.' },
  'individual':   { bg:'#fef3c7', color:'#92400e', text:'🧑 <strong>Individual:</strong> Students register individually under their college. No team-level auto-register.' },
  'pageant':      { bg:'#fdf4ff', color:'#7e22ce', text:'👑 <strong>Pageant:</strong> Set how many contestants per college. Scored via criteria on the Pageant page. Only 1 Pageant event allowed.' },
};

function _getEventType(prefix) {
  var modal = prefix==='add' ? 'mAddEvt' : 'mEditEvt';
  var radios = document.querySelectorAll('#' + modal + ' input[name="event_type"]');
  for (var i=0; i<radios.length; i++) { if (radios[i].checked) return radios[i].value; }
  return 'team';
}
function _setEventType(prefix, val) {
  var modal = prefix==='add' ? 'mAddEvt' : 'mEditEvt';
  var radios = document.querySelectorAll('#' + modal + ' input[name="event_type"]');
  radios.forEach(function(r){ r.checked = (r.value === val); });
}

function syncEventType(prefix) {
  var cat = document.getElementById(prefix==='add' ? 'addCat' : 'eeCat').value;
  var wrap = document.getElementById(prefix==='add' ? 'addEventTypeWrap' : 'editEventTypeWrap');
  if (cat === 'Pageant') {
    _setEventType(prefix, 'pageant');
    if (wrap) wrap.style.display = 'none';
    if (prefix === 'add') { var sel = document.getElementById('addMaxPPD'); if (sel && sel.value === '1') sel.value = '2'; }
  } else {
    if (wrap) wrap.style.display = '';
    if (_getEventType(prefix) === 'pageant') _setEventType(prefix, 'team');
  }
  if (prefix==='add') { updAddMaxPPDVis(); updAddCatHint(); }
  else { updEditMaxPPDVis(); updEditCatHint(); }
}

function updAddMaxPPDVis() {
  var t = _getEventType('add');
  var w = document.getElementById('addMaxPPDWrap');
  var lbl = document.getElementById('addMaxPPDLabel');
  var sel = document.getElementById('addMaxPPD');
  if (t === 'team') { if (w) w.style.display = 'none'; }
  else {
    if (w) w.style.display = '';
    if (lbl) lbl.textContent = t === 'pageant' ? 'Max Contestants per College' : 'Max Participants per College';
    if (sel && sel.value === '1' && t === 'pageant') sel.value = '2';
  }
}
function updEditMaxPPDVis() {
  var t = _getEventType('edit');
  var w = document.getElementById('editMaxPPDWrap');
  var lbl = document.getElementById('editMaxPPDLabel');
  if (t === 'team') { if (w) w.style.display = 'none'; }
  else {
    if (w) w.style.display = '';
    if (lbl) lbl.textContent = t === 'pageant' ? 'Max Contestants per College' : 'Max Participants per College';
  }
}

function _openModal(id)  { document.getElementById(id).classList.add('open');    document.body.style.overflow='hidden'; }
function _closeModal(id) { document.getElementById(id).classList.remove('open'); document.body.style.overflow=''; }
function closeEvModal(id)  { _closeModal(id); }
function openAddEvtModal() { _openModal('mAddEvt'); previewPts('add'); syncEventType('add'); updAddCatHint(); }

document.querySelectorAll('.ev-modal').forEach(function(m){
  m.addEventListener('click', function(e){ if(e.target===m) _closeModal(m.id); });
});
document.addEventListener('keydown', function(e){
  if(e.key==='Escape') document.querySelectorAll('.ev-modal.open').forEach(function(m){ _closeModal(m.id); });
});

function _applyTypeHint(el, evType) {
  var c = _typeHints[evType] || _typeHints['team'];
  el.style.background = c.bg; el.style.color = c.color;
  el.style.borderRadius = '10px'; el.style.border = '';
  el.innerHTML = c.text;
}
function updAddCatHint() {
  var cat  = document.getElementById('addCat').value;
  var hint = document.getElementById('addCatHint');
  var btn  = document.getElementById('addEvtSubmitBtn');
  if (cat === 'Pageant' && _existingPageantName) {
    hint.style.background = '#fffbeb'; hint.style.color = '#92400e';
    hint.style.border = '1.5px solid #fde68a'; hint.style.borderRadius = '10px';
    hint.innerHTML = '⚠️ <strong>Pageant already exists:</strong> "' + _existingPageantName + '"<br><span style="font-size:12px;">Only 1 Pageant allowed. Edit the existing one instead.</span><br><button type="button" onclick="closeEvModal(\'mAddEvt\');openEditEvt(_existingPageantData);" style="margin-top:8px;padding:5px 14px;border-radius:7px;background:#9d174d;color:#fff;border:none;font-size:12px;font-weight:700;cursor:pointer;">✏️ Edit Existing Pageant</button>';
    if (btn) btn.disabled = true;
  } else {
    _applyTypeHint(hint, _getEventType('add'));
    if (btn) btn.disabled = false;
  }
}
function updEditCatHint() {
  _applyTypeHint(document.getElementById('eeCatHint'), _getEventType('edit'));
}

function toggleJudgeRow(label) {
  setTimeout(function(){ var cb=label.querySelector('input[type=checkbox]'); label.classList.toggle('checked', cb.checked); }, 0);
}
function previewImg(input, previewId, wrapId, labelId) {
  if (!input.files || !input.files[0]) return;
  var reader = new FileReader();
  reader.onload = function(e) {
    document.getElementById(previewId).src = e.target.result;
    document.getElementById(wrapId).style.display = 'block';
    document.getElementById(labelId).textContent = input.files[0].name;
  };
  reader.readAsDataURL(input.files[0]);
}

function openEditEvt(data) {
  document.getElementById('eeId').value     = data.event_id;
  document.getElementById('eeName').value   = data.event_name;
  document.getElementById('eeCat').value    = data.category;
  document.getElementById('eePts').value    = data.max_points;
  document.getElementById('eeMaxPPD').value = data.max_participants_per_dept || '1';
  document.getElementById('eeDate').value   = data.event_date  || '';
  document.getElementById('eeTime').value   = data.event_time  || '';
  document.getElementById('eeVenue').value  = data.venue       || '';
  document.getElementById('eeStatus').value = data.status;

  var evType = data.event_type || (data.category === 'Pageant' ? 'pageant' : 'team');
  _setEventType('edit', evType);
  var typeWrap = document.getElementById('editEventTypeWrap');
  if (typeWrap) typeWrap.style.display = (data.category === 'Pageant') ? 'none' : '';
  updEditMaxPPDVis();

  <?php foreach($judges as $j):?>
  (function() {
    var cb = document.getElementById('ejCb_<?=$j['user_id']?>');
    var lb = document.getElementById('ejLabel_<?=$j['user_id']?>');
    if (cb && lb) {
      var checked = Array.isArray(data.judge_ids) && data.judge_ids.map(Number).indexOf(<?=$j['user_id']?>) !== -1;
      cb.checked = checked; lb.classList.toggle('checked', checked);
    }
  })();
  <?php endforeach;?>

  var ep = data.event_points || {}; var defs = [10,7,5,3,1];
  for (var r=1; r<=5; r++) { var el = document.getElementById('eePts'+r); if (el) el.value = (ep[r]!==undefined) ? ep[r] : defs[r-1]; }

  var curWrap = document.getElementById('editCurrentImg');
  var curImg  = document.getElementById('editCurrentImgEl');
  var newWrap = document.getElementById('editImgPreviewWrap');
  var newInp  = document.getElementById('editImgInput');
  var editLbl = document.getElementById('editImgLabel');
  if (newWrap) newWrap.style.display = 'none';
  if (newInp)  newInp.value = '';
  if (editLbl) editLbl.textContent = 'Tap to replace banner…';
  if (curWrap && curImg) {
    if (data.image_path) { curImg.src = '<?=BASE_URL?>/uploads/events/' + data.image_path; curWrap.style.display = 'block'; }
    else { curWrap.style.display = 'none'; }
  }

  previewPts('edit'); updEditCatHint(); _openModal('mEditEvt');
}

function previewPts(prefix) {
  var medals = ['🥇','🥈','🥉','4th','5th'];
  var div = document.getElementById(prefix + 'PtsPreview');
  if (!div) return;
  var html = '';
  for (var r=1; r<=5; r++) {
    var val;
    if (prefix === 'edit') { var el = document.getElementById('eePts'+r); val = el ? el.value : '?'; }
    else { var el2 = document.querySelector('#mAddEvt input[name="rank_pts['+r+']"]'); val = el2 ? el2.value : '?'; }
    html += '<span class="preview-pill">' + medals[r-1] + ' ' + val + 'pts</span>';
  }
  div.innerHTML = html;
}

function confirmDeleteEvent(eid, name) {
  Swal.fire({
    title: 'Delete Event?',
    html: '<strong>' + name + '</strong> will be permanently deleted.',
    icon: 'warning', showCancelButton: true,
    confirmButtonColor: '#ef4444', cancelButtonColor: '#64748b',
    confirmButtonText: 'Yes, delete it', cancelButtonText: 'Cancel',
  }).then(function(result) { if (result.isConfirmed) document.getElementById('delEvtForm_'+eid).submit(); });
}

/* Search — works on both table rows and mobile cards */
function filterEvents(q) {
  q = q.trim().toLowerCase();
  var rows  = document.querySelectorAll('.ev-tbl tbody tr[data-ev-name]');
  var cards = document.querySelectorAll('.adm-card[data-ev-name]');
  var visible = 0;
  function match(el) { return !q || el.dataset.evName.indexOf(q)!==-1 || el.dataset.evCat.indexOf(q)!==-1; }
  rows.forEach(function(r)  { r.style.display  = match(r)  ? '' : 'none'; if(match(r))  visible++; });
  cards.forEach(function(c) { c.style.display  = match(c)  ? '' : 'none'; });
  var countEl = document.getElementById('evSearchCount');
  if (q) { countEl.style.display=''; countEl.textContent = visible + ' event'+(visible!==1?'s':'')+' found'; }
  else   { countEl.style.display='none'; }
}

document.addEventListener('DOMContentLoaded', function() {
  previewPts('add');
  syncEventType('add');
  updAddCatHint();
});
</script>

<?php endif; // isSuperAdmin ?>

<?php require_once 'includes/footer.php'; ?>
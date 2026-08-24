<?php
// ════════════════════════════════════════════════════════════════
// AJAX HANDLER — must be FIRST, before any output or includes
// Triggered by fetch('reveal?ajax=1', {method:'POST', ...})
// ════════════════════════════════════════════════════════════════
if (isset($_GET['ajax'])) {
    ob_start();
    error_reporting(0);
    require_once '../includes/auth.php';
    startSession();
    ob_end_clean();

    header('Content-Type: application/json');
    header('Cache-Control: no-store');

    if (!isLoggedIn() || !isSuperAdmin()) {
        echo json_encode(['ok'=>false,'msg'=>'Unauthorized']); exit;
    }

    $raw  = (string)file_get_contents('php://input');
    $post = [];
    parse_str($raw, $post);
    $post = array_merge($post, $_POST);

    $action = trim($post['action'] ?? '');
    $eid    = (int)($post['event_id'] ?? 0);
    $cat    = trim($post['category'] ?? '');

    if (!$action) {
        echo json_encode(['ok'=>false,'msg'=>'No action received','raw'=>substr($raw,0,200),'_post'=>$_POST]); exit;
    }

    try {
        switch ($action) {
            case 'reveal':
                db()->run("UPDATE events SET reveal_locked=0 WHERE event_id=?", [$eid]);
                updateLeaderboard();
                echo json_encode(['ok'=>true,'msg'=>'Results revealed!','state'=>'revealed']); break;
            case 'lock':
                db()->run("UPDATE events SET reveal_locked=1 WHERE event_id=?", [$eid]);
                updateLeaderboard();
                echo json_encode(['ok'=>true,'msg'=>'Results hidden.','state'=>'locked']); break;
            case 'reveal_category':
                db()->run("UPDATE events SET reveal_locked=0 WHERE category=?", [$cat]);
                updateLeaderboard();
                echo json_encode(['ok'=>true,'msg'=>"All $cat results revealed!"]); break;
            case 'lock_category':
                db()->run("UPDATE events SET reveal_locked=1 WHERE category=?", [$cat]);
                updateLeaderboard();
                echo json_encode(['ok'=>true,'msg'=>"All $cat results hidden."]); break;
            case 'reveal_all':
                db()->run("UPDATE events SET reveal_locked=0");
                updateLeaderboard();
                echo json_encode(['ok'=>true,'msg'=>'All results revealed!']); break;
            case 'lock_all':
                db()->run("UPDATE events SET reveal_locked=1");
                updateLeaderboard();
                echo json_encode(['ok'=>true,'msg'=>'All results hidden.']); break;
            default:
                echo json_encode(['ok'=>false,'msg'=>'Unknown action: '.$action]);
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>'DB error: '.$e->getMessage()]);
    }
    exit;
}

// ════════════════════════════════════════════════════════════════
// PAGE RENDER — only reached on normal GET (no ?ajax)
// ════════════════════════════════════════════════════════════════
ob_start();
error_reporting(0);
require_once '../includes/auth.php';
startSession();
requireRole(['superadmin']);
ob_end_clean();

// ── Load all events grouped by category ──────────────────────────────────────
$finalizedIds = getPageantFinalizedEventIds();
$allEvents    = db()->all("SELECT * FROM events ORDER BY category ASC, event_date ASC, event_name ASC");

$grouped = ['Sports'=>[], 'Socio-Cultural'=>[], 'Pageant'=>[]];
foreach ($allEvents as $ev) {
    $eid      = (int)$ev['event_id'];
    $cat      = $ev['category'];
    $isLocked = (bool)($ev['reveal_locked'] ?? 0);

    // Scoring progress (Pageant only — Sports/Socio is instant on score save)
    $pct = 100;
    if ($cat === 'Pageant') {
        // Fast path: marked Done = 100%
        if (($ev['status'] ?? '') === 'Done') {
            $pct = 100;
        } else {
            // Use judge_events for this specific event, fallback to all pageant judges
            $judges = db()->all(
                "SELECT DISTINCT u.user_id FROM users u
                 INNER JOIN judge_events je ON je.judge_id=u.user_id AND je.event_id=?
                 WHERE u.role='pageant_judge'", [$eid]);
            if (!$judges) $judges = db()->all("SELECT user_id FROM users WHERE role='pageant_judge'");

            $allCrit = db()->all("SELECT criteria_id FROM pageant_criteria WHERE event_id=?", [$eid]);
            $regs    = db()->all("SELECT team_id, student_id FROM event_registrations WHERE event_id=?", [$eid]);
            $total   = count($judges) * count($regs) * count($allCrit);
            $scored  = 0;
            if ($total > 0) {
                foreach ($judges as $j) {
                    $jid = (int)$j['user_id'];
                    foreach ($regs as $reg) {
                        $tid = $reg['team_id']    ? (int)$reg['team_id']    : null;
                        $sid = $reg['student_id'] ? (int)$reg['student_id'] : null;
                        if ($tid) $scored += (int)db()->one("SELECT COUNT(DISTINCT criteria_id) c FROM pageant_scores WHERE event_id=? AND judge_id=? AND team_id=?",    [$eid,$jid,$tid])['c'];
                        else      $scored += (int)db()->one("SELECT COUNT(DISTINCT criteria_id) c FROM pageant_scores WHERE event_id=? AND judge_id=? AND student_id=?", [$eid,$jid,$sid])['c'];
                    }
                }
            }
            $pct = $total > 0 ? round($scored / $total * 100) : 0;
        }
    } else {
        // Sports/Socio: check if any score has been entered
        $hasScore = (int)(db()->one("SELECT COUNT(*) c FROM scores WHERE event_id=?", [$eid])['c'] ?? 0);
        $pct      = $hasScore > 0 ? 100 : 0;
    }

    $grouped[$cat][] = [
        'event_id'   => $eid,
        'event_name' => $ev['event_name'],
        'event_date' => $ev['event_date'],
        'status'     => $ev['status'],
        'isLocked'   => $isLocked,
        'isDone'     => $cat === 'Pageant'
            ? (in_array($eid, $finalizedIds, true) || $ev['status'] === 'Done')
            : ($pct > 0),
        'pct'        => $pct,
    ];
}

$catMeta = [
    'Sports'         => ['icon'=>'🏃', 'color'=>'#1d4ed8', 'lt'=>'#dbeafe', 'bd'=>'#bfdbfe', 'accent'=>'#1e40af'],
    'Socio-Cultural' => ['icon'=>'🎨', 'color'=>'#065f46', 'lt'=>'#d1fae5', 'bd'=>'#6ee7b7', 'accent'=>'#047857'],
    'Pageant'        => ['icon'=>'👑', 'color'=>'#9d174d', 'lt'=>'#fce7f3', 'bd'=>'#f9a8d4', 'accent'=>'#be185d'],
];

// Filter categories shown based on current system mode
if (IS_PAGEANT_MODE) {
    $catMeta = array_intersect_key($catMeta, array_flip(['Pageant']));
} elseif (IS_SOCIO_PAGEANT_MODE) {
    $catMeta = array_intersect_key($catMeta, array_flip(['Socio-Cultural','Pageant']));
} elseif (IS_SPORTS_PAGEANT_MODE) {
    $catMeta = array_intersect_key($catMeta, array_flip(['Sports','Pageant']));
}
// IS_INTRAMS_MODE: keep all three

require_once '../includes/header.php';
?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800;900&family=Barlow:wght@400;500;600;700&display=swap');
:root {
  --ink:#0f172a;--ink-2:#1e293b;--ink-3:#475569;--ink-4:#94a3b8;--ink-5:#cbd5e1;
  --surface:#fff;--sf2:#f8fafc;--sf3:#f1f5f9;--border:#e2e8f0;
  --green:#16a34a;--green-lt:#f0fdf4;--green-bd:#bbf7d0;
  --pink:#be185d;--pink-lt:#fdf2f8;--pink-bd:#f9a8d4;
  --gold:#d97706;--gold-lt:#fffbeb;--gold-bd:#fde68a;
  --r:14px;--shadow:0 4px 24px rgba(0,0,0,.07);
}
[data-theme="dark"]{
  --ink:#f1f5f9;--ink-2:#e2e8f0;--ink-3:#94a3b8;--ink-4:#64748b;
  --surface:#1e293b;--sf2:#0f172a;--sf3:#1e293b;--border:#334155;
  --pink-lt:#2d0a1c;--green-lt:#052e16;--gold-lt:#1c1004;
}
.pg-wrap{max-width:960px;margin:0 auto;padding:0 16px 80px;}
.pg-head{margin-bottom:28px;animation:fadeUp .4s ease both;}
.pg-head-eyebrow{display:inline-flex;align-items:center;gap:7px;font-size:11px;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:var(--ink-4);margin-bottom:8px;}
.pg-title{font-family:'Barlow Condensed',sans-serif;font-size:40px;font-weight:900;letter-spacing:2px;color:var(--ink);line-height:1;text-transform:uppercase;}
.pg-sub{font-size:13.5px;color:var(--ink-4);margin-top:6px;}

/* Global controls bar */
.global-bar{background:var(--sf2);border:1.5px solid var(--border);border-radius:var(--r);padding:14px 20px;margin-bottom:24px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;}
.global-bar-label{font-size:13px;font-weight:700;color:var(--ink-3);}
.global-btns{display:flex;gap:8px;flex-wrap:wrap;}

/* Category section */
.cat-section{margin-bottom:28px;animation:fadeUp .35s ease both;}
.cat-header{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 18px;border-radius:var(--r) var(--r) 0 0;border:1.5px solid;border-bottom:none;}
.cat-header-left{display:flex;align-items:center;gap:10px;}
.cat-icon{font-size:22px;}
.cat-name{font-family:'Barlow Condensed',sans-serif;font-size:20px;font-weight:900;text-transform:uppercase;letter-spacing:1px;}
.cat-count{font-size:12px;font-weight:600;opacity:.65;}
.cat-body{border:1.5px solid var(--border);border-radius:0 0 var(--r) var(--r);overflow:hidden;}

/* Event rows */
.event-row{display:flex;align-items:center;gap:14px;padding:14px 18px;border-bottom:1px solid var(--border);background:var(--surface);transition:background .15s;}
.event-row:last-child{border-bottom:none;}
.event-row:hover{background:var(--sf2);}
.event-row.is-revealed{border-left:3px solid var(--green);}
.event-row.is-locked{border-left:3px solid;}

.ev-dot{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
.ev-dot.locked{background:var(--pink-lt);}
.ev-dot.revealed{background:var(--green-lt);}
.ev-dot.pending{background:var(--gold-lt);}

.ev-meta{flex:1;min-width:0;}
.ev-name{font-weight:700;font-size:14px;color:var(--ink);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.ev-chips{display:flex;gap:5px;flex-wrap:wrap;margin-top:4px;}
.chip{font-size:10.5px;font-weight:700;letter-spacing:.4px;padding:2px 8px;border-radius:20px;text-transform:uppercase;}
.chip-locked{background:var(--pink-lt);color:var(--pink);border:1px solid var(--pink-bd);}
.chip-revealed{background:var(--green-lt);color:var(--green);border:1px solid var(--green-bd);}
.chip-done{background:var(--green-lt);color:var(--green);border:1px solid var(--green-bd);}
.chip-scoring{background:var(--gold-lt);color:var(--gold);border:1px solid var(--gold-bd);}
.chip-pending{background:var(--sf3);color:var(--ink-4);border:1px solid var(--border);}

/* Progress bar (inline, compact) */
.prog-wrap{display:flex;align-items:center;gap:6px;margin-top:5px;}
.prog-bar{flex:1;height:4px;border-radius:999px;background:var(--sf3);overflow:hidden;max-width:120px;}
.prog-fill{height:100%;border-radius:999px;transition:width .6s cubic-bezier(.16,1,.3,1);}
.prog-fill.done{background:var(--green);}
.prog-fill.partial{background:var(--gold);}
.prog-pct{font-size:10px;font-weight:700;color:var(--ink-4);}

/* Buttons */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:9px;border:none;font-size:12px;font-weight:700;cursor:pointer;transition:all .18s;white-space:nowrap;font-family:inherit;}
.btn:disabled{opacity:.4;cursor:not-allowed;}
.btn-reveal{background:var(--pink);color:#fff;box-shadow:0 3px 10px rgba(190,24,93,.25);}
.btn-reveal:hover:not(:disabled){background:#9d174d;transform:translateY(-1px);box-shadow:0 5px 16px rgba(190,24,93,.35);}
.btn-lock{background:var(--sf3);color:var(--ink-3);border:1.5px solid var(--border);}
.btn-lock:hover:not(:disabled){background:var(--border);color:var(--ink);}
.btn-sm{padding:6px 12px;font-size:11px;}
.btn-global-reveal{background:linear-gradient(135deg,#be185d,#9d174d);color:#fff;box-shadow:0 4px 14px rgba(190,24,93,.3);}
.btn-global-reveal:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(190,24,93,.4);}
.btn-global-lock{background:var(--sf2);color:var(--ink-3);border:1.5px solid var(--border);}
.btn-global-lock:hover{background:var(--border);color:var(--ink);}

/* Toast */
.toast{position:fixed;bottom:28px;left:50%;transform:translateX(-50%) translateY(80px);background:var(--ink-2);color:#fff;padding:12px 24px;border-radius:12px;font-size:13.5px;font-weight:600;box-shadow:0 8px 32px rgba(0,0,0,.25);z-index:9999;white-space:nowrap;transition:transform .3s cubic-bezier(.16,1,.3,1),opacity .3s;opacity:0;pointer-events:none;}
.toast.show{transform:translateX(-50%) translateY(0);opacity:1;}
.toast.success{background:#15803d;}
.toast.error{background:#be185d;}

/* Confirm modal */
.modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:900;display:none;align-items:center;justify-content:center;}
.modal-backdrop.open{display:flex;}
.modal-box{background:var(--surface);border-radius:20px;padding:32px 28px;max-width:400px;width:90%;box-shadow:0 24px 80px rgba(0,0,0,.25);animation:modalIn .3s cubic-bezier(.16,1,.3,1);}
@keyframes modalIn{from{opacity:0;transform:scale(.9) translateY(16px);}}
.modal-crown{font-size:48px;text-align:center;margin-bottom:16px;}
.modal-title{font-family:'Barlow Condensed',sans-serif;font-size:26px;font-weight:900;text-align:center;color:var(--ink);letter-spacing:1px;text-transform:uppercase;margin-bottom:8px;}
.modal-desc{font-size:13.5px;color:var(--ink-3);text-align:center;line-height:1.6;margin-bottom:20px;}
.modal-event{background:var(--sf3);border:1.5px solid var(--border);border-radius:10px;padding:10px 16px;font-weight:700;color:var(--ink-2);text-align:center;margin-bottom:20px;font-size:14px;}
.modal-btns{display:flex;gap:10px;}
.modal-btns .btn-cancel{flex:1;padding:12px;border-radius:10px;border:1.5px solid var(--border);background:var(--sf2);font-size:14px;font-weight:600;cursor:pointer;color:var(--ink-3);font-family:inherit;}
.modal-btns .btn-confirm{flex:2;padding:12px;border-radius:10px;border:none;background:var(--pink);color:#fff;font-size:14px;font-weight:700;cursor:pointer;transition:all .2s;font-family:inherit;display:flex;align-items:center;justify-content:center;gap:7px;}
.modal-btns .btn-confirm:hover{background:#9d174d;}

/* Empty */
.empty-row{text-align:center;padding:32px;color:var(--ink-4);font-size:13px;}

@keyframes fadeUp{from{opacity:0;transform:translateY(12px);}}
</style>

<div class="pg-wrap">
  <div class="pg-head">
    <div class="pg-head-eyebrow"><span class="material-icons" style="font-size:14px;">visibility</span> Admin Control</div>
    <div class="pg-title">Results <span style="color:var(--pink);">Reveal</span> Control</div>
    <div class="pg-sub">Control exactly when results go live for the public — for ALL event types. 🎤</div>
  </div>

  <!-- Global Controls -->
  <div class="global-bar">
    <div class="global-bar-label">🌐 Global Controls</div>
    <div class="global-btns">
      <button class="btn btn-global-lock" onclick="globalAction('lock_all')">
        <span class="material-icons" style="font-size:14px;">lock</span> Hide All
      </button>
      <button class="btn btn-global-reveal" onclick="globalAction('reveal_all')">
        <span class="material-icons" style="font-size:14px;">public</span> Reveal Everything
      </button>
    </div>
  </div>

  <?php foreach ($catMeta as $cat => $cm):
    $evs = $grouped[$cat] ?? [];
    $allRevealed = !empty($evs) && !in_array(true, array_column($evs,'isLocked'),true);
    $allLocked   = !empty($evs) && !in_array(false,array_column($evs,'isLocked'),true);
    $catSlug = strtolower(str_replace('-','_',$cat));
  ?>
  <div class="cat-section" id="cat-<?=$catSlug?>" style="animation-delay:<?=array_search($cat,array_keys($catMeta)) * 0.08?>s">
    <div class="cat-header" style="background:<?=$cm['lt']?>;border-color:<?=$cm['bd']?>;color:<?=$cm['color']?>;">
      <div class="cat-header-left">
        <span class="cat-icon"><?=$cm['icon']?></span>
        <span class="cat-name"><?=$cat?></span>
        <span class="cat-count"><?=count($evs)?> event<?=count($evs)!==1?'s':''?></span>
      </div>
      <?php if (!empty($evs)): ?>
      <div style="display:flex;gap:7px;">
        <?php if (!$allLocked): ?>
        <button class="btn btn-sm btn-lock" onclick="categoryAction('lock_category', <?=htmlspecialchars(json_encode($cat), ENT_QUOTES)?>)">
          <span class="material-icons" style="font-size:13px;">lock</span> Hide All
        </button>
        <?php endif; ?>
        <?php if (!$allRevealed): ?>
        <button class="btn btn-sm btn-reveal" onclick="categoryAction('reveal_category', <?=htmlspecialchars(json_encode($cat), ENT_QUOTES)?>)">
          <span class="material-icons" style="font-size:13px;">lock_open</span> Reveal All
        </button>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <div class="cat-body">
      <?php if (empty($evs)): ?>
        <div class="empty-row">No <?=$cat?> events found.</div>
      <?php else: foreach ($evs as $i => $ev):
        $dotClass = $ev['isLocked'] ? 'locked' : 'revealed';
        $dotIcon  = $ev['isLocked'] ? '🔒' : ($ev['isDone'] ? '🌟' : '📋');
        if (!$ev['isDone'] && $ev['pct'] < 100) $dotClass = 'pending';
      ?>
      <div class="event-row <?=$ev['isLocked']?'is-locked':'is-revealed'?>"
           id="row-<?=$ev['event_id']?>"
           style="<?=$ev['isLocked']?'border-left-color:'.$cm['accent'].';':''?>">

        <div class="ev-dot <?=$dotClass?>" id="dot-<?=$ev['event_id']?>"><?=$dotIcon?></div>

        <div class="ev-meta">
          <div class="ev-name"><?=htmlspecialchars($ev['event_name'])?></div>
          <div class="ev-chips">
            <?php if ($cat === 'Pageant'): ?>
              <?php if ($ev['isDone']): ?><span class="chip chip-done">✓ Scoring Done</span>
              <?php elseif ($ev['pct'] > 0): ?><span class="chip chip-scoring">⏱ Scoring <?=$ev['pct']?>%</span>
              <?php else: ?><span class="chip chip-pending">Not Started</span><?php endif; ?>
            <?php else: ?>
              <?php if ($ev['pct'] > 0): ?><span class="chip chip-done">✓ Scored</span>
              <?php else: ?><span class="chip chip-pending">No scores yet</span><?php endif; ?>
            <?php endif; ?>
            <span class="chip <?=$ev['isLocked']?'chip-locked':'chip-revealed'?>" id="chip-<?=$ev['event_id']?>">
              <?=$ev['isLocked']?'🔒 Hidden':'🌟 Live'?>
            </span>
          </div>
          <?php if ($cat === 'Pageant' && $ev['pct'] < 100): ?>
          <div class="prog-wrap">
            <div class="prog-bar">
              <div class="prog-fill <?=$ev['pct']>=100?'done':($ev['pct']>0?'partial':'none')?>" style="width:<?=$ev['pct']?>%"></div>
            </div>
            <span class="prog-pct"><?=$ev['pct']?>% judged</span>
          </div>
          <?php endif; ?>
        </div>

        <div id="btn-<?=$ev['event_id']?>">
          <?php if ($ev['isLocked']): ?>
            <button class="btn btn-reveal" onclick="confirmReveal(<?=$ev['event_id']?>, <?=htmlspecialchars(json_encode($ev['event_name']), ENT_QUOTES)?>, <?=htmlspecialchars(json_encode($cat), ENT_QUOTES)?>)">
              <span class="material-icons" style="font-size:14px;">lock_open</span> Reveal
            </button>
          <?php else: ?>
            <button class="btn btn-lock" onclick="lockEvent(<?=$ev['event_id']?>, <?=htmlspecialchars(json_encode($ev['event_name']), ENT_QUOTES)?>, <?=htmlspecialchars(json_encode($cat), ENT_QUOTES)?>)">
              <span class="material-icons" style="font-size:14px;">lock</span> Hide
            </button>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Modals injected into document.body via JS to escape overflow:hidden stacking context -->
<div id="rv-toast-anchor"></div>

<script>
// ─── Inject modal CSS via <style> tag ────────────────────────────────────────
var _rvStyle = document.createElement('style');
_rvStyle.textContent = [
  '.rv-bd{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:99999;display:none;align-items:center;justify-content:center}',
  '.rv-bd.open{display:flex}',
  '.rv-bx{background:var(--surface,#fff);border-radius:20px;padding:32px 28px;max-width:400px;width:90%;box-shadow:0 24px 80px rgba(0,0,0,.35)}',
  '.rv-crown{font-size:44px;text-align:center;margin-bottom:12px}',
  '.rv-title{font-family:Barlow Condensed,sans-serif;font-size:24px;font-weight:900;text-align:center;color:var(--ink,#0f172a);text-transform:uppercase;margin-bottom:8px}',
  '.rv-desc{font-size:13px;color:var(--ink-3,#475569);text-align:center;line-height:1.6;margin-bottom:16px}',
  '.rv-scope{background:var(--sf3,#f1f5f9);border:1.5px solid var(--border,#e2e8f0);border-radius:10px;padding:9px 14px;font-weight:700;color:var(--ink-2,#1e293b);text-align:center;margin-bottom:18px;font-size:13px}',
  '.rv-btns{display:flex;gap:10px}',
  '.rv-can{flex:1;padding:12px;border-radius:10px;border:1.5px solid var(--border,#e2e8f0);background:var(--sf2,#f8fafc);font-size:14px;font-weight:600;cursor:pointer;color:var(--ink-3,#475569);font-family:inherit}',
  '.rv-ok{flex:2;padding:12px;border-radius:10px;border:none;color:#fff;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit;display:flex;align-items:center;justify-content:center;gap:7px}',
  '.rv-tw{position:fixed;bottom:28px;left:50%;transform:translateX(-50%) translateY(80px);z-index:99999;pointer-events:none;opacity:0;transition:transform .3s ease,opacity .3s;white-space:nowrap}',
  '.rv-tw.show{transform:translateX(-50%) translateY(0);opacity:1}',
  '.rv-tb{padding:12px 24px;border-radius:12px;font-size:13.5px;font-weight:600;box-shadow:0 8px 32px rgba(0,0,0,.25);color:#fff;background:#1e293b}',
  '.rv-tw.success .rv-tb{background:#15803d}',
  '.rv-tw.error .rv-tb{background:#be185d}'
].join('');
document.head.appendChild(_rvStyle);

// ─── Build a modal element without any template literals ─────────────────────
function _rvMakeModal(id, iconId, titleId, descId, scopeId, confirmId, cancelFn, confirmFn) {
  var bd = document.createElement('div');
  bd.className = 'rv-bd'; bd.id = id;

  var bx    = document.createElement('div'); bx.className = 'rv-bx';
  var crown = document.createElement('div'); crown.className = 'rv-crown'; crown.id = iconId; crown.textContent = '🎤';
  var title = document.createElement('div'); title.className = 'rv-title'; title.id = titleId; title.textContent = 'Confirm';
  var desc  = document.createElement('div'); desc.className  = 'rv-desc';  desc.id  = descId;  desc.textContent  = '';
  var scope = document.createElement('div'); scope.className = 'rv-scope'; scope.id = scopeId; scope.textContent = '—';
  var btns  = document.createElement('div'); btns.className  = 'rv-btns';
  var can   = document.createElement('button'); can.className = 'rv-can'; can.textContent = 'Cancel'; can.onclick = cancelFn;
  var ok    = document.createElement('button'); ok.className  = 'rv-ok';  ok.id = confirmId; ok.textContent = 'Yes'; ok.onclick = confirmFn;

  btns.appendChild(can); btns.appendChild(ok);
  bx.appendChild(crown); bx.appendChild(title); bx.appendChild(desc);
  bx.appendChild(scope); bx.appendChild(btns);
  bd.appendChild(bx);

  bd.addEventListener('click', function(e) { if (e.target === bd) cancelFn(); });
  document.body.appendChild(bd);
  return bd;
}

// ─── Create per-event modal ───────────────────────────────────────────────────
_rvMakeModal('rv-modal','rv-icon','rv-title','rv-desc','rv-scope','rv-ok-btn', function(){ closeRvModal(); }, function(){ doRvConfirm(); });

// ─── Create bulk modal ────────────────────────────────────────────────────────
_rvMakeModal('rv-bulk','rv-b-icon','rv-b-title','rv-b-desc','rv-b-scope','rv-b-ok-btn', function(){ closeRvBulk(); }, function(){ doRvBulk(); });

// ─── Create toast ─────────────────────────────────────────────────────────────
var _rvTw = document.createElement('div'); _rvTw.className = 'rv-tw'; _rvTw.id = 'rv-tw';
var _rvTb = document.createElement('div'); _rvTb.className = 'rv-tb'; _rvTb.id = 'rv-tb';
_rvTw.appendChild(_rvTb); document.body.appendChild(_rvTw);

// ─── State ────────────────────────────────────────────────────────────────────
var pendingEid = null, pendingCat = null, pendingAction = null;
var bulkAction = null, bulkCat = null;
var CAT_ICONS = {Sports:'🏃','Socio-Cultural':'🎨',Pageant:'👑'};

<?php $base = rtrim(BASE_URL, '/'); ?>
var REVEAL_URL = '<?= $base ?>/admin/reveals?ajax=1';

// ─── Per-event modal ──────────────────────────────────────────────────────────
function confirmReveal(eid, name, cat) {
  pendingEid = eid; pendingCat = cat; pendingAction = 'reveal';
  document.getElementById('rv-icon').textContent  = CAT_ICONS[cat] || '🎤';
  document.getElementById('rv-title').textContent = 'Reveal Results?';
  document.getElementById('rv-desc').textContent  = 'This will make results visible to everyone immediately.';
  document.getElementById('rv-scope').textContent = name;
  var btn = document.getElementById('rv-ok-btn');
  btn.textContent = 'Yes, Go Live!'; btn.style.background = '#be185d';
  document.getElementById('rv-modal').classList.add('open');
}
function confirmLock(eid, name, cat) {
  pendingEid = eid; pendingCat = cat; pendingAction = 'lock';
  document.getElementById('rv-icon').textContent  = '🔒';
  document.getElementById('rv-title').textContent = 'Hide Results?';
  document.getElementById('rv-desc').textContent  = 'This will hide results from the public board immediately.';
  document.getElementById('rv-scope').textContent = name;
  var btn = document.getElementById('rv-ok-btn');
  btn.textContent = 'Yes, Hide It'; btn.style.background = '#475569';
  document.getElementById('rv-modal').classList.add('open');
}
function closeRvModal() {
  document.getElementById('rv-modal').classList.remove('open');
  pendingEid = pendingCat = pendingAction = null;
}
function closeModal() { closeRvModal(); }
function lockEvent(eid, name, cat) { confirmLock(eid, name, cat); }
function doReveal() { doRvConfirm(); }
async function doRvConfirm() {
  if (!pendingEid || !pendingAction) return;
  var action = pendingAction, eid = pendingEid, cat = pendingCat;
  closeRvModal();
  await toggleEvent(eid, action, cat);
}

// ─── Bulk modal ───────────────────────────────────────────────────────────────
function categoryAction(action, cat) {
  bulkAction = action; bulkCat = cat;
  var isReveal = action === 'reveal_category';
  document.getElementById('rv-b-icon').textContent  = isReveal ? (CAT_ICONS[cat] || '🎨') : '🔒';
  document.getElementById('rv-b-title').textContent = isReveal ? 'Reveal All?' : 'Hide All?';
  document.getElementById('rv-b-desc').textContent  = isReveal
    ? 'All ' + cat + ' results will become visible to everyone immediately.'
    : 'All ' + cat + ' results will be hidden from the public immediately.';
  document.getElementById('rv-b-scope').textContent = cat + ' — All Events';
  var btn = document.getElementById('rv-b-ok-btn');
  btn.textContent = isReveal ? 'Yes, Reveal All' : 'Yes, Hide All';
  btn.style.background = isReveal ? '#be185d' : '#475569';
  document.getElementById('rv-bulk').classList.add('open');
}
function globalAction(action) {
  bulkAction = action; bulkCat = null;
  var isReveal = action === 'reveal_all';
  document.getElementById('rv-b-icon').textContent  = isReveal ? '🌐' : '🔒';
  document.getElementById('rv-b-title').textContent = isReveal ? 'Reveal Everything?' : 'Hide Everything?';
  document.getElementById('rv-b-desc').textContent  = isReveal
    ? 'ALL results for every event will become visible to the public immediately.'
    : 'ALL results for every event will be hidden from the public immediately.';
  document.getElementById('rv-b-scope').textContent = 'All Categories — All Events';
  var btn = document.getElementById('rv-b-ok-btn');
  btn.textContent = isReveal ? 'Yes, Reveal All' : 'Yes, Hide All';
  btn.style.background = isReveal ? '#be185d' : '#475569';
  document.getElementById('rv-bulk').classList.add('open');
}
function closeRvBulk() {
  document.getElementById('rv-bulk').classList.remove('open');
  bulkAction = bulkCat = null;
}
function closeBulkModal() { closeRvBulk(); }
async function doRvBulk() {
  if (!bulkAction) return;
  var action = bulkAction, cat = bulkCat;
  closeRvBulk();
  var params = 'action=' + encodeURIComponent(action);
  if (cat) params += '&category=' + encodeURIComponent(cat);
  try {
    var res  = await fetch(REVEAL_URL, {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:params});
    var data = await res.json();
    if (data.ok) { showToast(data.msg, 'success'); setTimeout(function(){ location.reload(); }, 900); }
    else showToast(data.msg || 'Error', 'error');
  } catch(e) { showToast('Network error: ' + e.message, 'error'); }
}
function doBulk() { doRvBulk(); }

// ─── Single event toggle ──────────────────────────────────────────────────────
async function toggleEvent(eid, action, cat) {
  var btn = document.querySelector('#btn-' + eid + ' button');
  if (btn) { btn.disabled = true; btn.textContent = '…'; }
  var params = 'action=' + encodeURIComponent(action) + '&event_id=' + eid + '&category=' + encodeURIComponent(cat);
  try {
    var res  = await fetch(REVEAL_URL, {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:params});
    var text = await res.text();
    var data;
    try { data = JSON.parse(text); }
    catch(e) {
      showToast('Server error — check PHP logs', 'error');
      console.error('Non-JSON:', text.substring(0, 300));
      if (btn) { btn.disabled = false; btn.textContent = action === 'reveal' ? 'Reveal' : 'Hide'; }
      return;
    }
    if (data.ok) { updateRow(eid, action === 'reveal', cat); showToast(data.msg, 'success'); }
    else { showToast(data.msg || 'Error', 'error'); if (btn) btn.disabled = false; }
  } catch(e) {
    showToast('Network error: ' + e.message, 'error');
    if (btn) { btn.disabled = false; btn.textContent = action === 'reveal' ? 'Reveal' : 'Hide'; }
  }
}

// ─── DOM update after toggle ──────────────────────────────────────────────────
function updateRow(eid, revealed, cat) {
  var row  = document.getElementById('row-' + eid);
  var dot  = document.getElementById('dot-' + eid);
  var chip = document.getElementById('chip-' + eid);
  var wrap = document.getElementById('btn-' + eid);
  if (!row) return;
  var name = (row.querySelector('.ev-name') || {}).textContent || '';
  function esc(v) { return JSON.stringify(v).replace(/"/g, '&quot;'); }
  if (revealed) {
    row.className = row.className.replace('is-locked','') + ' is-revealed';
    row.style.borderLeftColor = '';
    if (dot)  { dot.className = 'ev-dot revealed'; dot.textContent = '🌟'; }
    if (chip) { chip.className = 'chip chip-revealed'; chip.textContent = '🌟 Live'; }
    if (wrap) wrap.innerHTML = '<button class="btn btn-lock" onclick="lockEvent(' + eid + ',' + esc(name) + ',' + esc(cat) + ')"><span class="material-icons" style="font-size:14px">lock</span> Hide</button>';
  } else {
    row.className = row.className.replace('is-revealed','') + ' is-locked';
    if (dot)  { dot.className = 'ev-dot locked'; dot.textContent = '🔒'; }
    if (chip) { chip.className = 'chip chip-locked'; chip.textContent = '🔒 Hidden'; }
    if (wrap) wrap.innerHTML = '<button class="btn btn-reveal" onclick="confirmReveal(' + eid + ',' + esc(name) + ',' + esc(cat) + ')"><span class="material-icons" style="font-size:14px">lock_open</span> Reveal</button>';
  }
}

// ─── Toast ────────────────────────────────────────────────────────────────────
var _rvToastTimer = null;
function showToast(msg, type) {
  var tw = document.getElementById('rv-tw');
  var tb = document.getElementById('rv-tb');
  if (!tw || !tb) return;
  tb.textContent = msg;
  tw.className = 'rv-tw show' + (type ? ' ' + type : '');
  clearTimeout(_rvToastTimer);
  _rvToastTimer = setTimeout(function(){ tw.className = 'rv-tw'; }, 3000);
}
</script>
<?php require_once '../includes/footer.php'; ?>
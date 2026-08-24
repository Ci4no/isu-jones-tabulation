<?php
require_once 'includes/auth.php';
startSession();

// ── Archive action (superadmin only) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isSuperAdmin()) {
    $a = $_POST['action'] ?? '';

    if ($a === 'archive_year') {
        $year = (int)($_POST['year'] ?? date('Y'));
        // Prevent duplicate archive for same year
        $existing = db()->one("SELECT COUNT(*) c FROM results_archive WHERE intrams_year=?", [$year])['c'] ?? 0;
        if ($existing > 0) {
            header("Location: history?err=already_archived&year=$year"); exit;
        }
        $count = archiveResultsForYear($year);
        header("Location: history?ok=archived&count=$count&year=$year"); exit;
    }

    if ($a === 'delete_archive_year') {
        $year = (int)($_POST['year'] ?? 0);
        if ($year) {
            db()->run("DELETE FROM results_archive WHERE intrams_year=?", [$year]);
        }
        header("Location: history?ok=deleted&year=$year"); exit;
    }
}

// ── Fetch available years ──
$years = db()->all("SELECT DISTINCT intrams_year FROM results_archive ORDER BY intrams_year DESC");
$selYear = (int)($_GET['year'] ?? ($years[0]['intrams_year'] ?? 0));

// Filter options
$catFilter = $_GET['cat'] ?? 'all';
$validCats = ['Sports','Socio-Cultural','Pageant'];

// ── Fetch archive records for selected year ──
$records = [];
if ($selYear) {
    $sql = "SELECT ra.*,
                t.team_color, t.logo_path
            FROM results_archive ra
            LEFT JOIN teams t ON ra.team_id = t.team_id
            WHERE ra.intrams_year = ?";
    $params = [$selYear];
    if ($catFilter !== 'all' && in_array($catFilter, $validCats)) {
        $sql .= " AND ra.category = ?";
        $params[] = $catFilter;
    }
    $sql .= " ORDER BY ra.category ASC, ra.event_name ASC, ra.rank_place ASC";
    $records = db()->all($sql, $params);
}

// Group records by event
$byEvent = [];
foreach ($records as $r) {
    $key = $r['event_id'] ?? $r['event_name'];
    $byEvent[$key]['event_name'] = $r['event_name'];
    $byEvent[$key]['category']   = $r['category'];
    $byEvent[$key]['results'][]  = $r;
}

$catColors = unserialize(CAT_COLORS);
$siteYear  = SITE_YEAR;

require_once 'includes/header.php';
?>

<div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;">
  <div>
    <h1 class="fd" style="font-size:30px;letter-spacing:2px;color:#0f172a;line-height:1;">INTRAMS HISTORY</h1>
    <p style="color:#64748b;font-size:13px;margin-top:4px;">Winners and results from past editions</p>
  </div>
  <?php if (isSuperAdmin()): ?>
  <button onclick="document.getElementById('archiveModal').style.display='flex'" class="btn btn-p btn-sm">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8v13H3V8"/><rect width="22" height="5" x="1" y="3" rx="1"/><path d="m10 12 2 2 2-2"/></svg>
    Archive Current Year (<?=$siteYear?>)
  </button>
  <?php endif; ?>
</div>

<?php
$ok = $_GET['ok'] ?? '';
$err = $_GET['err'] ?? '';
$msgYear = (int)($_GET['year'] ?? 0);
$msgCount = (int)($_GET['count'] ?? 0);
if ($ok === 'archived'): ?>
<div style="margin-bottom:18px;padding:13px 18px;border-radius:12px;background:#f0fdf4;border:1.5px solid #86efac;color:#15803d;font-weight:600;font-size:14px;display:flex;align-items:center;gap:8px;">
  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
  Successfully archived <?=$msgCount?> results for Intrams <?=$msgYear?>!
</div>
<?php elseif ($ok === 'deleted'): ?>
<div style="margin-bottom:18px;padding:13px 18px;border-radius:12px;background:#fef2f2;border:1.5px solid #fca5a5;color:#dc2626;font-weight:600;font-size:14px;">
  Archive for <?=$msgYear?> deleted.
</div>
<?php elseif ($err === 'already_archived'): ?>
<div style="margin-bottom:18px;padding:13px 18px;border-radius:12px;background:#fffbeb;border:1.5px solid #fde68a;color:#92400e;font-weight:600;font-size:14px;">
  ⚠️ Intrams <?=$msgYear?> is already archived. Delete it first if you want to re-archive.
</div>
<?php endif; ?>

<?php if (!$years): ?>
<div style="padding:60px;text-align:center;background:#f8fafc;border-radius:16px;border:2px dashed #e2e8f0;">
  <div style="font-size:48px;margin-bottom:16px;">🏆</div>
  <div style="font-size:18px;font-weight:700;color:#475569;margin-bottom:8px;">No History Yet</div>
  <div style="color:#94a3b8;font-size:14px;max-width:400px;margin:0 auto;">
    Once you complete an Intrams edition, use the <strong>Archive Current Year</strong> button to save all results here permanently — even after you reset for the next year.
  </div>
</div>
<?php else: ?>

<div style="display:grid;grid-template-columns:220px 1fr;gap:20px;align-items:start;">

  <!-- LEFT: Year selector -->
  <div class="c" style="overflow:hidden;position:sticky;top:72px;">
    <div style="padding:12px 16px;border-bottom:1px solid #f1f5f9;background:#f8fafc;">
      <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.7px;">Edition</div>
    </div>
    <?php foreach ($years as $y): $isSelY = $y['intrams_year'] == $selYear; ?>
    <a href="history?year=<?=$y['intrams_year']?>&cat=<?=$catFilter?>"
       style="display:flex;align-items:center;justify-content:space-between;padding:13px 16px;text-decoration:none;border-bottom:1px solid #f8fafc;
       background:<?=$isSelY?'#f0fdf4':'#fff'?>;border-left:3px solid <?=$isSelY?'#16a34a':'transparent'?>;">
      <div>
        <div style="font-weight:<?=$isSelY?'800':'600'?>;font-size:15px;color:#0f172a;">Intrams <?=$y['intrams_year']?></div>
        <?php
          $cnt = db()->one("SELECT COUNT(DISTINCT event_name) c FROM results_archive WHERE intrams_year=?",[$y['intrams_year']])['c'] ?? 0;
          $winners = db()->one("SELECT COUNT(*) c FROM results_archive WHERE intrams_year=? AND rank_place=1",[$y['intrams_year']])['c'] ?? 0;
        ?>
        <div style="font-size:11px;color:#94a3b8;margin-top:1px;"><?=$cnt?> events · <?=$winners?> champions</div>
      </div>
      <?php if($isSelY): ?><div style="width:6px;height:6px;border-radius:50%;background:#16a34a;flex-shrink:0;"></div><?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- RIGHT: Results -->
  <div>
    <!-- Category filter tabs -->
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px;">
      <?php foreach(['all'=>'All Events','Sports'=>'🏃 Sports','Socio-Cultural'=>'🎨 Socio-Cultural','Pageant'=>'👑 Pageant'] as $k=>$v):
        $on = $catFilter === $k;
      ?>
      <a href="history?year=<?=$selYear?>&cat=<?=$k?>"
         style="padding:7px 16px;border-radius:20px;font-size:13px;font-weight:600;text-decoration:none;transition:all .15s;
         background:<?=$on?'#0f172a':'#fff'?>;color:<?=$on?'#fff':'#64748b'?>;border:1.5px solid <?=$on?'#0f172a':'#e2e8f0'?>;">
        <?=$v?>
      </a>
      <?php endforeach; ?>
    </div>

    <!-- Year header -->
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:8px;">
      <div>
        <div style="font-size:22px;font-weight:800;color:#0f172a;font-family:'Barlow Condensed',sans-serif;letter-spacing:1px;">
          🏆 INTRAMS <?=$selYear?> RESULTS
        </div>
        <div style="font-size:13px;color:#64748b;margin-top:2px;"><?=count($byEvent)?> event(s) shown</div>
      </div>
      <?php if (isSuperAdmin()): ?>
      <form method="POST" onsubmit="return confirm('Delete archive for <?=$selYear?>? This cannot be undone.');">
        <input type="hidden" name="action" value="delete_archive_year">
        <input type="hidden" name="year" value="<?=$selYear?>">
        <button type="submit" class="btn btn-d btn-sm">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
          Delete This Archive
        </button>
      </form>
      <?php endif; ?>
    </div>

    <?php if (!$byEvent): ?>
    <div style="padding:40px;text-align:center;background:#f8fafc;border-radius:12px;border:1.5px dashed #e2e8f0;">
      <div style="font-size:28px;margin-bottom:10px;">📭</div>
      <div style="font-weight:600;color:#64748b;">No results found for this filter.</div>
    </div>
    <?php else: ?>

    <!-- Results grid: group by category then event -->
    <?php
    $catOrder = ['Sports','Socio-Cultural','Pageant'];
    $catGrouped = [];
    foreach ($byEvent as $key => $ev) {
        $catGrouped[$ev['category']][$key] = $ev;
    }
    ?>
    <?php foreach ($catOrder as $cat):
      if (empty($catGrouped[$cat])) continue;
      $cc = $catColors[$cat] ?? ['bg'=>'#f1f5f9','text'=>'#475569','border'=>'#e2e8f0'];
      $catIco = ['Sports'=>'🏃','Socio-Cultural'=>'🎨','Pageant'=>'👑'];
    ?>
    <div style="margin-bottom:28px;">
      <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;padding-bottom:10px;border-bottom:2px solid <?=$cc['border']?>;">
        <span style="font-size:20px;"><?=$catIco[$cat]??'📋'?></span>
        <span style="font-size:16px;font-weight:800;color:<?=$cc['text']?>;font-family:'Barlow Condensed',sans-serif;letter-spacing:1px;"><?=strtoupper($cat)?></span>
      </div>

      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:14px;">
      <?php foreach ($catGrouped[$cat] as $evKey => $evData):
        $results = $evData['results'];
        usort($results, fn($a,$b) => $a['rank_place'] <=> $b['rank_place']);
        $rankColors = [1=>'#fbbf24',2=>'#94a3b8',3=>'#cd7c3f'];
        $rankEmoji  = [1=>'🥇',2=>'🥈',3=>'🥉'];
      ?>
      <div style="background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;overflow:hidden;">
        <div style="padding:13px 16px;background:<?=$cc['bg']?>;border-bottom:1.5px solid <?=$cc['border']?>;">
          <div style="font-weight:800;font-size:14px;color:#0f172a;"><?=htmlspecialchars($evData['event_name'])?></div>
          <div style="font-size:11px;color:<?=$cc['text']?>;margin-top:2px;font-weight:600;"><?=$cat?></div>
        </div>
        <div style="padding:10px 0;">
          <?php foreach ($results as $r):
            $rank  = (int)$r['rank_place'];
            $rEmoji= $rankEmoji[$rank] ?? "#{$rank}";
            $rCol  = $rankColors[$rank] ?? '#94a3b8';
            $tColor= $r['team_color'] ?? '#16a34a';
            $tLogo = !empty($r['logo_path']) && file_exists(UPLOAD_DIR.$r['logo_path'])
              ? "<img src='".UPLOAD_URL.htmlspecialchars($r['logo_path'])."' style='width:28px;height:28px;border-radius:8px;object-fit:cover;border:2px solid {$tColor}55;flex-shrink:0;'>"
              : "<div style='width:28px;height:28px;border-radius:8px;background:{$tColor}22;border:2px solid {$tColor}55;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:900;color:{$tColor};flex-shrink:0;'>".strtoupper(substr($r['team_name'],0,1))."</div>";
          ?>
          <div style="display:flex;align-items:center;gap:10px;padding:8px 16px;<?=$rank<=3?'background:'.$rCol.'08;':''?>">
            <span style="font-size:18px;min-width:26px;text-align:center;"><?=$rEmoji?></span>
            <?=$tLogo?>
            <div style="flex:1;min-width:0;">
              <div style="font-weight:700;font-size:13px;color:#0f172a;"><?=htmlspecialchars($r['team_name']??'-')?></div>
              <?php if ($r['student_name']): ?>
              <div style="font-size:11px;color:#64748b;"><?=htmlspecialchars($r['student_name'])?></div>
              <?php endif; ?>
            </div>
            <span style="font-size:11px;font-weight:700;background:<?=$rCol?>22;color:<?=$rCol?>;border:1px solid <?=$rCol?>55;padding:2px 9px;border-radius:20px;flex-shrink:0;">
              <?=$r['points_awarded']?> pts
            </span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>

    <?php endif; // end byEvent ?>
  </div>
</div>
<?php endif; // end years ?>

<!-- Archive Modal -->
<?php if (isSuperAdmin()): ?>
<div id="archiveModal" style="display:none;position:fixed;inset:0;background:#0008;z-index:9999;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:20px;padding:32px;max-width:440px;width:90%;box-shadow:0 24px 60px #0003;">
    <div style="font-size:22px;font-weight:800;color:#0f172a;margin-bottom:8px;">📦 Archive Results</div>
    <p style="font-size:14px;color:#64748b;margin-bottom:20px;line-height:1.6;">
      This saves all <strong>current scored results</strong> into the history archive under the selected year.
      Your live data stays untouched — you can continue running the system normally.<br><br>
      <strong style="color:#dc2626;">⚠️ Each year can only be archived once.</strong> Use this before starting a new Intrams edition.
    </p>
    <form method="POST">
      <input type="hidden" name="action" value="archive_year">
      <div style="margin-bottom:16px;">
        <label style="font-size:13px;font-weight:700;color:#374151;display:block;margin-bottom:6px;">Archive as Year:</label>
        <input type="number" name="year" value="<?=$siteYear?>" min="2000" max="2099"
               style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:15px;font-weight:700;color:#0f172a;">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:20px;">
        <button type="button" onclick="document.getElementById('archiveModal').style.display='none'" class="btn btn-g">Cancel</button>
        <button type="submit" class="btn btn-p">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8v13H3V8"/><rect width="22" height="5" x="1" y="3" rx="1"/></svg>
          Archive Now
        </button>
      </div>
    </form>
  </div>
</div>
<script>
document.getElementById('archiveModal').addEventListener('click', function(e) {
  if (e.target === this) this.style.display = 'none';
});
</script>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>

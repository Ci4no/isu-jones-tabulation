<?php
require_once '../includes/auth.php';
startSession();
requireRole(['superadmin']);

$sysMode = db()->one(
    "SELECT setting_value FROM system_settings WHERE setting_key='system_mode'"
);
$sysMode = $sysMode ? $sysMode['setting_value'] : 'intrams';

// v9: 3 categories only
$allowedCats = $sysMode === 'pageant'
    ? array('Pageant')
    : array('Sports','Socio-Cultural','Pageant');

// Pageant gender limits per dept
define('PAGEANT_MAX_MALE',   2);
define('PAGEANT_MAX_FEMALE', 2);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a   = isset($_POST['action']) ? $_POST['action'] : '';
    $eid = (int)(isset($_POST['event_id']) ? $_POST['event_id'] : 0);

    // Auto-register all depts (slot 1) for the event
    if ($a === 'register_all_teams') {
        $teams = db()->all("SELECT team_id FROM teams");
        $count = 0;
        foreach ($teams as $t) {
            try {
                db()->ins("INSERT INTO event_registrations (event_id,team_id,dept_slot,participant_type) VALUES (?,?,1,'team')", array($eid, $t['team_id']));
                $count++;
            } catch (Exception $e) {}
        }
        header("Location: registrations.php?event=$eid&ok=1&count=$count"); exit;
    }

    // Register selected depts (team-level, slot 1)
    if ($a === 'register_teams') {
        $tids  = isset($_POST['team_ids']) ? $_POST['team_ids'] : array();
        $count = 0;
        foreach ($tids as $tid) {
            try {
                db()->ins("INSERT INTO event_registrations (event_id,team_id,dept_slot,participant_type) VALUES (?,?,1,'team')", array($eid, (int)$tid));
                $count++;
            } catch (Exception $e) {}
        }
        header("Location: registrations.php?event=$eid&ok=1&count=$count"); exit;
    }

    // Register individual students with dept_slot enforcement
    // For Pageant events: enforce gender-based slot limits (PAGEANT_MAX_MALE male + PAGEANT_MAX_FEMALE female per dept)
    if ($a === 'register_students') {
        $sids    = isset($_POST['student_ids']) ? $_POST['student_ids'] : array();

        $evtRow  = db()->one("SELECT event_type, max_participants_per_dept FROM events WHERE event_id=?", array($eid));
        $evtType = $evtRow ? ($evtRow['event_type'] ?? 'team') : 'team';
        $maxPPD  = (int)($evtRow ? $evtRow['max_participants_per_dept'] : 1);

        $isPageantEvt = ($evtType === 'pageant');

        $count   = 0;
        $skipped = 0;
        $stuByDept = array();

        foreach ($sids as $sid) {
            $sid = (int)$sid;
            $teamRow = db()->one("SELECT team_id FROM students WHERE student_id=?", array($sid));
            $teamId  = $teamRow ? $teamRow['team_id'] : null;
            if ($teamId) $stuByDept[$teamId][] = $sid;
        }

        foreach ($stuByDept as $teamId => $stuList) {
            if ($isPageantEvt) {
                // ── Pageant: enforce 2 male + 2 female per dept ──
                // Count current male/female registrations for this dept in this event
                $genderCounts = array('Male' => 0, 'Female' => 0);
                $existingGenders = db()->all(
                    "SELECT s.gender FROM event_registrations r
                     JOIN students s ON r.student_id = s.student_id
                     WHERE r.event_id=? AND r.team_id=? AND r.student_id IS NOT NULL",
                    array($eid, $teamId)
                );
                foreach ($existingGenders as $eg) {
                    $g = ucfirst(strtolower(trim($eg['gender'] ?? '')));
                    if ($g === 'Male')   $genderCounts['Male']++;
                    if ($g === 'Female') $genderCounts['Female']++;
                }

                // Get next available slot number (overall)
                $usedSlots    = db()->all(
                    "SELECT dept_slot FROM event_registrations WHERE event_id=? AND team_id=? AND student_id IS NOT NULL ORDER BY dept_slot",
                    array($eid, $teamId)
                );
                $usedSlotNums = array_column($usedSlots, 'dept_slot');
                $totalMax     = PAGEANT_MAX_MALE + PAGEANT_MAX_FEMALE;

                foreach ($stuList as $sid) {
                    // Get student gender
                    $stuRow = db()->one("SELECT gender FROM students WHERE student_id=?", array($sid));
                    $gender = ucfirst(strtolower(trim($stuRow['gender'] ?? '')));

                    if ($gender === 'Male'   && $genderCounts['Male']   >= PAGEANT_MAX_MALE)   { $skipped++; continue; }
                    if ($gender === 'Female' && $genderCounts['Female'] >= PAGEANT_MAX_FEMALE) { $skipped++; continue; }
                    if ($gender !== 'Male' && $gender !== 'Female')                            { $skipped++; continue; }

                    // Assign next available slot
                    $nextSlot = 1;
                    while (in_array($nextSlot, $usedSlotNums) && $nextSlot <= $totalMax) $nextSlot++;
                    if ($nextSlot > $totalMax) { $skipped++; continue; }

                    try {
                        db()->ins(
                            "INSERT INTO event_registrations (event_id,team_id,student_id,dept_slot,participant_type) VALUES (?,?,?,?,'student')",
                            array($eid, $teamId, $sid, $nextSlot)
                        );
                        $usedSlotNums[]            = $nextSlot;
                        $genderCounts[$gender]++;
                        $nextSlot++;
                        $count++;
                    } catch (Exception $e) { $skipped++; }
                }

            } else {
                // ── Non-pageant: original slot logic ──
                $usedSlots    = db()->all(
                    "SELECT dept_slot FROM event_registrations WHERE event_id=? AND team_id=? AND student_id IS NOT NULL ORDER BY dept_slot",
                    array($eid, $teamId)
                );
                $usedSlotNums = array_column($usedSlots, 'dept_slot');
                $nextSlot     = 1;
                foreach ($stuList as $sid) {
                    while (in_array($nextSlot, $usedSlotNums) && $nextSlot <= $maxPPD) $nextSlot++;
                    if ($nextSlot > $maxPPD) { $skipped++; continue; }
                    try {
                        db()->ins(
                            "INSERT INTO event_registrations (event_id,team_id,student_id,dept_slot,participant_type) VALUES (?,?,?,?,'student')",
                            array($eid, $teamId, $sid, $nextSlot)
                        );
                        $usedSlotNums[] = $nextSlot;
                        $nextSlot++;
                        $count++;
                    } catch (Exception $e) { $skipped++; }
                }
            }
        }

        $msg = $skipped ? "ok=1&count=$count&skipped=$skipped" : "ok=1&count=$count";
        header("Location: registrations.php?event=$eid&$msg"); exit;
    }

    // Remove one registration
    if ($a === 'remove') {
        db()->run("DELETE FROM event_registrations WHERE reg_id=?", array((int)$_POST['reg_id']));
        header("Location: registrations.php?event=$eid&ok=2"); exit;
    }

    // Clear all registrations for event
    if ($a === 'clear') {
        db()->run("DELETE FROM event_registrations WHERE event_id=?", array($eid));
        header("Location: registrations.php?event=$eid&ok=3"); exit;
    }
}

$catPH  = implode(',', array_fill(0, count($allowedCats), '?'));
$events = db()->all(
    "SELECT * FROM events WHERE category IN ($catPH) ORDER BY category ASC, event_date ASC",
    $allowedCats
);

$teams    = db()->all("SELECT * FROM teams ORDER BY team_name");
$students = db()->all("SELECT s.*, t.team_name, t.team_color, t.logo_path FROM students s LEFT JOIN teams t ON s.team_id=t.team_id ORDER BY t.team_name, s.full_name");

$firstEvent = isset($events[0]) ? $events[0]['event_id'] : 0;
$selId  = (int)(isset($_GET['event']) ? $_GET['event'] : $firstEvent);
$selEvt = $selId ? db()->one("SELECT * FROM events WHERE event_id=?", array($selId)) : null;

if ($selEvt && !in_array($selEvt['category'], $allowedCats)) {
    $selId = 0; $selEvt = null;
}

$maxPPD  = (int)($selEvt ? ($selEvt['max_participants_per_dept'] ? $selEvt['max_participants_per_dept'] : 1) : 1);
$evType  = $selEvt ? ($selEvt['event_type'] ?? 'team') : 'team';
// Derive booleans for cleaner template logic
$isTeamOnly    = ($evType === 'team');
$isTeamMembers = ($evType === 'team+members');
$isIndividual  = ($evType === 'individual');
$isPageant     = ($evType === 'pageant');

$regs = $selId ? db()->all("
    SELECT r.*,
        t.team_name, t.team_color, t.logo_path t_logo,
        s.full_name s_name, s.year_level, s.section, s.gender,
        st.team_name s_team, st.team_color s_tc, st.logo_path s_tl
    FROM event_registrations r
    LEFT JOIN teams t    ON r.team_id=t.team_id
    LEFT JOIN students s ON r.student_id=s.student_id
    LEFT JOIN teams st   ON s.team_id=st.team_id
    WHERE r.event_id=?
    ORDER BY t.team_name ASC, r.dept_slot ASC, s.full_name ASC
", array($selId)) : array();

$regTeamIds  = array_unique(array_filter(array_column($regs, 'team_id')));
$regStuIds   = array_filter(array_column($regs, 'student_id'));
$allTeamsReg = count(array_unique($regTeamIds)) >= count($teams);

// Per-dept slot usage for student-based events
$deptSlotCounts = array();
// Per-dept gender counts for pageant
$deptGenderCounts = array(); // [teamId]['Male' | 'Female'] => count
foreach ($regs as $r) {
    if ($r['student_id'] && $r['team_id']) {
        $tid = (int)$r['team_id'];
        $deptSlotCounts[$tid] = isset($deptSlotCounts[$tid]) ? $deptSlotCounts[$tid] + 1 : 1;
        if ($isPageant) {
            $g = ucfirst(strtolower(trim($r['gender'] ?? '')));
            if (!isset($deptGenderCounts[$tid])) $deptGenderCounts[$tid] = array('Male'=>0,'Female'=>0);
            if ($g === 'Male')   $deptGenderCounts[$tid]['Male']++;
            if ($g === 'Female') $deptGenderCounts[$tid]['Female']++;
        }
    }
}

$msgs    = array(1=>'Registered successfully!', 2=>'Removed.', 3=>'Cleared all registrations.');
$okKey   = (int)(isset($_GET['ok']) ? $_GET['ok'] : 0);
$okMsg   = isset($msgs[$okKey]) ? $msgs[$okKey] : null;
$okCount = (int)(isset($_GET['count']) ? $_GET['count'] : 0);
$okSkip  = (int)(isset($_GET['skipped']) ? $_GET['skipped'] : 0);

$catColors = unserialize(CAT_COLORS);
require_once '../includes/header.php';
?>

<div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;">
  <div>
    <h1 class="fd" style="font-size:30px;letter-spacing:2px;color:#0f172a;line-height:1;">EVENT REGISTRATIONS</h1>
    <p style="color:#64748b;font-size:13px;margin-top:4px;">Assign colleges &amp; participants to events</p>
  </div>
  <a href="../events.php" class="btn btn-g btn-sm">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
    Back to Events
  </a>
</div>

<?php if ($okMsg): ?>
<div style="margin-bottom:20px;padding:13px 18px;border-radius:12px;background:#f0fdf4;border:1.5px solid #86efac;color:#15803d;font-weight:600;font-size:14px;display:flex;align-items:center;gap:8px;">
  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
  <?= $okMsg ?><?= $okCount ? " ($okCount added)" : '' ?>
  <?php if($okSkip): ?>
  <span style="color:#92400e;"> — <?=$okSkip?> skipped
    <?php if($isPageant): ?>(gender slot full: max <?=PAGEANT_MAX_MALE?>M / <?=PAGEANT_MAX_FEMALE?>F per dept)<?php else: ?>(max <?=$maxPPD?> per dept reached)<?php endif; ?>
  </span>
  <?php endif; ?>
</div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:280px 1fr;gap:20px;align-items:start;">

  <!-- LEFT: Event List -->
  <div class="c" style="overflow:hidden;position:sticky;top:72px;">
    <div style="padding:14px 16px;border-bottom:1px solid #f1f5f9;background:#f8fafc;">
      <div style="font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.7px;">Select Event</div>
    </div>
    <div style="max-height:70vh;overflow-y:auto;">
      <?php
      $grouped = array('Sports'=>array(), 'Socio-Cultural'=>array(), 'Pageant'=>array());
      foreach ($events as $ev) $grouped[$ev['category']][] = $ev;

      $catIco    = array('Sports'=>'🏃','Socio-Cultural'=>'🎨','Pageant'=>'👑');
      $grpColors = array(
        'Sports'         => array('text'=>'#1d4ed8','bg'=>'#dbeafe'),
        'Socio-Cultural' => array('text'=>'#065f46','bg'=>'#d1fae5'),
        'Pageant'        => array('text'=>'#9d174d','bg'=>'#fce7f3'),
      );

      foreach ($grouped as $groupLabel => $groupEvents):
        if (!$groupEvents) continue;
        $gc = $grpColors[$groupLabel];
      ?>
      <div style="padding:8px 12px 4px;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:<?=$gc['text']?>;background:<?=$gc['bg']?>;">
        <?=$catIco[$groupLabel]?> <?=$groupLabel?>
      </div>
      <?php foreach ($groupEvents as $ev):
        $regCnt = db()->one("SELECT COUNT(*) c FROM event_registrations WHERE event_id=?", array($ev['event_id']));
        $regCnt = $regCnt ? $regCnt['c'] : 0;
        $mpd    = (int)($ev['max_participants_per_dept'] ? $ev['max_participants_per_dept'] : 1);
        $isSel  = $ev['event_id'] == $selId;
        $stCls  = $ev['status']==='Done'?'tg':($ev['status']==='Ongoing'?'tb':'tgr');
        $evBg   = $isSel ? '#f0fdf4' : '#fff';
        $evBorderLeft = $isSel ? '#16a34a' : 'transparent';
        $evFW   = $isSel ? '700' : '500';
        // Show gender limit label for pageant events
        $mpdLabel = ($ev['event_type'] === 'pageant')
            ? '· '.PAGEANT_MAX_MALE.'M+'.PAGEANT_MAX_FEMALE.'F/dept'
            : ($mpd > 1 ? "· max {$mpd}/dept" : '');
      ?>
      <a href="registrations.php?event=<?=$ev['event_id']?>"
         style="display:flex;align-items:center;justify-content:space-between;padding:11px 14px;text-decoration:none;border-bottom:1px solid #f8fafc;transition:background .1s;background:<?=$evBg?>;border-left:3px solid <?=$evBorderLeft?>;">
        <div style="min-width:0;">
          <div style="font-size:10px;color:#94a3b8;margin-bottom:1px;"><?=isset($catIco[$ev['category']]) ? $catIco[$ev['category']] : ''?> <?=$ev['category']?> <?=$mpdLabel?></div>
          <div style="font-weight:<?=$evFW?>;font-size:13px;color:#0f172a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?=htmlspecialchars($ev['event_name'])?></div>
          <div style="font-size:11px;color:#94a3b8;margin-top:1px;"><?=$regCnt?> registered</div>
        </div>
        <?php if($isSel): ?><div style="width:6px;height:6px;border-radius:50%;background:#16a34a;flex-shrink:0;margin-left:8px;"></div><?php endif;?>
      </a>
      <?php endforeach; ?>
      <?php endforeach; ?>

      <?php if (!array_filter($grouped)): ?>
      <div style="padding:32px 16px;text-align:center;color:#94a3b8;font-size:13px;">No events found.</div>
      <?php endif; ?>
    </div>
  </div>

  <!-- RIGHT: Registration Panel -->
  <div>
    <?php if (!$selEvt): ?>
    <div class="c" style="padding:48px;text-align:center;">
      <div style="font-size:40px;margin-bottom:12px;">📋</div>
      <div style="font-weight:600;color:#64748b;">Select an event from the left.</div>
    </div>
    <?php else:
      $cc        = isset($catColors[$selEvt['category']]) ? $catColors[$selEvt['category']] : array('bg'=>'#f1f5f9','text'=>'#475569','border'=>'#e2e8f0');
      $isSports  = $selEvt['category'] === 'Sports';
      $isSocio   = $selEvt['category'] === 'Socio-Cultural';
      $needsStudentReg = $isIndividual || $isPageant;
      $canHaveStudents = $isTeamMembers || $isIndividual || $isPageant;
      $canHaveTeams = $isTeamOnly || $isTeamMembers;
      $catIcoMap = array('Sports'=>'🏃','Socio-Cultural'=>'🎨','Pageant'=>'👑');

      // Effective max per dept for display (pageant = M+F total)
      $effectiveMax = $isPageant ? (PAGEANT_MAX_MALE + PAGEANT_MAX_FEMALE) : $maxPPD;
    ?>

    <!-- Event Header -->
    <div class="c" style="overflow:hidden;margin-bottom:16px;">
      <div style="padding:18px 20px;background:<?=$cc['bg']?>;border-bottom:1.5px solid <?=$cc['border']?>;">
        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
          <div>
            <h2 style="font-size:18px;font-weight:800;color:#0f172a;margin-bottom:6px;"><?=htmlspecialchars($selEvt['event_name'])?></h2>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <span class="tag" style="background:<?=$cc['bg']?>;color:<?=$cc['text']?>;border-color:<?=$cc['border']?>;">
                <?=isset($catIcoMap[$selEvt['category']]) ? $catIcoMap[$selEvt['category']] : '📋'?> <?=htmlspecialchars($selEvt['category'])?>
              </span>
              <span class="tag <?=$selEvt['status']==='Done'?'tg':($selEvt['status']==='Ongoing'?'tb':'tgr')?>"><?=$selEvt['status']?></span>
              <?php if ($isPageant): ?>
              <span style="font-size:11.5px;background:#fce7f3;color:#9d174d;padding:2px 9px;border-radius:20px;border:1px solid #f9a8d4;font-weight:700;">
                👑 <?=PAGEANT_MAX_MALE?>M + <?=PAGEANT_MAX_FEMALE?>F per dept
              </span>
              <?php else: ?>
              <span style="font-size:11.5px;background:#f1f5f9;color:#475569;padding:2px 9px;border-radius:20px;border:1px solid #e2e8f0;font-weight:600;">
                Max <?=$maxPPD?>/dept
              </span>
              <?php endif; ?>
              <?php if($selEvt['event_date']):?>
              <span style="font-size:12px;color:#64748b;">📅 <?=date('M d, Y',strtotime($selEvt['event_date']))?> · <?=substr($selEvt['event_time'] ? $selEvt['event_time'] : '',0,5)?></span>
              <?php endif;?>
            </div>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <?php if ($canHaveTeams && !$allTeamsReg): ?>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="action" value="register_all_teams">
              <input type="hidden" name="event_id" value="<?=$selId?>">
              <button class="btn btn-p btn-sm">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="13 17 18 12 13 7"/><polyline points="6 17 11 12 6 7"/></svg>
                Register All Colleges
              </button>
            </form>
            <?php elseif ($canHaveTeams && $allTeamsReg): ?>
            <div style="display:flex;align-items:center;gap:6px;padding:7px 14px;background:#dcfce7;border:1px solid #86efac;border-radius:9px;font-size:13px;font-weight:600;color:#15803d;">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
              All Colleges Registered
            </div>
            <?php endif;?>
            <?php if ($regs): ?>
            <button class="btn btn-d btn-sm" onclick="confirmClearAll(<?=$selId?>,'<?=htmlspecialchars($selEvt['event_name'],ENT_QUOTES)?>')">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
              Clear All
            </button>
            <form id="clearForm_<?=$selId?>" method="POST" style="display:none;">
              <input type="hidden" name="action" value="clear">
              <input type="hidden" name="event_id" value="<?=$selId?>">
            </form>
            <?php endif;?>
          </div>
        </div>
      </div>

      <!-- Info banner -->
      <div style="padding:10px 20px;background:#f8fafc;border-bottom:1px solid #e2e8f0;font-size:12.5px;color:#475569;display:flex;align-items:center;gap:8px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?php
          if ($isTeamOnly)
            echo '<span>👥 <strong>Team:</strong> Each college competes as one unit. Score is recorded per college team.</span>';
          elseif ($isTeamMembers)
            echo "<span>👥+ <strong>Team + Members:</strong> Colleges are registered as teams. You can also add up to <strong>{$maxPPD} individual member(s) per college</strong> (e.g. performers, representatives).</span>";
          elseif ($isIndividual)
            echo "<span>🧑 <strong>Individual:</strong> Register up to <strong>{$maxPPD} student(s) per college</strong>. Each student is scored individually; points go to their college.</span>";
          elseif ($isPageant)
            echo '<span>👑 <strong>Pageant:</strong> Max <strong>'.PAGEANT_MAX_MALE.' Male</strong> + <strong>'.PAGEANT_MAX_FEMALE.' Female</strong> contestant(s) per college. Scoring is done on the Pageant Scoring page via criteria.</span>';
        ?>
      </div>

      <!-- Current Registrations Table -->
      <div style="padding:18px 20px;">
        <div style="font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.7px;margin-bottom:12px;">
          Registered Participants (<?=count($regs)?>)
        </div>
        <?php if ($regs): ?>
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
          <thead>
            <tr style="background:#f8fafc;border-bottom:2px solid #e2e8f0;">
              <th style="text-align:left;padding:8px 12px;font-weight:700;color:#64748b;font-size:11.5px;">College/Dept</th>
              <th style="text-align:left;padding:8px 12px;font-weight:700;color:#64748b;font-size:11.5px;">Participant</th>
              <?php if ($isPageant): ?>
              <th style="text-align:center;padding:8px 12px;font-weight:700;color:#64748b;font-size:11.5px;">Gender</th>
              <?php endif; ?>
              <th style="text-align:center;padding:8px 12px;font-weight:700;color:#64748b;font-size:11.5px;">Slot</th>
              <th style="text-align:center;padding:8px 12px;font-weight:700;color:#64748b;font-size:11.5px;">Scored</th>
              <th style="padding:8px 12px;"></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($regs as $r):
            $isTeam  = $r['participant_type'] === 'team' && !$r['student_id'];
            $trow    = array('team_name'=>$r['team_name'],'team_color'=>$r['team_color'],'logo_path'=>$r['t_logo']);
            $hasScore = $isTeam
              ? (bool)db()->one("SELECT score_id FROM scores WHERE event_id=? AND team_id=? AND dept_slot=?", array($selId, $r['team_id'], $r['dept_slot'] ? $r['dept_slot'] : 1))
              : (bool)db()->one("SELECT score_id FROM scores WHERE event_id=? AND student_id=?", array($selId, $r['student_id']));
            $regName  = $isTeam ? ($r['team_name'] ? $r['team_name'] : '') : ($r['s_name'] ? $r['s_name'] : '');
            $deptSlot = $r['dept_slot'] ? $r['dept_slot'] : 1;
            $stuGender = ucfirst(strtolower(trim($r['gender'] ?? '')));
            $genderBg  = $stuGender === 'Male' ? '#eff6ff' : ($stuGender === 'Female' ? '#fdf2f8' : '#f1f5f9');
            $genderClr = $stuGender === 'Male' ? '#1d4ed8' : ($stuGender === 'Female' ? '#9d174d' : '#64748b');
            $genderIcon= $stuGender === 'Male' ? '♂' : ($stuGender === 'Female' ? '♀' : '');
          ?>
          <tr style="border-bottom:1px solid #f1f5f9;transition:background .1s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background=''">
            <td style="padding:10px 12px;">
              <div style="display:flex;align-items:center;gap:9px;">
                <?=teamLogo($trow,30)?>
                <span style="font-weight:700;font-size:13px;color:#0f172a;"><?=htmlspecialchars($r['team_name'] ? $r['team_name'] : '-')?></span>
              </div>
            </td>
            <td style="padding:10px 12px;color:#475569;">
              <?php if ($isTeam): ?>
              <span style="font-size:12.5px;font-style:italic;color:#94a3b8;">Dept Team</span>
              <?php else: ?>
              <div style="font-weight:600;color:#0f172a;"><?=htmlspecialchars($r['s_name'] ? $r['s_name'] : '-')?></div>
              <div style="font-size:11px;color:#94a3b8;"><?=htmlspecialchars($r['s_team'] ? $r['s_team'] : '-')?> · <?=htmlspecialchars($r['gender'] ? $r['gender'] : '')?></div>
              <?php endif; ?>
            </td>
            <?php if ($isPageant): ?>
            <td style="padding:10px 12px;text-align:center;">
              <?php if (!$isTeam && $stuGender): ?>
              <span style="font-size:12px;font-weight:700;background:<?=$genderBg?>;color:<?=$genderClr?>;padding:2px 10px;border-radius:20px;">
                <?=$genderIcon?> <?=$stuGender?>
              </span>
              <?php else: ?><span style="color:#94a3b8;">—</span><?php endif; ?>
            </td>
            <?php endif; ?>
            <td style="padding:10px 12px;text-align:center;">
              <span style="font-size:11.5px;font-weight:700;background:#f1f5f9;color:#475569;padding:2px 9px;border-radius:20px;"><?=$deptSlot?></span>
            </td>
            <td style="padding:10px 12px;text-align:center;">
              <?php if($hasScore):?>
              <span style="font-size:11px;font-weight:700;background:#dcfce7;color:#15803d;border:1px solid #86efac;padding:2px 9px;border-radius:5px;">✓</span>
              <?php else:?>
              <span style="font-size:11px;color:#94a3b8;">—</span>
              <?php endif;?>
            </td>
            <td style="padding:10px 12px;text-align:right;">
              <button onclick="confirmRemove(<?=$r['reg_id']?>,<?=$selId?>,'<?=htmlspecialchars($regName,ENT_QUOTES)?>')"
                style="width:28px;height:28px;border:1px solid #fca5a5;background:#fff;border-radius:6px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;color:#ef4444;transition:all .12s;"
                onmouseover="this.style.background='#fef2f2'" onmouseout="this.style.background='#fff'">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg>
              </button>
              <form id="removeForm_<?=$r['reg_id']?>" method="POST" style="display:none;">
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="reg_id" value="<?=$r['reg_id']?>">
                <input type="hidden" name="event_id" value="<?=$selId?>">
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php else: ?>
        <div style="padding:28px;text-align:center;background:#f8fafc;border-radius:12px;border:1.5px dashed #e2e8f0;">
          <div style="font-size:32px;margin-bottom:8px;"><?=$isPageant?'👑':($isIndividual?'🧑':($isTeamMembers?'👥+':'👥'))?></div>
          <div style="font-weight:600;color:#64748b;font-size:14px;">No participants registered yet</div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- ── ADD PARTICIPANTS ── -->

    <!-- Team registration: team or team+members events -->
    <?php if ($canHaveTeams):
      $unregTeams = array_filter($teams, function($t) use ($regTeamIds){ return !in_array($t['team_id'], $regTeamIds); });
    ?>
    <?php if ($unregTeams): ?>
    <div class="c" style="overflow:hidden;">
      <div style="padding:16px 20px;border-bottom:1px solid #f1f5f9;">
        <h3 style="font-size:15px;font-weight:700;color:#0f172a;">🏫 Register College Departments</h3>
        <p style="font-size:12.5px;color:#94a3b8;margin-top:2px;">Select which colleges will join this event</p>
      </div>
      <form method="POST">
        <div style="padding:16px 20px;">
          <input type="hidden" name="action" value="register_teams">
          <input type="hidden" name="event_id" value="<?=$selId?>">
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:8px;margin-bottom:16px;">
            <?php foreach ($unregTeams as $t): ?>
            <label style="display:flex;align-items:center;gap:10px;padding:12px 14px;border:1.5px solid #e2e8f0;border-radius:10px;cursor:pointer;background:#fff;transition:all .12s;"
                   onmouseover="this.style.borderColor='#86efac';this.style.background='#f0fdf4'"
                   onmouseout="if(!this.querySelector('input').checked){this.style.borderColor='#e2e8f0';this.style.background='#fff';}">
              <input type="checkbox" name="team_ids[]" value="<?=$t['team_id']?>" style="width:17px;height:17px;accent-color:#16a34a;"
                     onchange="this.closest('label').style.background=this.checked?'#f0fdf4':'#fff';this.closest('label').style.borderColor=this.checked?'#16a34a':'#e2e8f0'">
              <?=teamLogo($t,32,12)?>
              <div>
                <div style="font-weight:700;font-size:13.5px;color:#0f172a;"><?=htmlspecialchars($t['team_name'])?></div>
                <div style="font-size:11px;color:#94a3b8;"><?=htmlspecialchars($t['coach_name'] ? $t['coach_name'] : '')?></div>
              </div>
            </label>
            <?php endforeach; ?>
          </div>
          <button type="submit" class="btn btn-p btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" x2="12" y1="5" y2="19"/><line x1="5" x2="19" y1="12" y2="12"/></svg>
            Register Selected Colleges
          </button>
        </div>
      </form>
    </div>
    <?php else: ?>
    <div style="padding:14px 18px;border-radius:12px;background:#f0fdf4;border:1.5px solid #86efac;color:#15803d;font-size:13.5px;font-weight:600;display:flex;align-items:center;gap:8px;">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
      All colleges are registered for this event!
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <!-- Student registration: individual / pageant / team+members -->
    <?php if ($canHaveStudents && $students):
      $stuHeaderBg     = $isPageant ? '#fdf2f8' : ($isIndividual ? '#eff6ff' : '#f0fdf4');
      $stuHeaderBorder = $isPageant ? '#f9a8d4' : ($isIndividual ? '#bfdbfe' : '#d1fae5');
      $stuHeaderColor  = $isPageant ? '#9d174d' : ($isIndividual ? '#1d4ed8' : '#065f46');
      $stuTitle        = $isPageant ? '👑 Register Contestants' : ($isIndividual ? '🧑 Register Individual Students' : '👤 Add Members per College');
      $stuMtop         = $canHaveTeams ? 'margin-top:16px;' : '';
    ?>
    <div class="c" style="overflow:hidden;<?=$stuMtop?>">
      <div style="padding:16px 20px;border-bottom:1px solid #f1f5f9;background:<?=$stuHeaderBg?>;border-bottom-color:<?=$stuHeaderBorder?>;">
        <h3 style="font-size:15px;font-weight:700;color:<?=$stuHeaderColor?>;"><?=$stuTitle?></h3>
        <p style="font-size:12.5px;color:#64748b;margin-top:2px;">
          <?php if ($isPageant): ?>
            Max <strong><?=PAGEANT_MAX_MALE?> Male</strong> &amp; <strong><?=PAGEANT_MAX_FEMALE?> Female</strong> contestant(s) per college.
            Students with wrong or missing gender cannot be registered.
          <?php elseif ($isTeamMembers): ?>
            Optional — add up to <?=$maxPPD?> member(s) per college for this event (e.g. performers, representatives).
          <?php else: ?>
            Register up to <strong><?=$maxPPD?> student(s) per college</strong>. Scores counted individually, points go to their college.
          <?php endif; ?>
        </p>
      </div>
      <form method="POST">
        <div style="padding:16px 20px;">
          <input type="hidden" name="action" value="register_students">
          <input type="hidden" name="event_id" value="<?=$selId?>">
          <div style="margin-bottom:12px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <label style="font-size:12.5px;font-weight:600;color:#64748b;">Filter by College:</label>
            <select id="teamFilterStu" onchange="filterStudentRows(this.value)" class="inp" style="width:auto;font-size:13px;padding:6px 28px 6px 10px;">
              <option value="">All Colleges</option>
              <?php foreach($teams as $t):?><option value="<?=$t['team_id']?>"><?=htmlspecialchars($t['team_name'])?></option><?php endforeach;?>
            </select>
            <?php if ($isPageant): ?>
            <select id="genderFilter" onchange="filterStudentRows(document.getElementById('teamFilterStu').value)" class="inp" style="width:auto;font-size:13px;padding:6px 28px 6px 10px;">
              <option value="">All Genders</option>
              <option value="Male">♂ Male</option>
              <option value="Female">♀ Female</option>
            </select>
            <?php endif; ?>
          </div>
          <div style="border:1.5px solid #e2e8f0;border-radius:12px;overflow:hidden;max-height:300px;overflow-y:auto;">
            <?php foreach ($students as $s):
              $sid        = $s['student_id'];
              $deptId     = (int)$s['team_id'];
              $stuGender  = ucfirst(strtolower(trim($s['gender'] ?? '')));
              $alreadyReg = in_array($sid, $regStuIds);

              // Determine if this student can still be added
              if ($isPageant) {
                  $maleUsed   = isset($deptGenderCounts[$deptId]['Male'])   ? $deptGenderCounts[$deptId]['Male']   : 0;
                  $femaleUsed = isset($deptGenderCounts[$deptId]['Female']) ? $deptGenderCounts[$deptId]['Female'] : 0;
                  $genderFull = ($stuGender === 'Male'   && $maleUsed   >= PAGEANT_MAX_MALE)
                             || ($stuGender === 'Female' && $femaleUsed >= PAGEANT_MAX_FEMALE)
                             || ($stuGender !== 'Male' && $stuGender !== 'Female'); // no gender set
                  $deptFull   = $genderFull;
                  $fullLabel  = '';
                  if (!$alreadyReg) {
                      if ($stuGender !== 'Male' && $stuGender !== 'Female')
                          $fullLabel = 'No Gender Set';
                      elseif ($stuGender === 'Male'   && $maleUsed   >= PAGEANT_MAX_MALE)
                          $fullLabel = "♂ Male Full ({$maleUsed}/".PAGEANT_MAX_MALE.")";
                      elseif ($stuGender === 'Female' && $femaleUsed >= PAGEANT_MAX_FEMALE)
                          $fullLabel = "♀ Female Full ({$femaleUsed}/".PAGEANT_MAX_FEMALE.")";
                  }
              } else {
                  $usedSlots  = isset($deptSlotCounts[$deptId]) ? $deptSlotCounts[$deptId] : 0;
                  $deptFull   = !$alreadyReg && ($usedSlots >= $maxPPD);
                  $fullLabel  = $deptFull ? "Dept Full ({$usedSlots}/{$maxPPD})" : '';
              }

              $trow       = array('team_name'=>$s['team_name'],'team_color'=>$s['team_color'],'logo_path'=>$s['logo_path']);
              $rowCursor  = ($alreadyReg || $deptFull) ? 'default' : 'pointer';
              $rowBg      = $alreadyReg ? '#f0fdf4' : ($deptFull ? '#fafafa' : '#fff');
              $rowOpacity = ($alreadyReg || $deptFull) ? 'opacity:.7;' : '';
              $rowHover   = (!$alreadyReg && !$deptFull)
                ? 'onmouseover="this.style.background=\'#f8fafc\'" onmouseout="if(!this.querySelector(\'input\').checked)this.style.background=\'#fff\'"'
                : '';
              $cbDisabled = ($alreadyReg || $deptFull) ? 'disabled' : '';
              $cbChecked  = $alreadyReg ? 'checked' : '';

              // Gender pill for pageant
              $genderBg2  = $stuGender === 'Male' ? '#eff6ff' : ($stuGender === 'Female' ? '#fdf2f8' : '#f1f5f9');
              $genderClr2 = $stuGender === 'Male' ? '#1d4ed8' : ($stuGender === 'Female' ? '#9d174d' : '#94a3b8');
              $genderIco2 = $stuGender === 'Male' ? '♂' : ($stuGender === 'Female' ? '♀' : '?');
            ?>
            <label class="stu-row" data-team="<?=$deptId?>" data-gender="<?=htmlspecialchars($stuGender)?>"
                   style="display:flex;align-items:center;gap:12px;padding:11px 14px;border-bottom:1px solid #f1f5f9;cursor:<?=$rowCursor?>;background:<?=$rowBg?>;transition:background .1s;<?=$rowOpacity?>"
                   <?=$rowHover?>>
              <input type="checkbox" name="student_ids[]" value="<?=$sid?>" <?=$cbDisabled?> <?=$cbChecked?> style="width:17px;height:17px;accent-color:#16a34a;">
              <?=teamLogo($trow,30,11)?>
              <div style="flex:1;min-width:0;">
                <div style="font-weight:600;font-size:13.5px;color:#0f172a;"><?=htmlspecialchars($s['full_name'])?></div>
                <div style="font-size:11.5px;color:#94a3b8;"><?=htmlspecialchars($s['team_name'] ? $s['team_name'] : '-')?> · Y<?=$s['year_level']?>-<?=htmlspecialchars($s['section'])?> · <?=htmlspecialchars($s['gender'] ? $s['gender'] : '')?></div>
              </div>
              <?php if ($isPageant && !$alreadyReg): ?>
              <span style="font-size:11px;font-weight:700;background:<?=$genderBg2?>;color:<?=$genderClr2?>;padding:2px 9px;border-radius:20px;flex-shrink:0;"><?=$genderIco2?> <?=$stuGender ?: 'N/A'?></span>
              <?php endif; ?>
              <?php if($alreadyReg):?>
              <span style="font-size:10px;font-weight:700;background:#dcfce7;color:#15803d;border:1px solid #86efac;padding:2px 8px;border-radius:5px;flex-shrink:0;">Registered</span>
              <?php elseif($deptFull):?>
              <span style="font-size:10px;font-weight:700;background:#fef3c7;color:#92400e;border:1px solid #fde68a;padding:2px 8px;border-radius:5px;flex-shrink:0;"><?=htmlspecialchars($fullLabel)?></span>
              <?php endif;?>
            </label>
            <?php endforeach;?>
          </div>

          <?php if ($isPageant): ?>
          <!-- Pageant gender slot summary per dept -->
          <div style="margin-top:14px;padding:12px 14px;background:#fdf2f8;border:1.5px solid #f9a8d4;border-radius:10px;">
            <div style="font-size:11.5px;font-weight:700;color:#9d174d;margin-bottom:8px;">👑 Contestant Slots per College</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:6px;">
              <?php foreach($teams as $t):
                $tid = (int)$t['team_id'];
                $mU  = isset($deptGenderCounts[$tid]['Male'])   ? $deptGenderCounts[$tid]['Male']   : 0;
                $fU  = isset($deptGenderCounts[$tid]['Female']) ? $deptGenderCounts[$tid]['Female'] : 0;
                $mFullBg = $mU >= PAGEANT_MAX_MALE   ? '#dcfce7' : '#eff6ff';
                $fFullBg = $fU >= PAGEANT_MAX_FEMALE ? '#dcfce7' : '#fdf2f8';
                $mFullClr= $mU >= PAGEANT_MAX_MALE   ? '#15803d' : '#1d4ed8';
                $fFullClr= $fU >= PAGEANT_MAX_FEMALE ? '#15803d' : '#9d174d';
              ?>
              <div style="display:flex;align-items:center;gap:8px;padding:7px 10px;background:#fff;border:1px solid #f9a8d4;border-radius:8px;">
                <?=teamLogo($t,24,10)?>
                <div style="font-size:12px;font-weight:600;color:#0f172a;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?=htmlspecialchars($t['team_name'])?></div>
                <span style="font-size:11px;font-weight:700;background:<?=$mFullBg?>;color:<?=$mFullClr?>;padding:1px 7px;border-radius:20px;">♂<?=$mU?>/<?=PAGEANT_MAX_MALE?></span>
                <span style="font-size:11px;font-weight:700;background:<?=$fFullBg?>;color:<?=$fFullClr?>;padding:1px 7px;border-radius:20px;">♀<?=$fU?>/<?=PAGEANT_MAX_FEMALE?></span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>

          <div style="display:flex;gap:8px;margin-top:12px;">
            <button type="button" onclick="selAll(true)" class="btn btn-g btn-xs">☑ All</button>
            <button type="button" onclick="selAll(false)" class="btn btn-g btn-xs">☐ None</button>
            <button type="submit" class="btn btn-p btn-sm" style="flex:1;justify-content:center;">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" x2="12" y1="5" y2="19"/><line x1="5" x2="19" y1="12" y2="12"/></svg>
              Register Selected
            </button>
          </div>
        </div>
      </form>
    </div>
    <?php elseif ($canHaveStudents && !$students): ?>
    <div style="padding:16px 18px;border-radius:12px;background:#fffbeb;border:1.5px solid #fde68a;color:#92400e;font-size:13px;margin-top:16px;">
      No students added yet. <a href="../admin/teams.php" style="color:#b45309;font-weight:700;">Go to Teams &rarr; Add Students</a>
    </div>
    <?php endif; ?>

    <?php endif; // end selEvt ?>
  </div>
</div>

<script>
function filterStudentRows(tid) {
  var genderEl = document.getElementById('genderFilter');
  var genderVal = genderEl ? genderEl.value : '';
  document.querySelectorAll('.stu-row').forEach(function(r) {
    var teamMatch   = !tid      || r.dataset.team   == tid;
    var genderMatch = !genderVal || r.dataset.gender == genderVal;
    r.style.display = (teamMatch && genderMatch) ? '' : 'none';
  });
}
// Wire gender filter to same function
document.addEventListener('DOMContentLoaded', function() {
  var gf = document.getElementById('genderFilter');
  if (gf) gf.addEventListener('change', function() {
    filterStudentRows(document.getElementById('teamFilterStu').value);
  });
});
function selAll(check) {
  document.querySelectorAll('.stu-row input:not(:disabled)').forEach(function(cb) {
    cb.checked = check;
  });
}
function confirmRemove(regId, evtId, name) {
  if (typeof Swal !== 'undefined') {
    Swal.fire({
      title: 'Remove Participant?',
      html: 'Remove <strong>' + name + '</strong> from this event?',
      icon: 'warning', showCancelButton: true,
      confirmButtonColor: '#ef4444', cancelButtonColor: '#64748b',
      confirmButtonText: 'Remove', cancelButtonText: 'Cancel',
    }).then(function(r) { if (r.isConfirmed) document.getElementById('removeForm_' + regId).submit(); });
  } else {
    if (confirm('Remove ' + name + '?')) document.getElementById('removeForm_' + regId).submit();
  }
}
function confirmClearAll(evtId, name) {
  if (typeof Swal !== 'undefined') {
    Swal.fire({
      title: 'Clear All Registrations?',
      html: 'Remove <strong>all participants</strong> from <strong>' + name + '</strong>?',
      icon: 'warning', showCancelButton: true,
      confirmButtonColor: '#ef4444', cancelButtonColor: '#64748b',
      confirmButtonText: 'Yes, clear all', cancelButtonText: 'Cancel',
    }).then(function(r) { if (r.isConfirmed) document.getElementById('clearForm_' + evtId).submit(); });
  } else {
    if (confirm('Clear all?')) document.getElementById('clearForm_' + evtId).submit();
  }
}
</script>

<?php require_once '../includes/footer.php'; ?>
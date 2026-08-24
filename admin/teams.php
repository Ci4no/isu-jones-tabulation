<?php
require_once '../includes/auth.php'; startSession(); requireRole(['superadmin']);

function handleLogo($file,$name){
    if(!isset($file['tmp_name'])||$file['error']!==0) return null;
    $ext=strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
    if(!in_array($ext,['jpg','jpeg','png','webp','gif'])) return null;
    if($file['size']>3*1024*1024) return null;
    $fn='team_'.preg_replace('/[^a-z0-9]/','_',strtolower($name)).'_'.time().'.'.$ext;
    if(!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR,0755,true);
    move_uploaded_file($file['tmp_name'],UPLOAD_DIR.$fn);
    return $fn;
}

function handleStudentPhoto($file) {
    if(!isset($file['tmp_name'])||$file['error']!==0) return null;
    $ext=strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
    if(!in_array($ext,['jpg','jpeg','png','webp'])) return null;
    if($file['size']>4*1024*1024) return null;
    $fn='contestant_'.time().'_'.rand(100,999).'.'.$ext;
    if(!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR,0755,true);
    move_uploaded_file($file['tmp_name'],UPLOAD_DIR.$fn);
    return $fn;
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    $a=$_POST['action']??'';

    if($a==='add_team'){
        $l=handleLogo($_FILES['logo']??[],trim($_POST['team_name']??'t'));
        db()->ins("INSERT INTO teams(team_name,team_color,logo_path,coach_name)VALUES(?,?,?,?)",[trim($_POST['team_name']),trim($_POST['team_color']??'#16a34a'),$l,trim($_POST['coach_name']??'')]);
        header('Location: teams.php?ok=1');exit;
    }

    if($a==='edit_team'){
        $tid=(int)$_POST['team_id'];
        $old=db()->one("SELECT*FROM teams WHERE team_id=?",[$tid]);
        $l=handleLogo($_FILES['logo']??[],trim($_POST['team_name']??'t'));
        if(!$l) $l=$old['logo_path']??null;
        db()->run("UPDATE teams SET team_name=?,team_color=?,logo_path=?,coach_name=? WHERE team_id=?",[trim($_POST['team_name']),trim($_POST['team_color']),$l,trim($_POST['coach_name']??''),$tid]);
        header('Location: teams.php?ok=2');exit;
    }

    if($a==='del_logo'){
        $tid=(int)$_POST['team_id'];
        $t=db()->one("SELECT logo_path FROM teams WHERE team_id=?",[$tid]);
        if($t&&$t['logo_path']&&file_exists(UPLOAD_DIR.$t['logo_path'])) @unlink(UPLOAD_DIR.$t['logo_path']);
        db()->run("UPDATE teams SET logo_path=NULL WHERE team_id=?",[$tid]);
        header('Location: teams.php?ok=2');exit;
    }

    if($a==='delete_team'){
        $t=db()->one("SELECT logo_path FROM teams WHERE team_id=?",[(int)$_POST['team_id']]);
        if($t&&$t['logo_path']&&file_exists(UPLOAD_DIR.$t['logo_path'])) @unlink(UPLOAD_DIR.$t['logo_path']);
        db()->run("DELETE FROM teams WHERE team_id=?",[(int)$_POST['team_id']]);
        updateLeaderboard();
        header('Location: teams.php?ok=3');exit;
    }

    if($a==='add_student'){
        $photo = handleStudentPhoto($_FILES['student_photo']??[]);
        db()->ins("INSERT INTO students(student_number,full_name,year_level,section,gender,team_id,photo_path)VALUES(?,?,?,?,?,?,?)",[trim($_POST['student_number']??''),trim($_POST['full_name']),(int)$_POST['year_level'],trim($_POST['section']??'A'),trim($_POST['gender']??'Female'),(int)$_POST['team_id'],$photo]);
        header('Location: teams.php?ok=4');exit;
    }

    // ── NEW: Edit Student
    if($a==='edit_student'){
        $sid=(int)$_POST['student_id'];
        $old=db()->one("SELECT photo_path FROM students WHERE student_id=?",[$sid]);
        $photo = handleStudentPhoto($_FILES['student_photo']??[]);
        if(!$photo) $photo = $old['photo_path']??null;
        // If del_photo flag set, remove old photo
        if(!empty($_POST['del_photo'])){
            if($old['photo_path']&&file_exists(UPLOAD_DIR.$old['photo_path'])) @unlink(UPLOAD_DIR.$old['photo_path']);
            $photo = null;
        }
        db()->run("UPDATE students SET student_number=?,full_name=?,year_level=?,section=?,gender=?,team_id=?,photo_path=? WHERE student_id=?",[trim($_POST['student_number']??''),trim($_POST['full_name']),(int)$_POST['year_level'],trim($_POST['section']??'A'),trim($_POST['gender']??'Female'),(int)$_POST['team_id'],$photo,$sid]);
        header('Location: teams.php?ok=5');exit;
    }

    if($a==='del_student'){
        // Remove photo file too
        $st=db()->one("SELECT photo_path FROM students WHERE student_id=?",[(int)$_POST['student_id']]);
        if($st&&$st['photo_path']&&file_exists(UPLOAD_DIR.$st['photo_path'])) @unlink(UPLOAD_DIR.$st['photo_path']);
        db()->run("DELETE FROM students WHERE student_id=?",[(int)$_POST['student_id']]);
        header('Location: teams.php?ok=3');exit;
    }

    // ── NEW: Delete student photo only
    if($a==='del_student_photo'){
        $sid=(int)$_POST['student_id'];
        $st=db()->one("SELECT photo_path FROM students WHERE student_id=?",[$sid]);
        if($st&&$st['photo_path']&&file_exists(UPLOAD_DIR.$st['photo_path'])) @unlink(UPLOAD_DIR.$st['photo_path']);
        db()->run("UPDATE students SET photo_path=NULL WHERE student_id=?",[$sid]);
        header('Location: teams.php?ok=2');exit;
    }

    // ── NEW: Update candidate number directly on students table
    if($a==='update_candidate_no'){
        $sid    = (int)($_POST['student_id'] ?? 0);
        $candNo = isset($_POST['candidate_no']) ? (int)$_POST['candidate_no'] : -1;
        if($sid){
            if($candNo > 0){
                // Clear duplicate first (swap safety)
                db()->run("UPDATE students SET candidate_no=NULL WHERE candidate_no=? AND student_id!=?", [$candNo, $sid]);
                db()->run("UPDATE students SET candidate_no=? WHERE student_id=?", [$candNo, $sid]);
            } else {
                db()->run("UPDATE students SET candidate_no=NULL WHERE student_id=?", [$sid]);
            }
        }
        header('Location: teams.php?ok=6');exit;
    }
}

$teams=db()->all("SELECT t.*,COALESCE(lc.total_points,0) tp,COALESCE(lc.gold_medals,0) gm,COUNT(s.student_id) mc FROM teams t LEFT JOIN leaderboard_cache lc ON t.team_id=lc.team_id LEFT JOIN students s ON t.team_id=s.team_id GROUP BY t.team_id ORDER BY t.team_name");
$students=db()->all("SELECT s.*,s.candidate_no,t.team_name,t.team_color,t.logo_path tlogo FROM students s LEFT JOIN teams t ON s.team_id=t.team_id ORDER BY s.gender ASC, t.team_name, s.full_name");

// Pre-load ALL student points in ONE query (no N+1)
// Combines: direct individual scores + team scores for events they were registered in
$_allPts = db()->all("
    SELECT student_id, SUM(pts) AS total_pts FROM (
        -- Individual scores
        SELECT student_id, points_awarded AS pts
        FROM scores
        WHERE participant_type='student' AND student_id IS NOT NULL

        UNION ALL

        -- Team scores for events the student was a registered member of
        SELECT er.student_id, sc.points_awarded AS pts
        FROM scores sc
        JOIN event_registrations er
          ON er.event_id  = sc.event_id
         AND er.team_id   = sc.team_id
         AND er.student_id IS NOT NULL
        WHERE sc.participant_type = 'team'
    ) combined
    GROUP BY student_id
");
$studentPoints = [];
foreach ($_allPts as $r) $studentPoints[(int)$r['student_id']] = (int)$r['total_pts'];

// Pre-compute contestant numbers from students.candidate_no (pageant mode)
// Falls back to sequential F1/M1 if candidate_no not set
$femaleNum = 0; $maleNum = 0;
$studentNums = [];
foreach($students as $s){
    $g   = $s['gender'] ?? 'Female';
    $sid = (int)$s['student_id'];
    $candNo = isset($s['candidate_no']) && $s['candidate_no'] !== null ? (int)$s['candidate_no'] : null;
    if($candNo !== null && $candNo > 0) {
        $studentNums[$sid] = ['num'=>$candNo,'label'=>'#'.$candNo,'gender'=>$g];
        if($g === 'Female') $femaleNum++;
        elseif($g === 'Male') $maleNum++;
    } elseif($g === 'Female') {
        $femaleNum++;
        $studentNums[$sid] = ['num'=>$femaleNum,'label'=>'F'.$femaleNum,'gender'=>'Female'];
    } elseif($g === 'Male') {
        $maleNum++;
        $studentNums[$sid] = ['num'=>$maleNum,'label'=>'M'.$maleNum,'gender'=>'Male'];
    } else {
        $studentNums[$sid] = ['num'=>0,'label'=>'—','gender'=>$g];
    }
}

$msgs=[1=>'Team added!',2=>'Updated!',3=>'Deleted.',4=>'Student added!',5=>'Student updated!',6=>'Candidate number updated!'];
$editT=isset($_GET['edit'])?db()->one("SELECT*FROM teams WHERE team_id=?",[(int)$_GET['edit']]):null;
require_once '../includes/header.php';
?>

<style>
.stu-photo-thumb {
    width:40px;height:40px;border-radius:50%;object-fit:cover;object-position:top center;
    border:2px solid rgba(0,0,0,.08);flex-shrink:0;
}
.num-badge {
    display:inline-flex;align-items:center;justify-content:center;
    min-width:30px;height:22px;padding:0 7px;border-radius:999px;
    font-size:10px;font-weight:900;letter-spacing:.3px;
}
.logo-wrap:hover .logo-form{opacity:1;}
</style>

<div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;margin-bottom:28px;">
  <div>
    <h1 class="fd" style="font-size:32px;letter-spacing:2px;color:#0f172a;line-height:1;"><?=strtoupper(TERM_TEAMS)?> &amp; <?=IS_PAGEANT_MODE?"CANDIDATES":"STUDENTS"?></h1>
    <p style="color:#64748b;font-size:14px;margin-top:5px;">Manage <?=TERM_TEAMS?> &amp; <?=IS_PAGEANT_MODE?strtolower(TERM_CONTESTANT)."s":"students"?></p>
  </div>
  <div style="display:flex;gap:8px;">
    <button onclick="openM('mAddStu')" class="btn btn-o btn-sm">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/></svg>
      Add <?=IS_PAGEANT_MODE?TERM_CONTESTANT:'Student'?>
    </button>
    <button onclick="openM('mAddTeam')" class="btn btn-p btn-sm">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" x2="12" y1="5" y2="19"/><line x1="5" x2="19" y1="12" y2="12"/></svg>
      Add Team
    </button>
  </div>
</div>

<?php if(isset($_GET['ok'])):?>
<div style="margin-bottom:20px;padding:14px 18px;border-radius:12px;background:#f0fdf4;border:1.5px solid #86efac;color:#15803d;font-weight:600;font-size:14px;display:flex;align-items:center;gap:8px;">
  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
  <?=$msgs[(int)$_GET['ok']]??'Done!'?>
</div>
<?php endif;?>

<!-- Teams Grid -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:16px;margin-bottom:32px;">
  <?php foreach($teams as $t):?>
  <div class="c c-lift" style="overflow:hidden;border-top:3px solid <?=htmlspecialchars($t['team_color'])?>;">
    <div style="padding:20px;">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:16px;">
        <div style="position:relative;" class="logo-wrap">
          <?=teamLogo($t,56,22)?>
          <form method="POST" enctype="multipart/form-data" style="position:absolute;inset:0;opacity:0;transition:opacity .15s;display:flex;align-items:center;justify-content:center;border-radius:10px;background:rgba(0,0,0,.55);" class="logo-form">
            <input type="hidden" name="action" value="edit_team">
            <input type="hidden" name="team_id" value="<?=$t['team_id']?>">
            <input type="hidden" name="team_name" value="<?=htmlspecialchars($t['team_name'])?>">
            <input type="hidden" name="team_color" value="<?=htmlspecialchars($t['team_color'])?>">
            <input type="hidden" name="coach_name" value="<?=htmlspecialchars($t['coach_name']??'')?>">
            <label style="cursor:pointer;color:#fff;font-size:11px;font-weight:700;display:flex;flex-direction:column;align-items:center;gap:2px;">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
              Upload
              <input type="file" name="logo" accept="image/*" style="display:none;" onchange="this.form.submit()">
            </label>
          </form>
        </div>
        <div style="display:flex;gap:4px;">
          <button onclick="openEditTeam(<?=htmlspecialchars(json_encode(['team_id'=>$t['team_id'],'team_name'=>$t['team_name'],'team_color'=>$t['team_color'],'coach_name'=>$t['coach_name']??'']))?> )" class="btn btn-g btn-xs">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          </button>
          <form id="delTeamForm_<?=$t['team_id']?>" method="POST" style="display:none;">
            <input type="hidden" name="action" value="delete_team">
            <input type="hidden" name="team_id" value="<?=$t['team_id']?>">
          </form>
          <button class="btn btn-d btn-xs" onclick="confirmDeleteTeam(<?=$t['team_id']?>,'<?=htmlspecialchars($t['team_name'],ENT_QUOTES)?>')">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
          </button>
        </div>
      </div>
      <div style="font-weight:800;font-size:18px;color:#0f172a;"><?=htmlspecialchars($t['team_name'])?></div>
      <div style="font-size:13px;color:#94a3b8;margin-top:2px;margin-bottom:14px;"><?=htmlspecialchars($t['coach_name']??'No coach assigned')?></div>
      <?php if($t['logo_path']):?>
      <form method="POST" style="margin-bottom:10px;">
        <input type="hidden" name="action" value="del_logo">
        <input type="hidden" name="team_id" value="<?=$t['team_id']?>">
        <button class="btn btn-g btn-xs" style="font-size:11px;color:#ef4444;border-color:#fca5a5;" type="submit">Remove logo</button>
      </form>
      <?php endif;?>
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;text-align:center;">
        <div style="background:#f8fafc;border:1px solid #f1f5f9;border-radius:10px;padding:10px 4px;">
          <div style="font-weight:900;font-size:20px;color:<?=htmlspecialchars($t['team_color'])?>;line-height:1;"><?=$t['tp']?></div>
          <div style="font-size:10px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;margin-top:2px;">Points</div>
        </div>
        <div style="background:#f8fafc;border:1px solid #f1f5f9;border-radius:10px;padding:10px 4px;">
          <div style="font-weight:900;font-size:20px;color:#374151;line-height:1;"><?=$t['mc']?></div>
          <div style="font-size:10px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;margin-top:2px;">Members</div>
        </div>
        <div style="background:#f8fafc;border:1px solid #f1f5f9;border-radius:10px;padding:10px 4px;">
          <div style="font-size:18px;line-height:1;"><?=$t['gm']?'🥇':'-'?></div>
          <div style="font-size:10px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;margin-top:2px;"><?=$t['gm']?> Gold</div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach;?>
</div>

<!-- ══ Students / Contestants Table ══ -->
<div class="c" style="overflow:hidden;">
  <div style="display:flex;align-items:center;justify-content:space-between;padding:18px 20px;border-bottom:1px solid #f1f5f9;flex-wrap:wrap;gap:10px;">
    <div>
      <h2 style="font-size:15px;font-weight:700;color:#0f172a;"><?=IS_PAGEANT_MODE?'Contestants':'Students'?></h2>
      <p style="font-size:12px;color:#94a3b8;margin-top:1px;">
        <?=count($students)?> registered
        <?php if($femaleNum||$maleNum): ?>
        &nbsp;·&nbsp;
        <span style="color:#ec4899;font-weight:700;">♀ <?=$femaleNum?> F</span>
        &nbsp;
        <span style="color:#3b82f6;font-weight:700;">♂ <?=$maleNum?> M</span>
        <?php endif; ?>
      </p>
    </div>
    <div style="position:relative;">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2" style="position:absolute;left:11px;top:50%;transform:translateY(-50%);pointer-events:none;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
      <input type="text" id="stuS" oninput="fstu(this.value)" placeholder="Search..." class="inp" style="padding-left:34px;width:200px;font-size:13px;">
    </div>
  </div>
  <div style="overflow-x:auto;">
    <table class="tbl" id="stuTbl" style="min-width:680px;">
      <thead>
        <tr>
          <th style="text-align:center;width:52px;">#</th>
          <th>Photo</th>
          <th>Name</th>
          <th>Student No.</th>
          <th style="text-align:center;">Year / Sec</th>
          <th style="text-align:center;">Gender</th>
          <th><?=TERM_TEAM?></th>
          <th style="text-align:center;">Points</th>
          <th style="text-align:center;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach($students as $s):
          $pts = $studentPoints[(int)$s['student_id']] ?? 0;
          $tr  = ['team_name'=>$s['team_name'],'team_color'=>$s['team_color'],'logo_path'=>$s['tlogo']];
          $col = htmlspecialchars($s['team_color']??'#16a34a');
          $g   = $s['gender']??'Female';
          $isFemale = $g==='Female';
          $numInfo = $studentNums[$s['student_id']] ?? ['label'=>'—','gender'=>$g];
          $numBg   = $isFemale ? 'rgba(236,72,153,.12)' : ($g==='Male'?'rgba(59,130,246,.12)':'rgba(100,116,139,.12)');
          $numColor= $isFemale ? '#be185d' : ($g==='Male'?'#1d4ed8':'#475569');
          $hasPhoto = !empty($s['photo_path']) && file_exists(UPLOAD_DIR.$s['photo_path']);
          // Encode all data for the edit modal
          $stuData = htmlspecialchars(json_encode([
            'student_id'     => $s['student_id'],
            'full_name'      => $s['full_name'],
            'student_number' => $s['student_number']??'',
            'year_level'     => $s['year_level'],
            'section'        => $s['section']??'A',
            'gender'         => $g,
            'team_id'        => $s['team_id'],
            'photo_path'     => $s['photo_path']??'',
            'has_photo'      => $hasPhoto,
          ]));
        ?>
        <tr data-n="<?=htmlspecialchars(strtolower($s['full_name']))?>">
          <!-- Number badge -->
          <td style="text-align:center;">
            <span class="num-badge" style="background:<?=$numBg?>;color:<?=$numColor?>;">
              <?=$numInfo['label']?>
            </span>
          </td>
          <!-- Photo -->
          <td style="width:52px;">
            <?php if($hasPhoto): ?>
            <img src="<?=UPLOAD_URL.htmlspecialchars($s['photo_path'])?>" class="stu-photo-thumb" alt="<?=htmlspecialchars($s['full_name'])?>">
            <?php else: ?>
            <div style="width:40px;height:40px;border-radius:50%;background:<?=$col?>18;border:2px solid <?=$col?>44;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:900;color:<?=$col?>;flex-shrink:0;">
              <?=strtoupper(mb_substr($s['full_name'],0,1))?>
            </div>
            <?php endif; ?>
          </td>
          <!-- Name -->
          <td>
            <div style="font-weight:700;font-size:14px;color:#0f172a;"><?=htmlspecialchars($s['full_name'])?></div>
          </td>
          <!-- Student No -->
          <td style="font-size:12.5px;color:#64748b;font-family:monospace;"><?=htmlspecialchars($s['student_number']??'—')?></td>
          <!-- Year/Sec -->
          <td style="text-align:center;">
            <span style="font-size:13px;font-weight:600;color:#374151;">Y<?=$s['year_level']?></span>
            <span style="color:#94a3b8;font-size:11px;"> · <?=htmlspecialchars($s['section']??'—')?></span>
          </td>
          <!-- Gender -->
          <td style="text-align:center;">
            <?php if($isFemale): ?>
            <span style="font-size:13px;font-weight:700;color:#be185d;">♀ F</span>
            <?php elseif($g==='Male'): ?>
            <span style="font-size:13px;font-weight:700;color:#1d4ed8;">♂ M</span>
            <?php else: ?>
            <span style="font-size:12px;color:#64748b;"><?=htmlspecialchars($g)?></span>
            <?php endif; ?>
          </td>
          <!-- Team -->
          <td>
            <div style="display:flex;align-items:center;gap:7px;">
              <?=teamLogo($tr,26,10)?>
              <span style="font-size:13px;font-weight:600;color:#374151;"><?=htmlspecialchars($s['team_name']??'—')?></span>
            </div>
          </td>
          <!-- Points -->
          <td style="text-align:center;">
            <span style="font-weight:800;font-size:15px;color:<?=$col?>;"><?=$pts?></span>
          </td>
          <!-- Actions -->
          <td style="text-align:center;">
            <div style="display:flex;align-items:center;justify-content:center;gap:5px;">
              <!-- Edit button -->
              <button onclick="openEditStudent(<?=$stuData?>)" class="btn btn-g btn-xs" title="Edit">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
              </button>
              <?php if(IS_PAGEANT_MODE): ?>
              <!-- Edit Candidate No button -->
              <form id="candForm_<?=$s['student_id']?>" method="POST" style="display:none;">
                <input type="hidden" name="action" value="update_candidate_no">
                <input type="hidden" name="student_id" value="<?=$s['student_id']?>">
                <input type="hidden" name="candidate_no" id="candNo_<?=$s['student_id']?>" value="">
              </form>
              <button onclick="editCandNo(<?=$s['student_id']?>,<?=(int)($s['candidate_no']??0)?>,'<?=htmlspecialchars($s['full_name'],ENT_QUOTES)?>')"
                class="btn btn-xs" style="background:#fdf2f8;border:1.5px solid #f9a8d4;color:#9d174d;" title="Edit Candidate No">
                👑
              </button>
              <?php endif; ?>
              <!-- Delete button -->
              <form id="delStuForm_<?=$s['student_id']?>" method="POST" style="display:none;">
                <input type="hidden" name="action" value="del_student">
                <input type="hidden" name="student_id" value="<?=$s['student_id']?>">
              </form>
              <button class="btn btn-d btn-xs" title="Delete" onclick="confirmDeleteStudent(<?=$s['student_id']?>,'<?=htmlspecialchars($s['full_name'],ENT_QUOTES)?>')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach;?>
        <?php if(!$students):?>
        <tr><td colspan="9" style="text-align:center;padding:48px 16px;color:#94a3b8;">No <?=IS_PAGEANT_MODE?'contestants':'students'?> yet.</td></tr>
        <?php endif;?>
      </tbody>
    </table>
  </div>
</div>

<!-- ══ MODALS ══ -->

<!-- Add Team -->
<div class="mdl" id="mAddTeam">
  <div class="mbox" style="max-width:480px;">
    <div class="mhead"><span class="mtitle">Add College / Team</span><button class="mclose" onclick="closeM('mAddTeam')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg></button></div>
    <form method="POST" enctype="multipart/form-data">
      <div class="mbody" style="display:flex;flex-direction:column;gap:16px;">
        <input type="hidden" name="action" value="add_team">
        <div><label class="lbl">College Name *</label><input type="text" name="team_name" required class="inp" placeholder="e.g. <?=TERM_TEAM?>"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
          <div><label class="lbl">Team Color</label><input type="color" name="team_color" value="#16a34a" class="inp" style="height:42px;padding:4px 8px;"></div>
          <div><label class="lbl">Coach Name</label><input type="text" name="coach_name" class="inp" placeholder="<?=TERM_COACH?>"></div>
        </div>
        <div>
          <label class="lbl">Logo / Photo</label>
          <div onclick="document.getElementById('logoIn').click()" style="border:2px dashed #e2e8f0;border-radius:12px;padding:24px;text-align:center;cursor:pointer;background:#f8fafc;transition:all .15s;" onmouseover="this.style.borderColor='#86efac';this.style.background='#f0fdf4'" onmouseout="this.style.borderColor='#e2e8f0';this.style.background='#f8fafc'">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" style="margin:0 auto 8px;display:block;"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
            <div style="font-size:13px;font-weight:600;color:#64748b;">Click to upload logo</div>
            <div style="font-size:11px;color:#94a3b8;margin-top:2px;">JPG, PNG, WEBP · Max 3MB</div>
            <input type="file" id="logoIn" name="logo" accept="image/*" style="display:none;" onchange="prevImg(this,'prevLogo')">
          </div>
          <img id="prevLogo" style="display:none;width:56px;height:56px;object-fit:cover;border-radius:12px;border:2px solid #e2e8f0;margin:10px auto 0;display:block;" src="#">
        </div>
        <button type="submit" class="btn btn-p" style="width:100%;padding:13px;justify-content:center;">Save Team</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Team -->
<div class="mdl" id="mEditTeam">
  <div class="mbox" style="max-width:480px;">
    <div class="mhead"><span class="mtitle">Edit Team</span><button class="mclose" onclick="closeM('mEditTeam')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg></button></div>
    <form method="POST" enctype="multipart/form-data" id="editTeamForm">
      <div class="mbody" style="display:flex;flex-direction:column;gap:16px;">
        <input type="hidden" name="action" value="edit_team">
        <input type="hidden" name="team_id" id="etId">
        <div><label class="lbl">College Name *</label><input type="text" name="team_name" id="etName" required class="inp"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
          <div><label class="lbl">Color</label><input type="color" name="team_color" id="etColor" class="inp" style="height:42px;padding:4px 8px;"></div>
          <div><label class="lbl">Coach</label><input type="text" name="coach_name" id="etCoach" class="inp"></div>
        </div>
        <div>
          <label class="lbl">New Logo (optional)</label>
          <div onclick="document.getElementById('eLogoIn').click()" style="border:2px dashed #e2e8f0;border-radius:12px;padding:18px;text-align:center;cursor:pointer;background:#f8fafc;transition:all .15s;" onmouseover="this.style.borderColor='#86efac'" onmouseout="this.style.borderColor='#e2e8f0'">
            <div style="font-size:13px;font-weight:600;color:#64748b;">Click to replace logo</div>
            <input type="file" id="eLogoIn" name="logo" accept="image/*" style="display:none;" onchange="prevImg(this,'ePrevLogo')">
          </div>
          <img id="ePrevLogo" style="display:none;width:56px;height:56px;object-fit:cover;border-radius:12px;border:2px solid #e2e8f0;margin:10px auto 0;display:block;" src="#">
        </div>
        <button type="submit" class="btn btn-p" style="width:100%;padding:13px;justify-content:center;">Update Team</button>
      </div>
    </form>
  </div>
</div>

<!-- Add Student -->
<div class="mdl" id="mAddStu">
  <div class="mbox" style="max-width:460px;">
    <div class="mhead"><span class="mtitle">Add <?=IS_PAGEANT_MODE?TERM_CONTESTANT:'Student'?></span><button class="mclose" onclick="closeM('mAddStu')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg></button></div>
    <form method="POST" enctype="multipart/form-data">
      <div class="mbody" style="display:flex;flex-direction:column;gap:16px;">
        <input type="hidden" name="action" value="add_student">
        <div><label class="lbl">Full Name *</label><input type="text" name="full_name" required class="inp" placeholder="Juan Dela Cruz"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
          <div><label class="lbl">Student No.</label><input type="text" name="student_number" class="inp" placeholder="2025-0001"></div>
          <div><label class="lbl">Year Level</label><select name="year_level" class="inp"><option value="1">Year 1</option><option value="2">Year 2</option><option value="3">Year 3</option><option value="4">Year 4</option></select></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
          <div><label class="lbl">Section</label><input type="text" name="section" class="inp" placeholder="A"></div>
          <div>
            <label class="lbl">Gender *</label>
            <select name="gender" required class="inp">
              <option value="Female">♀ Female</option>
              <option value="Male">♂ Male</option>
              <option value="Other">Other</option>
            </select>
          </div>
        </div>
        <div>
          <label class="lbl"><?=TERM_TEAM?> *</label>
          <select name="team_id" required class="inp">
            <?php foreach($teams as $t):?><option value="<?=$t['team_id']?>"><?=htmlspecialchars($t['team_name'])?></option><?php endforeach;?>
          </select>
        </div>
        <div>
          <label class="lbl">📸 Photo <span style="font-weight:400;color:#94a3b8;">(portrait recommended)</span></label>
          <div onclick="document.getElementById('addStuPhotoIn').click()" style="border:2px dashed #e2e8f0;border-radius:12px;padding:18px;text-align:center;cursor:pointer;background:#f8fafc;transition:all .15s;" onmouseover="this.style.borderColor='#93c5fd'" onmouseout="this.style.borderColor='#e2e8f0'">
            <div style="font-size:13px;font-weight:600;color:#64748b;">Click to upload photo</div>
            <div style="font-size:11px;color:#94a3b8;margin-top:2px;">JPG/PNG · max 4MB</div>
            <input type="file" id="addStuPhotoIn" name="student_photo" accept="image/jpg,image/jpeg,image/png,image/webp" style="display:none;" onchange="prevImg(this,'addStuPhotoPreview')">
          </div>
          <img id="addStuPhotoPreview" style="display:none;width:56px;height:70px;object-fit:cover;object-position:top;border-radius:10px;border:2px solid #e2e8f0;margin:10px auto 0;display:none;" src="#">
        </div>
        <button type="submit" class="btn btn-p" style="width:100%;padding:13px;justify-content:center;">Save <?=IS_PAGEANT_MODE?TERM_CONTESTANT:'Student'?></button>
      </div>
    </form>
  </div>
</div>

<!-- ══ EDIT STUDENT MODAL (NEW) ══ -->
<div class="mdl" id="mEditStu">
  <div class="mbox" style="max-width:520px;">
    <div class="mhead">
      <span class="mtitle">Edit <?=IS_PAGEANT_MODE?TERM_CONTESTANT:'Student'?></span>
      <button class="mclose" onclick="closeM('mEditStu')">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg>
      </button>
    </div>
    <form method="POST" enctype="multipart/form-data" id="editStuForm">
      <div class="mbody" style="display:flex;flex-direction:column;gap:16px;">
        <input type="hidden" name="action" value="edit_student">
        <input type="hidden" name="student_id" id="esStuId">
        <input type="hidden" name="del_photo" id="esDelPhoto" value="">

        <!-- Current photo display -->
        <div id="esCurrentPhotoWrap" style="display:none;text-align:center;padding:12px;background:#f8fafc;border-radius:12px;border:1px solid #e2e8f0;">
          <div style="font-size:11px;font-weight:700;color:#64748b;margin-bottom:8px;text-transform:uppercase;letter-spacing:.5px;">Current Photo</div>
          <img id="esCurrentPhoto" src="#" style="width:64px;height:80px;object-fit:cover;object-position:top;border-radius:10px;border:2px solid #e2e8f0;display:block;margin:0 auto 10px;">
          <button type="button" onclick="deleteStudentPhoto()" style="padding:4px 12px;border-radius:8px;border:1.5px solid #fca5a5;background:#fff;color:#ef4444;font-size:11px;font-weight:700;cursor:pointer;">
            🗑 Remove Photo
          </button>
        </div>

        <div><label class="lbl">Full Name *</label><input type="text" name="full_name" id="esName" required class="inp"></div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
          <div><label class="lbl">Student No.</label><input type="text" name="student_number" id="esStuNum" class="inp" placeholder="2025-0001"></div>
          <div><label class="lbl">Year Level</label>
            <select name="year_level" id="esYear" class="inp">
              <option value="1">Year 1</option>
              <option value="2">Year 2</option>
              <option value="3">Year 3</option>
              <option value="4">Year 4</option>
            </select>
          </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
          <div><label class="lbl">Section</label><input type="text" name="section" id="esSection" class="inp" placeholder="A"></div>
          <div>
            <label class="lbl">Gender *</label>
            <select name="gender" id="esGender" required class="inp">
              <option value="Female">♀ Female</option>
              <option value="Male">♂ Male</option>
              <option value="Other">Other</option>
            </select>
          </div>
        </div>

        <div>
          <label class="lbl"><?=TERM_TEAM?> *</label>
          <select name="team_id" id="esTeam" required class="inp">
            <?php foreach($teams as $t):?>
            <option value="<?=$t['team_id']?>"><?=htmlspecialchars($t['team_name'])?></option>
            <?php endforeach;?>
          </select>
        </div>

        <!-- Replace photo -->
        <div>
          <label class="lbl">📸 Replace Photo <span style="font-weight:400;color:#94a3b8;">(leave blank to keep current)</span></label>
          <div onclick="document.getElementById('esStuPhotoIn').click()" style="border:2px dashed #e2e8f0;border-radius:12px;padding:16px;text-align:center;cursor:pointer;background:#f8fafc;transition:all .15s;" onmouseover="this.style.borderColor='#93c5fd'" onmouseout="this.style.borderColor='#e2e8f0'">
            <div style="font-size:13px;font-weight:600;color:#64748b;">Click to upload new photo</div>
            <div style="font-size:11px;color:#94a3b8;margin-top:2px;">JPG/PNG · max 4MB · portrait recommended</div>
            <input type="file" id="esStuPhotoIn" name="student_photo" accept="image/jpg,image/jpeg,image/png,image/webp" style="display:none;" onchange="prevImg(this,'esStuPhotoPreview')">
          </div>
          <img id="esStuPhotoPreview" src="#" style="display:none;width:56px;height:70px;object-fit:cover;object-position:top;border-radius:10px;border:2px solid #e2e8f0;margin:10px auto 0;display:none;">
        </div>

        <button type="submit" class="btn btn-p" style="width:100%;padding:13px;justify-content:center;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:15px;height:15px;"><polyline points="20 6 9 17 4 12"/></svg>
          Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

<?php if($editT):?>
<script>document.addEventListener('DOMContentLoaded',()=>{openEditTeam(<?=json_encode(['team_id'=>$editT['team_id'],'team_name'=>$editT['team_name'],'team_color'=>$editT['team_color'],'coach_name'=>$editT['coach_name']??''])?>);});</script>
<?php endif;?>

<script>
/* Search */
function fstu(q){
  document.querySelectorAll('#stuTbl tbody tr').forEach(r=>{
    r.style.display=(!q||r.dataset.n.includes(q.toLowerCase()))?'':'none';
  });
}

/* Image preview */
function prevImg(input,imgId){
  const img=document.getElementById(imgId);
  if(input.files&&input.files[0]){
    const r=new FileReader();
    r.onload=e=>{img.src=e.target.result;img.style.display='block';};
    r.readAsDataURL(input.files[0]);
  }
}

/* Edit team modal */
function openEditTeam(t){
  document.getElementById('etId').value=t.team_id;
  document.getElementById('etName').value=t.team_name;
  document.getElementById('etColor').value=t.team_color;
  document.getElementById('etCoach').value=t.coach_name||'';
  openM('mEditTeam');
}

/* ── Edit Student Modal ── */
function openEditStudent(data) {
  document.getElementById('esStuId').value    = data.student_id;
  document.getElementById('esName').value     = data.full_name;
  document.getElementById('esStuNum').value   = data.student_number || '';
  document.getElementById('esYear').value     = data.year_level;
  document.getElementById('esSection').value  = data.section || 'A';
  document.getElementById('esGender').value   = data.gender || 'Female';
  document.getElementById('esTeam').value     = data.team_id;
  document.getElementById('esDelPhoto').value = '';

  // Show current photo if exists
  const photoWrap = document.getElementById('esCurrentPhotoWrap');
  const photoImg  = document.getElementById('esCurrentPhoto');
  if(data.has_photo && data.photo_path) {
    photoImg.src = '<?=UPLOAD_URL?>' + data.photo_path;
    photoWrap.style.display = 'block';
  } else {
    photoWrap.style.display = 'none';
  }

  // Reset new photo preview
  const prev = document.getElementById('esStuPhotoPreview');
  prev.src = '#'; prev.style.display = 'none';
  document.getElementById('esStuPhotoIn').value = '';

  openM('mEditStu');
}

function deleteStudentPhoto() {
  Swal.fire({
    title: 'Remove Photo?',
    text: 'The student photo will be removed.',
    icon: 'question',
    showCancelButton: true,
    confirmButtonColor: '#ef4444',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Remove',
    cancelButtonText: 'Cancel',
  }).then((result) => {
    if (result.isConfirmed) {
      document.getElementById('esDelPhoto').value = '1';
      document.getElementById('esCurrentPhotoWrap').style.display = 'none';
    }
  });
}

function confirmDeleteTeam(tid, name) {
  Swal.fire({
    title: 'Delete College?',
    html: `<strong>${name}</strong> and all its students/data will be permanently deleted.`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#ef4444',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel',
  }).then((result) => {
    if (result.isConfirmed) {
      document.getElementById('delTeamForm_' + tid).submit();
    }
  });
}

function editCandNo(sid, currentNo, name) {
  if (typeof Swal !== 'undefined') {
    Swal.fire({
      title: '👑 Edit Candidate No.',
      html: '<p style="font-size:13px;color:#64748b;margin-bottom:8px;"><strong>' + name + '</strong><br>Enter new candidate number (0 to clear).</p>'
           + '<input id="swal-cand-input" type="number" min="0" max="999" value="' + (currentNo || '') + '" '
           + 'class="swal2-input" style="font-size:22px;font-weight:700;text-align:center;width:120px;">',
      showCancelButton: true,
      confirmButtonColor: '#9d174d',
      cancelButtonColor: '#64748b',
      confirmButtonText: 'Save',
      cancelButtonText: 'Cancel',
      focusConfirm: false,
      preConfirm: function() {
        var val = document.getElementById('swal-cand-input').value;
        var n = parseInt(val);
        if (val === '') return 0; // clear
        if (isNaN(n) || n < 0) { Swal.showValidationMessage('Enter a valid number (0 to clear)'); return false; }
        return n;
      }
    }).then(function(r) {
      if (r.isConfirmed && r.value !== undefined && r.value !== false) {
        document.getElementById('candNo_' + sid).value = r.value;
        document.getElementById('candForm_' + sid).submit();
      }
    });
  } else {
    var v = prompt('New candidate number for ' + name + ' (current: ' + currentNo + ', 0 to clear):', currentNo);
    if (v !== null) {
      document.getElementById('candNo_' + sid).value = parseInt(v) || 0;
      document.getElementById('candForm_' + sid).submit();
    }
  }
}

function confirmDeleteStudent(sid, name) {
  Swal.fire({
    title: 'Remove Participant?',
    html: `<strong>${name}</strong> will be removed from the system.`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#ef4444',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Yes, remove',
    cancelButtonText: 'Cancel',
  }).then((result) => {
    if (result.isConfirmed) {
      document.getElementById('delStuForm_' + sid).submit();
    }
  });
}
</script>
<?php require_once '../includes/footer.php';?>
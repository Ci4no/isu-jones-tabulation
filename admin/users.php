<?php
require_once '../includes/auth.php'; startSession(); requireRole(['superadmin']);

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';
    if ($a === 'add_user') {
        $u=trim($_POST['username']??''); $p=$_POST['password']??''; $n=trim($_POST['full_name']??'');
        if ($u && $p && $n) {
            try {
                db()->ins("INSERT INTO users(username,password,full_name,role,email) VALUES(?,?,?,?,?)",
                    [$u, password_hash($p, PASSWORD_DEFAULT), $n, trim($_POST['role']??'moderator'), trim($_POST['email']??'')?:null]);
                header('Location: users.php?ok=1'); exit;
            } catch (Exception $e) { $err = 'Username already exists.'; }
        } else $err = 'Fill all required fields.';
    }
    if ($a === 'delete_user') {
        $uid = (int)$_POST['user_id'];
        if ($uid !== me()['id']) { db()->run("DELETE FROM users WHERE user_id=?", [$uid]); header('Location: users.php?ok=2'); exit; }
        else $err = 'Cannot delete your own account.';
    }
    if ($a === 'change_role') {
        $allowed = ['superadmin','moderator','pageant_judge'];
        $newRole = trim($_POST['role'] ?? 'moderator');
        if (in_array($newRole, $allowed)) {
            db()->run("UPDATE users SET role=? WHERE user_id=?", [$newRole, (int)$_POST['user_id']]);
        }
        header('Location: users.php?ok=3'); exit;
    }
    if ($a === 'reset_pw') {
        $np = trim($_POST['new_password'] ?? '');
        if ($np) { db()->run("UPDATE users SET password=? WHERE user_id=?", [password_hash($np, PASSWORD_DEFAULT), (int)$_POST['user_id']]); header('Location: users.php?ok=3'); exit; }
    }
    if ($a === 'save_assignments') {
        $jid = (int)$_POST['judge_id'];
        db()->run("DELETE FROM judge_events WHERE judge_id=?", [$jid]);
        $eids = $_POST['event_ids'] ?? [];
        foreach ($eids as $eid) {
            try { db()->ins("INSERT INTO judge_events(judge_id,event_id) VALUES(?,?)", [$jid, (int)$eid]); } catch(Exception $e) {}
        }
        header('Location: users.php?ok=4&assigned=1'); exit;
    }
}

$users  = db()->all("SELECT * FROM users ORDER BY role ASC, full_name ASC");
$events = db()->all("SELECT * FROM events WHERE category != 'Pageant' ORDER BY category ASC, event_date ASC");
$msgs   = [1=>'User added!', 2=>'Deleted.', 3=>'Updated!', 4=>'Event assignments saved!'];

$modAssignments = [];
foreach ($users as $u) {
    if ($u['role'] === 'moderator') {
        $rows = db()->all("SELECT event_id FROM judge_events WHERE judge_id=?", [$u['user_id']]);
        $modAssignments[$u['user_id']] = array_column($rows, 'event_id');
    }
}

require_once '../includes/header.php';
?>

<div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;">
  <div>
    <h1 class="fd" style="font-size:30px;letter-spacing:2px;color:#0f172a;line-height:1;">USERS & ASSIGNMENTS</h1>
    <p style="color:#64748b;font-size:13px;margin-top:4px;">Manage accounts · assign moderators to events · manage pageant judges</p>
  </div>
  <button onclick="openM('mAddUsr')" class="btn btn-p btn-sm">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" x2="12" y1="5" y2="19"/><line x1="5" x2="19" y1="12" y2="12"/></svg>
    Add User
  </button>
</div>

<?php if(isset($_GET['ok'])):?>
<div id="usrSuccessToast" style="display:none;"></div>
<script>
document.addEventListener('DOMContentLoaded', function(){
  var msgs = {
    1: 'User added successfully!',
    2: 'User deleted.',
    3: 'User updated successfully!',
    4: 'Event assignments saved!'
  };
  var icons = {1:'success',2:'warning',3:'success',4:'success'};
  var ok = <?=(int)$_GET['ok']?>;
  if (typeof Swal !== 'undefined' && msgs[ok]) {
    Swal.fire({
      title: ok === 2 ? 'Deleted!' : (ok === 4 ? 'Saved!' : 'Success!'),
      text: msgs[ok],
      icon: icons[ok] || 'success',
      confirmButtonColor: '#16a34a',
      confirmButtonText: 'OK',
      timer: ok === 2 ? 2500 : 3000,
      timerProgressBar: true,
      toast: false,
      position: 'center',
    });
  }
});
</script>
<?php endif;?>
<?php if($err):?><div style="margin-bottom:16px;padding:13px 16px;border-radius:12px;background:#fef2f2;border:1.5px solid #fca5a5;color:#b91c1c;font-weight:600;font-size:14px;"><?=htmlspecialchars($err)?></div><?php endif;?>

<!-- STATS CARDS -->
<?php
$rc=['superadmin'=>0,'moderator'=>0,'pageant_judge'=>0];
foreach($users as $u) $rc[$u['role']] = ($rc[$u['role']]??0)+1;
?>
<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:24px;max-width:560px;">
  <div class="c" style="padding:18px;border-left:3px solid #16a34a;">
    <div style="font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.7px;">Super Admins</div>
    <div style="font-size:28px;font-weight:900;color:#0f172a;line-height:1.2;"><?=$rc['superadmin']?></div>
  </div>
  <div class="c" style="padding:18px;border-left:3px solid #2563eb;">
    <div style="font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.7px;">Moderators</div>
    <div style="font-size:28px;font-weight:900;color:#0f172a;line-height:1.2;"><?=$rc['moderator']?></div>
  </div>
  <div class="c" style="padding:18px;border-left:3px solid #be185d;">
    <div style="font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.7px;">Pageant Judges</div>
    <div style="font-size:28px;font-weight:900;color:#0f172a;line-height:1.2;"><?=$rc['pageant_judge']?></div>
  </div>
</div>

<!-- ══ MODERATOR ASSIGNMENTS ══ -->
<?php $moderators = array_filter($users, function($u){return $u['role'] === 'moderator';}); ?>
<?php if($moderators): ?>
<div class="c" style="overflow:hidden;margin-bottom:24px;">
  <div style="padding:18px 20px;border-bottom:1px solid #f1f5f9;background:#f8fafc;">
    <h2 style="font-size:15px;font-weight:700;color:#0f172a;">
      🏅 Moderator Event Assignments
    </h2>
    <p style="font-size:12.5px;color:#64748b;margin-top:4px;">Assign which events each moderator can score. They only see their assigned events in Score Entry.</p>
  </div>
  <?php foreach($moderators as $mod): $assignedIds = $modAssignments[$mod['user_id']] ?? []; ?>
  <div style="padding:20px;border-bottom:1px solid #f1f5f9;">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;">
      <div style="width:38px;height:38px;border-radius:50%;background:#dbeafe;color:#1d4ed8;font-size:14px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?=strtoupper(substr($mod['full_name'],0,1))?></div>
      <div>
        <div style="font-weight:700;font-size:15px;color:#0f172a;"><?=htmlspecialchars($mod['full_name'])?></div>
        <div style="font-size:12px;color:#94a3b8;">@<?=htmlspecialchars($mod['username'])?> · <?=count($assignedIds)?> events assigned</div>
      </div>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="save_assignments">
      <input type="hidden" name="judge_id" value="<?=$mod['user_id']?>">
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;margin-bottom:12px;">
        <?php
        $catColors=['Sports'=>'#dbeafe','Socio-Cultural'=>'#d1fae5','Pageant'=>'#fce7f3'];
        $catText  =['Sports'=>'#1d4ed8','Socio-Cultural'=>'#065f46','Pageant'=>'#9d174d'];
        $catIco   =['Sports'=>'🏃','Socio-Cultural'=>'🎨','Pageant'=>'👑'];
        foreach($events as $ev): $checked = in_array($ev['event_id'], $assignedIds);
        ?>
        <label style="display:flex;align-items:center;gap:10px;padding:10px 12px;border:1.5px solid <?=$checked?'#16a34a':'#e2e8f0'?>;border-radius:10px;cursor:pointer;background:<?=$checked?'#f0fdf4':'#fff'?>;transition:all .12s;" onmouseover="if(!this.style.borderColor.includes('a34a'))this.style.borderColor='#86efac'" onmouseout="if(!this.querySelector('input').checked)this.style.borderColor='#e2e8f0'">
          <input type="checkbox" name="event_ids[]" value="<?=$ev['event_id']?>" <?=$checked?'checked':''?> style="width:16px;height:16px;accent-color:#16a34a;" onchange="this.closest('label').style.background=this.checked?'#f0fdf4':'#fff';this.closest('label').style.borderColor=this.checked?'#16a34a':'#e2e8f0'">
          <div>
            <div style="font-weight:600;font-size:13px;color:#0f172a;"><?=htmlspecialchars($ev['event_name'])?></div>
            <div style="margin-top:2px;display:flex;gap:5px;align-items:center;">
              <span style="display:inline-block;padding:1px 7px;border-radius:4px;font-size:10px;font-weight:600;background:<?=$catColors[$ev['category']]??'#f1f5f9'?>;color:<?=$catText[$ev['category']]??'#475569'?>;"> <?=$catIco[$ev['category']]??''?> <?=$ev['category']?></span>
              <span style="font-size:11px;color:#94a3b8;"><?=$ev['event_date']?></span>
            </div>
          </div>
        </label>
        <?php endforeach;?>
      </div>
      <button type="submit" class="btn btn-b btn-sm">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        Save Assignments for <?=htmlspecialchars(explode(' ',$mod['full_name'])[0])?>
      </button>
    </form>
  </div>
  <?php endforeach;?>
</div>
<?php endif;?>

<!-- ══ PAGEANT JUDGES ══ -->
<?php
$pageantJudges = array_values(array_filter($users, function($u){return $u['role'] === 'pageant_judge';}));
$pageantEvents = db()->all("SELECT * FROM events WHERE category='Pageant' ORDER BY event_date ASC, event_name ASC");
$pageantAssignments = [];
if($pageantJudges) {
    foreach($pageantJudges as $pj) {
        $rows = db()->all("SELECT event_id FROM judge_events WHERE judge_id=?", [$pj['user_id']]);
        $pageantAssignments[$pj['user_id']] = array_column($rows, 'event_id');
    }
}
?>
<?php if($pageantJudges): ?>
<div class="c" style="overflow:hidden;margin-bottom:24px;">
  <div style="padding:18px 20px;border-bottom:1px solid #f1f5f9;background:#fdf2f8;">
    <h2 style="font-size:15px;font-weight:700;color:#9d174d;">👑 Pageant Judge Assignments</h2>
    <p style="font-size:12.5px;color:#be185d;margin-top:4px;">
      Assign each pageant judge to specific pageant events. Auto-promote to Finals happens when <strong>all assigned judges</strong> have scored all contestants.
    </p>
  </div>
  <?php if(!$pageantEvents): ?>
  <div style="padding:20px;color:#94a3b8;font-size:13px;">No Pageant events yet. Create one first in Events.</div>
  <?php else: ?>
  <?php foreach($pageantJudges as $pj): $pAssigned = $pageantAssignments[$pj['user_id']] ?? []; ?>
  <div style="padding:20px;border-bottom:1px solid #f1f5f9;">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;">
      <div style="width:38px;height:38px;border-radius:50%;background:#fce7f3;color:#be185d;font-size:15px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?=strtoupper(substr($pj['full_name'],0,1))?></div>
      <div>
        <div style="font-weight:700;font-size:15px;color:#0f172a;"><?=htmlspecialchars($pj['full_name'])?></div>
        <div style="font-size:12px;color:#94a3b8;">@<?=htmlspecialchars($pj['username'])?> · <?=count($pAssigned)?> pageant event<?=count($pAssigned)!=1?'s':''?> assigned</div>
      </div>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="save_assignments">
      <input type="hidden" name="judge_id" value="<?=$pj['user_id']?>">
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px;margin-bottom:12px;">
        <?php foreach($pageantEvents as $pev):
          $pChecked = in_array($pev['event_id'], $pAssigned);
          $pEvJudgeCount = db()->one("SELECT COUNT(*) AS cnt FROM judge_events je JOIN users u ON je.judge_id=u.user_id WHERE je.event_id=? AND u.role='pageant_judge'", [$pev['event_id']]);
        ?>
        <label style="display:flex;align-items:center;gap:10px;padding:10px 12px;border:1.5px solid <?=$pChecked?'#be185d':'#f9a8d4'?>;border-radius:10px;cursor:pointer;background:<?=$pChecked?'#fdf2f8':'#fff'?>;transition:all .12s;">
          <input type="checkbox" name="event_ids[]" value="<?=$pev['event_id']?>" <?=$pChecked?'checked':''?> style="width:16px;height:16px;accent-color:#be185d;" onchange="this.closest('label').style.background=this.checked?'#fdf2f8':'#fff';this.closest('label').style.borderColor=this.checked?'#be185d':'#f9a8d4'">
          <div>
            <div style="font-weight:600;font-size:13px;color:#0f172a;"><?=htmlspecialchars($pev['event_name'])?></div>
            <div style="font-size:11px;color:#be185d;margin-top:2px;">
              👑 Pageant &nbsp;·&nbsp; <?=($pEvJudgeCount['cnt']??0)?> judge<?=($pEvJudgeCount['cnt']??0)!=1?'s':''?> assigned
            </div>
          </div>
        </label>
        <?php endforeach; ?>
      </div>
      <button type="submit" class="btn btn-b btn-sm">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        Save for <?=htmlspecialchars(explode(' ',$pj['full_name'])[0])?>
      </button>
    </form>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php endif;?>

<!-- ALL USERS TABLE -->
<div class="c" style="overflow:hidden;">
  <div style="padding:18px 20px;border-bottom:1px solid #f1f5f9;">
    <h2 style="font-size:15px;font-weight:700;color:#0f172a;">All Users</h2>
  </div>
  <div style="overflow-x:auto;">
    <table class="tbl">
      <thead><tr>
        <th>User</th>
        <th>Username</th>
        <th style="text-align:center;">Role</th>
        <th>Email</th>
        <th>Assigned Events</th>
        <th style="text-align:center;">Actions</th>
      </tr></thead>
      <tbody>
        <?php foreach($users as $u):
          $assignedEvts = [];
          if ($u['role'] === 'moderator') {
            $ae = db()->all("SELECT e.event_name FROM judge_events je JOIN events e ON je.event_id=e.event_id WHERE je.judge_id=?", [$u['user_id']]);
            $assignedEvts = array_column($ae, 'event_name');
          }
          $roleColor = match($u['role']) {
            'superadmin'    => ['bg'=>'#dcfce7','text'=>'#15803d'],
            'moderator'     => ['bg'=>'#dbeafe','text'=>'#1d4ed8'],
            'pageant_judge' => ['bg'=>'#fce7f3','text'=>'#be185d'],
            default         => ['bg'=>'#f1f5f9','text'=>'#475569'],
          };
        ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:10px;">
              <div style="width:36px;height:36px;border-radius:50%;background:<?=$roleColor['bg']?>;color:<?=$roleColor['text']?>;font-size:14px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?=strtoupper(substr($u['full_name'],0,1))?></div>
              <div>
                <div style="font-weight:600;font-size:14px;color:#0f172a;"><?=htmlspecialchars($u['full_name'])?></div>
                <?php if($u['user_id']==me()['id']):?><span class="tag tg" style="font-size:10px;">You</span><?php endif;?>
              </div>
            </div>
          </td>
          <td style="font-size:13px;color:#64748b;font-family:monospace;">@<?=htmlspecialchars($u['username'])?></td>
          <td style="text-align:center;">
            <form method="POST" style="display:inline;">
              <input type="hidden" name="action" value="change_role">
              <input type="hidden" name="user_id" value="<?=$u['user_id']?>">
              <select name="role" onchange="this.form.submit()" class="inp" style="width:auto;padding:5px 28px 5px 10px;font-size:12.5px;">
                <option value="superadmin"    <?=$u['role']==='superadmin'   ?'selected':''?>>👑 Super Admin</option>
                <option value="moderator"     <?=$u['role']==='moderator'    ?'selected':''?>>🏅 Moderator</option>
                <option value="pageant_judge" <?=$u['role']==='pageant_judge'?'selected':''?>>✨ Pageant Judge</option>
              </select>
            </form>
          </td>
          <td style="font-size:13px;color:#64748b;"><?=$u['email']?htmlspecialchars($u['email']):'-'?></td>
          <td>
            <?php if($u['role']==='moderator'): ?>
              <?php if($assignedEvts): ?>
              <div style="display:flex;flex-wrap:wrap;gap:4px;">
                <?php foreach($assignedEvts as $en):?>
                <span class="tag tb" style="font-size:11px;"><?=htmlspecialchars($en)?></span>
                <?php endforeach;?>
              </div>
              <?php else: ?>
              <span style="color:#fbbf24;font-size:13px;font-weight:500;">⚠ No events assigned</span>
              <?php endif;?>
            <?php elseif($u['role']==='pageant_judge'): ?>
              <span style="font-size:12px;color:#be185d;font-weight:600;">👑 Pageant scoring only</span>
            <?php else: ?>
              <span style="color:#94a3b8;font-size:13px;">All events (Super Admin)</span>
            <?php endif;?>
          </td>
          <td style="text-align:center;">
            <div style="display:flex;gap:6px;justify-content:center;">
              <button onclick="openResetModal(<?=$u['user_id']?>,'<?=htmlspecialchars($u['full_name'])?>')" class="btn btn-g btn-xs" title="Reset password">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              </button>
              <?php if($u['user_id']!=me()['id']):?>
              <button class="btn btn-d btn-xs" onclick="confirmDelete(<?=$u['user_id']?>,'<?=htmlspecialchars($u['full_name'],ENT_QUOTES)?>')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
              </button>
              <form id="delForm_<?=$u['user_id']?>" method="POST" style="display:none;">
                <input type="hidden" name="action" value="delete_user">
                <input type="hidden" name="user_id" value="<?=$u['user_id']?>">
              </form>
              <?php endif;?>
            </div>
          </td>
        </tr>
        <?php endforeach;?>
      </tbody>
    </table>
  </div>
</div>

<!-- ADD USER MODAL -->
<div class="mdl" id="mAddUsr">
  <div class="mbox" style="max-width:440px;">
    <div class="mhead"><span class="mtitle">Add User</span><button class="mclose" onclick="closeM('mAddUsr')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg></button></div>
    <form method="POST">
      <div class="mbody" style="display:flex;flex-direction:column;gap:14px;">
        <input type="hidden" name="action" value="add_user">
        <div><label class="lbl">Full Name *</label><input type="text" name="full_name" required class="inp" placeholder="Ms. Ana Santos"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div><label class="lbl">Username *</label><input type="text" name="username" required class="inp" placeholder="moderator1"></div>
          <div><label class="lbl">Password *</label><input type="password" name="password" required minlength="6" class="inp"></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div>
            <label class="lbl">Role</label>
            <select name="role" class="inp" id="addRoleSelect" onchange="updateRoleHint(this.value)">
              <option value="moderator">🏅 Moderator</option>
              <option value="pageant_judge">✨ Pageant Judge</option>
              <option value="superadmin">👑 Super Admin</option>
            </select>
          </div>
          <div><label class="lbl">Email</label><input type="email" name="email" class="inp" placeholder="mod@school.edu"></div>
        </div>
        <div id="roleHint" style="background:#eff6ff;border:1.5px solid #bfdbfe;border-radius:10px;padding:12px;font-size:13px;color:#1d4ed8;">
          <strong>Moderator:</strong> Assigned to specific events. Can access Score Entry for their assigned events only.
        </div>
        <button type="submit" class="btn btn-p" style="width:100%;padding:12px;justify-content:center;">Create User</button>
      </div>
    </form>
  </div>
</div>

<!-- RESET PASSWORD MODAL -->
<div class="mdl" id="mReset">
  <div class="mbox" style="max-width:380px;">
    <div class="mhead"><span class="mtitle">Reset Password</span><button class="mclose" onclick="closeM('mReset')"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg></button></div>
    <form method="POST">
      <div class="mbody" style="display:flex;flex-direction:column;gap:14px;">
        <input type="hidden" name="action" value="reset_pw">
        <input type="hidden" name="user_id" id="rUID">
        <p style="font-size:14px;color:#374151;">Resetting for: <strong id="rName" style="color:#0f172a;"></strong></p>
        <div><label class="lbl">New Password</label><input type="password" name="new_password" required minlength="6" class="inp"></div>
        <button type="submit" class="btn" style="background:#d97706;color:#fff;width:100%;padding:12px;justify-content:center;">Reset Password</button>
      </div>
    </form>
  </div>
</div>

<script>
function openResetModal(id, n) {
  document.getElementById('rUID').value = id;
  document.getElementById('rName').textContent = n;
  openM('mReset');
}

function confirmDelete(uid, name) {
  Swal.fire({
    title: 'Delete User?',
    html: `Are you sure you want to delete <strong>${name}</strong>? This cannot be undone.`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#ef4444',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel',
    borderRadius: '14px',
  }).then((result) => {
    if (result.isConfirmed) {
      document.getElementById('delForm_' + uid).submit();
    }
  });
}

const roleHints = {
  'moderator':     { bg:'#eff6ff', border:'#bfdbfe', color:'#1d4ed8', text:'<strong>Moderator:</strong> Assigned to specific events (Sports, Socio-Cultural). Can access Score Entry page for their assigned events only.' },
  'pageant_judge': { bg:'#fdf2f8', border:'#f9a8d4', color:'#9d174d', text:'<strong>Pageant Judge:</strong> Can ONLY access the Pageant scoring page. Scores contestants per criteria. No sports event assignment needed.' },
  'superadmin':    { bg:'#f0fdf4', border:'#86efac', color:'#15803d', text:'<strong>Super Admin:</strong> Full access to everything — all events, all scores, user management.' },
};
function updateRoleHint(role) {
  const h = roleHints[role] || roleHints['moderator'];
  const el = document.getElementById('roleHint');
  el.style.background = h.bg;
  el.style.borderColor = h.border;
  el.style.color = h.color;
  el.innerHTML = h.text;
}
</script>
<?php require_once '../includes/footer.php';?>

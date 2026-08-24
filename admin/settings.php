<?php
require_once '../includes/auth.php';
startSession();
requireRole(['superadmin']);

// ── Save settings ──
$saved  = false;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_settings') {
    $fields = [
        'system_mode','event_mode','site_name','school_name','school_short',
        'site_year','event_title','event_subtitle',
        'term_team','term_teams','term_coach','term_contestant',
        'sports_ranking_mode','socio_ranking_mode',
    ];
    foreach ($fields as $key) {
        $val = trim($_POST[$key] ?? '');
        $ex  = db()->one("SELECT setting_key FROM system_settings WHERE setting_key=?", [$key]);
        if ($ex) {
            db()->run("UPDATE system_settings SET setting_value=? WHERE setting_key=?", [$val, $key]);
        } else {
            db()->ins("INSERT INTO system_settings(setting_key,setting_value) VALUES(?,?)", [$key,$val]);
        }
    }
    $saved = true;
    // Redirect so constants reload fresh
    header('Location: settings.php?saved=1'); exit;
}

// ── Load current settings ──
$rows = db()->all("SELECT setting_key, setting_value FROM system_settings");
$s    = array_column($rows, 'setting_value', 'setting_key');

// Defaults if not yet in DB
$mode       = $s['system_mode']    ?? 'intrams';
$sportsRankMode = $s['sports_ranking_mode'] ?? (in_array($mode, ['intrams','sports_pageant']) ? 'medal' : 'points');
$socioRankMode  = $s['socio_ranking_mode']  ?? 'points';
$siteName   = $s['site_name']      ?? SITE_NAME;
$schoolName = $s['school_name']    ?? SCHOOL_NAME;
$schoolShort= $s['school_short']   ?? SCHOOL_SHORT;
$siteYear   = $s['site_year']      ?? SITE_YEAR;
$evTitle    = $s['event_title']    ?? EVENT_TITLE;
$evSub      = $s['event_subtitle'] ?? EVENT_SUBTITLE;
$tTeam      = $s['term_team']      ?? TERM_TEAM;
$tTeams     = $s['term_teams']     ?? TERM_TEAMS;
$tCoach     = $s['term_coach']     ?? TERM_COACH;
$tCont      = $s['term_contestant']?? TERM_CONTESTANT;

require_once '../includes/header.php';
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
  --pink:     #be185d;
  --pink-lt:  #fdf2f8;
  --pink-bd:  #f9a8d4;
  --gold:     #f59e0b;
  --r:        14px;
  --r-sm:     10px;
  --shadow:   0 4px 24px rgba(0,0,0,.07);
}

.pg-wrap { max-width: 820px; margin: 0 auto; padding: 0 16px 60px; }

/* Page header */
.pg-head { margin-bottom: 32px; animation: fadeUp .4s ease both; }
.pg-head-eyebrow {
  display: inline-flex; align-items: center; gap: 7px;
  font-size: 11px; font-weight: 800; letter-spacing: 2px;
  text-transform: uppercase; color: var(--ink-4);
  margin-bottom: 8px;
}
.pg-title {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 40px; font-weight: 900; letter-spacing: 2px;
  color: var(--ink); line-height: 1; text-transform: uppercase;
}
.pg-title span { color: var(--green); }
.pg-sub { font-size: 13.5px; color: var(--ink-4); margin-top: 6px; }

/* Mode selector cards */
.mode-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 28px; }
.mode-card {
  border: 2.5px solid var(--border-2);
  border-radius: 16px;
  padding: 20px;
  cursor: pointer;
  transition: all .2s cubic-bezier(.16,1,.3,1);
  background: var(--surface);
  position: relative;
  overflow: hidden;
  user-select: none;
}
.mode-card::before {
  content: '';
  position: absolute; inset: 0;
  opacity: 0;
  transition: opacity .2s;
}
.mode-card.intrams::before        { background: radial-gradient(circle at top left, #bbf7d030, transparent 70%); }
.mode-card.socio_pageant::before  { background: radial-gradient(circle at top left, #a7f3d030, transparent 70%); }
.mode-card.sports_pageant::before { background: radial-gradient(circle at top left, #bfdbfe30, transparent 70%); }
.mode-card.pageant::before        { background: radial-gradient(circle at top left, #f9a8d430, transparent 70%); }
.mode-card:hover { transform: translateY(-2px); box-shadow: 0 8px 28px rgba(0,0,0,.1); }
.mode-card.intrams:hover,        .mode-card.intrams.selected        { border-color: var(--green); }
.mode-card.socio_pageant:hover,  .mode-card.socio_pageant.selected  { border-color: #059669; }
.mode-card.sports_pageant:hover, .mode-card.sports_pageant.selected { border-color: #2563eb; }
.mode-card.pageant:hover,        .mode-card.pageant.selected        { border-color: var(--pink); }
.mode-card.selected::before { opacity: 1; }

.mode-radio { display: none; }
.mode-icon {
  width: 52px; height: 52px; border-radius: 14px;
  display: flex; align-items: center; justify-content: center;
  font-size: 26px; margin-bottom: 14px;
}
.mode-card.intrams        .mode-icon { background: #f0fdf4; }
.mode-card.socio_pageant  .mode-icon { background: #ecfdf5; }
.mode-card.sports_pageant .mode-icon { background: #eff6ff; }
.mode-card.pageant        .mode-icon { background: #fdf2f8; }
.mode-name {
  font-family: 'Barlow Condensed', sans-serif;
  font-weight: 900; font-size: 18px; color: var(--ink);
  text-transform: uppercase; letter-spacing: .5px;
  margin-bottom: 4px;
}
.mode-desc { font-size: 12px; color: var(--ink-4); line-height: 1.5; }
.mode-tag {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 3px 10px; border-radius: 999px;
  font-size: 10px; font-weight: 800; letter-spacing: .5px;
  text-transform: uppercase; margin-top: 10px;
}
.mode-card.intrams        .mode-tag { background: #f0fdf4; color: var(--green); }
.mode-card.socio_pageant  .mode-tag { background: #ecfdf5; color: #059669; }
.mode-card.sports_pageant .mode-tag { background: #eff6ff; color: #2563eb; }
.mode-card.pageant        .mode-tag { background: #fdf2f8; color: var(--pink); }

/* Selected check */
.mode-check {
  position: absolute; top: 14px; right: 14px;
  width: 24px; height: 24px; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 12px; opacity: 0; transition: opacity .2s;
}
.mode-card.intrams        .mode-check { background: var(--green); color: #fff; }
.mode-card.socio_pageant  .mode-check { background: #059669;      color: #fff; }
.mode-card.sports_pageant .mode-check { background: #2563eb;      color: #fff; }
.mode-card.pageant        .mode-check { background: var(--pink);   color: #fff; }
.mode-card.selected .mode-check { opacity: 1; }

/* Sections */
.sect {
  background: var(--surface);
  border: 1.5px solid var(--border);
  border-radius: var(--r);
  margin-bottom: 20px;
  box-shadow: var(--shadow);
  animation: fadeUp .4s ease both;
  overflow: hidden;
}
.sect-head {
  padding: 16px 20px;
  border-bottom: 1.5px solid var(--border);
  display: flex; align-items: center; gap: 10px;
  background: var(--sf2);
}
.sect-icon {
  width: 32px; height: 32px; border-radius: 9px;
  display: flex; align-items: center; justify-content: center; font-size: 15px;
}
.sect-title {
  font-family: 'Barlow Condensed', sans-serif;
  font-weight: 800; font-size: 15px; color: var(--ink);
  text-transform: uppercase; letter-spacing: .5px;
}
.sect-sub { font-size: 11.5px; color: var(--ink-4); }
.sect-body { padding: 20px; display: flex; flex-direction: column; gap: 16px; }

/* Form fields */
.field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.field { display: flex; flex-direction: column; gap: 5px; }
.field label {
  font-size: 11px; font-weight: 800; color: var(--ink-3);
  text-transform: uppercase; letter-spacing: .5px;
}
.field input, .field select {
  padding: 10px 13px; border: 1.5px solid var(--border-2);
  border-radius: 9px; font-size: 14px; color: var(--ink);
  background: var(--surface); font-family: 'Barlow', sans-serif;
  transition: border-color .13s, box-shadow .13s;
  width: 100%; box-sizing: border-box;
}
.field input:focus, .field select:focus {
  outline: none; border-color: var(--green);
  box-shadow: 0 0 0 3px rgba(22,163,74,.1);
}
.field-hint { font-size: 11px; color: var(--ink-4); }

/* Terminology preset pills */
.preset-group { display: flex; flex-wrap: wrap; gap: 7px; margin-top: 4px; }
.preset-pill {
  padding: 5px 12px; border-radius: 999px; font-size: 11.5px;
  font-weight: 700; cursor: pointer; border: 1.5px solid var(--border-2);
  background: var(--sf2); color: var(--ink-3); transition: all .13s;
}
.preset-pill:hover { border-color: var(--ink-3); color: var(--ink); }
.preset-pill.active { border-color: var(--green); background: var(--green-lt); color: var(--green); }

/* Save bar */
.save-bar {
  position: sticky; bottom: 0; left: 0; right: 0;
  padding: 14px 20px;
  background: rgba(255,255,255,.9);
  backdrop-filter: blur(12px);
  border-top: 1.5px solid var(--border);
  display: flex; align-items: center; justify-content: space-between;
  gap: 12px; z-index: 100;
  animation: slideUp .3s ease both;
}
.save-btn {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 12px 28px; border-radius: 12px;
  background: var(--green); color: #fff;
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 16px; font-weight: 800; letter-spacing: .5px;
  border: none; cursor: pointer;
  box-shadow: 0 4px 14px rgba(22,163,74,.3);
  transition: all .15s ease;
}
.save-btn:hover { background: #15803d; transform: translateY(-1px); box-shadow: 0 6px 20px rgba(22,163,74,.4); }
.save-note { font-size: 12px; color: var(--ink-4); }

/* Toast */
.toast-success {
  display: flex; align-items: center; gap: 10px;
  padding: 12px 18px; border-radius: 12px;
  background: var(--green-lt); border: 1.5px solid var(--green-bd);
  color: #15803d; font-size: 13.5px; font-weight: 600;
  margin-bottom: 20px; animation: fadeDown .3s ease both;
}

/* Live preview */
.preview-box {
  padding: 16px 18px; border-radius: 12px;
  background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
  color: #fff; position: relative; overflow: hidden;
}
.preview-box::before {
  content: 'PREVIEW'; position: absolute; top: 10px; right: 12px;
  font-size: 9px; font-weight: 800; letter-spacing: 2px;
  color: rgba(255,255,255,.25);
}
.preview-logo {
  width: 32px; height: 32px; border-radius: 8px;
  background: var(--green); display: inline-flex;
  align-items: center; justify-content: center;
  font-size: 14px; font-weight: 900; margin-bottom: 8px;
}
.preview-name { font-size: 11px; color: rgba(255,255,255,.5); font-weight: 600; }
.preview-title {
  font-family: 'Barlow Condensed', sans-serif;
  font-size: 28px; font-weight: 900; letter-spacing: 2px;
  color: #fff; line-height: 1; margin: 6px 0 4px;
}
.preview-sub { font-size: 11px; color: #86efac; font-weight: 600; }

@keyframes fadeUp   { from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none} }
@keyframes fadeDown { from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:none} }
@keyframes slideUp  { from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none} }

@media(max-width:600px){
  .mode-grid  { grid-template-columns: 1fr; }
  .field-row  { grid-template-columns: 1fr; }
  .pg-title   { font-size: 32px; }
}
</style>

<div class="pg-wrap">

  <!-- Page header -->
  <div class="pg-head">
    <div class="pg-head-eyebrow">
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>
      Admin Panel
    </div>
    <h1 class="pg-title">System <span>Settings</span></h1>
    <p class="pg-sub">Configure the system mode, event details, and terminology — no code editing needed.</p>
  </div>

  <?php if(isset($_GET['saved'])): ?>
  <div class="toast-success">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
    Settings saved! System reloaded with new configuration.
  </div>
  <?php endif; ?>

  <form method="POST" id="settingsForm">
    <input type="hidden" name="action" value="save_settings">

    <!-- ── MODE SELECTOR ── -->
    <div class="sect" style="animation-delay:.05s">
      <div class="sect-head">
        <div class="sect-icon" style="background:#f0fdf4;">⚡</div>
        <div>
          <div class="sect-title">System Mode</div>
          <div class="sect-sub">Choose how the system behaves</div>
        </div>
      </div>
      <div class="sect-body">
        <div class="mode-grid">

          <!-- Full Intrams: Sports + Socio + Pageant -->
          <label class="mode-card intrams <?=$mode==='intrams'?'selected':''?>" id="cardIntrams" onclick="selectMode('intrams')">
            <input type="radio" name="system_mode" value="intrams" class="mode-radio" <?=$mode==='intrams'?'checked':''?>>
            <div class="mode-check">✓</div>
            <div class="mode-icon">🏆</div>
            <div class="mode-name">Full Intrams</div>
            <div class="mode-desc">Sports + Socio-Cultural + Pageant. Standard full intramurals setup.</div>
            <div class="mode-tag">
              <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
              Sports + Socio + Pageant
            </div>
          </label>

          <!-- Socio + Pageant -->
          <label class="mode-card socio_pageant <?=$mode==='socio_pageant'?'selected':''?>" id="cardSocio_pageant" onclick="selectMode('socio_pageant')">
            <input type="radio" name="system_mode" value="socio_pageant" class="mode-radio" <?=$mode==='socio_pageant'?'checked':''?>>
            <div class="mode-check">✓</div>
            <div class="mode-icon">🎨</div>
            <div class="mode-name">Socio & Pageant</div>
            <div class="mode-desc">Socio-Cultural events + Pageant only. No Sports standings or tabs.</div>
            <div class="mode-tag">
              <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
              Socio-Cultural + Pageant
            </div>
          </label>

          <!-- Sports + Pageant -->
          <label class="mode-card sports_pageant <?=$mode==='sports_pageant'?'selected':''?>" id="cardSports_pageant" onclick="selectMode('sports_pageant')">
            <input type="radio" name="system_mode" value="sports_pageant" class="mode-radio" <?=$mode==='sports_pageant'?'checked':''?>>
            <div class="mode-check">✓</div>
            <div class="mode-icon">🏃</div>
            <div class="mode-name">Sports & Pageant</div>
            <div class="mode-desc">Sports events + Pageant only. No Socio-Cultural standings or tabs.</div>
            <div class="mode-tag">
              <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
              Sports + Pageant
            </div>
          </label>

          <!-- Pageant-only -->
          <label class="mode-card pageant <?=$mode==='pageant'?'selected':''?>" id="cardPageant" onclick="selectMode('pageant')">
            <input type="radio" name="system_mode" value="pageant" class="mode-radio" <?=$mode==='pageant'?'checked':''?>>
            <div class="mode-check">✓</div>
            <div class="mode-icon">👑</div>
            <div class="mode-name">Pageant Only</div>
            <div class="mode-desc">Stripped-down — just pageant scoring & results. For LGU / barangay events.</div>
            <div class="mode-tag">
              <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
              Pageant Scoring Only
            </div>
          </label>

        </div>

        <!-- Live preview -->
        <div>
          <div style="font-size:11px;font-weight:800;color:var(--ink-4);text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px;">Live Preview</div>
          <div class="preview-box">
            <div class="preview-logo" id="prevLogo"><?=match($mode){'pageant'=>'👑','socio_pageant'=>'🎨','sports_pageant'=>'🏃',default=>'🏆'}?></div>
            <div class="preview-name" id="prevName"><?=htmlspecialchars($schoolName)?></div>
            <div class="preview-title" id="prevTitle"><?=htmlspecialchars($evTitle)?></div>
            <div class="preview-sub" id="prevSub"><?=htmlspecialchars($siteYear)?> · <span id="prevMode">
              <?=match($mode){'pageant'=>'Pageant Mode','socio_pageant'=>'Socio & Pageant Mode','sports_pageant'=>'Sports & Pageant Mode',default=>'Full Intrams Mode'}?>
            </span></div>
          </div>
        </div>
      </div>
    </div>

    <!-- ── RANKING MODE ── -->
    <div class="sect" style="animation-delay:.08s">
      <div class="sect-head">
        <div class="sect-icon" style="background:#f0fdf4;">🏅</div>
        <div>
          <div class="sect-title">Ranking Mode</div>
          <div class="sect-sub">How teams are ranked in the leaderboard standings.</div>
        </div>
      </div>
      <div class="sect-body">

        <?php if(in_array($mode, ['intrams','sports_pageant'])): ?>
        <!-- Sports ranking mode -->
        <div style="margin-bottom:20px;">
          <div style="font-size:11px;font-weight:800;color:var(--ink-4);text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px;">
            🏃 Sports Standing — Rank by
          </div>
          <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:10px 18px;border-radius:10px;border:2px solid <?=$sportsRankMode==='medal'?'#16a34a':'#e2e8f0'?>;background:<?=$sportsRankMode==='medal'?'#f0fdf4':'#fff'?>;font-weight:700;font-size:14px;">
              <input type="radio" name="sports_ranking_mode" value="medal" <?=$sportsRankMode==='medal'?'checked':''?>>
              🥇 Medal Tally
              <span style="font-size:11px;font-weight:500;color:#64748b;">Gold → Silver → Bronze → Points</span>
            </label>
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:10px 18px;border-radius:10px;border:2px solid <?=$sportsRankMode==='points'?'#16a34a':'#e2e8f0'?>;background:<?=$sportsRankMode==='points'?'#f0fdf4':'#fff'?>;font-weight:700;font-size:14px;">
              <input type="radio" name="sports_ranking_mode" value="points" <?=$sportsRankMode==='points'?'checked':''?>>
              💯 Points Based
              <span style="font-size:11px;font-weight:500;color:#64748b;">Points → Gold → Silver → Bronze</span>
            </label>
          </div>
        </div>
        <?php else: ?>
        <input type="hidden" name="sports_ranking_mode" value="<?=htmlspecialchars($sportsRankMode)?>" >
        <?php endif; ?>

        <?php if(in_array($mode, ['intrams','socio_pageant'])): ?>
        <!-- Socio ranking mode -->
        <div>
          <div style="font-size:11px;font-weight:800;color:var(--ink-4);text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px;">
            🎨 Socio-Cultural Standing — Rank by
          </div>
          <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:10px 18px;border-radius:10px;border:2px solid <?=$socioRankMode==='points'?'#16a34a':'#e2e8f0'?>;background:<?=$socioRankMode==='points'?'#f0fdf4':'#fff'?>;font-weight:700;font-size:14px;">
              <input type="radio" name="socio_ranking_mode" value="points" <?=$socioRankMode==='points'?'checked':''?>>
              💯 Points Based
              <span style="font-size:11px;font-weight:500;color:#64748b;">Points → Gold → Silver → Bronze</span>
            </label>
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:10px 18px;border-radius:10px;border:2px solid <?=$socioRankMode==='medal'?'#16a34a':'#e2e8f0'?>;background:<?=$socioRankMode==='medal'?'#f0fdf4':'#fff'?>;font-weight:700;font-size:14px;">
              <input type="radio" name="socio_ranking_mode" value="medal" <?=$socioRankMode==='medal'?'checked':''?>>
              🥇 Medal Tally
              <span style="font-size:11px;font-weight:500;color:#64748b;">Gold → Silver → Bronze → Points</span>
            </label>
          </div>
        </div>
        <?php else: ?>
        <input type="hidden" name="socio_ranking_mode" value="<?=htmlspecialchars($socioRankMode)?>" >
        <?php endif; ?>

        <div style="margin-top:14px;padding:10px 14px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;font-size:12px;color:#64748b;">
          ℹ️ <strong>Default per mode:</strong>
          Sports & Full Intrams = Medal Tally for Sports, Points for Socio-Cultural.
          Socio & Pageant = Points for everything.
        </div>

      </div>
    </div>

        <!-- ── EVENT IDENTITY ── -->
    <div class="sect" style="animation-delay:.1s">
      <div class="sect-head">
        <div class="sect-icon" style="background:#eff6ff;">🏫</div>
        <div>
          <div class="sect-title">Organization & Event</div>
          <div class="sect-sub">Your school, LGU, or organization details</div>
        </div>
      </div>
      <div class="sect-body">
        <div class="field-row">
          <div class="field">
            <label>Organization Name</label>
            <input type="text" name="school_name" id="fSchoolName" value="<?=htmlspecialchars($schoolName)?>"
                   placeholder="Isabela State University"
                   oninput="document.getElementById('prevName').textContent=this.value">
            <span class="field-hint">Full name of your school or LGU</span>
          </div>
          <div class="field">
            <label>Short Name / Abbreviation</label>
            <input type="text" name="school_short" value="<?=htmlspecialchars($schoolShort)?>"
                   placeholder="ISU">
          </div>
        </div>
        <div class="field-row">
          <div class="field">
            <label>Event / Banner Title</label>
            <input type="text" name="event_title" id="fEventTitle" value="<?=htmlspecialchars($evTitle)?>"
                   placeholder="STUDENTS WEEK"
                   oninput="document.getElementById('prevTitle').textContent=this.value">
            <span class="field-hint">Shown as the big hero title on homepage</span>
          </div>
          <div class="field">
            <label>Event Year</label>
            <input type="text" name="site_year" id="fYear" value="<?=htmlspecialchars($siteYear)?>"
                   placeholder="2025"
                   oninput="updatePrevSub()">
          </div>
        </div>
        <div class="field">
          <label>Event Subtitle <span style="font-weight:400;color:var(--ink-4);">(optional)</span></label>
          <input type="text" name="event_subtitle" value="<?=htmlspecialchars($evSub)?>"
                 placeholder="e.g. Ms. & Mr. Fiesta 2025">
        </div>
        <div class="field">
          <label>Site / Browser Title</label>
          <input type="text" name="site_name" value="<?=htmlspecialchars($siteName)?>"
                 placeholder="ISU Intrams Tabulation">
          <span class="field-hint">Shown in browser tab</span>
        </div>
      </div>
    </div>

    <!-- ── TERMINOLOGY ── -->
    <div class="sect" style="animation-delay:.15s">
      <div class="sect-head">
        <div class="sect-icon" style="background:#fef3c7;">🏷️</div>
        <div>
          <div class="sect-title">Terminology</div>
          <div class="sect-sub">Customize labels — pick a preset or type your own</div>
        </div>
      </div>
      <div class="sect-body">

        <!-- Presets -->
        <div>
          <div style="font-size:11px;font-weight:800;color:var(--ink-4);text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px;">Quick Presets</div>
          <div class="preset-group">
            <button type="button" class="preset-pill <?=$tTeam==='College'?'active':''?>" onclick="applyPreset('school')">🎓 School / College</button>
            <button type="button" class="preset-pill <?=$tTeam==='Barangay'?'active':''?>" onclick="applyPreset('barangay')">🏘️ Barangay</button>
            <button type="button" class="preset-pill <?=$tTeam==='Municipality'?'active':''?>" onclick="applyPreset('municipality')">🏙️ Municipality / City</button>
            <button type="button" class="preset-pill <?=$tTeam==='Team'?'active':''?>" onclick="applyPreset('team')">👥 Generic Team</button>
          </div>
        </div>

        <div class="field-row">
          <div class="field">
            <label>Singular (e.g. "1 College")</label>
            <input type="text" name="term_team" id="tTeam" value="<?=htmlspecialchars($tTeam)?>" placeholder="College">
          </div>
          <div class="field">
            <label>Plural (e.g. "4 Colleges")</label>
            <input type="text" name="term_teams" id="tTeams" value="<?=htmlspecialchars($tTeams)?>" placeholder="Colleges">
          </div>
        </div>
        <div class="field-row">
          <div class="field">
            <label>Team Manager Label</label>
            <input type="text" name="term_coach" id="tCoach" value="<?=htmlspecialchars($tCoach)?>" placeholder="Coach">
            <span class="field-hint">Shown under team name — "Coach", "Coordinator", "Rep"</span>
          </div>
          <div class="field">
            <label>Contestant Label</label>
            <input type="text" name="term_contestant" id="tContestant" value="<?=htmlspecialchars($tCont)?>" placeholder="Contestant">
            <span class="field-hint">For pageant — "Candidate", "Contestant", "Participant"</span>
          </div>
        </div>

        <!-- Term preview -->
        <div style="padding:12px 16px;border-radius:10px;background:var(--sf2);border:1.5px solid var(--border);font-size:13px;color:var(--ink-3);line-height:1.8;" id="termPreview">
          Loading preview...
        </div>

      </div>
    </div>

    <!-- ── SAVE BAR ── -->
    <div class="save-bar">
      <div class="save-note">
        💡 Changes apply immediately on next page load — no server restart needed.
      </div>
      <button type="submit" class="save-btn">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
        Save Settings
      </button>
    </div>

  </form>
</div>

<script>
const presets = {
  school:      { team:'College',      teams:'Colleges',       coach:'Coach',       contestant:'Contestant' },
  barangay:    { team:'Barangay',     teams:'Barangays',      coach:'Coordinator', contestant:'Candidate'  },
  municipality:{ team:'Municipality', teams:'Municipalities', coach:'Coordinator', contestant:'Candidate'  },
  team:        { team:'Team',         teams:'Teams',          coach:'Manager',     contestant:'Participant'},
};

const modeLabels = {
  intrams:        { logo: '🏆', label: 'Full Intrams Mode' },
  socio_pageant:  { logo: '🎨', label: 'Socio & Pageant Mode' },
  sports_pageant: { logo: '🏃', label: 'Sports & Pageant Mode' },
  pageant:        { logo: '👑', label: 'Pageant Only Mode' },
};

function selectMode(mode) {
  document.querySelectorAll('.mode-card').forEach(c => c.classList.remove('selected'));
  const cardId = 'card' + mode.charAt(0).toUpperCase() + mode.slice(1);
  const card = document.getElementById(cardId);
  if (card) {
    card.classList.add('selected');
    const radio = card.querySelector('input[type=radio]');
    if (radio) radio.checked = true;
  }
  const info = modeLabels[mode] || modeLabels.intrams;
  document.getElementById('prevLogo').textContent = info.logo;
  document.getElementById('prevMode').textContent = info.label;
}

function applyPreset(key) {
  const p = presets[key];
  document.getElementById('tTeam').value       = p.team;
  document.getElementById('tTeams').value      = p.teams;
  document.getElementById('tCoach').value      = p.coach;
  document.getElementById('tContestant').value = p.contestant;
  document.querySelectorAll('.preset-pill').forEach(el => el.classList.remove('active'));
  event.target.classList.add('active');
  updateTermPreview();
}

function updateTermPreview() {
  const team  = document.getElementById('tTeam').value       || 'College';
  const teams = document.getElementById('tTeams').value      || 'Colleges';
  const coach = document.getElementById('tCoach').value      || 'Coach';
  const cont  = document.getElementById('tContestant').value || 'Contestant';
  document.getElementById('termPreview').innerHTML =
    `📋 <strong>${teams}</strong> competing · managed by a <strong>${coach}</strong> · pageant <strong>${cont}s</strong> represent their <strong>${team}</strong>`;
}

function updatePrevSub() {
  const year  = document.getElementById('fYear').value || '2025';
  const modeEl= document.getElementById('prevMode');
  document.getElementById('prevSub').innerHTML = year + ' · <span id="prevMode">' + (modeEl ? modeEl.textContent : '') + '</span>';
}

// Init
updateTermPreview();

// Live update term preview on typing
['tTeam','tTeams','tCoach','tContestant'].forEach(id => {
  document.getElementById(id).addEventListener('input', updateTermPreview);
});
</script>

<?php require_once '../includes/footer.php'; ?>

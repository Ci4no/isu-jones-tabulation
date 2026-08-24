<?php
require_once '../includes/db.php';
header('Content-Type: application/json');
header('Cache-Control: no-cache');

$tab      = $_GET['tab'] ?? 'sports';
$isSports = ($tab !== 'socio');
$teams    = getTeamStandings($isSports ? 'sports' : 'socio');
$maxPts   = $teams ? max(array_column($teams, 'tp')) : 1;
if (!$maxPts) $maxPts = 1;

$rows        = ''; // desktop .tbl-row HTML
$mobileCards = ''; // mobile .lb-mc-item HTML

foreach ($teams as $i => $t) {
    $c     = htmlspecialchars($t['team_color'] ?? '#16a34a');
    $trCls = $i===0 ? 'rank-1' : ($i===1 ? 'rank-2' : ($i===2 ? 'rank-3' : ''));
    $rkCls = $i===0 ? 'r1'     : ($i===1 ? 'r2'     : ($i===2 ? 'r3'     : 'rn'));
    $mcCls = $i===0 ? 'mc-1'   : ($i===1 ? 'mc-2'   : ($i===2 ? 'mc-3'   : ''));
    $medal = $i===0 ? '🥇'     : ($i===1 ? '🥈'     : ($i===2 ? '🥉'     : $i + 1));

    // The displayed number: total medals for sports, total points for socio
    $displayNum = $isSports ? ((int)$t['gm'] + (int)$t['sm'] + (int)$t['bm']) : (int)$t['tp'];

    // Logo HTML
    if (!empty($t['logo_path']) && file_exists(UPLOAD_DIR . $t['logo_path'])) {
        $url      = UPLOAD_URL . htmlspecialchars($t['logo_path']);
        $logoDesk = "<img src='{$url}' style='width:46px;height:46px;border-radius:50%;object-fit:cover;'>";
        $logoMob  = "<img src='{$url}' style='width:40px;height:40px;border-radius:50%;object-fit:cover;'>";
    } else {
        $init     = htmlspecialchars(strtoupper(substr($t['team_name'], 0, 1)));
        $logoDesk = "<div style='width:46px;height:46px;border-radius:50%;background:{$c}22;border:2px solid {$c}55;display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:900;color:{$c};'>{$init}</div>";
        $logoMob  = "<div style='width:40px;height:40px;border-radius:50%;background:{$c}22;border:2px solid {$c}55;display:flex;align-items:center;justify-content:center;font-size:15px;font-weight:900;color:{$c};'>{$init}</div>";
    }

    $coach = $t['coach_name'] ? "<div class='tm-coach'>" . htmlspecialchars($t['coach_name']) . "</div>" : '';

    // ── Desktop row
    $rows .= "<div class='tbl-row {$trCls}'>";
    $rows .= "<div style='display:flex;justify-content:center;align-items:center;'><div class='rank-badge {$rkCls}'>{$medal}</div></div>";
    $rows .= "<div class='team-col'><div class='team-logo-circle' style='width:50px;height:50px;background:{$c}1a;border:2px solid {$c}44;box-shadow:0 0 14px {$c}22;'>{$logoDesk}</div><div><div class='tm-name'>" . htmlspecialchars($t['team_name']) . "</div>{$coach}</div></div>";
    $rows .= "<div class='medal-cell'><div class='medal-num gold'>{$t['gm']}</div></div>";
    $rows .= "<div class='medal-cell'><div class='medal-num silver'>{$t['sm']}</div></div>";
    $rows .= "<div class='medal-cell cell-bronze'><div class='medal-num bronze'>{$t['bm']}</div></div>";
    $rows .= "<div class='pts-cell'><span class='pts-num' style='color:{$c};'>{$displayNum}</span></div>";
    $rows .= "</div>";

    // ── Mobile card
    $mobileCards .= "<div class='lb-mc-item {$mcCls}'>";
    $mobileCards .= "<div class='lb-mc-rank'>{$medal}</div>";
    $mobileCards .= "<div class='lb-mc-logo' style='background:{$c}1a;border:2px solid {$c}44;'>{$logoMob}</div>";
    $mobileCards .= "<div class='lb-mc-info'>";
    $mobileCards .= "<div class='lb-mc-name'>" . htmlspecialchars($t['team_name']) . "</div>";
    $mobileCards .= "<div class='lb-mc-medals'><span class='lb-mc-medal'>🥇 {$t['gm']}</span><span class='lb-mc-medal'>🥈 {$t['sm']}</span><span class='lb-mc-medal'>🥉 {$t['bm']}</span></div>";
    $mobileCards .= "</div>";
    $mobileCards .= "<div class='lb-mc-right'>";
    $mobileCards .= "<div class='lb-mc-pts' style='color:{$c};'>{$displayNum}</div>";
    $mobileCards .= "<div class='lb-mc-pts-lbl'>" . ($isSports ? 'MEDALS' : 'POINTS') . "</div>";
    $mobileCards .= "</div>";
    $mobileCards .= "</div>";
}

echo json_encode(['rows' => $rows, 'mobile' => $mobileCards, 'ts' => time()]);
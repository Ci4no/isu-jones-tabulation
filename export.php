<?php 
require_once 'includes/auth.php';
requireLogin();

$type = $_GET['type'] ?? 'html';
$dateGenerated = date('F d, Y h:i A');

// Data Fetching
$teams = db()->all("SELECT t.*, COALESCE(lc.total_points,0) tp, COALESCE(lc.current_rank,0) rk, 
                    COALESCE(lc.gold_medals,0) gm, COALESCE(lc.silver_medals,0) sm, COALESCE(lc.bronze_medals,0) bm 
                    FROM teams t LEFT JOIN leaderboard_cache lc ON t.team_id=lc.team_id ORDER BY rk ASC");

$scores = db()->all("SELECT sc.*, e.event_name, e.category, 
                     CASE WHEN sc.participant_type='team' THEN t.team_name ELSE st.full_name END pn, 
                     op.team_name op_n FROM scores sc 
                     LEFT JOIN events e ON sc.event_id=e.event_id 
                     LEFT JOIN teams t ON sc.team_id=t.team_id 
                     LEFT JOIN students st ON sc.student_id=st.student_id 
                     LEFT JOIN teams op ON sc.opponent_id=op.team_id ORDER BY sc.rank_place ASC");

// CSV Export Logic
if ($type === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="Intrams-Report-'.date('Y-m-d').'.csv"');
    $f = fopen('php://output', 'w');
    fprintf($f, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($f, [SITE_NAME . " - OFFICIAL REPORT"]);
    fputcsv($f, ["School:", SCHOOL_NAME]);
    fputcsv($f, ["Generated:", $dateGenerated]);
    fputcsv($f, []);
    fputcsv($f, ['--- OVERALL STANDINGS ---']);
    fputcsv($f, ['Rank', 'Team', 'Coach', 'Points', 'Gold', 'Silver', 'Bronze']);
    foreach ($teams as $i => $t) fputcsv($f, [$i + 1, $t['team_name'], $t['coach_name'] ?? 'N/A', $t['tp'], $t['gm'], $t['sm'], $t['bm']]);
    fputcsv($f, []);
    fputcsv($f, ['--- DETAILED EVENT RESULTS ---']);
    fputcsv($f, ['Event', 'Category', 'Participant', 'Score', 'Opponent', 'Opp Score', 'Rank', 'Points']);
    foreach ($scores as $s) fputcsv($f, [$s['event_name'], $s['category'], $s['pn'], $s['raw_score'], $s['op_n'] ?? '', $s['opponent_score'] ?? '', $s['rank_place'], $s['points_awarded']]);
    fclose($f);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Report - <?= SITE_NAME ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            @page { margin: 1.5cm; }
            body { -webkit-print-color-adjust: exact; }
        }
    </style>
</head>
<body class="bg-gray-50 font-sans text-gray-900 leading-tight">

    <div class="print:hidden sticky top-0 bg-white/80 backdrop-blur-md border-b border-gray-200 px-6 py-4 flex justify-between items-center z-50">
        <div class="flex items-center gap-2">
            <span class="text-xs font-bold uppercase tracking-widest text-gray-500">Report Preview</span>
        </div>
        <div class="flex gap-3">
            <button onclick="window.print()" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-semibold transition flex items-center gap-2 shadow-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg> Print Report
            </button>
            <button onclick="window.close()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg text-sm font-semibold transition">
                Close
            </button>
        </div>
    </div>

    <div class="max-w-5xl mx-auto my-8 p-8 bg-white shadow-xl border border-gray-100 print:shadow-none print:border-none print:my-0 print:p-0">
        
        <div class="flex justify-between items-start border-b-4 border-indigo-900 pb-6 mb-8">
            <div>
                <h1 class="text-3xl font-black text-indigo-900 uppercase tracking-tight"><?= SITE_NAME ?></h1>
                <p class="text-lg text-gray-600 font-medium"><?= SCHOOL_NAME ?></p>
                <div class="mt-4 flex gap-4 text-xs font-mono text-gray-500 italic">
                    <span>Issued: <?= $dateGenerated ?></span>
                    <span>Ref: INT-<?= date('Ymd') ?></span>
                </div>
            </div>
            <div class="text-right">
                <div class="inline-block p-3 bg-indigo-900 text-white rounded-lg font-bold text-xl mb-1">OFFICIAL</div>
                <p class="text-[10px] uppercase tracking-widest text-gray-400">Competition Summary</p>
            </div>
        </div>

        <section class="mb-10">
            <div class="flex items-center gap-2 mb-4">
                <div class="h-6 w-1 bg-indigo-600"></div>
                <h2 class="text-xl font-bold uppercase tracking-wide text-gray-800">Overall Standings</h2>
            </div>
            <div class="overflow-hidden rounded-lg border border-gray-200">
                <table class="w-full text-left text-sm border-collapse">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 uppercase text-[11px] font-bold">
                            <th class="px-4 py-3 border-b">Rank</th>
                            <th class="px-4 py-3 border-b">Team / Organization</th>
                            <th class="px-4 py-3 border-b">Coach</th>
                            <th class="px-4 py-3 border-b text-center">Gold</th>
                            <th class="px-4 py-3 border-b text-center">Silver</th>
                            <th class="px-4 py-3 border-b text-center">Bronze</th>
                            <th class="px-4 py-3 border-b text-right text-indigo-900">Total Points</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach($teams as $i => $t): ?>
                        <tr class="<?= $i < 3 ? 'bg-indigo-50/30' : '' ?> hover:bg-gray-50 transition">
                            <td class="px-4 py-3 font-bold text-gray-500">#<?= $i + 1 ?></td>
                            <td class="px-4 py-3 font-bold text-gray-900"><?= htmlspecialchars($t['team_name']) ?></td>
                            <td class="px-4 py-3 text-gray-600"><?= htmlspecialchars($t['coach_name'] ?? '—') ?></td>
                            <td class="px-4 py-3 text-center font-semibold"><?= $t['gm'] ?></td>
                            <td class="px-4 py-3 text-center font-semibold text-gray-500"><?= $t['sm'] ?></td>
                            <td class="px-4 py-3 text-center font-semibold text-amber-700"><?= $t['bm'] ?></td>
                            <td class="px-4 py-3 text-right font-black text-indigo-700 text-base"><?= number_format($t['tp']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section>
            <div class="flex items-center gap-2 mb-4">
                <div class="h-6 w-1 bg-indigo-600"></div>
                <h2 class="text-xl font-bold uppercase tracking-wide text-gray-800">Event Results History</h2>
            </div>
            <div class="overflow-hidden rounded-lg border border-gray-200">
                <table class="w-full text-left text-[12px] border-collapse">
                    <thead class="bg-gray-800 text-white">
                        <tr>
                            <th class="px-4 py-2 border-r border-gray-700">Event & Category</th>
                            <th class="px-4 py-2 border-r border-gray-700">Participant</th>
                            <th class="px-4 py-2 border-r border-gray-700 text-center">Score</th>
                            <th class="px-4 py-2 border-r border-gray-700">Result / Rank</th>
                            <th class="px-4 py-2 text-right">Points</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach($scores as $s): 
                            $rankClass = match($s['rank_place']) {
                                1 => 'bg-yellow-100 text-yellow-800 border-yellow-200',
                                2 => 'bg-gray-100 text-gray-800 border-gray-200',
                                3 => 'bg-orange-100 text-orange-800 border-orange-200',
                                default => 'bg-blue-50 text-blue-700 border-blue-100'
                            };
                            $rankLabel = match($s['rank_place']) {
                                1 => '🥇 1st Place',
                                2 => '🥈 2nd Place',
                                3 => '🥉 3rd Place',
                                default => $s['rank_place'] . 'th Place'
                            };
                        ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="font-bold text-gray-900"><?= htmlspecialchars($s['event_name']) ?></div>
                                <div class="text-[10px] text-gray-400 uppercase"><?= $s['category'] ?></div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-medium"><?= htmlspecialchars($s['pn']) ?></span>
                                <?php if($s['op_n']): ?>
                                    <div class="text-[10px] text-gray-400 italic">vs. <?= htmlspecialchars($s['op_n']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <div class="font-mono font-bold"><?= $s['raw_score'] ?></div>
                                <?php if($s['opponent_score']): ?>
                                    <div class="text-[10px] text-gray-400">Opp: <?= $s['opponent_score'] ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold <?= $rankClass ?>">
                                    <?= $rankLabel ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-gray-900">
                                +<?= $s['points_awarded'] ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="mt-16 grid grid-cols-2 gap-12 text-center print:mt-24">
            <div>
                <div class="border-b border-gray-400 mx-auto w-48 mb-2"></div>
                <p class="text-xs font-bold text-gray-700">Tournament Coordinator</p>
                <p class="text-[10px] text-gray-400 uppercase">Date Signed</p>
            </div>
            <div>
                <div class="border-b border-gray-400 mx-auto w-48 mb-2"></div>
                <p class="text-xs font-bold text-gray-700">School Administrator</p>
                <p class="text-[10px] text-gray-400 uppercase">Date Signed</p>
            </div>
        </div>
    </div>

</body>
</html>
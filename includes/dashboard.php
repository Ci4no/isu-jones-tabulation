<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$script_name = $_SERVER['SCRIPT_NAME']; 
$base_path = str_replace('index.php', '', $script_name);

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: " . $base_path . "login");
    exit();
}

require_once __DIR__ . "/../includes/config.php";

$offices = $conn->query("SELECT * FROM offices ORDER BY office_name ASC");
$total_offices_count = $offices->num_rows;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Dashboard | ISU Survey System</title>
    <base href="<?php echo $base_path; ?>">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --forest: #064e3b;
            --forest-mid: #065f46;
            --forest-light: #059669;
            --accent: #34d399;
            --surface: #f0fdf4;
            --card-bg: #ffffff;
            --border: #e2e8f0;
            --text-primary: #0f172a;
            --text-muted: #64748b;
        }

        * { box-sizing: border-box; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f0fdf4; }

        /* Sidebar */
        #sidebar { transition: all 0.3s cubic-bezier(0.4,0,0.2,1); }
        @media (max-width: 768px) {
            #sidebar { position: fixed; left: -100%; height: 100vh; z-index: 50; }
            #sidebar.mobile-open { left: 0; width: 260px; }
            #sidebar.mobile-open + #overlay { display: block; position: fixed; inset: 0; background: rgba(0,0,0,0.4); z-index: 40; }
        }
        @media (min-width: 769px) {
            #sidebar.collapsed { width: 72px; }
            #sidebar.collapsed .text,
            #sidebar.collapsed .brand-text,
            #sidebar.collapsed .menu-title { display: none; }
        }

        .nav-link { border-left: 3px solid transparent; }
        .nav-link.active { background: rgba(52,211,153,0.12); border-left-color: var(--accent); color: white !important; }
        .nav-link:not(.active):hover { background: rgba(255,255,255,0.06); }

        /* Metric cards */
        .metric-card { transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .metric-card:hover { transform: translateY(-3px); box-shadow: 0 20px 40px rgba(6,78,59,0.12); }
        .metric-card:hover .icon-ring { transform: scale(1.08) rotate(5deg); }
        .icon-ring { transition: transform 0.3s ease; }

        /* Activity panel */
        .activity-item { animation: slideIn 0.4s ease both; }
        @keyframes slideIn {
            from { opacity: 0; transform: translateX(20px); }
            to   { opacity: 1; transform: translateX(0); }
        }
        .activity-item:nth-child(1)  { animation-delay: 0.05s; }
        .activity-item:nth-child(2)  { animation-delay: 0.10s; }
        .activity-item:nth-child(3)  { animation-delay: 0.15s; }
        .activity-item:nth-child(4)  { animation-delay: 0.20s; }
        .activity-item:nth-child(5)  { animation-delay: 0.25s; }
        .activity-item:nth-child(6)  { animation-delay: 0.30s; }
        .activity-item:nth-child(7)  { animation-delay: 0.35s; }
        .activity-item:nth-child(8)  { animation-delay: 0.40s; }
        .activity-item:nth-child(9)  { animation-delay: 0.45s; }
        .activity-item:nth-child(10) { animation-delay: 0.50s; }

        /* Sentiment badges */
        .badge-excellent { background: #d1fae5; color: #065f46; }
        .badge-good      { background: #dbeafe; color: #1e40af; }
        .badge-neutral   { background: #fef9c3; color: #92400e; }
        .badge-poor      { background: #fee2e2; color: #991b1b; }

        /* Pulse dot */
        .live-dot { animation: pulse 2s infinite; }
        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50%       { opacity: 0.5; transform: scale(1.3); }
        }

        /* Custom scrollbar */
        #activityFeed::-webkit-scrollbar { width: 4px; }
        #activityFeed::-webkit-scrollbar-track { background: transparent; }
        #activityFeed::-webkit-scrollbar-thumb { background: #d1fae5; border-radius: 2px; }

        /* Skeleton loader */
        .skeleton { background: linear-gradient(90deg, #f0fdf4 25%, #d1fae5 50%, #f0fdf4 75%); background-size: 200% 100%; animation: shimmer 1.4s infinite; border-radius: 8px; }
        @keyframes shimmer { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }

        /* Table row hover */
        #responsesTable tbody tr { transition: background 0.15s; }

        /* Filter bar */
        .filter-input:focus { border-color: var(--forest-light); box-shadow: 0 0 0 3px rgba(5,150,105,0.15); }

        /* Chart cards — fixed height, no overflow */
        .chart-card {
            transition: box-shadow 0.2s;
            display: flex;
            flex-direction: column;
        }
        .chart-card:hover { box-shadow: 0 12px 30px rgba(6,78,59,0.08); }
        .chart-card .chart-header {
            flex-shrink: 0;
        }
        .chart-card .chart-body {
            flex: 1;
            min-height: 0;
            position: relative;
        }

        /* Header gradient line */
        .header-accent { background: linear-gradient(90deg, var(--forest), var(--forest-light), var(--accent)); height: 3px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

<!-- Logout overlay -->
<div id="logout-overlay" class="fixed inset-0 bg-white z-[9999] flex flex-col items-center justify-center hidden opacity-0 transition-opacity duration-500">
    <img src="../images/isu logo.jpeg" alt="Logo" class="w-20 h-20 mb-6 rounded-full shadow-xl">
    <div class="w-10 h-10 border-4 border-[#064e3b] border-t-transparent rounded-full animate-spin"></div>
    <p class="text-[#064e3b] font-bold mt-4 text-base tracking-wide">Logging out…</p>
</div>

<!-- Sidebar -->
<aside id="sidebar" class="bg-[#064e3b] text-white w-64 flex-shrink-0 flex flex-col shadow-2xl z-50">
    <div class="p-4 border-b border-green-800 flex justify-between items-center">
        <div class="flex items-center gap-3 brand-text">
            <div class="w-14 h-14 bg-white rounded-full flex items-center justify-center overflow-hidden border-2 border-green-400 shadow-lg flex-shrink-0">
                <img src="../images/isu logo.jpeg" alt="Logo" class="w-full h-full object-cover">
            </div>
            <div class="flex flex-col">
                <span class="text-lg font-bold tracking-tight leading-tight">Admin</span>
                <span class="text-[10px] text-green-400 uppercase font-semibold">Control Panel</span>
            </div>
        </div>
        <button id="toggleSidebar" class="material-icons cursor-pointer hover:bg-green-800 p-1 rounded transition">menu</button>
    </div>
    <nav class="flex-1 mt-6">
        <p class="px-6 text-xs font-semibold text-green-400 uppercase tracking-widest mb-4 menu-title text">Main Menu</p>
        <a href="dashboard" class="nav-link active flex items-center px-6 py-3.5 transition-all text-white">
            <span class="material-icons mr-4">dashboard</span><span class="text">Dashboard</span>
        </a>
        <a href="survey_responses" class="nav-link flex items-center px-6 py-3.5 hover:bg-green-800/50 transition-all text-gray-300 hover:text-white">
            <span class="material-icons mr-4">assignment</span><span class="text">Survey Responses</span>
        </a>
        <a href="manage_survey" class="nav-link flex items-center px-6 py-3.5 hover:bg-green-800/50 transition-all text-gray-300 hover:text-white">
            <span class="material-icons mr-4">settings_suggest</span><span class="text">Manage Survey</span>
        </a>
        <a href="offices" class="nav-link flex items-center px-6 py-3.5 hover:bg-green-800/50 transition-all text-gray-300 hover:text-white">
            <span class="material-icons mr-4">business</span><span class="text">Manage Offices</span>
        </a>
         <a href="manage_admins" class="nav-link flex items-center px-6 py-3.5 transition-all text-white">
            <span class="material-icons mr-4">manage_accounts</span><span class="text">Manage Admins</span>
        </a>
        <a href="generate_qr" class="nav-link flex items-center px-6 py-3.5 hover:bg-green-800/50 transition-all text-gray-300 hover:text-white">
            <span class="material-icons mr-4">qr_code_2</span><span class="text">Generate QR</span>
        </a>
        <a href="reports" class="nav-link flex items-center px-6 py-3.5 hover:bg-green-800/50 transition-all text-gray-300 hover:text-white">
            <span class="material-icons mr-4">description</span><span class="text">Summary Reports</span>
        </a>
        <div class="mt-10">
            <p class="px-6 text-xs font-semibold text-green-400 uppercase tracking-widest mb-4 menu-title text">System</p>
            <a href="logout.php" onclick="handleLogout(event)" class="flex items-center px-6 py-3.5 hover:bg-red-900/30 transition-all text-gray-300 hover:text-red-400">
                <span class="material-icons mr-4 text-red-400">logout</span><span class="text">Logout</span>
            </a>
        </div>
    </nav>
</aside>

<div id="overlay"></div>

<!-- Main content -->
<div class="flex-1 flex flex-col min-w-0 overflow-hidden">

    <!-- Top accent line -->
    <div class="header-accent"></div>

    <!-- Header -->
    <header class="bg-white border-b border-gray-100 px-4 md:px-8 py-3.5 flex justify-between items-center z-10 shadow-sm">
        <div class="flex items-center gap-3">
            <button id="mobileMenuBtn" class="md:hidden material-icons text-gray-500 hover:text-gray-800 transition">menu</button>
            <div>
                <h2 class="text-lg md:text-xl font-extrabold text-gray-900 tracking-tight leading-tight">System Analytics</h2>
                <p class="hidden md:block text-[10px] text-gray-400 font-bold uppercase tracking-widest">University-Wide Monitoring Dashboard</p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <div id="clock" class="hidden sm:flex items-center gap-2 text-xs font-semibold text-gray-500 bg-gray-50 px-4 py-2 rounded-full border border-gray-200"></div>
            <div class="flex items-center gap-2 bg-red-50 px-3 py-1.5 rounded-full border border-red-100">
                <span class="w-2 h-2 bg-red-500 rounded-full live-dot"></span>
                <span class="text-[10px] font-extrabold text-red-600 uppercase tracking-wide">Live</span>
            </div>
        </div>
    </header>

    <main class="p-4 md:p-6 overflow-y-auto flex-1 space-y-6">

        <!-- ── Metric Cards ── -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">

            <!-- Total Responses -->
            <div onclick="redirectToResponses()" class="metric-card bg-white rounded-2xl border border-gray-100 p-6 cursor-pointer shadow-md relative overflow-hidden">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-[11px] font-bold text-gray-400 uppercase tracking-widest mb-2">Total Responses</p>
                        <h3 id="totalCount" class="text-5xl font-black text-[#064e3b] tabular-nums">0</h3>
                        <p class="text-[11px] text-emerald-600 font-bold mt-2">View detailed logs →</p>
                    </div>
                    <div class="icon-ring w-16 h-16 bg-emerald-50 rounded-2xl flex items-center justify-center flex-shrink-0">
                        <span class="material-icons text-3xl text-emerald-400">groups</span>
                    </div>
                </div>
            </div>

            <!-- Registered Offices -->
            <div onclick="window.location.href='offices'" class="metric-card bg-white rounded-2xl border border-gray-100 p-6 cursor-pointer shadow-md relative overflow-hidden">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-[11px] font-bold text-gray-400 uppercase tracking-widest mb-2">Registered Offices</p>
                        <h3 class="text-5xl font-black text-[#064e3b] tabular-nums"><?php echo $total_offices_count; ?></h3>
                        <p class="text-[11px] text-blue-600 font-bold mt-2">Manage units →</p>
                    </div>
                    <div class="icon-ring w-16 h-16 bg-blue-50 rounded-2xl flex items-center justify-center flex-shrink-0">
                        <span class="material-icons text-3xl text-blue-400">business</span>
                    </div>
                </div>
            </div>

            <!-- Survey Status -->
            <div class="metric-card bg-gradient-to-br from-[#064e3b] to-[#047857] rounded-2xl p-6 shadow-md relative overflow-hidden">
                <div class="relative z-10 text-white">
                    <p class="text-[11px] font-bold text-emerald-300 uppercase tracking-widest mb-2">Survey Status</p>
                    <h3 class="text-2xl font-extrabold mb-1">Operational</h3>
                    <p class="text-xs text-emerald-100/70 mb-4">All systems are running normally</p>
                    <button onclick="window.location.href='manage_survey'" class="bg-white/15 hover:bg-white/25 text-white text-[11px] font-bold px-4 py-2 rounded-xl transition border border-white/20 uppercase tracking-wide">
                        Configure →
                    </button>
                </div>
                <span class="material-icons absolute -right-3 -bottom-3 text-[90px] text-white/10 rotate-12">settings_suggest</span>
            </div>
        </div>

        <!-- ── Filters ── -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-md p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-[10px] font-bold text-gray-400 mb-1.5 uppercase tracking-widest">Office Filter</label>
                <select id="officeSelect" class="filter-input w-full bg-gray-50 border border-gray-200 p-2.5 rounded-xl outline-none text-sm font-semibold text-gray-700 transition">
                    <option value="">All Registered Offices</option>
                    <?php if($offices): $offices->data_seek(0); while($o = $offices->fetch_assoc()): ?>
                        <option value="<?= $o['id']; ?>"><?= htmlspecialchars($o['office_name']); ?></option>
                    <?php endwhile; endif; ?>
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold text-gray-400 mb-1.5 uppercase tracking-widest">Start Date</label>
                <input type="date" id="fromDate" class="filter-input w-full bg-gray-50 border border-gray-200 p-2.5 rounded-xl outline-none text-sm font-semibold text-gray-700 transition">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-gray-400 mb-1.5 uppercase tracking-widest">End Date</label>
                <input type="date" id="toDate" class="filter-input w-full bg-gray-50 border border-gray-200 p-2.5 rounded-xl outline-none text-sm font-semibold text-gray-700 transition">
            </div>
        </div>

        <!-- ── Charts + Recent Activity ── -->
        <div class="grid grid-cols-1 xl:grid-cols-4 gap-5 items-start">

            <!-- Charts: 3 cols — each card is fixed height 280px total -->
            <div class="xl:col-span-3 grid grid-cols-1 md:grid-cols-3 gap-5">

                <!-- Bar Chart -->
                <div class="chart-card bg-white rounded-2xl border border-gray-100 shadow-md p-4" style="height:280px;">
                    <div class="chart-header mb-2">
                        <div class="flex items-center gap-2">
                            <div class="w-6 h-6 bg-blue-50 rounded-lg flex items-center justify-center flex-shrink-0">
                                <span class="material-icons text-blue-500" style="font-size:14px;">bar_chart</span>
                            </div>
                            <h2 class="font-bold text-gray-800 text-xs leading-tight">Office Performance</h2>
                        </div>
                        <p class="text-[9px] text-gray-400 uppercase tracking-wider mt-0.5 ml-8">Avg Satisfaction per Office</p>
                    </div>
                    <div class="chart-body" style="height:210px; position:relative;">
                        <canvas id="officeChart"></canvas>
                    </div>
                </div>

                <!-- Pie Chart -->
                <div class="chart-card bg-white rounded-2xl border border-gray-100 shadow-md p-4" style="height:280px;">
                    <div class="chart-header mb-2">
                        <div class="flex items-center gap-2">
                            <div class="w-6 h-6 bg-amber-50 rounded-lg flex items-center justify-center flex-shrink-0">
                                <span class="material-icons text-amber-500" style="font-size:14px;">pie_chart</span>
                            </div>
                            <h2 class="font-bold text-gray-800 text-xs leading-tight">Sentiment Split</h2>
                        </div>
                        <p class="text-[9px] text-gray-400 uppercase tracking-wider mt-0.5 ml-8">Ratings by Category</p>
                    </div>
                    <div class="chart-body" style="height:210px; position:relative;">
                        <canvas id="pieChart"></canvas>
                    </div>
                </div>

                <!-- Line Chart -->
                <div class="chart-card bg-white rounded-2xl border border-gray-100 shadow-md p-4" style="height:280px;">
                    <div class="chart-header mb-2">
                        <div class="flex items-center gap-2">
                            <div class="w-6 h-6 bg-emerald-50 rounded-lg flex items-center justify-center flex-shrink-0">
                                <span class="material-icons text-emerald-500" style="font-size:14px;">trending_up</span>
                            </div>
                            <h2 class="font-bold text-gray-800 text-xs leading-tight">Daily Submissions</h2>
                        </div>
                        <p class="text-[9px] text-gray-400 uppercase tracking-wider mt-0.5 ml-8">Response Volume Over Time</p>
                    </div>
                    <div class="chart-body" style="height:210px; position:relative;">
                        <canvas id="lineChart"></canvas>
                    </div>
                </div>

            </div>

            <!-- ── Recent Activity Panel (UNTOUCHED) ── -->
            <div class="xl:col-span-1 bg-white rounded-2xl border border-gray-100 shadow-md flex flex-col overflow-hidden">
                <!-- Panel header -->
                <div class="p-4 border-b border-gray-100 flex items-center justify-between bg-gradient-to-r from-[#064e3b]/5 to-transparent">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 bg-[#064e3b] rounded-lg flex items-center justify-center">
                            <span class="material-icons text-white text-base">notifications_active</span>
                        </div>
                        <div>
                            <h3 class="font-bold text-gray-800 text-sm leading-tight">Recent Activity</h3>
                            <p class="text-[10px] text-gray-400 font-semibold uppercase tracking-wider">Live submissions</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="w-2 h-2 bg-red-500 rounded-full live-dot"></span>
                        <span class="text-[10px] font-bold text-red-600 uppercase">Live</span>
                    </div>
                </div>

                <!-- Activity counter -->
                <div class="px-4 py-2.5 border-b border-gray-50 bg-gray-50/50 flex items-center justify-between">
                    <span class="text-[11px] text-gray-500 font-medium">Showing latest <span id="activityCountLabel" class="font-bold text-gray-700">—</span> submissions</span>
                    <button onclick="loadRecentActivity()" class="text-[10px] text-emerald-600 hover:text-emerald-700 font-bold flex items-center gap-1 transition">
                        <span class="material-icons text-xs">refresh</span> Refresh
                    </button>
                </div>

                <!-- Feed -->
                <div id="activityFeed" class="flex-1 overflow-y-auto divide-y divide-gray-50 max-h-[480px]">
                    <?php for($i=0;$i<6;$i++): ?>
                    <div class="p-3.5 flex items-start gap-3">
                        <div class="skeleton w-8 h-8 rounded-full flex-shrink-0"></div>
                        <div class="flex-1 space-y-1.5 pt-0.5">
                            <div class="skeleton h-3 w-3/4"></div>
                            <div class="skeleton h-2.5 w-1/2"></div>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>

                <!-- Footer -->
                <div class="p-3 border-t border-gray-100 bg-gray-50/50">
                    <a href="survey_responses" class="flex items-center justify-center gap-1.5 text-[11px] font-bold text-[#064e3b] hover:text-emerald-600 transition uppercase tracking-wide">
                        <span>View All Responses</span>
                        <span class="material-icons text-xs">arrow_forward</span>
                    </a>
                </div>
            </div>

        </div>

        <!-- ── Submissions Table ── -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-md overflow-hidden">
            <div class="p-5 border-b border-gray-100 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-gray-50/30">
                <div>
                    <h3 class="font-extrabold text-gray-900 text-base">System-Wide Submissions</h3>
                    <p class="text-[11px] text-gray-500 font-medium">Consolidated feedback from all departments</p>
                </div>
                <div class="relative w-full md:w-64">
                    <span class="material-icons absolute left-3 top-2.5 text-gray-400 text-sm">search</span>
                    <input type="text" id="searchInput" placeholder="Search submissions…"
                        class="pl-9 pr-4 py-2.5 border border-gray-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-emerald-500 w-full bg-white shadow-sm transition font-medium text-gray-700 placeholder:text-gray-400">
                </div>
            </div>
            <div id="tableContainer" class="overflow-x-auto min-h-[280px]"></div>
        </div>

    </main>
</div>

<script>
let officeChart, lineChart, pieChart;

// Sidebar
const sidebar      = document.getElementById('sidebar');
const overlay      = document.getElementById('overlay');
const mobileBtn    = document.getElementById('mobileMenuBtn');
const toggleBtn    = document.getElementById('toggleSidebar');

mobileBtn.onclick = () => sidebar.classList.add('mobile-open');
overlay.onclick   = () => sidebar.classList.remove('mobile-open');
toggleBtn.onclick = () => {
    if (window.innerWidth <= 768) sidebar.classList.remove('mobile-open');
    else sidebar.classList.toggle('collapsed');
};

// Clock
function updateClock() {
    const now = new Date();
    const t = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
    const d = now.toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' });
    const el = document.getElementById('clock');
    if (el) el.innerHTML = `<span class="material-icons text-xs align-middle mr-1 text-gray-400">schedule</span>${d} &nbsp;·&nbsp; ${t}`;
}
setInterval(updateClock, 1000); updateClock();

// Filter listeners
document.querySelectorAll('#officeSelect, #fromDate, #toDate').forEach(el => el.addEventListener('change', loadDashboard));

// ── Dashboard Data ──
async function loadDashboard() {
    const params = new URLSearchParams({
        office: document.getElementById('officeSelect').value,
        from:   document.getElementById('fromDate').value,
        to:     document.getElementById('toDate').value
    });
    try {
        const res  = await fetch('fetch_dashboard.php?' + params);
        const data = await res.json();
        animateCount('totalCount', data.total);
        renderOfficeChart(data);
        renderPieChart(data);
        renderLineChart(data);
        renderTable(data.responses);
    } catch(e) { console.error('Dashboard load error:', e); }
}

function animateCount(id, target) {
    const el = document.getElementById(id);
    if (!el) return;
    const start = parseInt(el.innerText) || 0;
    const duration = 600;
    const startTime = performance.now();
    function step(now) {
        const pct = Math.min((now - startTime) / duration, 1);
        const ease = 1 - Math.pow(1 - pct, 3);
        el.innerText = Math.round(start + (target - start) * ease);
        if (pct < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
}

// ── Recent Activity ──
async function loadRecentActivity() {
    try {
        const res  = await fetch('fetch_recent_activity.php?limit=10');
        const data = await res.json();
        if (!data.success) return;
        renderActivityFeed(data.activities);
    } catch(e) { console.error('Activity load error:', e); }
}

const sentimentConfig = {
    excellent: { bg: 'bg-emerald-100', text: 'text-emerald-700', icon: 'sentiment_very_satisfied', dot: 'bg-emerald-400', label: 'Excellent' },
    good:      { bg: 'bg-blue-100',    text: 'text-blue-700',    icon: 'sentiment_satisfied',      dot: 'bg-blue-400',    label: 'Good' },
    neutral:   { bg: 'bg-amber-100',   text: 'text-amber-700',   icon: 'sentiment_neutral',        dot: 'bg-amber-400',   label: 'Neutral' },
    poor:      { bg: 'bg-red-100',     text: 'text-red-700',     icon: 'sentiment_dissatisfied',   dot: 'bg-red-400',     label: 'Poor' },
};

const avatarColors = [
    'bg-[#064e3b]','bg-blue-600','bg-violet-600','bg-amber-600','bg-rose-600','bg-cyan-600','bg-indigo-600'
];
function avatarColor(str) {
    let h = 0;
    for (let i = 0; i < str.length; i++) h = str.charCodeAt(i) + ((h << 5) - h);
    return avatarColors[Math.abs(h) % avatarColors.length];
}
function initials(str) {
    return (str || 'R').split(' ').map(w => w[0]).slice(0,2).join('').toUpperCase();
}

function renderActivityFeed(activities) {
    const feed = document.getElementById('activityFeed');
    document.getElementById('activityCountLabel').innerText = activities.length;

    if (!activities || activities.length === 0) {
        feed.innerHTML = `
            <div class="flex flex-col items-center justify-center py-12 px-4 text-center">
                <span class="material-icons text-4xl text-gray-300 mb-3">inbox</span>
                <p class="text-sm font-semibold text-gray-400">No recent submissions</p>
                <p class="text-xs text-gray-300 mt-1">Check back soon</p>
            </div>`;
        return;
    }

    feed.innerHTML = activities.map((a, i) => {
        const cfg   = sentimentConfig[a.sentiment] || sentimentConfig.neutral;
        const color = avatarColor(a.office_name || 'O');
        const abbr  = initials(a.office_name || 'OF');
        const snippet = a.comments ? `<p class="text-[10px] text-gray-400 italic truncate mt-0.5">"${escHtml(a.comments)}"</p>` : '';

        return `
        <div class="activity-item p-3.5 flex items-start gap-3 hover:bg-gray-50/80 transition-colors cursor-default" style="animation-delay:${i * 0.05}s">
            <div class="relative flex-shrink-0">
                <div class="w-9 h-9 ${color} rounded-full flex items-center justify-center text-white text-[11px] font-extrabold shadow-sm">
                    ${abbr}
                </div>
                <span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 ${cfg.bg} rounded-full border-2 border-white flex items-center justify-center">
                    <span class="w-1.5 h-1.5 ${cfg.dot} rounded-full"></span>
                </span>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-start justify-between gap-1">
                    <p class="text-xs font-bold text-gray-800 truncate leading-tight">${escHtml(a.office_name)}</p>
                    <span class="text-[10px] font-bold ${cfg.text} ${cfg.bg} px-1.5 py-0.5 rounded-md flex-shrink-0 ml-1">${a.rating}★</span>
                </div>
                ${snippet}
                <p class="text-[10px] text-gray-400 mt-1 flex items-center gap-1">
                    <span class="material-icons text-[10px]">schedule</span>
                    ${escHtml(a.time_ago)}
                </p>
            </div>
        </div>`;
    }).join('');
}

function escHtml(str) {
    if (!str) return '';
    return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── Charts ──
const chartDefaults = {
    maintainAspectRatio: false,
    animation: { duration: 600, easing: 'easeOutQuart' }
};

function renderOfficeChart(data) {
    if (officeChart) officeChart.destroy();
    officeChart = new Chart(document.getElementById('officeChart'), {
        type: 'bar',
        data: {
            labels: data.officeLabels,
            datasets: [{
                label: 'Avg Rating',
                data: data.officeRatings,
                backgroundColor: data.officeRatings.map(v => v >= 4 ? '#059669' : v >= 3 ? '#3b82f6' : '#f59e0b'),
                borderRadius: 5,
                barThickness: 14
            }]
        },
        options: {
            ...chartDefaults,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: ctx => ` ${ctx.parsed.y} / 5` } }
            },
            scales: {
                y: { beginAtZero: true, max: 5, grid: { color: '#f1f5f9' },
                     ticks: { font: { size: 9 }, color: '#94a3b8' } },
                x: { grid: { display: false }, ticks: { font: { size: 8 }, color: '#94a3b8', maxRotation: 35 } }
            }
        }
    });
}

function renderPieChart(data) {
    if (pieChart) pieChart.destroy();
    pieChart = new Chart(document.getElementById('pieChart'), {
        type: 'doughnut',
        data: {
            labels: data.ratingLabels,
            datasets: [{
                data: data.ratingCounts,
                backgroundColor: ['#059669','#3b82f6','#f59e0b','#f43f5e','#94a3b8'],
                hoverOffset: 10,
                borderWidth: 0
            }]
        },
        options: {
            ...chartDefaults,
            cutout: '70%',
            plugins: {
                legend: { position: 'bottom', labels: { usePointStyle: true, padding: 10, font: { size: 9 } } },
                tooltip: { callbacks: { label: ctx => ` ${ctx.label}: ${ctx.parsed}` } }
            }
        }
    });
}

function renderLineChart(data) {
    if (lineChart) lineChart.destroy();
    lineChart = new Chart(document.getElementById('lineChart'), {
        type: 'line',
        data: {
            labels: data.days,
            datasets: [{
                label: 'Submissions',
                data: data.counts,
                borderColor: '#059669',
                backgroundColor: 'rgba(5,150,105,0.08)',
                fill: true,
                tension: 0.4,
                pointRadius: 2,
                pointBackgroundColor: '#059669',
                borderWidth: 2
            }]
        },
        options: {
            ...chartDefaults,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: ctx => ` ${ctx.parsed.y} submissions` } }
            },
            scales: {
                y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { font: { size: 9 }, color: '#94a3b8' } },
                x: { grid: { display: false }, ticks: { font: { size: 8 }, color: '#94a3b8', maxRotation: 35 } }
            }
        }
    });
}

// ── Table ──
function renderTable(responses) {
    let html = `<table id="responsesTable" class="w-full text-left text-sm border-collapse">
        <thead class="bg-gray-50/80 text-gray-500 text-[11px] font-extrabold uppercase tracking-widest">
            <tr>
                <th class="px-5 py-3.5">Timestamp</th>
                <th class="px-5 py-3.5">Office</th>
                <th class="px-5 py-3.5 text-center">Score</th>
                <th class="px-5 py-3.5">Comment</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">`;

    if (!responses || responses.length === 0) {
        html += `<tr><td colspan="4" class="px-5 py-10 text-center text-gray-400 font-semibold text-sm">
            <span class="material-icons block text-3xl mb-2 text-gray-300">inbox</span>
            No records found.
        </td></tr>`;
    } else {
        responses.forEach(r => {
            const score = parseInt(r.sq0) || 0;
            const scoreColor = score >= 4 ? 'bg-emerald-100 text-emerald-700' : score >= 3 ? 'bg-blue-100 text-blue-700' : 'bg-red-100 text-red-700';
            html += `<tr class="hover:bg-emerald-50/40 transition-colors">
                <td class="px-5 py-3.5 text-gray-500 font-mono text-xs">${r.created_at}</td>
                <td class="px-5 py-3.5">
                    <span class="inline-flex items-center gap-1 bg-gray-100 text-gray-700 text-xs font-bold px-2.5 py-1 rounded-lg">
                        <span class="material-icons text-[12px] text-gray-400">business</span>
                        ${escHtml(r.office_name)}
                    </span>
                </td>
                <td class="px-5 py-3.5 text-center">
                    <span class="${scoreColor} text-xs font-black px-2.5 py-1 rounded-lg">${score}★</span>
                </td>
                <td class="px-5 py-3.5 text-gray-400 italic text-xs truncate max-w-[180px]">${escHtml(r.comments) || '—'}</td>
            </tr>`;
        });
    }
    html += '</tbody></table>';
    document.getElementById('tableContainer').innerHTML = html;
}

// Table search
document.getElementById('searchInput').addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#responsesTable tbody tr').forEach(row => {
        row.style.display = row.innerText.toLowerCase().includes(q) ? '' : 'none';
    });
});

// Redirect helper
function redirectToResponses() {
    const params = new URLSearchParams();
    const o = document.getElementById('officeSelect').value;
    const f = document.getElementById('fromDate').value;
    const t = document.getElementById('toDate').value;
    if (o) params.append('office_id', o);
    if (f) params.append('from_date', f);
    if (t) params.append('to_date', t);
    window.location.href = 'survey_responses?' + params;
}

function handleLogout(e) {
    e.preventDefault();
    const ol = document.getElementById('logout-overlay');
    ol.classList.remove('hidden');
    setTimeout(() => { ol.classList.remove('opacity-0'); ol.classList.add('opacity-100'); }, 10);
    setTimeout(() => { window.location.href = 'logout.php'; }, 1200);
}

// ── Init ──
window.onload = () => {
    loadDashboard();
    loadRecentActivity();
    setInterval(() => {
        loadRecentActivity();
        loadDashboard();
    }, 30000);
};
</script>
</body>
</html>
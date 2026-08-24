<?php require_once 'includes/header.php'; startSession(); ?>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;800&family=Bormioli:wght@700&display=swap" rel="stylesheet">

<style>
    /* ── Use header CSS variables so light/dark mode works ── */
    .qr-page {
        background: var(--bg);
        color: var(--t1);
        font-family: var(--ff-body, 'Plus Jakarta Sans', sans-serif);
        min-height: 100%;
    }

    .glass-panel {
        background: var(--card);
        border: 1px solid var(--bd2);
        box-shadow: var(--shadow-md);
        backdrop-filter: blur(20px);
    }

    /* Gold Gradient — stays gold in both modes */
    .text-gold {
        background: linear-gradient(135deg, #f6d365 0%, #fda085 100%);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .btn-gold {
        background: linear-gradient(to bottom right, #bf953f, #fcf6ba, #b38728);
        color: #1a1a1a;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
        overflow: hidden;
    }
    .btn-gold:hover {
        transform: translateY(-3px);
        box-shadow: 0 0 30px rgba(191, 149, 63, 0.4);
        filter: brightness(1.1);
    }

    /* Labels / muted text — use theme vars */
    .qr-label    { color: var(--t3); }
    .qr-muted    { color: var(--t4); }
    .qr-sub      { color: var(--t2); }
    .qr-heading  { color: var(--t1); }

    /* Inputs — adapt to theme */
    .qr-input, .qr-select {
        background: var(--card2);
        border: 1px solid var(--bd2);
        color: var(--t1);
        transition: border-color .2s;
        outline: none;
    }
    .qr-input:focus, .qr-select:focus { border-color: var(--accent); }
    .qr-input::placeholder { color: var(--t4); }

    /* Preset buttons */
    .qr-preset {
        background: var(--card2);
        border: 1px solid var(--bd);
        transition: all .2s;
    }
    .qr-preset:hover {
        background: var(--accent-lt);
        border-color: var(--accent-bd);
    }
    .qr-preset:hover .preset-label { color: var(--accent); }
    .preset-label { color: var(--t3); font-size: 9px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; transition: color .2s; }

    /* Badge / pill */
    .qr-badge {
        background: var(--accent-lt);
        border: 1px solid var(--accent-bd);
        color: var(--accent);
    }
    .qr-url-pill {
        background: var(--card2);
        border: 1px solid var(--bd);
    }
    .qr-url-pill p { color: var(--accent); }

    /* Info box */
    .qr-info-box {
        background: var(--card2);
        border: 1px solid var(--bd);
    }
    .qr-info-icon {
        background: var(--accent-lt);
        color: var(--accent);
    }
    .qr-info-label { color: var(--t1); }
    .qr-info-text  { color: var(--t3); }
    .qr-base-url   { color: var(--accent2); font-family: monospace; }

    /* QR preview box — always white bg for scannability */
    #qrBox { background: #fff !important; }

    /* Decorative Orbs — subtle in light mode */
    .orb {
        position: absolute;
        width: 300px;
        height: 300px;
        border-radius: 50%;
        filter: blur(80px);
        z-index: -1;
        opacity: 0.08;
    }
    [data-theme="dark"] .orb { opacity: 0.15; }
</style>

<div class="qr-page relative min-h-screen overflow-hidden">
    <div class="orb bg-yellow-500 -top-20 -left-20"></div>
    <div class="orb bg-orange-600 bottom-0 right-0"></div>

    <div class="max-w-7xl mx-auto px-6 py-12">
        
        <div class="flex flex-col md:flex-row items-center justify-between mb-16 gap-8">
            <div class="text-center md:text-left">
                <div class="qr-badge inline-flex items-center gap-2 px-3 py-1 rounded-full mb-4">
                    <span class="w-2 h-2 rounded-full bg-yellow-500 animate-pulse"></span>
                    <span class="text-[10px] font-bold uppercase tracking-widest">ISU Jones Management</span>
                </div>
                <h1 class="qr-heading font-heading text-5xl md:text-7xl tracking-tighter mb-4">
                    Digital <span class="text-gold">Access</span>
                </h1>
                <p class="qr-muted max-w-md text-lg font-light leading-relaxed">
                    Create high-fidelity QR entry points for the upcoming pageant events and real-time tabulation portals.
                </p>
            </div>
            
            <div class="hidden lg:block w-32 h-px bg-gradient-to-r from-transparent via-yellow-500/30 to-transparent"></div>
            
            <div class="flex gap-4">
                <div class="text-right">
                    <p class="qr-muted text-[10px] uppercase font-bold tracking-widest">System Status</p>
                    <p class="qr-sub font-semibold">Active Node: PNUAT Pro</p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10">
            
            <div class="lg:col-span-7 space-y-8">
                <div class="glass-panel rounded-[2.5rem] p-10">
                    <div class="flex items-center justify-between mb-10">
                        <h2 class="qr-heading text-2xl font-bold flex items-center gap-3">
                            <i class="fas fa-sliders-h text-yellow-500"></i> Configuration
                        </h2>
                    </div>
                    
                    <div class="space-y-8">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                            <div class="space-y-2">
                                <label class="qr-label text-[11px] font-bold uppercase tracking-widest">Portal Destination</label>
                                <select id="qrPage" onchange="updQR()" class="qr-select w-full rounded-2xl p-4 appearance-none cursor-pointer">
                                    <option value="/">🏠 Home Hub</option>
                                    <option value="/leaderboard.php">🏅 Real-time Scores</option>
                                    <option value="/tabulation.php">📊 Tabulation Engine</option>
                                    <option value="/events.php">📋 Official Schedule</option>
                                    <option value="/results.php">🎯 Final Proclamations</option>
                                    <option value="https://isujones.ph/tabulation/pageant">👑 Pageant Main Portal</option>
                                </select>
                            </div>
                            <div class="space-y-2">
                                <label class="qr-label text-[11px] font-bold uppercase tracking-widest">Output Resolution</label>
                                <select id="qrSz" onchange="refQR()" class="qr-select w-full rounded-2xl p-4 appearance-none cursor-pointer">
                                    <option value="150">Compact Web (150px)</option>
                                    <option value="300" selected>Print Standard (300px)</option>
                                    <option value="600">Ultra High-Res (600px)</option>
                                </select>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <label class="qr-label text-[11px] font-bold uppercase tracking-widest">Custom Target URL</label>
                            <input type="text" id="qrUrl" placeholder="https://..." class="qr-input w-full rounded-2xl p-4 font-mono text-sm" oninput="refQR()">
                        </div>

                        <button onclick="dlQR('qrBox')" class="btn-gold w-full py-5 rounded-2xl font-black uppercase tracking-[0.2em] text-xs shadow-2xl">
                            Export Digital Asset
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
                    <?php 
                    $presets = [
                        'https://isujones.ph/tabulation/pageant' => ['👑', 'Pageant'],
                        '/leaderboard' => ['🏅', 'Scores'],
                        '/tabulation' => ['📊', 'Tabs'],
                        '/results' => ['🎯', 'Finals'],
                        '/' => ['🏠', 'Home']
                    ];
                    foreach($presets as $pg => [$ic, $lb]): ?>
                        <button onclick="setP('<?=$pg?>')" class="qr-preset p-5 rounded-3xl group flex flex-col items-center gap-2">
                            <span class="text-2xl transition-transform group-hover:scale-125 duration-300"><?=$ic?></span>
                            <span class="preset-label"><?=$lb?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="lg:col-span-5">
                <div class="sticky top-12">
                    <div class="glass-panel rounded-[2.5rem] p-12 text-center relative overflow-hidden">
                        <div class="absolute -top-10 -right-10 w-32 h-32 bg-yellow-500/20 blur-[60px]"></div>
                        
                        <h2 class="qr-muted text-[10px] font-black uppercase tracking-[0.4em] mb-12">Asset Preview</h2>
                        
                        <div class="relative inline-block">
                            <div class="absolute -inset-4 bg-gradient-to-tr from-yellow-500/20 to-orange-500/20 blur-lg rounded-[2rem]"></div>
                            <div id="qrBox" class="relative bg-white p-8 rounded-[2rem] shadow-2xl inline-block transform transition-transform hover:scale-105 duration-500">
                                </div>
                        </div>

                        <div class="mt-12 space-y-4">
                            <div class="qr-url-pill inline-block px-4 py-2 rounded-full">
                                <p id="qrLbl" class="text-xs font-mono truncate max-w-[250px]" style="color:var(--accent);"></p>
                            </div>
                            <p class="qr-muted text-[11px] leading-relaxed px-8">
                                Verified secure link. Scannable via any standard mobile imaging device.
                            </p>
                        </div>
                    </div>

                    <div class="qr-info-box mt-8 p-6 rounded-3xl">
                        <div class="flex items-center gap-4">
                            <div class="qr-info-icon w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-info-circle"></i>
                            </div>
                            <p class="qr-info-text text-[10px] leading-tight">
                                <span class="qr-info-label font-bold block mb-1 uppercase tracking-widest">Network Logic</span>
                                Current Base: <span class="qr-base-url"><?=BASE_URL?></span>. Modify in environment variables for production.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const base = '<?=BASE_URL?>';
    
    function setP(p) {
        // If it's a full URL (like the pageant one), don't append base
        const finalUrl = p.startsWith('http') ? p : base + p;
        document.getElementById('qrUrl').value = finalUrl; 
        refQR(); 
    }

    function updQR() { 
        const p = document.getElementById('qrPage').value; 
        const finalUrl = p.startsWith('http') ? p : base + p;
        document.getElementById('qrUrl').value = finalUrl; 
        refQR(); 
    }

    function refQR() { 
        const url = document.getElementById('qrUrl').value || base + '/'; 
        const sz = parseInt(document.getElementById('qrSz').value); 
        document.getElementById('qrLbl').textContent = url; 
        
        // Ensure makeQR function is defined in your footer/global JS
        if (typeof makeQR === "function") {
            makeQR('qrBox', url, sz); 
        }
    }

    window.addEventListener('load', () => { 
        document.getElementById('qrUrl').value = base + '/'; 
        refQR(); 
    });
</script>

<?php require_once 'includes/footer.php'; ?>
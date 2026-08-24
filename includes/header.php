<?php
require_once __DIR__.'/../includes/auth.php';
startSession();
$me   = me();
$pg   = basename($_SERVER['PHP_SELF'],'.php');
$B    = BASE_URL;
$isSA = isSuperAdmin();
$isJG = isJudge();
$isPJ = isPageantJudge();
$isAdmin = $isSA;
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title><?php echo IS_PAGEANT_MODE ? htmlspecialchars(EVENT_TITLE).' | '.htmlspecialchars(SCHOOL_NAME) : htmlspecialchars(SITE_NAME).' | '.htmlspecialchars(SCHOOL_NAME); ?></title>
<script>(function(){var t=localStorage.getItem('theme')||'light';document.documentElement.setAttribute('data-theme',t);})();</script>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700;800;900&family=DM+Sans:wght@400;500;600;700&family=Bebas+Neue&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
<style>
/* ═══════════════════════════════════════════════
   CSS VARIABLES — LIGHT / DARK
═══════════════════════════════════════════════ */
:root,[data-theme="light"]{
  --bg:#f0fdf4;--bg2:#fff;--bg3:#f8fafc;--card:#fff;--card2:#f8fafc;
  --bd:#e2e8f0;--bd2:#cbd5e1;--bd3:#94a3b8;
  --t1:#0f172a;--t2:#374151;--t3:#64748b;--t4:#94a3b8;
  --accent:#16a34a;--accent2:#15803d;--accent-lt:#f0fdf4;--accent-bd:#bbf7d0;--accent-glow:rgba(22,163,74,.25);
  --sb-bg:#064e3b;--sb-label:rgba(52,211,153,.7);--sb-active:rgba(52,211,153,.14);--sb-border:#34d399;
  --tb-bg:#fff;--tb-bd:#e2e8f0;--tb-accent:linear-gradient(90deg,#064e3b,#059669,#34d399);
  --g:#16a34a;--gd:#14532d;--gl:#f0fdf4;--gb:#bbf7d0;
  --border:#e2e8f0;--tx:#0f172a;--muted:#64748b;--sub:#94a3b8;
  --surface:#fff;--sf2:#f8fafc;--sf3:#f1f5f9;
  --ink:#0f172a;--ink-2:#1e293b;--ink-3:#475569;--ink-4:#94a3b8;--ink-5:#cbd5e1;
  --shadow-card:0 1px 4px rgba(0,0,0,.06);--shadow-md:0 4px 16px rgba(0,0,0,.08),0 2px 6px rgba(0,0,0,.04);
  --ff-head:'Barlow Condensed',sans-serif;--ff-body:'DM Sans',sans-serif;
  --bnav-h:64px;
}
[data-theme="dark"]{
  --bg:#080b12;--bg2:#0d1120;--bg3:#111827;--card:#131928;--card2:#182030;
  --bd:rgba(255,255,255,.08);--bd2:rgba(255,255,255,.13);--bd3:rgba(255,255,255,.2);
  --t1:#f0f4ff;--t2:#8b95b0;--t3:#4a5568;--t4:#2d3748;
  --accent:#f5a623;--accent2:#d97706;--accent-lt:rgba(245,166,35,.1);--accent-bd:rgba(245,166,35,.3);--accent-glow:rgba(245,166,35,.3);
  --sb-bg:#131928;--sb-label:rgba(245,166,35,.5);--sb-active:rgba(245,166,35,.1);--sb-border:#f5a623;
  --tb-bg:#131928;--tb-bd:rgba(255,255,255,.08);--tb-accent:linear-gradient(90deg,#d97706,#f5a623,rgba(245,166,35,.3));
  --g:#f5a623;--gd:#92400e;--gl:rgba(245,166,35,.08);--gb:rgba(245,166,35,.25);
  --border:rgba(255,255,255,.08);--tx:#f0f4ff;--muted:#8b95b0;--sub:#4a5568;
  --surface:#131928;--sf2:#182030;--sf3:#111827;
  --ink:#f0f4ff;--ink-2:#8b95b0;--ink-3:#8b95b0;--ink-4:#4a5568;--ink-5:#2d3748;
  --shadow-card:0 2px 12px rgba(0,0,0,.4);--shadow-md:0 4px 24px rgba(0,0,0,.5);
}

/* ═══════════════════════════════════════════════
   RESET & BASE
═══════════════════════════════════════════════ */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;-webkit-tap-highlight-color:transparent;font-family:var(--ff-body,'DM Sans',sans-serif);transition-property:background-color,border-color,color,box-shadow;transition-duration:.25s;transition-timing-function:ease;}
html{height:100%;}
body{background:var(--bg);color:var(--t1);}
.fd{font-family:'Bebas Neue',sans-serif;}

/* ═══════════════════════════════════════════════
   THEME TOGGLE
═══════════════════════════════════════════════ */
.theme-toggle{width:34px;height:34px;border-radius:9px;border:1.5px solid var(--bd2);background:var(--card);color:var(--t2);display:flex;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0;position:relative;z-index:10;pointer-events:auto;-webkit-user-select:none;user-select:none;transition:border-color .18s,color .18s,background .18s;}
.theme-toggle:hover{border-color:var(--accent);color:var(--accent);background:var(--accent-lt);}
.theme-toggle .icon-sun{display:none;pointer-events:none;}
.theme-toggle .icon-moon{display:flex;pointer-events:none;}
[data-theme="dark"] .theme-toggle .icon-sun{display:flex;pointer-events:none;}
[data-theme="dark"] .theme-toggle .icon-moon{display:none;}

/* ═══════════════════════════════════════════════
   LIVE DOT
═══════════════════════════════════════════════ */
.ld{width:6px;height:6px;border-radius:50%;background:#10b981;animation:ldp 1.6s ease-in-out infinite;flex-shrink:0;display:inline-block;}
@keyframes ldp{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.3;transform:scale(.55)}}
.live-pill{display:flex;align-items:center;gap:5px;background:var(--accent-lt);border:1px solid var(--accent-bd);border-radius:999px;padding:5px 10px;flex-shrink:0;}

/* ═══════════════════════════════════════════════
   LOGOUT OVERLAY
═══════════════════════════════════════════════ */
#logout-overlay{display:none;position:fixed;inset:0;background:var(--bg);z-index:9999;flex-direction:column;align-items:center;justify-content:center;opacity:0;transition:opacity .4s;}
@keyframes _sp{to{transform:rotate(360deg)}}

/* ═══════════════════════════════════════════════
   ██████████  ADMIN SIDEBAR LAYOUT  ██████████
═══════════════════════════════════════════════ */
.app-shell{display:flex;height:100vh;overflow:hidden;}

/* Sidebar */
#sidebar{width:256px;background:var(--sb-bg);border-right:1px solid var(--bd);color:#fff;display:flex;flex-direction:column;flex-shrink:0;transition:width .3s cubic-bezier(.4,0,.2,1),left .3s cubic-bezier(.4,0,.2,1),background-color .25s;overflow:hidden;z-index:50;box-shadow:4px 0 28px rgba(0,0,0,.25);}
#sidebar.collapsed{width:68px;}
#sidebar.collapsed .s-navtext,#sidebar.collapsed .s-brand-text,#sidebar.collapsed .s-section-label{display:none;}
#sidebar.collapsed .s-navlink{justify-content:center;padding-left:0;padding-right:0;}
#sidebar.collapsed .s-icon{margin:0;width:68px;}
.s-head{padding:14px;border-bottom:1px solid rgba(255,255,255,.08);display:flex;justify-content:space-between;align-items:center;flex-shrink:0;gap:8px;}
.s-logo{width:40px;height:40px;background:#fff;border-radius:11px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;padding:3px;box-shadow:0 4px 14px var(--accent-glow);border:2px solid #34d399;}
[data-theme="dark"] .s-logo{background:rgba(255,255,255,.12);border-color:var(--accent);}
.s-logo img{width:100%;height:100%;object-fit:contain;border-radius:7px;display:block;}
.s-toggle{background:rgba(255,255,255,.1);border:none;color:#fff;width:30px;height:30px;border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background .2s;flex-shrink:0;}
.s-toggle:hover{background:rgba(255,255,255,.2);}
.s-nav{flex:1;padding:6px 0;overflow-y:auto;overflow-x:hidden;scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.1) transparent;}
.s-nav::-webkit-scrollbar{width:3px;}
.s-nav::-webkit-scrollbar-thumb{background:rgba(255,255,255,.15);border-radius:4px;}
.s-section-label{padding:14px 18px 5px;font-family:var(--ff-head);font-size:9px;font-weight:800;color:var(--sb-label);text-transform:uppercase;letter-spacing:2.5px;white-space:nowrap;}
.s-navlink{display:flex;align-items:center;padding:11px 14px;border-left:3px solid transparent;text-decoration:none;color:rgba(255,255,255,.55);transition:all .15s;white-space:nowrap;gap:0;}
.s-navlink:hover{background:rgba(255,255,255,.07);color:#fff;}
.s-navlink.active{background:var(--sb-active);border-left-color:var(--sb-border);color:#fff;}
[data-theme="dark"] .s-navlink.active{color:var(--accent);}
.s-icon{font-size:20px;flex-shrink:0;width:38px;display:flex;align-items:center;justify-content:center;color:inherit;}
.s-navtext{font-size:13px;font-weight:600;}
.s-foot{padding:10px 12px;border-top:1px solid rgba(255,255,255,.08);flex-shrink:0;}
.s-user-card{display:flex;align-items:center;gap:10px;padding:10px 11px;background:rgba(255,255,255,.07);border-radius:10px;margin-bottom:7px;overflow:hidden;}
.s-user-av{width:32px;height:32px;border-radius:50%;background:var(--accent);color:var(--sb-bg);font-family:var(--ff-head);font-size:14px;font-weight:900;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
[data-theme="light"] .s-user-av{background:#34d399;color:#064e3b;}
.s-logout{display:flex;align-items:center;padding:9px 12px;border-radius:10px;text-decoration:none;color:rgba(255,255,255,.5);transition:all .14s;width:100%;background:none;border:none;cursor:pointer;}
.s-logout:hover{background:rgba(239,68,68,.15);color:#f87171;}

/* Admin topbar */
.s-main{flex:1;display:flex;flex-direction:column;min-width:0;overflow:hidden;}
.header-accent{height:2px;background:var(--tb-accent);flex-shrink:0;}
.s-topbar{background:var(--tb-bg);border-bottom:1px solid var(--tb-bd);padding:0 16px;height:52px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;box-shadow:0 1px 8px rgba(0,0,0,.08);gap:8px;}
.s-topbar-title{font-family:var(--ff-head);font-size:17px;font-weight:900;letter-spacing:.5px;color:var(--t1);line-height:1.2;}
.s-topbar-sub{font-size:9px;color:var(--t3);font-weight:700;font-family:var(--ff-head);text-transform:uppercase;letter-spacing:1.5px;}
.s-page{flex:1;overflow-y:auto;padding:20px;background:var(--bg);}

/* Mobile overlay */
#s-mob-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:49;backdrop-filter:blur(4px);}
.s-mob-btn{display:none;background:none;border:none;cursor:pointer;color:var(--t2);padding:4px;border-radius:8px;flex-shrink:0;}
.s-mob-btn:hover{color:var(--t1);background:var(--bd);}

/* Admin topbar right items — hide some on small screens */
.tb-clock{display:flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:var(--t3);background:var(--card2);border:1px solid var(--bd2);border-radius:999px;padding:5px 12px;}
.tb-user{display:flex;align-items:center;gap:7px;background:var(--card2);border:1px solid var(--bd2);border-radius:999px;padding:5px 12px;}

@media(max-width:768px){
  /* Sidebar: hidden off-screen, slides in */
  #sidebar{position:fixed;left:-270px;top:0;height:100vh;width:256px !important;z-index:50;}
  #sidebar.mob-open{left:0;}
  #s-mob-overlay.show{display:block;}
  /* Un-collapse sidebar when open on mobile */
  #sidebar.collapsed .s-navtext,
  #sidebar.collapsed .s-brand-text,
  #sidebar.collapsed .s-section-label{display:block !important;}
  #sidebar.collapsed .s-navlink{justify-content:flex-start !important;padding-left:14px !important;}
  #sidebar.collapsed .s-icon{width:38px !important;}
  .s-mob-btn{display:flex !important;}
  .s-page{padding:14px 12px;}
  .s-topbar{padding:0 10px;height:48px;}
  .s-topbar-title{font-size:15px;}
  /* Hide clock + user chip on small admin topbar */
  .tb-clock{display:none !important;}
  .tb-user-name{display:none;}
  .tb-user{padding:4px 8px;}
}
@media(max-width:480px){
  .s-page{padding:10px 8px;}
}

/* ═══════════════════════════════════════════════
   ██████████  PUBLIC / JUDGE NAVBAR  ██████████
═══════════════════════════════════════════════ */
.nav-layout{display:flex;flex-direction:column;min-height:100vh;}
.nav-accent{height:2px;background:var(--tb-accent);flex-shrink:0;position:sticky;top:0;z-index:101;}
.navbar{background:var(--tb-bg);border-bottom:1px solid var(--tb-bd);position:sticky;top:2px;z-index:100;box-shadow:0 2px 16px rgba(0,0,0,.1);}
.nav-inner{max-width:1440px;margin:0 auto;padding:0 20px;height:54px;display:flex;align-items:center;gap:8px;}

/* Brand */
.nav-brand{display:flex;align-items:center;gap:9px;text-decoration:none;flex-shrink:0;}
.nav-brand-ic{width:34px;height:34px;border-radius:10px;background:#fff;display:flex;align-items:center;justify-content:center;box-shadow:0 3px 12px var(--accent-glow);overflow:hidden;padding:2px;border:1.5px solid var(--accent-bd);flex-shrink:0;}
[data-theme="dark"] .nav-brand-ic{background:rgba(255,255,255,.1);border-color:var(--accent-bd);}
.nav-brand-ic img{width:100%;height:100%;object-fit:contain;border-radius:7px;display:block;}
.nav-brand-txt .nn{font-family:var(--ff-head);font-size:17px;font-weight:900;letter-spacing:2px;color:var(--t1);line-height:1;}
.nav-brand-txt .ss{font-family:var(--ff-head);font-size:9px;font-weight:700;color:var(--accent);letter-spacing:2px;line-height:1.3;text-transform:uppercase;}

/* Desktop nav links (hidden on mobile) */
.nav-links{display:flex;align-items:center;gap:2px;flex:1;justify-content:center;overflow-x:auto;scrollbar-width:none;}
.nav-links::-webkit-scrollbar{display:none;}
.nl{display:flex;align-items:center;gap:5px;padding:7px 11px;border-radius:10px;font-size:13px;font-weight:600;color:var(--t3);text-decoration:none;transition:all .14s;white-space:nowrap;}
.nl:hover{color:var(--accent);background:var(--accent-lt);}
.nl.on{color:var(--accent);background:var(--accent-lt);border:1px solid var(--accent-bd);font-weight:700;}
.nl .material-icons{font-size:16px;}
.nav-right{display:flex;align-items:center;gap:6px;flex-shrink:0;}

/* Judge chip */
.uchip-nav{display:flex;align-items:center;gap:6px;background:var(--card2);border:1px solid var(--bd2);border-radius:999px;padding:5px 11px;}
.nav-av{width:24px;height:24px;border-radius:50%;background:var(--accent);color:var(--sb-bg);font-family:var(--ff-head);font-size:11px;font-weight:900;display:flex;align-items:center;justify-content:center;flex-shrink:0;}

/* Hamburger — hidden desktop, shown mobile */
.nav-ham{display:none;background:var(--card);border:1.5px solid var(--bd2);cursor:pointer;color:var(--t2);padding:5px 7px;border-radius:9px;align-items:center;justify-content:center;flex-shrink:0;}
.nav-ham:hover{color:var(--t1);background:var(--card2);}

/* Dropdown drawer */
#nav-drawer{display:none;border-top:1px solid var(--bd);background:var(--card2);padding:10px 14px 14px;}
#nav-drawer.open{display:block;}
.drawer-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:4px;}
.drawer-link{display:flex;flex-direction:column;align-items:center;gap:4px;padding:11px 6px;border-radius:11px;font-size:10.5px;font-weight:600;color:var(--t3);text-decoration:none;text-align:center;transition:all .13s;}
.drawer-link:hover,.drawer-link.on{color:var(--accent);background:var(--accent-lt);}
.drawer-link .material-icons{font-size:22px;}

/* Judge banner */
.judge-banner{background:rgba(59,130,246,.1);border-bottom:1px solid rgba(59,130,246,.18);color:#93c5fd;padding:9px 16px;font-size:12.5px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.judge-banner strong{color:var(--t1);}

/* Page content area */
.nav-page{flex:1;max-width:1440px;width:100%;margin:0 auto;padding:24px 22px;}

/* ── Mobile bottom nav bar (viewers/judges only) ── */
.mob-bot-nav{display:none;position:fixed;bottom:0;left:0;right:0;z-index:98;background:var(--tb-bg);border-top:1px solid var(--tb-bd);box-shadow:0 -4px 20px rgba(0,0,0,.12);padding:0;height:var(--bnav-h);safe-area-inset-bottom:env(safe-area-inset-bottom);}
.mob-bot-inner{display:flex;align-items:stretch;height:100%;}
.mob-bot-link{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;text-decoration:none;color:var(--t3);font-size:9.5px;font-weight:700;font-family:var(--ff-head);letter-spacing:.5px;text-transform:uppercase;padding:6px 2px;transition:color .13s;position:relative;}
.mob-bot-link .material-icons{font-size:22px;transition:color .13s;}
.mob-bot-link.on{color:var(--accent);}
.mob-bot-link.on::after{content:'';position:absolute;top:0;left:20%;right:20%;height:2.5px;background:var(--accent);border-radius:0 0 4px 4px;}
.mob-bot-link:active{background:var(--accent-lt);}

@media(max-width:768px){
  .nav-links{display:none;}
  /* Hide hamburger + drawer on mobile — bottom nav handles navigation */
  .nav-ham{display:none !important;}
  #nav-drawer{display:none !important;}
  #uchip-nav-wrap{display:none !important;}
  .nav-inner{padding:0 12px;height:50px;gap:6px;}
  .nav-brand-txt .nn{font-size:14px;letter-spacing:1.5px;}
  .nav-brand-txt .ss{font-size:8px;letter-spacing:1.5px;}
  .nav-brand-ic{width:30px;height:30px;}
  .live-pill span:last-child{display:none;}
  /* Show bottom nav on mobile */
  .mob-bot-nav{display:block;}
  /* Add bottom padding so page content isn't hidden behind bottom nav */
  .nav-page{padding:12px 10px calc(var(--bnav-h) + 16px);}
  .drawer-grid{grid-template-columns:repeat(4,1fr);}
}
@media(max-width:480px){
  .nav-page{padding:10px 8px calc(var(--bnav-h) + 12px);}
  .drawer-grid{grid-template-columns:repeat(3,1fr);}
}

/* ═══════════════════════════════════════════════
   SHARED COMPONENTS
═══════════════════════════════════════════════ */
.c{background:var(--card);border-radius:16px;border:1px solid var(--bd);box-shadow:var(--shadow-card);}
.c-lift{transition:all .2s;}
.c-lift:hover{box-shadow:var(--shadow-md);transform:translateY(-2px);}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:9px 17px;border-radius:10px;font-weight:600;font-size:13.5px;cursor:pointer;border:none;transition:all .15s;text-decoration:none;white-space:nowrap;line-height:1.2;}
.btn svg{width:14px;height:14px;flex-shrink:0;}
.btn-p{background:var(--accent);color:#fff;}
.btn-p:hover{background:var(--accent2);box-shadow:0 4px 14px var(--accent-glow);transform:translateY(-1px);}
.btn-o{background:var(--card);color:var(--t2);border:1.5px solid var(--bd2);}
.btn-o:hover{border-color:var(--accent-bd);color:var(--accent);background:var(--accent-lt);}
.btn-d{background:rgba(239,68,68,.15);color:#fca5a5;border:1.5px solid rgba(239,68,68,.25);}
.btn-d:hover{background:rgba(239,68,68,.25);}
.btn-g{background:var(--card2);color:var(--t2);border:1.5px solid var(--bd2);}
.btn-g:hover{background:var(--card);color:var(--t1);}
.btn-b{background:rgba(59,130,246,.15);color:#93c5fd;border:1.5px solid rgba(59,130,246,.25);}
.btn-b:hover{background:rgba(59,130,246,.25);}
.btn-sm{padding:7px 13px;font-size:12.5px;border-radius:9px;}
.btn-sm svg{width:13px;height:13px;}
.btn-xs{padding:5px 9px;font-size:11.5px;border-radius:7px;}
.btn-xs svg{width:12px;height:12px;}
.inp{width:100%;background:var(--card);border:1.5px solid var(--bd2);border-radius:10px;padding:10px 14px;font-size:14px;color:var(--t1);outline:none;transition:border .12s,box-shadow .12s;}
.inp:focus{border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-lt);}
.inp::placeholder{color:var(--t3);}
select.inp{appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:36px;}
select.inp option{background:var(--card);color:var(--t1);}
.inp-score{width:100%;background:var(--card);border:2px solid var(--bd2);border-radius:12px;padding:14px;font-size:24px;font-weight:800;text-align:center;outline:none;transition:border .12s,box-shadow .12s;color:var(--t1);}
.inp-score:focus{border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-lt);}
.lbl{display:block;font-size:11.5px;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.7px;margin-bottom:6px;}
.tbl{width:100%;border-collapse:collapse;}
.tbl thead tr{background:var(--card2);border-bottom:1.5px solid var(--bd2);}
.tbl th{padding:11px 14px;text-align:left;font-size:11px;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.8px;white-space:nowrap;}
.tbl td{padding:12px 14px;border-bottom:1px solid var(--bd);vertical-align:middle;font-size:14px;color:var(--t1);}
.tbl tbody tr:hover td{background:var(--accent-lt);}
.tbl tbody tr:last-child td{border-bottom:none;}
.tag{display:inline-flex;align-items:center;gap:3px;padding:3px 9px;border-radius:6px;font-size:11px;font-weight:600;border:1px solid transparent;white-space:nowrap;}
.tg{background:rgba(16,185,129,.12);color:#6ee7b7;border-color:rgba(16,185,129,.25);}
.tb{background:rgba(59,130,246,.12);color:#93c5fd;border-color:rgba(59,130,246,.25);}
.ta{background:rgba(245,166,35,.12);color:#fcd34d;border-color:rgba(245,166,35,.25);}
.tr{background:rgba(239,68,68,.12);color:#fca5a5;border-color:rgba(239,68,68,.25);}
.tgr{background:var(--card2);color:var(--t3);border-color:var(--bd2);}
.tp{background:rgba(139,92,246,.12);color:#c4b5fd;border-color:rgba(139,92,246,.25);}
[data-theme="light"] .tg{background:#dcfce7;color:#15803d;border-color:#bbf7d0;}
[data-theme="light"] .tb{background:#dbeafe;color:#1d4ed8;border-color:#bfdbfe;}
[data-theme="light"] .ta{background:#fef3c7;color:#92400e;border-color:#fde68a;}
[data-theme="light"] .tr{background:#fee2e2;color:#b91c1c;border-color:#fca5a5;}
[data-theme="light"] .tgr{background:#f1f5f9;color:#475569;border-color:#e2e8f0;}
[data-theme="light"] .tp{background:#ede9fe;color:#5b21b6;border-color:#ddd6fe;}
.mdl{display:none;position:fixed;inset:0;background:rgba(5,8,18,.75);z-index:1000;align-items:center;justify-content:center;padding:12px;backdrop-filter:blur(10px);}
.mdl.on{display:flex;animation:ms .2s ease;}
.mbox{background:var(--card);border:1px solid var(--bd2);border-radius:20px;width:100%;max-height:92vh;overflow-y:auto;box-shadow:0 30px 80px rgba(0,0,0,.4);}
.mbox::-webkit-scrollbar{width:5px;}
.mbox::-webkit-scrollbar-thumb{background:var(--bd2);border-radius:4px;}
@keyframes ms{from{opacity:0;transform:scale(.97) translateY(6px)}to{opacity:1;transform:none}}
.mhead{display:flex;align-items:center;justify-content:space-between;padding:18px 22px;border-bottom:1px solid var(--bd);position:sticky;top:0;background:var(--card);z-index:1;border-radius:20px 20px 0 0;backdrop-filter:blur(12px);}
.mtitle{font-family:var(--ff-head);font-size:17px;font-weight:900;color:var(--t1);letter-spacing:.3px;}
.mclose{width:32px;height:32px;border-radius:9px;border:1.5px solid var(--bd2);background:var(--card2);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--t2);transition:all .13s;flex-shrink:0;}
.mclose:hover{background:rgba(239,68,68,.15);border-color:rgba(239,68,68,.3);color:#fca5a5;}
.mbody{padding:22px;}
.progress{height:5px;background:var(--bd2);border-radius:99px;overflow:hidden;}
.pf{height:100%;border-radius:99px;transition:width 1s ease;}
.sb{display:inline-flex;align-items:center;justify-content:center;min-width:38px;padding:5px 10px;border-radius:8px;font-weight:800;font-size:14px;font-family:var(--ff-head);}
.sw{background:rgba(16,185,129,.15);color:#6ee7b7;border:1.5px solid rgba(16,185,129,.3);}
.sl{background:rgba(239,68,68,.12);color:#fca5a5;border:1.5px solid rgba(239,68,68,.25);}
.sd{background:rgba(245,166,35,.12);color:#fbbf24;border:1.5px solid rgba(245,166,35,.25);}
[data-theme="light"] .sw{background:#dcfce7;color:#15803d;border-color:#86efac;}
[data-theme="light"] .sl{background:#fee2e2;color:#b91c1c;border-color:#fca5a5;}
[data-theme="light"] .sd{background:#fef3c7;color:#92400e;border-color:#fde68a;}
.pcard{border:2px solid var(--bd2);border-radius:14px;padding:14px;cursor:pointer;transition:all .15s;background:var(--card);display:flex;align-items:center;gap:12px;}
.pcard:hover{border-color:var(--accent-bd);background:var(--accent-lt);}
.pcard.sel{border-color:var(--accent);background:var(--accent-lt);box-shadow:0 0 0 3px var(--accent-lt);}
.step{width:26px;height:26px;border-radius:50%;font-size:12px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:all .2s;font-family:var(--ff-head);}
.s-act{background:var(--accent);color:var(--sb-bg);}
.s-don{background:rgba(16,185,129,.2);color:#6ee7b7;}
.s-off{background:var(--card2);color:var(--t3);}
[data-theme="light"] .s-don{background:#dcfce7;color:#15803d;}
.score-section{background:var(--accent-lt);border:2px solid var(--accent-bd);border-radius:14px;padding:18px;}
.toast{position:fixed;bottom:20px;left:50%;transform:translateX(-50%) translateY(20px);z-index:9999;pointer-events:none;opacity:0;transition:all .25s ease;width:calc(100% - 32px);max-width:340px;}
.toast.on{opacity:1;transform:translateX(-50%) translateY(0);}
.toast-box{display:flex;align-items:center;gap:10px;padding:13px 18px;border-radius:14px;box-shadow:0 8px 32px rgba(0,0,0,.35);font-size:14px;font-weight:600;color:#fff;background:var(--card2);border:1px solid var(--bd2);backdrop-filter:blur(12px);}

/* Mobile responsive misc */
@media(max-width:640px){
  .grid-2-mobile{grid-template-columns:1fr !important;}
  .mbox{border-radius:16px 16px 0 0;max-height:96vh;margin-top:auto;}
  .mdl{align-items:flex-end;padding:0;}
  .btn{padding:8px 14px;font-size:13px;}
  .btn-sm{padding:6px 12px;font-size:12px;}
}
@media(max-width:768px){
  table{font-size:13px;}
  .tbl th,.tbl td{padding:10px 10px;}
  .mobile-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;}
  .mobile-scroll table{min-width:480px;}
}
@media print{
  #sidebar,.navbar,.nav-accent,#nav-drawer,.s-topbar,.header-accent,.theme-toggle,.mob-bot-nav{display:none !important;}
  .app-shell,.nav-layout{display:block !important;}
  .s-main,.s-page,.nav-page{overflow:visible !important;padding:0 !important;}
  body{background:#fff !important;color:#000 !important;}
}
</style>
</head>
<body>

<?php if($isAdmin): ?>
<!-- ══════════════════════════════════════════
     ADMIN — SIDEBAR LAYOUT
══════════════════════════════════════════ -->
<div class="app-shell">
<aside id="sidebar">
  <div class="s-head">
    <div style="display:flex;align-items:center;gap:10px;overflow:hidden;min-width:0;" class="s-brand-text">
      <div class="s-logo">
        <img src="<?=$B?>/images/isu logo.jpeg" alt="ISU Logo">
      </div>
      <div style="overflow:hidden;min-width:0;">
        <div style="font-family:var(--ff-head);font-size:17px;font-weight:900;letter-spacing:2px;color:#fff;line-height:1.1;white-space:nowrap;">TABULATION</div>
        <div style="font-family:var(--ff-head);font-size:9px;font-weight:800;color:var(--sb-border);letter-spacing:2px;text-transform:uppercase;white-space:nowrap;"><?=SCHOOL_SHORT?> <?=SITE_YEAR?></div>
      </div>
    </div>
    <button class="s-toggle" id="sidebarToggle" type="button" aria-label="Toggle sidebar">
      <span class="material-icons" style="font-size:18px;">menu</span>
    </button>
  </div>
  <nav class="s-nav">
    <?php
    $sIcons=['Dashboard'=>'dashboard','Standings'=>'emoji_events','Tabulation'=>'table_chart','Events'=>'event','Results'=>'bar_chart','Scores'=>'sports_score','Pageant'=>'auto_awesome','Teams'=>'groups','Register'=>'how_to_reg','Users'=>'manage_accounts','QR'=>'qr_code_2','Settings'=>'settings','History'=>'history','Reveal'=>'celebration','Reveals'=>'visibility',TERM_TEAMS=>'groups'];
    $sLinks=IS_PAGEANT_MODE
      ?['/'=>'Dashboard','/pageant'=>'Pageant','/results'=>'Results','/admin/teams'=>TERM_TEAMS,'/admin/registrations'=>'Register','/admin/users'=>'Users','/admin/reveal'=>'Reveal','/admin/settings'=>'Settings']
      :(IS_SOCIO_PAGEANT_MODE||IS_SPORTS_PAGEANT_MODE
        ?['/'=>'Dashboard','/leaderboard'=>'Standings','/tabulation'=>'Tabulation','/events'=>'Events','/results'=>'Results','/scores'=>'Scores','/pageant'=>'Pageant','/history'=>'History','/admin/teams'=>'Teams','/admin/registrations'=>'Register','/admin/users'=>'Users','/qr'=>'QR','/admin/reveals'=>'Reveals','/admin/settings'=>'Settings']
        :['/'=>'Dashboard','/leaderboard'=>'Standings','/tabulation'=>'Tabulation','/events'=>'Events','/results'=>'Results','/scores'=>'Scores','/pageant'=>'Pageant','/history'=>'History','/admin/teams'=>'Teams','/admin/registrations'=>'Register','/admin/users'=>'Users','/qr'=>'QR','/admin/reveals'=>'Reveals','/admin/settings'=>'Settings']);
    $adminHrefs=['/admin/teams','/admin/registrations','/admin/users','/qr','/admin/reveals','/admin/settings'];
    $shownMain=false;$shownAdmin=false;
    foreach($sLinks as $href=>$label):
      $on=$pg===basename($href,'.php')||($pg==='index'&&$href==='/');
      $isAdm=in_array($href,$adminHrefs);
      if(!$isAdm&&!$shownMain){$shownMain=true;echo '<div class="s-section-label">Navigation</div>';}
      if($isAdm&&!$shownAdmin){$shownAdmin=true;echo '<div class="s-section-label">Administration</div>';}
    ?>
    <a href="<?=$B.$href?>" class="s-navlink <?=$on?'active':''?>">
      <span class="material-icons s-icon"><?=$sIcons[$label]??'circle'?></span>
      <span class="s-navtext"><?=$label?></span>
    </a>
    <?php endforeach; ?>
  </nav>
  <div class="s-foot">
    <div class="s-user-card s-brand-text">
      <div class="s-user-av"><?=strtoupper(substr($me['full_name'],0,1))?></div>
      <div style="overflow:hidden;flex:1;min-width:0;">
        <div style="font-size:13px;font-weight:700;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?=htmlspecialchars(explode(' ',$me['full_name'])[0])?></div>
        <div style="font-size:10px;color:var(--sb-border);font-weight:600;letter-spacing:.5px;">Super Admin</div>
      </div>
    </div>
    <button class="s-logout" type="button" onclick="handleLogout(event)">
      <span class="material-icons s-icon" style="color:#f87171;">logout</span>
      <span class="s-navtext" style="font-size:13px;font-weight:600;color:inherit;">Logout</span>
    </button>
  </div>
</aside>
<div id="s-mob-overlay"></div>

<div class="s-main">
  <div class="header-accent"></div>
  <header class="s-topbar">
    <!-- Left: hamburger + page title -->
    <div style="display:flex;align-items:center;gap:10px;min-width:0;flex:1;">
      <button class="s-mob-btn" id="sMobBtn" type="button" aria-label="Open menu">
        <span class="material-icons" style="font-size:22px;">menu</span>
      </button>
      <div style="min-width:0;">
        <?php $adminTitles=['index'=>'Dashboard','leaderboard'=>'Standings','tabulation'=>'Tabulation Sheet','events'=>'Events','results'=>'Results','scores'=>'Score Entry','teams'=>'Teams','registrations'=>'Registrations','users'=>'Users','qr'=>'QR Generator','pageant'=>'Pageant','history'=>'History','settings'=>'Settings','reveals'=>'Reveals']; ?>
        <div class="s-topbar-title" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?=$adminTitles[$pg]??ucfirst($pg)?></div>
        <div class="s-topbar-sub"><?=SITE_NAME?> · <?=SCHOOL_SHORT?></div>
      </div>
    </div>
    <!-- Right: clock, live, theme, user -->
    <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
      <div class="tb-clock">
        <span class="material-icons" style="font-size:13px;">schedule</span>
        <span id="lc" style="font-family:var(--ff-head);letter-spacing:.5px;">--:--:--</span>
      </div>
      <div class="live-pill">
        <span class="ld"></span>
        <span style="font-family:var(--ff-head);font-size:10px;font-weight:800;color:#10b981;letter-spacing:1px;">LIVE</span>
      </div>
      <button class="theme-toggle" type="button" onclick="toggleTheme()" title="Toggle dark/light mode">
        <span class="material-icons icon-sun" style="font-size:17px;pointer-events:none;">light_mode</span>
        <span class="material-icons icon-moon" style="font-size:17px;pointer-events:none;">dark_mode</span>
      </button>
      <div class="tb-user">
        <div class="s-user-av" style="width:22px;height:22px;font-size:10px;"><?=strtoupper(substr($me['full_name'],0,1))?></div>
        <span class="tb-user-name" style="font-size:12px;font-weight:600;color:var(--t2);"><?=htmlspecialchars(explode(' ',$me['full_name'])[0])?></span>
        <span class="tag ta" style="font-size:9px;padding:2px 7px;">Admin</span>
      </div>
    </div>
  </header>

  <div id="logout-overlay">
    <div style="width:40px;height:40px;border:3px solid var(--accent);border-top-color:transparent;border-radius:50%;animation:_sp .8s linear infinite;"></div>
    <p style="color:var(--accent);font-weight:700;margin-top:16px;font-family:var(--ff-head);letter-spacing:1px;">Logging out…</p>
  </div>

  <div class="s-page">

<?php else: ?>
<!-- ══════════════════════════════════════════
     PUBLIC / JUDGE / VIEWER — NAVBAR LAYOUT
══════════════════════════════════════════ -->
<?php
/* Build nav links per role + system mode */
if($isPJ){
  // Pageant judges: just their scoring pages
  $pubLinks=['/results'=>['Results','bar_chart'],'/pageant'=>['Pageant','auto_awesome']];
} elseif($isJG){
  // Sports/Socio moderators
  $pubLinks=['/scores'=>['Score Entry','sports_score'],'/results'=>['Results','bar_chart']];
} elseif(IS_PAGEANT_MODE){
  // Pageant-only mode: no standings/tabulation/events tabs
  $pubLinks=['/'=>['Home','home'],'/pageant'=>['Pageant','auto_awesome'],'/results'=>['Results','bar_chart']];
} elseif(IS_SOCIO_PAGEANT_MODE){
  // Socio + Pageant: no Sports-only tabs
  $pubLinks=['/'=>['Home','home'],'/leaderboard'=>['Standings','emoji_events'],'/tabulation'=>['Tabulation','table_chart'],'/events'=>['Events','event'],'/results'=>['Results','bar_chart'],'/pageant'=>['Pageant','auto_awesome'],'/history'=>['History','history']];
} elseif(IS_SPORTS_PAGEANT_MODE){
  // Sports + Pageant only
  $pubLinks=['/'=>['Home','home'],'/leaderboard'=>['Standings','emoji_events'],'/tabulation'=>['Tabulation','table_chart'],'/events'=>['Events','event'],'/results'=>['Results','bar_chart'],'/pageant'=>['Pageant','auto_awesome'],'/history'=>['History','history']];
} else {
  // Full intrams: everything
  $pubLinks=['/'=>['Home','home'],'/leaderboard'=>['Standings','emoji_events'],'/tabulation'=>['Tabulation','table_chart'],'/events'=>['Events','event'],'/results'=>['Results','bar_chart'],'/pageant'=>['Pageant','auto_awesome'],'/history'=>['History','history']];
}
?>
<div class="nav-layout">
<div class="nav-accent"></div>
<nav class="navbar">
  <div class="nav-inner">
    <!-- Brand -->
    <a href="<?=$B?>/" class="nav-brand">
      <div class="nav-brand-ic">
        <img src="<?=$B?>/images/isu logo.jpeg" alt="ISU Logo">
      </div>
      <div class="nav-brand-txt">
        <div class="nn">TABULATION</div>
        <div class="ss"><?=SCHOOL_SHORT?> <?=SITE_YEAR?></div>
      </div>
    </a>

    <!-- Desktop links -->
    <div class="nav-links" id="navLinks">
      <?php foreach($pubLinks as $href=>[$label,$icon]):
        $on=$pg===basename($href,'.php')||($pg==='index'&&$href==='/');
      ?>
      <a href="<?=$B.$href?>" class="nl <?=$on?'on':''?>">
        <span class="material-icons"><?=$icon?></span><?=$label?>
      </a>
      <?php endforeach; ?>
    </div>

    <!-- Right side -->
    <div class="nav-right">
      <div class="live-pill">
        <span class="ld"></span>
        <span style="font-family:var(--ff-head);font-size:10px;font-weight:800;color:#10b981;letter-spacing:1px;">LIVE</span>
      </div>
      <button class="theme-toggle" type="button" onclick="toggleTheme()" title="Toggle theme">
        <span class="material-icons icon-sun" style="font-size:17px;pointer-events:none;">light_mode</span>
        <span class="material-icons icon-moon" style="font-size:17px;pointer-events:none;">dark_mode</span>
      </button>
      <?php if($isJG||$isPJ): ?>
      <div id="uchip-nav-wrap">
        <div class="uchip-nav">
          <div class="nav-av"><?=strtoupper(substr($me['full_name'],0,1))?></div>
          <span style="font-size:12px;font-weight:600;color:var(--t2);"><?=htmlspecialchars(explode(' ',$me['full_name'])[0])?></span>
          <span class="tag <?=$isPJ?'tp':'tb'?>" style="font-size:9px;padding:2px 7px;"><?=$isPJ?'P.Judge':'Judge'?></span>
        </div>
      </div>
      <button onclick="handleLogout(event)" class="btn btn-g btn-sm" type="button" title="Logout" style="padding:6px 9px;">
        <span class="material-icons" style="font-size:16px;color:#f87171;">logout</span>
      </button>
      <?php endif; ?>
      <!-- Hamburger for dropdown drawer (tablet) -->
      <button class="nav-ham" id="navHam" type="button" aria-label="Menu"
        onclick="document.getElementById('nav-drawer').classList.toggle('open')">
        <span class="material-icons" style="font-size:22px;">menu</span>
      </button>
    </div>
  </div>

  <!-- Dropdown drawer (tablet hamburger) -->
  <div id="nav-drawer">
    <div class="drawer-grid">
      <?php foreach($pubLinks as $href=>[$label,$icon]):
        $on=$pg===basename($href,'.php')||($pg==='index'&&$href==='/');
      ?>
      <a href="<?=$B.$href?>" class="drawer-link <?=$on?'on':''?>">
        <span class="material-icons"><?=$icon?></span><?=$label?>
      </a>
      <?php endforeach; ?>
    </div>
    <?php if($isJG||$isPJ): ?>
    <div style="margin-top:10px;padding-top:10px;border-top:1px solid var(--bd);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
      <div style="display:flex;align-items:center;gap:8px;">
        <div class="nav-av"><?=strtoupper(substr($me['full_name'],0,1))?></div>
        <div>
          <div style="font-size:13px;font-weight:700;color:var(--t1);"><?=htmlspecialchars($me['full_name'])?></div>
          <div style="font-size:11px;color:var(--t3);"><?=$isPJ?'Pageant Judge':'Judge'?></div>
        </div>
      </div>
      <button onclick="handleLogout(event)" class="btn btn-g btn-sm" type="button">
        <span class="material-icons" style="font-size:15px;">logout</span> Logout
      </button>
    </div>
    <?php endif; ?>
  </div>
</nav>

<?php if($isJG):
  $myEvts=db()->all("SELECT e.event_name FROM judge_events je JOIN events e ON je.event_id=e.event_id WHERE je.judge_id=? ORDER BY e.event_date ASC",[me()['id']]);
  $evtNames=array_column($myEvts,'event_name');
?>
<div class="judge-banner">
  <span class="material-icons" style="font-size:15px;flex-shrink:0;">gavel</span>
  <span style="flex:1;min-width:0;">
    Logged in as <strong><?=htmlspecialchars($me['full_name'])?></strong>
    <?php if($evtNames):?>&middot; Assigned: <strong><?=htmlspecialchars(implode(', ',$evtNames))?></strong>
    <?php else:?>&middot; <em style="opacity:.6;">No events assigned</em><?php endif;?>
  </span>
</div>
<?php endif; ?>

<div id="logout-overlay">
  <div style="width:40px;height:40px;border:3px solid var(--accent);border-top-color:transparent;border-radius:50%;animation:_sp .8s linear infinite;"></div>
  <p style="color:var(--accent);font-weight:700;margin-top:16px;font-family:var(--ff-head);letter-spacing:1px;">Logging out…</p>
</div>

<div class="nav-page">

<!-- ── Mobile Bottom Navigation Bar ── -->
<nav class="mob-bot-nav" aria-label="Mobile navigation">
  <div class="mob-bot-inner">
    <?php foreach($pubLinks as $href=>[$label,$icon]):
      $on=$pg===basename($href,'.php')||($pg==='index'&&$href==='/');
    ?>
    <a href="<?=$B.$href?>" class="mob-bot-link <?=$on?'on':''?>">
      <span class="material-icons"><?=$icon?></span>
      <?=$label?>
    </a>
    <?php endforeach; ?>
    <?php if($isJG||$isPJ): ?>
    <a href="#" class="mob-bot-link" onclick="handleLogout(event)">
      <span class="material-icons" style="color:#f87171;">logout</span>
      Logout
    </a>
    <?php endif; ?>
  </div>
</nav>

<?php endif; ?>

<script>
// ── Theme: apply before paint ──
(function(){var t=localStorage.getItem('theme')||'light';document.documentElement.setAttribute('data-theme',t);})();

// ── Clock ──
(function(){
  function tick(){var el=document.getElementById('lc');if(!el)return;el.textContent=new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit',second:'2-digit'});}
  tick();setInterval(tick,1000);
})();

// ── Theme toggle ──
function toggleTheme(){
  var html=document.documentElement;
  var next=html.getAttribute('data-theme')==='light'?'dark':'light';
  html.setAttribute('data-theme',next);
  localStorage.setItem('theme',next);
}

// ── Admin Sidebar ──
document.addEventListener('DOMContentLoaded',function(){
  var sb=document.getElementById('sidebar');
  var tog=document.getElementById('sidebarToggle');
  var mob=document.getElementById('sMobBtn');
  var ov=document.getElementById('s-mob-overlay');
  if(!sb) return;

  var isMob=function(){return window.innerWidth<=768;};

  function openMob(){
    sb.classList.remove('collapsed');
    sb.classList.add('mob-open');
    if(ov) ov.classList.add('show');
    document.body.style.overflow='hidden';
  }
  function closeMob(){
    sb.classList.remove('mob-open');
    if(ov) ov.classList.remove('show');
    document.body.style.overflow='';
  }

  closeMob();
  if(!isMob()){
    localStorage.getItem('sb_collapsed')==='1'
      ? sb.classList.add('collapsed')
      : sb.classList.remove('collapsed');
  } else {
    sb.classList.remove('collapsed');
  }

  if(tog){
    tog.addEventListener('click',function(e){
      e.stopPropagation();
      if(isMob()){ closeMob(); }
      else {
        sb.classList.toggle('collapsed');
        localStorage.setItem('sb_collapsed',sb.classList.contains('collapsed')?'1':'0');
      }
    });
  }
  if(mob){ mob.addEventListener('click',function(e){e.stopPropagation();openMob();}); }
  if(ov){ ov.addEventListener('click',closeMob); }

  window.addEventListener('resize',function(){
    if(!isMob()){
      closeMob();
      localStorage.getItem('sb_collapsed')==='1'
        ? sb.classList.add('collapsed')
        : sb.classList.remove('collapsed');
    } else {
      sb.classList.remove('collapsed');
    }
  });
});

// ── Close nav-drawer when a link is clicked (mobile) ──
document.addEventListener('DOMContentLoaded',function(){
  var drawer=document.getElementById('nav-drawer');
  if(!drawer) return;
  drawer.querySelectorAll('a').forEach(function(a){
    a.addEventListener('click',function(){drawer.classList.remove('open');});
  });
});

// ── Logout ──
function handleLogout(e){
  if(e) e.preventDefault();
  var ov=document.getElementById('logout-overlay');
  if(ov){ov.style.display='flex';requestAnimationFrame(function(){ov.style.opacity='1';});}
  setTimeout(function(){window.location.href='<?=$B?>/logout';},600);
}

// ── Toast ──
function showToast(msg,type){
  var t=document.getElementById('mainToast');
  if(!t){t=document.createElement('div');t.id='mainToast';t.className='toast';t.innerHTML='<div class="toast-box"></div>';document.body.appendChild(t);}
  var box=t.querySelector('.toast-box');
  var icon=type==='error'?'✕':type==='warn'?'⚠':'✓';
  box.innerHTML='<span style="font-size:16px;">'+icon+'</span><span>'+msg+'</span>';
  t.classList.add('on');
  setTimeout(function(){t.classList.remove('on');},3200);
}
</script>
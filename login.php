<?php 
require_once 'includes/auth.php'; 
startSession();

if(isLoggedIn()){
    if (isPageantJudge()) { header('Location: '.BASE_URL.'/pageant'); exit; }
    if (isModerator()) { header('Location: '.BASE_URL.'/scores'); exit; }   // ← ADDED
    if (isJudge() && IS_INTRAMS_MODE) { header('Location: '.BASE_URL.'/scores'); exit; }
    if (isJudge() && IS_PAGEANT_MODE) { header('Location: '.BASE_URL.'/pageant'); exit; }
    header('Location: '.BASE_URL.'/'); exit;
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['ajax_login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    header('Content-Type: application/json');
    if(login($username, $password)){
        if (isPageantJudge()) {
            $redirect = BASE_URL . '/pageant';
        } elseif (isModerator()) {                          // ← ADDED
            $redirect = BASE_URL . '/scores';               // ← ADDED
        } elseif (isJudge() && IS_INTRAMS_MODE) {
            $redirect = BASE_URL . '/scores';
        } elseif (isJudge() && IS_PAGEANT_MODE) {
            $redirect = BASE_URL . '/pageant';
        } else {
            $redirect = BASE_URL . '/';
        }
        echo json_encode(['status' => 'success', 'redirect' => $redirect]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Invalid username or password.']);
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Sign In | <?=SITE_NAME?></title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600;9..40,700&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --white:    #ffffff;
            --off:      #f0f2f5;
            --border:   #e8eaed;
            --border2:  #d1d5db;
            --text:     #0f1117;
            --text2:    #4b5563;
            --text3:    #9ca3af;
            --accent:   #111827;
            --green:    #16a34a;
            --green-lt: #dcfce7;
            --green-bd: #86efac;
        }

        html { height: 100%; }

        body {
            min-height: 100%;
            font-family: 'DM Sans', sans-serif;
            background-color: var(--off);
            background-image:
                radial-gradient(circle at 20% 10%, rgba(22,163,74,.07) 0%, transparent 45%),
                radial-gradient(circle at 80% 90%, rgba(22,163,74,.05) 0%, transparent 45%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
        }

        .card {
            width: 100%;
            max-width: 980px;
            background: var(--white);
            border-radius: 28px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 40px rgba(0,0,0,.10), 0 2px 8px rgba(0,0,0,.06);
            display: grid;
            grid-template-columns: 1fr 1fr;
            overflow: hidden;
            min-height: 580px;
        }

        /* LEFT PANEL */
        .left {
            position: relative;
            background: #111827;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 40px;
        }
        .left-photo {
            position: absolute; inset: 0;
            width: 100%; height: 100%;
            object-fit: cover; object-position: center;
            opacity: .2; mix-blend-mode: luminosity;
        }
        .left::before {
            content: ''; position: absolute; inset: 0;
            background-image:
                linear-gradient(rgba(255,255,255,.025) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.025) 1px, transparent 1px);
            background-size: 32px 32px; z-index: 1;
        }
        .left::after {
            content: ''; position: absolute;
            bottom: 0; left: 0;
            width: 3px; height: 60%;
            background: linear-gradient(to top, #16a34a, transparent);
            z-index: 2;
        }
        .left-content { position: relative; z-index: 3; }

        .left-brand { display: flex; align-items: center; gap: 14px; }
        .left-logo-ring {
            width: 58px; height: 58px; border-radius: 14px;
            background: rgba(255,255,255,.1); border: 1.5px solid rgba(255,255,255,.18);
            display: flex; align-items: center; justify-content: center;
            overflow: hidden; flex-shrink: 0;
        }
        .left-logo-ring img { width: 50px; height: 50px; object-fit: cover; border-radius: 10px; }
        .left-brand-name { font-size: 13px; font-weight: 700; color: rgba(255,255,255,.9); line-height: 1.3; }
        .left-brand-sub  { font-size: 10px; font-weight: 500; color: rgba(255,255,255,.4); letter-spacing: .12em; text-transform: uppercase; margin-top: 2px; }

        .left-eyebrow {
            display: inline-flex; align-items: center; gap: 7px;
            background: rgba(22,163,74,.2); border: 1px solid rgba(22,163,74,.35);
            border-radius: 999px; padding: 5px 13px;
            font-size: 10px; font-weight: 700; color: #4ade80;
            letter-spacing: .12em; text-transform: uppercase; margin-bottom: 18px;
        }
        .left-eyebrow-dot {
            width: 5px; height: 5px; border-radius: 50%; background: #4ade80;
            animation: blink 2s ease-in-out infinite;
        }
        @keyframes blink { 0%,100%{opacity:1} 50%{opacity:.3} }

        .left-title {
            font-family: 'Instrument Serif', serif;
            font-size: 42px; line-height: 1.1;
            color: #fff; font-weight: 400; letter-spacing: -.02em;
        }
        .left-title em { font-style: italic; color: rgba(255,255,255,.5); }
        .left-desc { margin-top: 14px; font-size: 13px; color: rgba(255,255,255,.4); line-height: 1.7; max-width: 270px; }

        .left-chips { display: flex; gap: 8px; margin-top: 24px; flex-wrap: wrap; }
        .chip {
            display: flex; align-items: center; gap: 6px;
            background: rgba(255,255,255,.07); border: 1px solid rgba(255,255,255,.1);
            border-radius: 10px; padding: 7px 11px;
            font-size: 11px; font-weight: 600; color: rgba(255,255,255,.65);
        }
        .chip .material-icons { font-size: 14px; color: #4ade80; }

        /* RIGHT PANEL */
        .right {
            display: flex; flex-direction: column; justify-content: center;
            padding: 52px 48px; background: var(--white);
        }

        .form-badge {
            display: inline-flex; align-items: center; gap: 6px;
            background: var(--green-lt); border: 1px solid var(--green-bd);
            border-radius: 999px; padding: 5px 13px;
            font-size: 10px; font-weight: 700; color: var(--green);
            letter-spacing: .1em; text-transform: uppercase;
            margin-bottom: 20px; width: fit-content;
        }
        .form-badge .material-icons { font-size: 11px; }

        .form-title {
            font-family: 'Instrument Serif', serif;
            font-size: 36px; font-weight: 400;
            color: var(--text); letter-spacing: -.02em; line-height: 1.15; margin-bottom: 6px;
        }
        .form-sub { font-size: 13px; color: var(--text3); margin-bottom: 32px; line-height: 1.5; }

        .error-box {
            display: none; align-items: center; gap: 10px;
            background: #fef2f2; border: 1.5px solid #fecaca;
            border-radius: 12px; padding: 12px 16px;
            margin-bottom: 20px; font-size: 13px; font-weight: 500; color: #dc2626;
        }
        .error-box .material-icons { font-size: 17px; flex-shrink: 0; }

        .field { margin-bottom: 18px; }
        .field-label {
            display: block; font-size: 11px; font-weight: 700;
            color: var(--text2); letter-spacing: .08em; text-transform: uppercase; margin-bottom: 8px;
        }
        .field-wrap { position: relative; }
        .field-input {
            width: 100%; background: var(--white);
            border: 1.5px solid var(--border2); border-radius: 14px;
            padding: 14px 52px 14px 16px;
            font-family: 'DM Sans', sans-serif;
            font-size: 15px; font-weight: 500; color: var(--text);
            outline: none; -webkit-appearance: none; appearance: none;
            transition: border-color .15s, box-shadow .15s;
        }
        .field-input::placeholder { color: var(--text3); font-weight: 400; }
        .field-input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(17,24,39,.07); }

        .field-icon {
            position: absolute; right: 0; top: 0;
            width: 52px; height: 100%;
            display: flex; align-items: center; justify-content: center;
            color: var(--text3); font-size: 18px;
            background: none; border: none; cursor: pointer;
            transition: color .15s;
        }
        .field-icon:hover { color: var(--text); }
        .field-icon-static { pointer-events: none; }

        .btn-submit {
            width: 100%; min-height: 52px; padding: 14px;
            background: var(--accent); color: #fff;
            border: none; border-radius: 14px;
            font-family: 'DM Sans', sans-serif;
            font-size: 15px; font-weight: 700; letter-spacing: .01em;
            cursor: pointer; -webkit-appearance: none;
            display: flex; align-items: center; justify-content: center; gap: 9px;
            transition: background .15s, box-shadow .2s, transform .15s;
            margin-top: 8px;
        }
        .btn-submit:hover  { background: #1f2937; box-shadow: 0 6px 20px rgba(0,0,0,.18); transform: translateY(-1px); }
        .btn-submit:active { transform: translateY(0); box-shadow: none; }
        .btn-submit:disabled { opacity: .65; cursor: not-allowed; transform: none; }

        .divider {
            display: flex; align-items: center; gap: 12px; margin: 22px 0;
            color: var(--text3); font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase;
        }
        .divider::before, .divider::after { content: ''; flex: 1; height: 1px; background: var(--border); }

        .back-link {
            display: inline-flex; align-items: center; gap: 6px; justify-content: center;
            color: var(--text3); font-size: 12px; font-weight: 600;
            text-decoration: none; letter-spacing: .04em; padding: 8px;
            transition: color .15s;
        }
        .back-link:hover { color: var(--text); }
        .back-link .material-icons { font-size: 14px; }

        .fade-up { opacity: 0; transform: translateY(14px); animation: fadeUp .45s ease forwards; }
        @keyframes fadeUp { to { opacity: 1; transform: none; } }
        .fade-up:nth-child(1) { animation-delay: .04s; }
        .fade-up:nth-child(2) { animation-delay: .10s; }
        .fade-up:nth-child(3) { animation-delay: .16s; }
        .fade-up:nth-child(4) { animation-delay: .22s; }
        .fade-up:nth-child(5) { animation-delay: .28s; }
        .fade-up:nth-child(6) { animation-delay: .34s; }
        .fade-up:nth-child(7) { animation-delay: .40s; }

        /* SUCCESS OVERLAY */
        #overlay {
            display: none; opacity: 0;
            position: fixed; inset: 0; background: #fff; z-index: 200;
            flex-direction: column; align-items: center; justify-content: center;
            transition: opacity .5s ease;
        }
        #overlay.show    { display: flex; }
        #overlay.visible { opacity: 1; }
        .overlay-logo {
            width: 76px; height: 76px; border-radius: 50%;
            background: var(--green-lt); border: 2px solid var(--green-bd);
            overflow: hidden; display: flex; align-items: center; justify-content: center;
            margin-bottom: 20px;
        }
        .overlay-logo img { width: 68px; height: 68px; object-fit: cover; border-radius: 50%; }
        .overlay-title { font-family: 'Instrument Serif', serif; font-size: 28px; color: var(--text); font-weight: 400; margin-bottom: 6px; }
        .overlay-sub { font-size: 13px; color: var(--text3); }

        /* ══ MOBILE HERO (hidden on desktop) ══ */
        .mobile-hero {
            display: none;
            background: #111827;
            position: relative;
            overflow: hidden;
            padding: 32px 24px 28px;
            flex-shrink: 0;
        }
        .mobile-hero::before {
            content: '';
            position: absolute; inset: 0;
            background-image:
                linear-gradient(rgba(255,255,255,.025) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.025) 1px, transparent 1px);
            background-size: 28px 28px;
        }
        .mobile-hero::after {
            content: '';
            position: absolute; bottom: 0; left: 0;
            width: 3px; height: 55%;
            background: linear-gradient(to top, #16a34a, transparent);
        }
        .mobile-hero-inner { position: relative; z-index: 1; }
        .mobile-hero-brand {
            display: flex; align-items: center; gap: 12px; margin-bottom: 20px;
        }
        .mobile-hero-logo {
            width: 42px; height: 42px; border-radius: 11px;
            background: rgba(255,255,255,.1); border: 1.5px solid rgba(255,255,255,.18);
            display: flex; align-items: center; justify-content: center;
            overflow: hidden; flex-shrink: 0;
        }
        .mobile-hero-logo img { width: 36px; height: 36px; object-fit: cover; border-radius: 8px; }
        .mobile-hero-name { font-size: 12px; font-weight: 700; color: rgba(255,255,255,.9); line-height: 1.3; }
        .mobile-hero-sub  { font-size: 9px; font-weight: 500; color: rgba(255,255,255,.4); letter-spacing: .12em; text-transform: uppercase; margin-top: 2px; }
        .mobile-hero-eyebrow {
            display: inline-flex; align-items: center; gap: 6px;
            background: rgba(22,163,74,.2); border: 1px solid rgba(22,163,74,.35);
            border-radius: 999px; padding: 4px 11px;
            font-size: 9px; font-weight: 700; color: #4ade80;
            letter-spacing: .12em; text-transform: uppercase; margin-bottom: 12px;
        }
        .mobile-hero-eyebrow-dot {
            width: 4px; height: 4px; border-radius: 50%; background: #4ade80;
            animation: blink 2s ease-in-out infinite;
        }
        .mobile-hero-title {
            font-family: 'Instrument Serif', serif;
            font-size: 30px; line-height: 1.1;
            color: #fff; font-weight: 400; letter-spacing: -.02em;
        }
        .mobile-hero-title em { font-style: italic; color: rgba(255,255,255,.45); }
        .mobile-hero-chips { display: flex; gap: 7px; margin-top: 16px; flex-wrap: wrap; }
        .mobile-chip {
            display: flex; align-items: center; gap: 5px;
            background: rgba(255,255,255,.07); border: 1px solid rgba(255,255,255,.1);
            border-radius: 8px; padding: 5px 9px;
            font-size: 10px; font-weight: 600; color: rgba(255,255,255,.6);
        }
        .mobile-chip .material-icons { font-size: 12px; color: #4ade80; }

        /* TABLET */
        @media (max-width: 1023px) {
            .left  { padding: 32px; }
            .right { padding: 40px 36px; }
            .left-title { font-size: 34px; }
        }

        /* MOBILE */
        @media (max-width: 767px) {
            body {
                padding: 0;
                align-items: flex-start;
                background: var(--white);
                min-height: 100dvh;
            }
            .card {
                grid-template-columns: 1fr;
                border-radius: 0;
                box-shadow: none;
                border: none;
                min-height: 100dvh;
                min-height: 100svh;
                grid-template-rows: auto 1fr;
            }
            .left { display: none !important; }
            .mobile-hero { display: block; }
            .right {
                justify-content: flex-start;
                padding: 28px 24px;
                padding-bottom: max(28px, env(safe-area-inset-bottom, 28px));
            }
            .field-input { font-size: 16px !important; border-radius: 12px; }
            .btn-submit  { font-size: 16px; border-radius: 12px; min-height: 54px; }
            .form-title  { font-size: 28px; }
            .form-sub    { margin-bottom: 24px; }
        }

        @media (max-width: 380px) {
            .right { padding: 20px 18px; }
            .mobile-hero { padding: 24px 18px 22px; }
            .form-title { font-size: 24px; }
            .form-sub { font-size: 12px; }
        }
    </style>
</head>
<body>

    <div id="overlay">
        <div class="overlay-logo">
            <img src="images/isu logo.png" alt="Logo"
                 onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
            <span class="material-icons" style="display:none;font-size:32px;color:var(--green);">check_circle</span>
        </div>
        <div class="overlay-title">Access Granted</div>
        <div class="overlay-sub">Redirecting to dashboard…</div>
    </div>

    <div class="card">

        <!-- LEFT (desktop only) -->
        <div class="left">
            <img src="images/isujones.jpeg" alt="Campus" class="left-photo" onerror="this.style.display='none'">

            <div class="left-content left-brand">
                <div class="left-logo-ring">
                    <img src="images/isu logo.jpeg" alt="Logo" onerror="this.style.display='none'">
                </div>
                <div>
                    <div class="left-brand-name"><?=htmlspecialchars(SCHOOL_NAME)?></div>
                    <div class="left-brand-sub"><?=htmlspecialchars(SITE_NAME)?></div>
                </div>
            </div>

            <div class="left-content">
                <div class="left-eyebrow">
                    <span class="left-eyebrow-dot"></span>
                    System Online · <?=SITE_YEAR?>
                </div>
                <div class="left-title">Official<br><em>Scoring Portal.</em></div>
                <p class="left-desc">Live tabulation and scoring management system. Real-time scores, automated rankings.</p>
                <div class="left-chips">
                    <div class="chip"><span class="material-icons">sports_score</span>Live Tabulation</div>
                    <div class="chip"><span class="material-icons">lock</span>Secure Access</div>
                </div>
            </div>
        </div>

        <!-- MOBILE HERO (mobile only) -->
        <div class="mobile-hero">
            <img src="images/isujones.jpeg" alt=""
                 style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.15;mix-blend-mode:luminosity;"
                 onerror="this.style.display='none'">
            <div class="mobile-hero-inner">
                <div class="mobile-hero-brand">
                    <div class="mobile-hero-logo">
                        <img src="images/isu logo.jpeg" alt="Logo" onerror="this.style.display='none'">
                    </div>
                    <div>
                        <div class="mobile-hero-name"><?=htmlspecialchars(SCHOOL_NAME)?></div>
                        <div class="mobile-hero-sub"><?=htmlspecialchars(SITE_NAME)?></div>
                    </div>
                </div>
                <div class="mobile-hero-eyebrow">
                    <span class="mobile-hero-eyebrow-dot"></span>
                    System Online · <?=SITE_YEAR?>
                </div>
                <div class="mobile-hero-title">Official<br><em>Scoring Portal.</em></div>
                <div class="mobile-hero-chips">
                    <div class="mobile-chip"><span class="material-icons">sports_score</span>Live Tabulation</div>
                    <div class="mobile-chip"><span class="material-icons">lock</span>Secure Access</div>
                </div>
            </div>
        </div>

        <!-- RIGHT (form) -->
        <div class="right">
            <div class="fade-up">
                <div class="form-badge">
                    <span class="material-icons">verified_user</span>
                    Secure Sign In
                </div>
            </div>

            <div class="fade-up">
                <div class="form-title">Welcome back.</div>
                <div class="form-sub">Enter your credentials to continue.</div>
            </div>

            <div id="error-box" class="error-box fade-up">
                <span class="material-icons">error_outline</span>
                <span id="error-msg"></span>
            </div>

            <form id="loginForm" novalidate>
                <input type="hidden" name="ajax_login" value="1">

                <div class="field fade-up">
                    <label class="field-label" for="usernameField">Username</label>
                    <div class="field-wrap">
                        <input type="text" name="username" id="usernameField"
                               required autocomplete="username"
                               class="field-input" placeholder="Enter your username"
                               value="<?=htmlspecialchars($_POST['username']??'')?>">
                        <span class="material-icons field-icon field-icon-static">person_outline</span>
                    </div>
                </div>

                <div class="field fade-up">
                    <label class="field-label" for="passwordField">Password</label>
                    <div class="field-wrap">
                        <input type="password" name="password" id="passwordField"
                               required autocomplete="current-password"
                               class="field-input" placeholder="••••••••">
                        <button type="button" class="field-icon" id="toggleBtn" onclick="togglePassword()" aria-label="Toggle password">
                            <span class="material-icons" id="toggleIcon">visibility_off</span>
                        </button>
                    </div>
                </div>

                <div class="fade-up">
                    <button type="submit" id="submit-btn" class="btn-submit">
                        <span id="btn-text">Sign In</span>
                        <span class="material-icons" id="btn-icon" style="font-size:18px;">arrow_forward</span>
                    </button>
                </div>
            </form>

            <div class="divider fade-up">or</div>

            <div class="fade-up" style="text-align:center;">
                <a href="<?=BASE_URL?>/" class="back-link">
                    <span class="material-icons">west</span>
                    Back to public site
                </a>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            var f = document.getElementById('passwordField');
            var i = document.getElementById('toggleIcon');
            f.type = f.type === 'password' ? 'text' : 'password';
            i.innerText = f.type === 'password' ? 'visibility_off' : 'visibility';
        }

        document.getElementById('loginForm').addEventListener('submit', function(e) {
            e.preventDefault();
            var btn      = document.getElementById('submit-btn');
            var btnText  = document.getElementById('btn-text');
            var btnIcon  = document.getElementById('btn-icon');
            var errorBox = document.getElementById('error-box');
            var overlay  = document.getElementById('overlay');

            errorBox.style.display = 'none';
            btn.disabled = true;
            btnText.innerText = 'Verifying\u2026';
            btnIcon.innerText = 'hourglass_empty';

            fetch(window.location.href, { method: 'POST', body: new FormData(this) })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.status === 'success') {
                        btnText.innerText = 'Authorized';
                        btnIcon.innerText = 'check';
                        overlay.classList.add('show');
                        setTimeout(function() { overlay.classList.add('visible'); }, 30);
                        setTimeout(function() { window.location.href = data.redirect; }, 1400);
                    } else {
                        btn.disabled = false;
                        btnText.innerText = 'Sign In';
                        btnIcon.innerText = 'arrow_forward';
                        document.getElementById('error-msg').innerText = data.message;
                        errorBox.style.display = 'flex';
                        errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                })
                .catch(function() {
                    btn.disabled = false;
                    btnText.innerText = 'Sign In';
                    btnIcon.innerText = 'arrow_forward';
                });
        });
    </script>
</body>
</html>
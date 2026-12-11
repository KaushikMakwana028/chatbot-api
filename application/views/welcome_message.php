<?php
defined('BASEPATH') or exit('No direct script access allowed');
if (!function_exists('base_url')) {
    $CI = &get_instance();
    $CI->load->helper('url');
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#4F46E5">
    <title>ChatApp · Real-time Messaging, Groups &amp; HD Calls</title>
    <meta name="description" content="ChatApp connects friends securely with username discovery, connection requests, 1-to-1 &amp; group messaging, HD audio/video WebRTC calls, and instant push notifications.">

    <script>
        try {
            var saved = localStorage.getItem('ca-landing-theme');
            var t = saved || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.dataset.theme = t;
            document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        :root {
            --font: 'Poppins', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            --brand: #4F46E5;
            --brand-hi: #6366F1;
            --brand-lo: #3730A3;
            --violet: #7C3AED;
            --btn: linear-gradient(135deg, #4F46E5 0%, #7C3AED 100%);
            --bg: #F5F7FF;
            --card: #FFFFFF;
            --soft: #F1F5F9;
            --tint: #EEF2FF;
            --ink: #0F172A;
            --mut: #64748B;
            --line: #E2E8F0;
            --shadow: 0 20px 50px -18px rgba(79, 70, 229, 0.25);
        }

        [data-theme="dark"] {
            --brand: #6366F1;
            --brand-hi: #818CF8;
            --btn: linear-gradient(135deg, #6366F1 0%, #7C3AED 100%);
            --bg: #000000;
            --card: #0B0D14;
            --soft: #131624;
            --tint: rgba(99, 102, 241, 0.16);
            --ink: #F8FAFC;
            --mut: #94A3B8;
            --line: #1E2235;
            --shadow: 0 24px 60px -18px rgba(79, 70, 229, 0.35);
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; overflow-x: clip; }
        body {
            font-family: var(--font);
            background: var(--bg);
            color: var(--ink);
            line-height: 1.6;
            overflow-x: clip;
            transition: background .25s ease, color .25s ease;
        }
        a { color: inherit; text-decoration: none; }

        .aura {
            position: fixed;
            top: -180px;
            left: 50%;
            transform: translateX(-50%);
            width: 820px;
            height: 460px;
            background: radial-gradient(circle, rgba(99, 102, 241, 0.18) 0%, rgba(124, 58, 237, 0.08) 45%, transparent 72%);
            pointer-events: none;
            z-index: 0;
        }

        .wrap {
            position: relative;
            z-index: 1;
            max-width: 1120px;
            margin: 0 auto;
            padding: 0 22px;
        }

        /* ── Top Sticky Glass Header ── */
        .nav-wrap {
            position: sticky;
            top: 14px;
            z-index: 50;
            margin-top: 14px;
            background: color-mix(in srgb, var(--card) 86%, transparent);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 10px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            box-shadow: 0 8px 24px -12px rgba(15, 23, 42, .12);
        }

        .brand { display: flex; align-items: center; gap: 11px; font-weight: 700; font-size: 1.08rem; letter-spacing: -.02em; }
        .brand-logo {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: var(--btn);
            display: grid;
            place-items: center;
            color: #fff;
            font-size: 18px;
            box-shadow: 0 8px 18px -6px rgba(79, 70, 229, .65);
        }
        .brand small { display: block; font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: .09em; color: var(--mut); line-height: 1; }

        .nav-links { display: flex; align-items: center; gap: 22px; font-size: .88rem; font-weight: 500; color: var(--mut); }
        .nav-links a:hover { color: var(--brand); }
        .nav-actions { display: flex; align-items: center; gap: 8px; }

        .icon-btn {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            border: 1px solid var(--line);
            background: var(--soft);
            color: var(--ink);
            display: grid;
            place-items: center;
            cursor: pointer;
            transition: .18s;
        }
        .icon-btn:hover { border-color: var(--brand); color: var(--brand); }

        /* ── Hero ── */
        .hero {
            display: grid;
            grid-template-columns: 1.12fr .88fr;
            gap: 44px;
            align-items: center;
            padding: 54px 0 68px;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--tint);
            color: var(--brand);
            border: 1px solid color-mix(in srgb, var(--brand) 25%, transparent);
            border-radius: 999px;
            padding: 6px 14px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 18px;
        }

        h1 {
            font-size: clamp(2.15rem, 4.8vw, 3.6rem);
            line-height: 1.08;
            letter-spacing: -.03em;
            font-weight: 800;
        }
        .grad-text {
            background: var(--btn);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .lead {
            margin-top: 18px;
            font-size: 1.04rem;
            color: var(--mut);
            max-width: 48ch;
        }

        .actions { margin-top: 28px; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }

        .btn-main {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: var(--btn);
            color: #fff;
            padding: 13px 22px;
            border-radius: 15px;
            font-weight: 600;
            font-size: .95rem;
            box-shadow: 0 12px 26px -8px rgba(79, 70, 229, .65);
            transition: transform .18s, box-shadow .18s;
        }
        .btn-main:hover { transform: translateY(-2px); box-shadow: 0 16px 30px -8px rgba(79, 70, 229, .78); }

        .btn-sec {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--card);
            border: 1px solid var(--line);
            color: var(--ink);
            padding: 13px 20px;
            border-radius: 15px;
            font-weight: 600;
            font-size: .95rem;
            transition: .18s;
        }
        .btn-sec:hover { border-color: var(--brand); color: var(--brand); }

        .hero-metrics {
            margin-top: 28px;
            display: flex;
            flex-wrap: wrap;
            gap: 22px;
            font-size: .84rem;
            color: var(--mut);
        }
        .hero-metrics b { display: block; font-size: 1.05rem; color: var(--ink); }

        /* ── Phone Mockup Stage ── */
        .stage { display: flex; justify-content: center; }
        .phone {
            width: min(325px, 100%);
            border-radius: 40px;
            background: #0F172A;
            padding: 11px;
            border: 1px solid rgba(255, 255, 255, 0.14);
            box-shadow: var(--shadow);
        }
        .screen {
            border-radius: 30px;
            overflow: hidden;
            background: #0B0D14;
            color: #F8FAFC;
            display: flex;
            flex-direction: column;
        }
        .ph-top {
            background: linear-gradient(135deg, #4F46E5 0%, #7C3AED 100%);
            padding: 20px 15px 13px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .ph-user { display: flex; align-items: center; gap: 10px; }
        .ph-av { width: 34px; height: 34px; border-radius: 50%; background: rgba(255,255,255,.22); display: grid; place-items: center; font-weight: 700; font-size: 13px; }
        .ph-user b { display: block; font-size: 13.5px; line-height: 1.15; }
        .ph-user small { font-size: 10.5px; opacity: .88; }
        .ph-call-icons { display: flex; gap: 10px; font-size: 15px; opacity: .95; }

        .ph-body { padding: 14px 12px; display: flex; flex-direction: column; gap: 9px; background: #000000; min-height: 295px; }
        .bub { max-width: 80%; padding: 9px 12px; border-radius: 15px; font-size: 12px; line-height: 1.4; }
        .bub.in { background: #131624; border: 1px solid #1E2235; align-self: flex-start; border-bottom-left-radius: 5px; }
        .bub.out { background: linear-gradient(135deg, #4F46E5 0%, #6366F1 100%); align-self: flex-end; border-bottom-right-radius: 5px; }
        .bub time { display: block; font-size: 9.5px; opacity: .7; margin-top: 3px; text-align: right; }

        .call-chip {
            margin-top: auto;
            background: #131624;
            border: 1px solid rgba(99, 102, 241, 0.35);
            border-radius: 16px;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .call-chip-ico {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: rgba(99, 102, 241, 0.22);
            color: #818CF8;
            display: grid;
            place-items: center;
            font-size: 15px;
        }
        .call-chip b { display: block; font-size: 11.5px; }
        .call-chip small { font-size: 10px; color: #94A3B8; }
        .ph-bar { background: #0B0D14; border-top: 1px solid #1E2235; padding: 10px 12px; display: flex; align-items: center; gap: 8px; }
        .ph-input { flex: 1; background: #131624; border-radius: 99px; padding: 7px 12px; font-size: 11.5px; color: #94A3B8; }
        .ph-send { width: 30px; height: 30px; border-radius: 50%; background: var(--btn); display: grid; place-items: center; font-size: 12px; }

        /* ── Bento Feature Section ── */
        section { padding: 48px 0; }
        .sec-head { text-align: center; max-width: 620px; margin: 0 auto 32px; }
        .sec-head small { color: var(--brand); font-weight: 700; text-transform: uppercase; letter-spacing: .1em; font-size: 11px; }
        .sec-head h2 { font-size: clamp(1.5rem, 3.2vw, 2.2rem); font-weight: 700; margin: 6px 0 8px; letter-spacing: -.02em; }
        .sec-head p { color: var(--mut); font-size: .95rem; }

        .bento { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        .bcard {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 22px;
            transition: transform .2s, border-color .2s;
        }
        .bcard:hover { transform: translateY(-3px); border-color: var(--brand); }
        .b-ico {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            background: var(--tint);
            color: var(--brand);
            display: grid;
            place-items: center;
            font-size: 20px;
            margin-bottom: 14px;
        }
        .bcard h3 { font-size: 1.02rem; font-weight: 700; margin-bottom: 6px; }
        .bcard p { font-size: .88rem; color: var(--mut); }

        /* ── Steps ── */
        .steps-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        .step-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 20px;
        }
        .step-num {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            background: var(--btn);
            color: #fff;
            font-weight: 700;
            font-size: 14px;
            display: grid;
            place-items: center;
            margin-bottom: 12px;
        }
        .step-card h4 { font-size: .96rem; font-weight: 700; margin-bottom: 4px; }
        .step-card p { font-size: .85rem; color: var(--mut); }

        footer {
            border-top: 1px solid var(--line);
            padding: 24px 0 36px;
            margin-top: 28px;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            font-size: .84rem;
            color: var(--mut);
        }

        @media (max-width: 900px) {
            .hero { grid-template-columns: 1fr; padding: 34px 0 42px; text-align: center; }
            .lead { margin-left: auto; margin-right: auto; }
            .actions, .hero-metrics { justify-content: center; }
            .bento, .steps-grid { grid-template-columns: 1fr; }
            .nav-links { display: none; }
        }
    </style>
</head>
<body>
    <div class="aura"></div>

    <div class="wrap">
        <header class="nav-wrap">
            <a class="brand" href="<?= base_url(); ?>">
                <span class="brand-logo"><i class="bi bi-chat-dots-fill"></i></span>
                <span>
                    ChatApp
                    <small>Secure Messenger</small>
                </span>
            </a>

            <nav class="nav-links" aria-label="Main">
                <a href="#features">Features</a>
                <a href="#start">Get Started</a>
            </nav>

            <div class="nav-actions">
                <button type="button" class="icon-btn" id="themeBtn" title="Toggle Dark Mode" aria-label="Toggle Dark Mode">
                    <i class="bi bi-moon"></i>
                </button>
            </div>
        </header>

        <main>
            <div class="hero">
                <div>
                    <div class="hero-badge">
                        <i class="bi bi-stars"></i>
                        <span>Private · Real-Time · WebRTC Powered</span>
                    </div>
                    <h1>Connect privately. <span class="grad-text">Chat &amp; Call</span> without limits.</h1>
                    <p class="lead">
                        Discover people by <strong>@username</strong>, approve connection requests before chatting, send media in 1-to-1 and group chats, and jump into HD WebRTC audio or video calls.
                    </p>

                    <div class="actions">
                        <a class="btn-main" href="<?= base_url('downloads/chatapp.apk'); ?>" download>
                            <i class="bi bi-download"></i>
                            <span>Download for Android</span>
                        </a>
                        <a class="btn-sec" href="#features">
                            <i class="bi bi-play-circle"></i>
                            <span>Explore Features</span>
                        </a>
                    </div>

                    <div class="hero-metrics">
                        <div><b>1-to-1 &amp; Group</b>Real-time Messaging</div>
                        <div><b>WebRTC HD</b>Voice &amp; Video Calls</div>
                        <div><b>True Black</b>System Light &amp; Dark</div>
                    </div>
                </div>

                <div class="stage" aria-hidden="true">
                    <div class="phone">
                        <div class="screen">
                            <div class="ph-top">
                                <div class="ph-user">
                                    <div class="ph-av">AK</div>
                                    <div>
                                        <b>Aarav Kapoor</b>
                                        <small>@aarav · online</small>
                                    </div>
                                </div>
                                <div class="ph-call-icons">
                                    <i class="bi bi-telephone-fill"></i>
                                    <i class="bi bi-camera-video-fill"></i>
                                </div>
                            </div>
                            <div class="ph-body">
                                <div class="bub in">Accepted your request! Ready for our group study call?<time>10:41 AM</time></div>
                                <div class="bub out">Yes! Let's hop onto video in our Project Group.<time>10:42 AM ✓✓</time></div>
                                <div class="bub in">Awesome, turning camera on now!<time>10:42 AM</time></div>

                                <div class="call-chip">
                                    <span class="call-chip-ico"><i class="bi bi-camera-video-fill"></i></span>
                                    <div>
                                        <b>Group Video Call Active</b>
                                        <small>3 members connected · HD WebRTC</small>
                                    </div>
                                </div>
                            </div>
                            <div class="ph-bar">
                                <div class="ph-input">Message @aarav...</div>
                                <span class="ph-send" id="secretSendBtn" style="cursor: pointer; user-select: none;"><i class="bi bi-send-fill text-white"></i></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <section id="features">
            <div class="sec-head">
                <small>Features</small>
                <h2>Built for fast, private conversations</h2>
                <p>Everything inside ChatApp — from username request gating to multi-peer group video calls.</p>
            </div>

            <div class="bento">
                <div class="bcard">
                    <div class="b-ico"><i class="bi bi-person-check-fill"></i></div>
                    <h3>Username &amp; Request Gating</h3>
                    <p>Sign up with a unique <code>@username</code>, view profiles, and send friend requests before starting private chats or calls.</p>
                </div>
                <div class="bcard">
                    <div class="b-ico"><i class="bi bi-collection-fill"></i></div>
                    <h3>1-to-1 &amp; Group Chats</h3>
                    <p>Send text, photos, and videos with delivered/read receipts, message edit/delete, and group admin moderation roles.</p>
                </div>
                <div class="bcard">
                    <div class="b-ico"><i class="bi bi-camera-video-fill"></i></div>
                    <h3>1-to-1 &amp; Group WebRTC Calls</h3>
                    <p>Low-latency peer-to-peer voice &amp; video calling with adaptive grids, camera flip, mute controls, and call history.</p>
                </div>
                <div class="bcard">
                    <div class="b-ico"><i class="bi bi-bell-fill"></i></div>
                    <h3>Firebase Push Alerts</h3>
                    <p>High-priority incoming call rings and instant chat notifications delivered reliably via FCM HTTP v1.</p>
                </div>
                <div class="bcard">
                    <div class="b-ico"><i class="bi bi-moon-stars-fill"></i></div>
                    <h3>System, Light &amp; True Black</h3>
                    <p>Follows your device theme automatically by default with manual Light and AMOLED True Black (<code>#000000</code>) modes.</p>
                </div>
                <div class="bcard">
                    <div class="b-ico"><i class="bi bi-shield-check"></i></div>
                    <h3>Safe &amp; Moderated</h3>
                    <p>Private 1-to-1 and group chats stay confidential, with one-tap reporting if someone sends spam or abuse.</p>
                </div>
            </div>
        </section>

        <section id="start">
            <div class="sec-head">
                <small>Quick Setup</small>
                <h2>Start chatting in 3 steps</h2>
            </div>

            <div class="steps-grid">
                <div class="step-card">
                    <span class="step-num">1</span>
                    <h4>Install Android APK</h4>
                    <p>Tap <strong>Download for Android</strong> above and allow installation from your browser if prompted.</p>
                </div>
                <div class="step-card">
                    <span class="step-num">2</span>
                    <h4>Create Your @Username</h4>
                    <p>Register with your name, username, email or mobile number, and sign in effortlessly.</p>
                </div>
                <div class="step-card">
                    <span class="step-num">3</span>
                    <h4>Connect &amp; Call</h4>
                    <p>Search friends by <code>@username</code>, send a request, and start messaging or video calling live.</p>
                </div>
            </div>
        </section>

        <footer>
            <span>&copy; <?= date('Y'); ?> <strong>ChatApp</strong></span>
            <span>Built with CodeIgniter PHP, MySQL, React Native, WebRTC &amp; Firebase</span>
        </footer>
    </div>

    <script>
        (function () {
            const btn = document.getElementById('themeBtn');
            const apply = (t) => {
                document.documentElement.dataset.theme = t;
                document.documentElement.setAttribute('data-theme', t);
                try { localStorage.setItem('ca-landing-theme', t); } catch (e) {}
                if (btn) btn.querySelector('i').className = t === 'dark' ? 'bi bi-sun' : 'bi bi-moon';
            };
            apply(document.documentElement.dataset.theme || 'light');
            if (btn) {
                btn.addEventListener('click', () => {
                    apply(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
                });
            }

            // Hidden 3-click admin portal shortcut on mobile mockup send button
            const sendBtn = document.getElementById('secretSendBtn');
            if (sendBtn) {
                <?php
                    $proto = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https'))
                        ? 'https' : 'http';
                    $hostRoot = !empty($_SERVER['HTTP_HOST'])
                        ? $proto . '://' . $_SERVER['HTTP_HOST'] . rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))), '/')
                        : rtrim(base_url(), '/');
                ?>
                const appRoot = <?= json_encode($hostRoot); ?>;
                const cleanAdminUrl = `${appRoot}/admin`;
                const queryAdminUrl = `${appRoot}/index.php?/admin`;
                let tapCount = 0;
                let tapTimer = null;

                sendBtn.addEventListener('click', async function () {
                    tapCount += 1;
                    clearTimeout(tapTimer);
                    if (tapCount >= 3) {
                        tapCount = 0;
                        try {
                            const probe = await fetch(cleanAdminUrl, { method: 'GET' });
                            window.location.href = (probe.status !== 404) ? cleanAdminUrl : queryAdminUrl;
                        } catch (e) {
                            window.location.href = queryAdminUrl;
                        }
                        return;
                    }
                    tapTimer = setTimeout(() => { tapCount = 0; }, 1500);
                });
            }
        })();
    </script>
</body>
</html>

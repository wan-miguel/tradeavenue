<?php
session_start();
include("db_connect.php");

if (isset($_SESSION['role'])) {
    $dashboard = ($_SESSION['role'] === 'admin') ? 'admindashboard.php' : 'cashierdashboard.php';
    header("Location: $dashboard");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TradeAvenue | Central System</title>
<link rel="icon" type="image/x-icon" href="images/logo_transparent.png">
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>

/* ── Reset & Core ────────────────────────────────────── */
*, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }

:root {
  --g:       #168217;
  --g-glow:  rgba(22,130,23,.45);
  --text:    #f0f0f0;
  --muted:   rgba(255,255,255,.38);
  --muted2:  rgba(255,255,255,.16);
  --border:  rgba(255,255,255,.09);
  --border-g:rgba(22,130,23,.5);
  --card:    rgba(6,6,6,.65);
}

body {
  font-family: 'Outfit', sans-serif;
  min-height: 100vh;
  background: #050505 url('images/background2.png') center/cover no-repeat fixed;
  display: flex;
  align-items: stretch;
  overflow: hidden;
  color: var(--text);
}

body::before {
  content: '';
  position: fixed; inset: 0; z-index: 0;
  background: radial-gradient(
    circle at 30% 50%, 
    rgba(0,0,0,0.85) 0%, 
    rgba(0,0,0,0.4) 50%, 
    rgba(0,0,0,0.9) 100%
  );
}

/* ── Topbar ─────────────────────────────────────────── */
.topbar {
  position: fixed; top:0; left:0; right:0; z-index:30;
  height: 48px;
  display: flex; align-items: center; justify-content: space-between;
  padding: 0 40px;
  background: rgba(0,0,0,.3);
  backdrop-filter: blur(10px);
  border-bottom: 1px solid var(--border);
}
.topbar-brand { display: flex; align-items: center; gap: 10px; }
.topbar-brand img { width: 18px; filter: drop-shadow(0 0 4px var(--g)); }
.topbar-brand span { font-family: 'Bebas Neue', sans-serif; font-size: 16px; letter-spacing: 3px; }
.topbar-right { display: flex; align-items: center; gap: 20px; }
.t-item { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--muted); }
#clock { font-size: 12px; color: var(--muted); letter-spacing: 2px; }

/* ── Layout ──────────────────────────────────────────── */
.layout {
  position: relative; z-index: 10;
  display: flex; width: 100%; align-items: center;
}

/* ── Animated Hero Section ───────────────────────────── */
.brand-hero {
  flex: 1;
  padding: 0 0 0 clamp(36px, 6vw, 90px);
  display: flex; flex-direction: column; justify-content: center;
  min-height: 100vh;
  pointer-events: none;
}

.brand-eyebrow {
  display: flex; align-items: center; gap: 12px; margin-bottom: 20px;
  opacity: 0; animation: fadeRight 1s 0.5s forwards;
}
.brand-eyebrow-line { width: 32px; height: 1.5px; background: var(--g); box-shadow: 0 0 8px var(--g); }
.brand-eyebrow span { font-size: 11px; letter-spacing: 4px; text-transform: uppercase; color: var(--g); font-weight: 500; }

.brand-name {
  font-family: 'Bebas Neue', sans-serif;
  font-size: clamp(72px, 10vw, 130px);
  line-height: .88; letter-spacing: 3px;
  color: rgba(255,255,255,0.85);
  margin-bottom: 28px;
  opacity: 0;
  filter: blur(10px);
  animation: 
    revealText 1.2s 0.7s cubic-bezier(0.22, 1, 0.36, 1) forwards,
    floating 6s ease-in-out infinite;
}

.brand-name em {
  display: block;
  color: var(--g);
  font-style: normal;
  text-shadow: 0 0 40px rgba(22,130,23,0.6);
}

.brand-desc {
  font-size: 13px; color: var(--muted); line-height: 1.8; max-width: 300px;
  opacity: 0; animation: fadeUp 1s 1s forwards;
}

/* ── Login Card ──────────────────────────────────────── */
.card-wrap {
  flex: 1.4; 
  display: flex; 
  align-items: center; 
  justify-content: center;
  min-height: 100vh;
  padding: 80px 40px 60px; /* Increased bottom padding to push the card up */
  margin-top: -10px;      /* Pulls the entire container slightly higher */
}

.card {
  width: 100%;
  max-width: 480px; 
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 22px;
  overflow: hidden;
  backdrop-filter: blur(25px);
  box-shadow: 0 32px 72px rgba(0,0,0,0.6);
  opacity: 0;
  animation: cardIn 1s 0.8s cubic-bezier(0.22, 1, 0.36, 1) forwards;
}

.card-top-line { height: 2px; background: linear-gradient(90deg, var(--g), transparent); }
.card-body { padding: 45px 42px; }
.c-title { font-family: 'Bebas Neue', sans-serif; font-size: 42px; letter-spacing: 2px; margin-bottom: 8px; }
.c-sub { font-size: 13px; color: var(--muted); margin-bottom: 30px; }

/* Fields */
.c-fields { display: flex; flex-direction: column; gap: 16px; }
.c-input-row { display: flex; align-items: center; background: rgba(255,255,255,0.04); border: 1px solid var(--border); border-radius: 11px; overflow: hidden; transition: 0.3s; }
.c-input-row:focus-within { border-color: var(--border-g); background: rgba(22,130,23,0.06); }
.c-ico { width: 50px; height: 54px; display: flex; align-items: center; justify-content: center; color: var(--muted); border-right: 1px solid var(--border); }
.c-input-row input { flex:1; height:54px; background:transparent; border:none; outline:none; color:#fff; padding:0 16px; font-size: 15px; }

/* Button */
.c-btn {
  width: 100%; height: 56px; margin-top: 10px; background: var(--g); border: none; border-radius: 11px; color: #fff;
  font-family: 'Bebas Neue', sans-serif; font-size: 20px; letter-spacing: 4px; cursor: pointer; transition: 0.3s;
}
.c-btn:hover { filter:brightness(1.1); transform:translateY(-2px); box-shadow:0 12px 28px var(--g-glow); }

/* ── Forgot Password Link ────────────────────────────── */
.forgot-wrap {
  text-align: right;
  margin-top: -4px;
  margin-bottom: 4px;
}
.forgot-link {
  font-size: 12px;
  color: var(--muted);
  text-decoration: none;
  letter-spacing: 0.3px;
  transition: color 0.2s;
  cursor: pointer;
  background: none;
  border: none;
  font-family: 'Outfit', sans-serif;
}
.forgot-link:hover { color: var(--g); }

/* Footer */
.card-footer { padding: 18px 42px; border-top: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
.cf-text { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted2); }
.cf-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--g); box-shadow: 0 0 7px var(--g); }

/* ── Forgot Password Overlay ─────────────────────────── */
.fp-overlay {
  position: fixed; inset: 0; z-index: 999;
  background: rgba(0,0,0,0.75);
  backdrop-filter: blur(8px);
  display: none; align-items: center; justify-content: center;
}
.fp-overlay.active { display: flex; }

.fp-modal {
  background: rgba(10,10,10,0.95);
  border: 1px solid var(--border);
  border-radius: 20px;
  width: 420px;
  overflow: hidden;
  box-shadow: 0 30px 70px rgba(0,0,0,0.7);
  animation: modalPop 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
}

@keyframes modalPop {
  from { opacity: 0; transform: scale(0.88) translateY(24px); }
  to   { opacity: 1; transform: scale(1) translateY(0); }
}

.fp-top { height: 2px; background: linear-gradient(90deg, var(--g), transparent); }
.fp-body { padding: 36px 38px 32px; }
.fp-icon-ring {
  width: 52px; height: 52px; border-radius: 50%;
  background: rgba(22,130,23,0.12); border: 1px solid rgba(22,130,23,0.3);
  display: flex; align-items: center; justify-content: center;
  font-size: 22px; color: var(--g); margin-bottom: 18px;
}
.fp-title { font-family: 'Bebas Neue', sans-serif; font-size: 30px; letter-spacing: 2px; margin-bottom: 6px; }
.fp-desc { font-size: 12px; color: var(--muted); line-height: 1.7; margin-bottom: 24px; }

.fp-input-row {
  display: flex; align-items: center;
  background: rgba(255,255,255,0.04);
  border: 1px solid var(--border);
  border-radius: 11px; overflow: hidden; transition: 0.3s;
  margin-bottom: 14px;
}
.fp-input-row:focus-within { border-color: var(--border-g); background: rgba(22,130,23,0.06); }
.fp-ico { width: 48px; height: 52px; display: flex; align-items: center; justify-content: center; color: var(--muted); border-right: 1px solid var(--border); font-size: 18px; }
.fp-input-row input { flex:1; height:52px; background:transparent; border:none; outline:none; color:#fff; padding:0 14px; font-size:14px; font-family:'Outfit',sans-serif; }

.fp-btn {
  width: 100%; height: 50px; background: var(--g); border: none; border-radius: 11px;
  color: #fff; font-family: 'Bebas Neue', sans-serif; font-size: 18px; letter-spacing: 3px;
  cursor: pointer; transition: 0.3s; margin-bottom: 14px;
}
.fp-btn:hover { filter: brightness(1.1); box-shadow: 0 8px 22px var(--g-glow); }
.fp-btn:disabled { opacity: 0.5; cursor: not-allowed; }

.fp-cancel {
  width: 100%; height: 44px; background: transparent;
  border: 1px solid var(--border); border-radius: 11px;
  color: var(--muted); font-family: 'Outfit', sans-serif; font-size: 13px;
  cursor: pointer; transition: 0.3s;
}
.fp-cancel:hover { border-color: rgba(255,255,255,0.2); color: var(--text); }

.fp-msg {
  font-size: 12px; line-height: 1.6; padding: 12px 14px;
  border-radius: 9px; margin-bottom: 14px; display: none;
}
.fp-msg.success { background: rgba(22,130,23,0.12); border: 1px solid rgba(22,130,23,0.3); color: #7de87e; }
.fp-msg.error   { background: rgba(255,62,62,0.1);  border: 1px solid rgba(255,62,62,0.25); color: #ff9090; }

/* ── Animations ───────────────────────────────────────── */
@keyframes revealText {
  from { opacity: 0; filter: blur(20px); transform: scale(0.95); }
  to { opacity: 1; filter: blur(0); transform: scale(1); }
}
@keyframes floating {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-10px); }
}
@keyframes fadeRight {
  from { opacity: 0; transform: translateX(-30px); }
  to { opacity: 1; transform: translateX(0); }
}
@keyframes fadeUp {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}
@keyframes cardIn {
  from { opacity: 0; transform: translateX(40px); }
  to { opacity: 1; transform: translateX(0); }
}
@keyframes shake { 0%,100% { transform:translateX(0); } 20% { transform:translateX(-10px); } 40% { transform:translateX(10px); } }
.shake { animation: shake .42s ease both !important; }

.corner-stamp { position: fixed; bottom:28px; left:36px; opacity: 0.22; display: flex; flex-direction: column; gap: 4px; }
.corner-stamp span { font-size: 10px; letter-spacing: 2px; text-transform: uppercase; }
</style>
</head>
<body>

<nav class="topbar">
  <div class="topbar-brand">
    <img src="images/logo_transparent.png" alt="logo">
    <span>TradeAvenue</span>
  </div>
  <div class="topbar-right">
    <div class="t-item" id="conn-stat"><i class='bx bx-wifi' id="wifi-icon"></i> <span id="conn-lbl">Online</span></div>
    <div class="t-item"><i class='bx bx-time-five'></i> <span id="clock">00:00</span></div>
  </div>
</nav>

<div class="layout">
  <div class="brand-hero">
    <div class="brand-eyebrow">
      <div class="brand-eyebrow-line"></div>
      <span>Central System</span>
    </div>
    <h1 class="brand-name">Trade<em>Avenue</em></h1>
    <p class="brand-desc">Integrated inventory and central intelligence platform. Authorized personnel only.</p>
  </div>

  <div class="card-wrap">
    <div class="card" id="loginCard">
      <div class="card-top-line"></div>
      <div class="card-body">
        <div class="card-header">
          <div class="c-eyebrow">Welcome!</div>
          <h2 class="c-title">System<br>Login</h2>
          <p class="c-sub">Provide your credentials to access the system.</p>
        </div>

        <div class="c-error" id="err-box" style="display:none; color:#ff8888; font-size:12px; margin-bottom:15px;">
           <span id="err-msg"></span>
        </div>

        <form id="loginForm" autocomplete="off">
          <div class="c-fields">
            <div class="c-field">
              <label class="c-label">Username</label>
              <div class="c-input-row">
                <div class="c-ico"><i class='bx bx-user'></i></div>
                <input type="text" name="username" placeholder="Username" required>
              </div>
            </div>

            <div class="c-field">
              <label class="c-label">Password</label>
              <div class="c-input-row">
                <div class="c-ico"><i class='bx bx-lock-alt'></i></div>
                <input type="password" id="password" name="password" placeholder="Password" required>
              </div>
            </div>

            <!-- Forgot Password Link -->
            <div class="forgot-wrap">
              <button type="button" class="forgot-link" onclick="openForgotModal()">
                <i class='bx bx-help-circle' style="font-size:11px;vertical-align:middle;margin-right:3px;"></i>
                Forgot password?
              </button>
            </div>

            <button type="submit" class="c-btn" id="loginBtn">Login</button>
          </div>
        </form>
      </div>
      <div class="card-footer">
        <span class="cf-text">To God Be the Glory</span>
        <div class="cf-dot"></div>
        <span class="cf-text">TradeAvenue Central</span>
      </div>
    </div>
  </div>
</div>

<div class="corner-stamp">
  <span>Env · Production</span>
  <span>Access · Restricted</span>
</div>

<!-- ── Forgot Password Modal ──────────────────────────── -->
<div class="fp-overlay" id="fpOverlay" onclick="if(event.target===this) closeForgotModal()">
  <div class="fp-modal">
    <div class="fp-top"></div>
    <div class="fp-body">
      <div class="fp-icon-ring"><i class='bx bx-envelope'></i></div>
      <div class="fp-title">Password Reset</div>
      <p class="fp-desc">Enter your recovery email address. If it matches an account in our system, we'll send you a password reset link.</p>

      <div id="fp-msg" class="fp-msg"></div>

      <div class="fp-input-row">
        <div class="fp-ico"><i class='bx bx-at'></i></div>
        <input type="email" id="fp-email" placeholder="Recovery email address" autocomplete="off">
      </div>

      <button class="fp-btn" id="fp-send-btn" onclick="sendResetLink()">
        <i class='bx bx-send' style="margin-right:6px;font-size:16px;vertical-align:middle;"></i>
        Send Reset Link
      </button>
      <button class="fp-cancel" onclick="closeForgotModal()">Cancel</button>
    </div>
  </div>
</div>

<script>
// ── Login Logic ───────────────────────────────────────
document.getElementById('loginForm').addEventListener('submit', function(e) {
  e.preventDefault();
  const btn = document.getElementById('loginBtn'), errBox = document.getElementById('err-box'), errMsg = document.getElementById('err-msg');
  btn.textContent = 'Authenticating...';

  fetch('login_process.php', { method:'POST', body: new FormData(this) })
    .then(r => r.json())
    .then(data => {
      if (data.status === 'success') {
        btn.textContent = '✓ Access Granted';
        btn.style.background = '#1ca01d';
        setTimeout(() => window.location.href = data.redirect, 600);
      } else {
        btn.textContent = 'Login';
        errMsg.textContent = data.message;
        errBox.style.display = 'block';
        const card = document.getElementById('loginCard');
        card.classList.add('shake');
        setTimeout(() => card.classList.remove('shake'), 500);
      }
    });
});

// ── Forgot Password Logic ─────────────────────────────
function openForgotModal() {
  document.getElementById('fpOverlay').classList.add('active');
  document.getElementById('fp-email').value = '';
  hideFpMsg();
  document.getElementById('fp-send-btn').disabled = false;
  document.getElementById('fp-send-btn').innerHTML = '<i class="bx bx-send" style="margin-right:6px;font-size:16px;vertical-align:middle;"></i> Send Reset Link';
  setTimeout(() => document.getElementById('fp-email').focus(), 100);
}

function closeForgotModal() {
  document.getElementById('fpOverlay').classList.remove('active');
}

function showFpMsg(type, text) {
  const el = document.getElementById('fp-msg');
  el.className = 'fp-msg ' + type;
  el.innerHTML = (type === 'success' ? '<i class="bx bx-check-circle"></i> ' : '<i class="bx bx-error-circle"></i> ') + text;
  el.style.display = 'block';
}

function hideFpMsg() {
  const el = document.getElementById('fp-msg');
  el.style.display = 'none';
}

function sendResetLink() {
  const email = document.getElementById('fp-email').value.trim();
  const btn   = document.getElementById('fp-send-btn');

  if (!email) { showFpMsg('error', 'Please enter your email address.'); return; }
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { showFpMsg('error', 'Please enter a valid email address.'); return; }

  btn.disabled = true;
  btn.innerHTML = '<i class="bx bx-loader-alt bx-spin" style="margin-right:6px;font-size:16px;vertical-align:middle;"></i> Sending...';
  hideFpMsg();

  fetch('forgot_password.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email })
  })
  .then(r => r.json())
  .then(data => {
    if (data.status === 'success') {
      showFpMsg('success', data.message);
      btn.innerHTML = '✓ Email Sent';
    } else {
      showFpMsg('error', data.message);
      btn.disabled = false;
      btn.innerHTML = '<i class="bx bx-send" style="margin-right:6px;font-size:16px;vertical-align:middle;"></i> Send Reset Link';
    }
  })
  .catch(() => {
    showFpMsg('error', 'Connection error. Please try again.');
    btn.disabled = false;
    btn.innerHTML = '<i class="bx bx-send" style="margin-right:6px;font-size:16px;vertical-align:middle;"></i> Send Reset Link';
  });
}

// Allow Enter key in email field
document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('fp-email').addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); sendResetLink(); }
  });
});

// ── Clock ─────────────────────────────────────────────
(function tick() {
  const n = new Date();
  document.getElementById('clock').textContent = n.getHours().toString().padStart(2,'0') + ':' + n.getMinutes().toString().padStart(2,'0');
  setTimeout(tick, 1000);
})();
</script>
</body>
</html>
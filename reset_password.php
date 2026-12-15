<?php
/**
 * reset_password.php
 * Validates the reset token and allows the user to set a new password.
 */
session_start();
require_once 'db_connect.php';

$token   = trim($_GET['token'] ?? '');
$error   = '';
$success = false;
$valid   = false;
$user    = null;

if (!empty($token)) {
    $stmt = $conn->prepare("
        SELECT pr.id, pr.user_id, pr.expires_at, pr.used, u.full_name, u.username
        FROM password_resets pr
        JOIN users u ON pr.user_id = u.user_id
        WHERE pr.token = ? LIMIT 1
    ");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    $reset  = $result->fetch_assoc();
    $stmt->close();

    if (!$reset) {
        $error = 'Invalid or expired reset link. Please request a new one.';
    } elseif ($reset['used']) {
        $error = 'This reset link has already been used. Please request a new one.';
    } elseif (strtotime($reset['expires_at']) < time()) {
        $error = 'This reset link has expired. Please request a new one.';
        $conn->query("DELETE FROM password_resets WHERE id = {$reset['id']}");
    } else {
        $valid = true;
        $user  = $reset;
    }
} else {
    $error = 'No reset token provided.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid) {
    $newPassword  = $_POST['new_password']     ?? '';
    $confirmPass  = $_POST['confirm_password'] ?? '';
    $postedToken  = $_POST['token']            ?? '';

    if ($postedToken !== $token) {
        $error = 'Security mismatch. Please try again.';
    } elseif (strlen($newPassword) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($newPassword !== $confirmPass) {
        $error = 'Passwords do not match.';
    } elseif (!preg_match('/[A-Z]/', $newPassword)) {
        $error = 'Password must contain at least one uppercase letter.';
    } elseif (!preg_match('/[0-9]/', $newPassword)) {
        $error = 'Password must contain at least one number.';
    } else {
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
        $stmt->bind_param("si", $hash, $user['user_id']);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("UPDATE password_resets SET used = 1 WHERE id = ?");
        $stmt->bind_param("i", $user['id']);
        $stmt->execute();
        $stmt->close();

        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TradeAvenue | Reset Password</title>
<link rel="icon" type="image/x-icon" href="images/logo_transparent.png">
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }

:root {
  --g:        #168217;
  --g-dim:    rgba(22,130,23,.15);
  --g-glow:   rgba(22,130,23,.4);
  --g-border: rgba(22,130,23,.42);
  --text:     #f0f0f0;
  --muted:    rgba(255,255,255,.38);
  --muted2:   rgba(255,255,255,.13);
  --border:   rgba(255,255,255,.08);
  --card:     rgba(8,8,8,.84);
  --surface:  rgba(255,255,255,.04);
}

body {
  font-family: 'Outfit', sans-serif;
  min-height: 100vh;
  background: #050505 url('images/background2.png') center/cover no-repeat fixed;
  display: flex; align-items: center; justify-content: center;
  padding: 24px 16px;
  color: var(--text);
}

body::before {
  content:'';
  position:fixed; inset:0; z-index:0;
  background: radial-gradient(ellipse at 65% 50%, rgba(22,130,23,.07) 0%, rgba(0,0,0,.83) 65%);
}

/* ── Card ── */
.wrap { position:relative; z-index:10; width:100%; max-width:400px; }

.card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 20px;
  overflow: hidden;
  backdrop-filter: blur(28px);
  box-shadow: 0 28px 64px rgba(0,0,0,.7), inset 0 0 0 1px rgba(255,255,255,.03);
  opacity: 0;
  animation: cardIn .6s cubic-bezier(.22,1,.36,1) .08s forwards;
}

@keyframes cardIn {
  from { opacity:0; transform:translateY(20px) scale(.985); }
  to   { opacity:1; transform:translateY(0)    scale(1);    }
}

.card-accent { height:2px; background:linear-gradient(90deg, var(--g), rgba(22,130,23,.25) 55%, transparent); }
.card-body   { padding:28px 30px 24px; }

/* ── Top row ── */
.toprow { display:flex; align-items:center; justify-content:space-between; margin-bottom:22px; }

.brand { display:flex; align-items:center; gap:8px; }
.brand img  { width:16px; filter:drop-shadow(0 0 5px var(--g)); }
.brand span { font-family:'Bebas Neue',sans-serif; font-size:13px; letter-spacing:3px; color:var(--muted); }

.pill {
  display:flex; align-items:center; gap:5px;
  padding:3px 9px; border-radius:20px;
  font-size:9px; font-weight:700; letter-spacing:.8px; text-transform:uppercase;
}
.pill.ok      { background:rgba(22,130,23,.12); border:1px solid rgba(22,130,23,.22); color:#6be07c; }
.pill.bad     { background:rgba(255,62,62,.1);  border:1px solid rgba(255,62,62,.2);  color:#ff8080; }
.pill.success { background:rgba(52,152,219,.1); border:1px solid rgba(52,152,219,.2); color:#7bbfed; }
.pill-dot { width:5px; height:5px; border-radius:50%; background:currentColor; animation: blink 2s infinite; }
@keyframes blink { 0%,100%{opacity:1} 50%{opacity:.4} }

/* ── Hero ── */
.hero { display:flex; align-items:center; gap:13px; margin-bottom:18px; }
.icon-sq {
  width:42px; height:42px; border-radius:11px; flex-shrink:0;
  display:flex; align-items:center; justify-content:center; font-size:19px;
}
.icon-sq.green { background:var(--g-dim);              border:1px solid var(--g-border);            color:var(--g);   }
.icon-sq.red   { background:rgba(255,62,62,.1);         border:1px solid rgba(255,62,62,.22);         color:#ff5555;    }
.icon-sq.blue  { background:rgba(52,152,219,.1);        border:1px solid rgba(52,152,219,.22);        color:#3498db;    }

.c-title { font-family:'Bebas Neue',sans-serif; font-size:24px; letter-spacing:1.5px; line-height:1.1; }
.c-sub   { font-size:11.5px; color:var(--muted); line-height:1.5; margin-top:2px; }

/* ── Alert ── */
.alert {
  display:flex; align-items:flex-start; gap:8px;
  padding:10px 13px; border-radius:9px;
  font-size:12px; line-height:1.5; margin-bottom:16px;
}
.alert i { font-size:14px; flex-shrink:0; margin-top:1px; }
.alert.error   { background:rgba(255,62,62,.07);  border:1px solid rgba(255,62,62,.18);  color:#ff9090; }
.alert.success { background:rgba(22,130,23,.07);  border:1px solid rgba(22,130,23,.22); color:#7de87e; }

/* ── Form fields ── */
.fields { display:flex; flex-direction:column; gap:11px; }

.field-label {
  display:block; font-size:10px; color:var(--muted);
  text-transform:uppercase; letter-spacing:1px; margin-bottom:5px;
}

.input-row {
  display:flex; align-items:center; height:46px;
  background:var(--surface); border:1px solid var(--border);
  border-radius:10px; overflow:hidden; transition:.22s;
}
.input-row:focus-within {
  border-color:var(--g-border);
  background:rgba(22,130,23,.05);
  box-shadow:0 0 0 3px rgba(22,130,23,.07);
}
.i-ico {
  width:40px; height:100%; flex-shrink:0;
  display:flex; align-items:center; justify-content:center;
  color:var(--muted); border-right:1px solid var(--border); font-size:15px;
}
.input-row input {
  flex:1; height:100%; background:transparent; border:none; outline:none;
  color:#fff; padding:0 10px; font-size:13px; font-family:'Outfit',sans-serif;
}
.eye-btn {
  width:38px; height:100%; background:none; border:none; flex-shrink:0;
  color:var(--muted); cursor:pointer; font-size:15px;
  display:flex; align-items:center; justify-content:center;
  transition:color .18s;
}
.eye-btn:hover { color:var(--g); }

/* ── Strength ── */
.strength-row { display:flex; align-items:center; gap:8px; margin-top:6px; }
.seg-wrap { display:flex; gap:3px; flex:1; }
.seg {
  flex:1; height:3px; border-radius:3px;
  background:rgba(255,255,255,.07); transition:background .3s ease;
}
.slbl { font-size:10px; color:var(--muted); min-width:34px; text-align:right; transition:color .3s; }

/* ── Req pills ── */
.pills { display:flex; gap:5px; flex-wrap:wrap; margin-top:7px; }
.rpill {
  display:inline-flex; align-items:center; gap:3px;
  padding:2px 8px; border-radius:20px; font-size:10px; font-weight:600;
  border:1px solid rgba(255,255,255,.07); background:rgba(255,255,255,.03);
  color:#444; transition:.22s;
}
.rpill i { font-size:10px; }
.rpill.met { color:#6be07c; border-color:rgba(107,224,124,.2); background:rgba(107,224,124,.06); }

/* ── Match indicator ── */
.match-hint { font-size:10px; margin-top:5px; height:14px; transition:.2s; }
.match-hint.ok  { color:#6be07c; }
.match-hint.bad { color:#ff8080; }

/* ── Submit ── */
.c-btn {
  width:100%; height:46px; background:var(--g); border:none; border-radius:10px;
  color:#fff; font-family:'Bebas Neue',sans-serif; font-size:16px; letter-spacing:3px;
  cursor:pointer; transition:.22s; margin-top:2px;
  display:flex; align-items:center; justify-content:center; gap:7px;
  text-decoration:none;
}
.c-btn:hover:not(:disabled) { filter:brightness(1.1); transform:translateY(-1px); box-shadow:0 8px 18px var(--g-glow); }
.c-btn:disabled { opacity:.45; cursor:not-allowed; transform:none !important; }

/* ── Back link ── */
.back-link {
  display:inline-flex; align-items:center; gap:5px;
  font-size:11.5px; color:var(--muted); text-decoration:none;
  margin-top:12px; transition:color .2s;
}
.back-link:hover { color:var(--g); }

/* ── Footer ── */
.card-footer {
  padding:12px 30px; border-top:1px solid var(--border);
  display:flex; align-items:center; justify-content:space-between;
}
.cf-text { font-size:9.5px; letter-spacing:1.2px; text-transform:uppercase; color:var(--muted2); }
.cf-dot  { width:5px; height:5px; border-radius:50%; background:var(--g); box-shadow:0 0 6px var(--g); }

@keyframes shake { 0%,100%{transform:translateX(0)} 25%{transform:translateX(-6px)} 75%{transform:translateX(6px)} }
.shake { animation:shake .35s ease; }
</style>
</head>
<body>
<div class="wrap">
  <div class="card" id="mainCard">
    <div class="card-accent"></div>
    <div class="card-body">

      <!-- Top row -->
      <div class="toprow">
        <div class="brand">
          <img src="images/logo_transparent.png" alt="logo">
          <span>TradeAvenue</span>
        </div>
        <?php if ($success): ?>
          <div class="pill success"><div class="pill-dot"></div> Complete</div>
        <?php elseif (!$valid): ?>
          <div class="pill bad"><div class="pill-dot"></div> Invalid</div>
        <?php else: ?>
          <div class="pill ok"><div class="pill-dot"></div> Verified</div>
        <?php endif; ?>
      </div>

      <?php if ($success): ?>
      <!-- ══ SUCCESS ══ -->
      <div class="hero">
        <div class="icon-sq green"><i class='bx bxs-check-shield'></i></div>
        <div>
          <div class="c-title">Password Updated</div>
          <div class="c-sub">You can now sign in with your new credentials.</div>
        </div>
      </div>
      <div class="alert success">
        <i class='bx bx-check-circle'></i>
        <span>Account <strong><?php echo htmlspecialchars($user['username']); ?></strong> secured successfully.</span>
      </div>
      <a href="default.php" class="c-btn"><i class='bx bx-log-in'></i> Back to Login</a>

      <?php elseif (!$valid): ?>
      <!-- ══ INVALID ══ -->
      <div class="hero">
        <div class="icon-sq red"><i class='bx bx-error-circle'></i></div>
        <div>
          <div class="c-title">Link Invalid</div>
          <div class="c-sub">This reset link can no longer be used.</div>
        </div>
      </div>
      <div class="alert error">
        <i class='bx bx-error-circle'></i>
        <span><?php echo htmlspecialchars($error); ?></span>
      </div>
      <a href="default.php" class="c-btn"><i class='bx bx-arrow-back'></i> Back to Login</a>

      <?php else: ?>
      <!-- ══ FORM ══ -->
      <div class="hero">
        <div class="icon-sq blue"><i class='bx bx-lock-open-alt'></i></div>
        <div>
          <div class="c-title">New Password</div>
          <div class="c-sub">Hi <strong style="color:#ddd"><?php echo htmlspecialchars($user['full_name']); ?></strong> — set a strong password.</div>
        </div>
      </div>

      <?php if ($error): ?>
      <div class="alert error"><i class='bx bx-error-circle'></i><span><?php echo htmlspecialchars($error); ?></span></div>
      <?php endif; ?>

      <form method="POST" id="resetForm">
        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
        <div class="fields">

          <!-- New Password -->
          <div>
            <label class="field-label">New Password</label>
            <div class="input-row">
              <div class="i-ico"><i class='bx bx-lock-alt'></i></div>
              <input type="password" name="new_password" id="new_password"
                     placeholder="Min. 8 characters"
                     autocomplete="new-password"
                     oninput="liveCheck()" required>
              <button type="button" class="eye-btn" onclick="togglePass('new_password','eye1')" tabindex="-1">
                <i class='bx bx-hide' id="eye1"></i>
              </button>
            </div>
            <div class="strength-row">
              <div class="seg-wrap">
                <div class="seg" id="s1"></div><div class="seg" id="s2"></div>
                <div class="seg" id="s3"></div><div class="seg" id="s4"></div>
              </div>
              <span class="slbl" id="slbl">—</span>
            </div>
            <div class="pills">
              <div class="rpill" id="r-len"><i class='bx bx-x'></i> 8+ chars</div>
              <div class="rpill" id="r-up"><i class='bx bx-x'></i>  Uppercase</div>
              <div class="rpill" id="r-num"><i class='bx bx-x'></i> Number</div>
            </div>
          </div>

          <!-- Confirm Password -->
          <div>
            <label class="field-label">Confirm Password</label>
            <div class="input-row" id="conf-row">
              <div class="i-ico"><i class='bx bx-lock'></i></div>
              <input type="password" name="confirm_password" id="confirm_password"
                     placeholder="Re-enter password"
                     autocomplete="new-password"
                     oninput="liveCheck()" required>
              <button type="button" class="eye-btn" onclick="togglePass('confirm_password','eye2')" tabindex="-1">
                <i class='bx bx-hide' id="eye2"></i>
              </button>
            </div>
            <div class="match-hint" id="match-hint"></div>
          </div>

          <button type="submit" class="c-btn" id="submitBtn">
            <i class='bx bx-check-shield'></i> Set New Password
          </button>

        </div>
      </form>

      <a href="default.php" class="back-link">
        <i class='bx bx-arrow-back'></i> Back to Login
      </a>
      <?php endif; ?>

    </div>
    <div class="card-footer">
      <span class="cf-text">To God Be the Glory</span>
      <div class="cf-dot"></div>
      <span class="cf-text">TradeAvenue Central</span>
    </div>
  </div>
</div>

<script>
function togglePass(id, eyeId) {
  const inp = document.getElementById(id);
  const eye = document.getElementById(eyeId);
  const show = inp.type === 'password';
  inp.type = show ? 'text' : 'password';
  eye.className = show ? 'bx bx-show' : 'bx bx-hide';
}

function liveCheck() {
  const pw = document.getElementById('new_password').value;
  const cw = document.getElementById('confirm_password').value;

  const hasLen   = pw.length >= 8;
  const hasUpper = /[A-Z]/.test(pw);
  const hasNum   = /[0-9]/.test(pw);
  const hasSpec  = /[^A-Za-z0-9]/.test(pw);
  const hasLong  = pw.length >= 12;

  setPill('r-len',  hasLen);
  setPill('r-up',   hasUpper);
  setPill('r-num',  hasNum);

  const score = [hasLen,hasUpper,hasNum,hasSpec,hasLong].filter(Boolean).length;
  const lvls  = [
    {n:0, c:'transparent',  t:'—'      },
    {n:1, c:'#ff3e3e',      t:'Weak'   },
    {n:2, c:'#f1c40f',      t:'Fair'   },
    {n:3, c:'#3498db',      t:'Good'   },
    {n:4, c:'#168217',      t:'Strong' },
  ];
  const lv = lvls[Math.min(score,4)];
  for (let i=1;i<=4;i++)
    document.getElementById('s'+i).style.background = i<=lv.n ? lv.c : 'rgba(255,255,255,.07)';
  const sl = document.getElementById('slbl');
  sl.textContent = lv.t;
  sl.style.color = lv.c === 'transparent' ? 'rgba(255,255,255,.38)' : lv.c;

  // Match
  const hint = document.getElementById('match-hint');
  const row  = document.getElementById('conf-row');
  if (!cw) { hint.textContent=''; hint.className='match-hint'; row.style.borderColor=''; return; }
  const match = pw === cw;
  hint.textContent  = match ? '✓ Passwords match' : '✗ Passwords do not match';
  hint.className    = 'match-hint ' + (match ? 'ok' : 'bad');
  row.style.borderColor = match ? 'rgba(22,130,23,.45)' : 'rgba(255,62,62,.4)';
}

function setPill(id, met) {
  const el = document.getElementById(id);
  el.className = 'rpill' + (met ? ' met' : '');
  el.querySelector('i').className = met ? 'bx bx-check' : 'bx bx-x';
}

document.getElementById('resetForm')?.addEventListener('submit', function() {
  const btn = document.getElementById('submitBtn');
  btn.disabled = true;
  btn.innerHTML = '<i class="bx bx-loader-alt bx-spin"></i> Updating...';
});
</script>
</body>
</html>
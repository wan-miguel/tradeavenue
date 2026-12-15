<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Dashboard</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
  <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
  <style>
    :root {
      --xbox-green: #168217;
      --bg-dark: #0a0a0a;
      --card-bg: rgba(255, 255, 255, 0.06);
      --card-border: rgba(255, 255, 255, 0.1);
      --text-main: #ffffff;
      --text-dim: rgba(255, 255, 255, 0.5);
      --danger: #ff3e3e;
      --bg-gradient-color: rgba(22, 130, 23, 0.15);
    }

    /* Light Mode Overrides */
    body.light-mode {
      --bg-dark: #f2f2f2;
      --card-bg: rgba(255, 255, 255, 0.8);
      --card-border: rgba(0, 0, 0, 0.1);
      --text-main: #1a1a1a;
      --text-dim: #666;
      --bg-gradient-color: rgba(22, 130, 23, 0.08);
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }
    
    body {
      font-family: 'Poppins', sans-serif;
      background-color: var(--bg-dark);
      background-image: 
        radial-gradient(circle at 0% 0%, var(--bg-gradient-color) 0%, transparent 50%),
        radial-gradient(circle at 100% 100%, rgba(255, 255, 255, 0.02) 0%, transparent 50%);
      color: var(--text-main);
      min-height: 100vh;
      transition: background-image 0.8s ease, background-color 0.4s ease, color 0.4s ease;
      overflow-x: hidden;
    }

    /* TOP BAR */
    .topbar { display: flex; align-items: center; justify-content: space-between; padding: 40px 60px; }
    .profile-group { display: flex; align-items: center; gap: 15px; }
    .avatar { width: 45px; height: 45px; border-radius: 50%; background: var(--xbox-green); border: 2px solid rgba(255,255,255,0.2); }
    
    .weather-widget { display: flex; align-items: center; gap: 10px; border-left: 1px solid var(--card-border); padding-left: 15px; margin-left: 5px; }
    .weather-widget i { font-size: 20px; color: #f1c40f; }

    .search-area { flex: 0 1 500px; position: relative; }
    .search-area input {
      width: 100%; padding: 12px 20px 12px 50px; border-radius: 8px;
      border: 1px solid var(--card-border); background: var(--card-bg); color: var(--text-main); outline: none;
    }
    .search-area i.search-icon { position: absolute; left: 18px; top: 50%; transform: translateY(-50%); color: var(--text-dim); }
    .search-area i.refresh-btn { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); color: var(--text-dim); cursor: pointer; transition: 0.3s; }
    .search-area i.refresh-btn:hover { color: var(--xbox-green); }

    .action-icons { display: flex; gap: 20px; align-items: center; position: relative; }
    .nav-btn { background: none; border: none; color: var(--text-dim); font-size: 26px; cursor: pointer; transition: 0.3s; position: relative; }
    .nav-btn:hover { color: var(--xbox-green); transform: scale(1.1); }
    
    .notif-badge { position: absolute; top: -2px; right: -2px; width: 10px; height: 10px; background: var(--danger); border-radius: 50%; border: 2px solid var(--bg-dark); }

    /* SKELETON ANIMATION */
    .skeleton { pointer-events: none; }
    .skeleton .card-content { visibility: hidden; }
    .skeleton::before {
      content: ""; position: absolute; top: 0; left: 0; width: 100%; height: 100%;
      background: linear-gradient(90deg, transparent, rgba(255,255,255,0.05), transparent);
      animation: shimmer 1.2s infinite;
    }
    @keyframes shimmer { 0% { transform: translateX(-100%); } 100% { transform: translateX(100%); } }

    /* DROPDOWNS */
    .dropdown {
      position: absolute; top: 45px; right: 0; width: 280px; 
      background: var(--bg-dark); border: 1px solid var(--card-border);
      border-radius: 12px; backdrop-filter: blur(20px); display: none;
      flex-direction: column; z-index: 1000; box-shadow: 0 15px 40px rgba(0,0,0,0.4);
      overflow: hidden;
    }
    .dropdown.active { display: flex; }
    .dropdown-header { padding: 15px 20px; font-size: 14px; font-weight: 600; border-bottom: 1px solid var(--card-border); background: rgba(255,255,255,0.03); }
    .dropdown-item { padding: 12px 20px; display: flex; align-items: center; gap: 12px; color: var(--text-dim); text-decoration: none; font-size: 13px; transition: 0.2s; }
    .dropdown-item:hover { background: var(--xbox-green); color: #fff; }

    /* GRID LAYOUT */
    main { max-width: 1400px; margin: auto; padding: 0 60px 60px; }
    h1 { font-size: 32px; font-weight: 600; margin-bottom: 30px; }
    .grid-container { display: grid; grid-template-columns: repeat(6, 1fr); grid-auto-rows: 160px; gap: 15px; }

    .card {
      background: var(--card-bg); border-radius: 10px; padding: 20px; border: 2px solid transparent;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); cursor: pointer;
      display: flex; flex-direction: column; backdrop-filter: blur(10px); position: relative;
      overflow: hidden;
    }
    .card:hover { transform: translateY(-5px); border-color: var(--xbox-green); background: rgba(255,255,255,0.1); box-shadow: 0 10px 30px rgba(0,0,0,0.2); }

    @keyframes cardPulse {
      0% { box-shadow: 0 0 0 0 rgba(255, 62, 62, 0.4); }
      70% { box-shadow: 0 0 0 15px rgba(255, 62, 62, 0); }
      100% { box-shadow: 0 0 0 0 rgba(255, 62, 62, 0); }
    }
    .pulse-danger { animation: cardPulse 2s infinite; border: 1px solid rgba(255, 62, 62, 0.3); }

    /* TILE TYPES */
    .pos-hero { grid-column: span 3; grid-row: span 2; background: var(--xbox-green); justify-content: space-between; color: #fff; }
    .inventory-wide { grid-column: span 3; }
    .dss-forecast { grid-column: span 3; border: 1px solid var(--xbox-green); background: linear-gradient(135deg, rgba(255,255,255,0.05) 0%, transparent 100%); }
    .utility { grid-column: span 1; }
    .team-medium { grid-column: span 2; }

    .card i { font-size: 28px; margin-bottom: 10px; transition: 0.3s ease; display: block; width: fit-content; }
    .card:hover i { transform: scale(1.15); color: var(--xbox-green); }
    .pos-hero:hover i { color: #fff; }
    
    .card h3 { font-size: 16px; margin-top: auto; z-index: 2; }
    .card p { font-size: 12px; color: var(--text-dim); line-height: 1.4; z-index: 2; }
    .pos-hero p { color: rgba(255,255,255,0.7); }
    .card-badge { position: absolute; top: 15px; right: 15px; background: var(--danger); padding: 2px 8px; border-radius: 4px; font-size: 10px; font-weight: bold; color: #fff; }
  </style>
</head>
<body>

  <div class="topbar">
    <div class="profile-group">
      <div class="avatar"></div>
      <div>
        <strong>Miguel</strong>
        <p style="font-size: 11px; color: var(--text-dim)" id="clock">00:00:00</p>
      </div>
      <div class="weather-widget" id="weatherWidget">
        <i class='bx bxs-sun' id="weatherIcon"></i>
        <span style="font-size: 14px; font-weight: 600;">28°C</span>
    </div>
    </div>

    <div class="search-area">
      <i class='bx bx-search search-icon'></i>
      <input type="text" placeholder="Search systems...">
      <i class='bx bx-refresh refresh-btn' onclick="triggerLoading()" title="Simulate Loading"></i>
    </div>

    <div class="action-icons">
      <button class="nav-btn" onclick="toggleTheme()" title="Toggle Theme">
        <i class='bx bx-moon' id="theme-icon"></i>
      </button>

      <button class="nav-btn" onclick="toggleDropdown('notifDrop')">
        <i class='bx bx-bell'></i>
        <div class="notif-badge"></div>
      </button>
      
      <button class="nav-btn" onclick="toggleDropdown('settingsDrop')">
        <i class='bx bx-cog'></i>
      </button>

      <div id="notifDrop" class="dropdown">
        <div class="dropdown-header">Notifications</div>
        <a href="#" class="dropdown-item"><i class='bx bx-error-circle' style="color:var(--danger)"></i> <span>Inventory Critical</span></a>
        <a href="#" class="dropdown-item"><i class='bx bx-check-circle' style="color:var(--xbox-green)"></i> <span>Sync Successful</span></a>
      </div>

      <div id="settingsDrop" class="dropdown">
        <div class="dropdown-header">Settings</div>
        <a href="#" class="dropdown-item"><i class='bx bx-user'></i> Profile</a>
        <a href="#" class="dropdown-item"><i class='bx bx-log-out'></i> Log Out</a>
      </div>
    </div>
  </div>

  <main>
    <h1>Jump back in</h1>
    <div class="grid-container">
      <div class="card pos-hero" onmouseover="shiftBg('rgba(22, 130, 23, 0.2)')" onmouseout="resetBg()">
        <div class="card-content">
          <i class='bx bx-rocket'></i>
          <div>
            <h3>Point of Sale</h3>
            <p>Terminal 01 • Active Session</p>
          </div>
        </div>
      </div>

      <div class="card inventory-wide pulse-danger" onmouseover="shiftBg('rgba(255, 62, 62, 0.15)')" onmouseout="resetBg()">
        <div class="card-content">
          <div class="card-badge">CRITICAL</div>
          <i class='bx bx-package' style="color: var(--danger)"></i>
          <div>
            <h3>Inventory</h3>
            <p>4 Critical Stock Alerts • 12 Pending Orders</p>
          </div>
        </div>
      </div>

      <div class="card utility" onmouseover="shiftBg('rgba(41, 128, 185, 0.2)')" onmouseout="resetBg()">
        <div class="card-content">
          <i class='bx bx-line-chart'></i>
          <h3>Sales</h3>
        </div>
      </div>
      <div class="card utility" onmouseover="shiftBg('rgba(155, 89, 182, 0.2)')" onmouseout="resetBg()">
        <div class="card-content">
          <i class='bx bx-brain'></i>
          <h3>Insights</h3>
        </div>
      </div>
      <div class="card utility">
        <div class="card-content"><i class='bx bx-file'></i><h3>Reports</h3></div>
      </div>

      <div class="card dss-forecast" onmouseover="shiftBg('rgba(241, 196, 15, 0.15)')" onmouseout="resetBg()">
        <div class="card-content">
          <i class='bx bx-bulb' style="color: #f1c40f;"></i>
          <div>
            <h3>Decision Support</h3>
            <p>Friday traffic expected to rise. Restock beverages.</p>
          </div>
        </div>
      </div>

      <div class="card team-medium">
        <div class="card-content"><i class='bx bx-group'></i><div><h3>Team Portal</h3><p>3 Staff Active</p></div></div>
      </div>
      <div class="card utility">
        <div class="card-content"><i class='bx bx-history'></i><h3>Log</h3></div>
      </div>
    </div>
  </main>

  <script>

    function updateWeather() {
    const hour = new Date().getHours();
    const icon = document.getElementById('weatherIcon');
    // Simple logic: Sun from 6am to 6pm, Moon otherwise
    if (hour >= 6 && hour < 18) {
      icon.className = 'bx bxs-sun';
      icon.style.color = '#f1c40f';
    } else {
      icon.className = 'bx bxs-moon';
      icon.style.color = '#bdc3c7';
    }
  }
  updateWeather();
  setInterval(updateWeather, 60000); // Check every minute
    // Live Clock
    function updateClock() {
      const now = new Date();
      document.getElementById('clock').innerText = now.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit', second:'2-digit', hour12: false});
    }
    setInterval(updateClock, 1000);
    updateClock();

    // Theme Toggle
    function toggleTheme() {
      const body = document.body;
      const icon = document.getElementById('theme-icon');
      body.classList.toggle('light-mode');
      if(body.classList.contains('light-mode')) {
        icon.classList.replace('bx-moon', 'bx-sun');
      } else {
        icon.classList.replace('bx-sun', 'bx-moon');
      }
    }

    // Skeleton Simulation
    function triggerLoading() {
      const cards = document.querySelectorAll('.card');
      cards.forEach(c => c.classList.add('skeleton'));
      setTimeout(() => {
        cards.forEach(c => c.classList.remove('skeleton'));
      }, 2000);
    }

    function shiftBg(color) {
      document.documentElement.style.setProperty('--bg-gradient-color', color);
    }
    function resetBg() {
      document.documentElement.style.setProperty('--bg-gradient-color', 'rgba(22, 130, 23, 0.15)');
    }

    function toggleDropdown(id) {
      document.querySelectorAll('.dropdown').forEach(d => {
        if(d.id !== id) d.classList.remove('active');
      });
      document.getElementById(id).classList.toggle('active');
    }

    window.onclick = function(e) {
      if (!e.target.closest('.action-icons') && !e.target.closest('.search-area')) {
        document.querySelectorAll('.dropdown').forEach(d => d.classList.remove('active'));
      }
    }
  </script>
</body>
</html>
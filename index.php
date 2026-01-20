<?php
session_start();
$request_method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$usersFile = 'users.json';

// --- API BACKEND ---

function getUsers() {
    global $usersFile;
    return json_decode(file_get_contents($usersFile), true) ?? [];
}

function saveUsers($users) {
    global $usersFile;
    file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT));
}

function jsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// 1. Login
if ($path === '/api/login' && $request_method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $users = getUsers();
    foreach ($users as $user) {
        if ($user['username'] === $input['username'] && $user['password'] === $input['password']) {
            $_SESSION['user'] = $user;
            jsonResponse(['success' => true, 'user' => $user]);
        }
    }
    jsonResponse(['success' => false, 'message' => 'Invalid credentials'], 401);
}

// 2. Register
if ($path === '/api/register' && $request_method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $users = getUsers();
    foreach ($users as $user) {
        if ($user['username'] === $input['username']) {
            jsonResponse(['success' => false, 'message' => 'Username taken'], 400);
        }
    }
    $newUser = [
        'username' => $input['username'],
        'password' => $input['password'],
        'balance' => 50, // Sign up bonus
        'spins' => 3,
        'telegram_id' => null,
        'history' => [['icon' => 'fas fa-user-plus', 'desc' => 'Joined App', 'time' => time()]]
    ];
    $users[] = $newUser;
    saveUsers($users);
    jsonResponse(['success' => true, 'message' => 'Registered successfully']);
}

// 3. Get Data (Protected)
if ($path === '/api/me' && $request_method === 'GET') {
    if (!isset($_SESSION['user'])) jsonResponse(['error' => 'Unauthorized'], 401);
    
    // Refresh data from file
    $users = getUsers();
    $currentUser = null;
    foreach($users as $u) {
        if($u['username'] === $_SESSION['user']['username']) {
            $currentUser = $u;
            break;
        }
    }
    jsonResponse($currentUser);
}

// 4. Spin Wheel (Protected)
if ($path === '/api/spin' && $request_method === 'POST') {
    if (!isset($_SESSION['user'])) jsonResponse(['error' => 'Unauthorized'], 401);
    
    $users = getUsers();
    $winAmount = 0;
    
    foreach ($users as &$u) {
        if ($u['username'] === $_SESSION['user']['username']) {
            if ($u['spins'] <= 0) jsonResponse(['success' => false, 'message' => 'No spins left']);
            
            $u['spins']--;
            $prizes = [0, 10, 20, 50, 100, 500];
            $winAmount = $prizes[array_rand($prizes)];
            $u['balance'] += $winAmount;
            
            array_unshift($u['history'], [
                'icon' => 'fas fa-dharmachakra',
                'desc' => "Won $winAmount pts on Wheel",
                'time' => time()
            ]);
            // Keep history limit 10
            $u['history'] = array_slice($u['history'], 0, 10);
            
            saveUsers($users);
            jsonResponse(['success' => true, 'points' => $winAmount, 'balance' => $u['balance'], 'spins' => $u['spins']]);
        }
    }
}

// 5. Logout
if ($path === '/api/logout') {
    session_destroy();
    jsonResponse(['success' => true]);
}

// --- FRONTEND UI ---
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Spin & Earn</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #3b82f6;
            --dark-color: #1e293b;
            --surface-color: #ffffff;
            --bg-color: #f1f5f9;
            --text-color: #334155;
            --sidebar-width: 250px;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', sans-serif; background: var(--bg-color); color: var(--text-color); height: 100vh; overflow: hidden; }
        
        /* Layout */
        .app-container { display: flex; height: 100%; }
        
        /* Sidebar */
        .sidebar { width: var(--sidebar-width); background: var(--dark-color); color: white; display: flex; flex-direction: column; transition: 0.3s; position: fixed; height: 100%; z-index: 1000; left: 0; }
        .sidebar-header { padding: 20px; font-size: 1.5rem; font-weight: bold; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .nav-links { list-style: none; padding: 20px 0; flex: 1; }
        .nav-links a { display: flex; align-items: center; padding: 12px 20px; color: #94a3b8; text-decoration: none; transition: 0.2s; cursor: pointer; }
        .nav-links a:hover, .nav-links a.active { background: rgba(255,255,255,0.1); color: white; border-left: 4px solid var(--primary-color); }
        .nav-links a i { margin-right: 10px; width: 20px; text-align: center; }

        /* Main Content */
        .main-content { flex: 1; margin-left: var(--sidebar-width); display: flex; flex-direction: column; height: 100%; overflow-y: auto; transition: 0.3s; }
        .header { background: var(--surface-color); padding: 15px 30px; display: flex; justify-content: flex-end; align-items: center; box-shadow: 0 2px 4px rgba(0,0,0,0.05); position: sticky; top: 0; z-index: 900; }
        .menu-toggle { display: none; font-size: 1.2rem; cursor: pointer; margin-right: auto; }
        .user-profile { display: flex; align-items: center; gap: 10px; }
        
        .page-content { padding: 30px; display: none; animation: fadeIn 0.4s; }
        .page-content.active { display: block; }

        /* Components */
        .card { background: var(--surface-color); border-radius: 12px; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .btn { padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; transition: 0.2s; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-primary:hover { opacity: 0.9; }
        .btn:disabled { opacity: 0.6; cursor: not-allowed; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 600; font-size: 0.9rem; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; }

        /* Dashboard Grid */
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 30px; }
        .stat-card { display: flex; align-items: center; gap: 15px; }
        .stat-icon { width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; color: white; }
        .bg-blue { background: #3b82f6; } .bg-green { background: #10b981; } .bg-purple { background: #8b5cf6; } .bg-orange { background: #f59e0b; }

        /* Spin Wheel */
        .wheel-container { text-align: center; max-width: 400px; margin: 0 auto; }
        .wheel { width: 250px; height: 250px; border-radius: 50%; border: 10px solid #333; position: relative; margin: 20px auto; background: conic-gradient(red 0deg 60deg, blue 60deg 120deg, green 120deg 180deg, yellow 180deg 240deg, purple 240deg 300deg, orange 300deg 360deg); transition: transform 4s cubic-bezier(0.25, 0.1, 0.25, 1); }
        .pointer { position: absolute; top: 50%; left: -20px; transform: translateY(-50%); width: 0; height: 0; border-top: 15px solid transparent; border-bottom: 15px solid transparent; border-left: 20px solid #333; z-index: 2; }

        /* Login/Register */
        .auth-container { max-width: 400px; margin: 50px auto; text-align: center; }

        /* Mobile Responsive */
        @media (max-width: 992px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .menu-toggle { display: block; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
        
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .hidden { display: none !important; }
        .spinner { animation: spin 1s linear infinite; }
        @keyframes spin { 100% { transform: rotate(360deg); } }
    </style>
</head>
<body>

<div class="app-container">
    <!-- Sidebar -->
    <nav class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <i class="fas fa-coins"></i> SpinEarn
        </div>
        <ul class="nav-links">
            <!-- Guest Links -->
            <li class="guest-only"><a onclick="navTo('login')"><i class="fas fa-sign-in-alt"></i> Login</a></li>
            <li class="guest-only"><a onclick="navTo('register')"><i class="fas fa-user-plus"></i> Register</a></li>
            
            <!-- User Links -->
            <li class="user-only hidden"><a onclick="navTo('dashboard')" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li class="user-only hidden"><a onclick="navTo('spin-wheel')"><i class="fas fa-dharmachakra"></i> Spin Wheel</a></li>
            <li class="user-only hidden"><a onclick="navTo('history')"><i class="fas fa-history"></i> History</a></li>
            <li class="user-only hidden"><a onclick="logout()"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </nav>

    <!-- Main Content -->
    <main class="main-content">
        <header class="header">
            <div class="menu-toggle" onclick="toggleSidebar()"><i class="fas fa-bars"></i></div>
            <div class="user-profile">
                <span id="header-greeting" class="user-only hidden">Hi, User!</span>
                <i class="fas fa-user-circle fa-2x"></i>
            </div>
        </header>

        <!-- 1. Login Page -->
        <div id="login-content" class="page-content">
            <div class="auth-container card">
                <h2>Login</h2>
                <div id="login-error" style="color:red; margin: 10px 0;"></div>
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" id="login-user">
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" id="login-pass">
                </div>
                <button class="btn btn-primary" style="width:100%" onclick="doLogin()">Login</button>
                <p style="margin-top:10px">No account? <a href="#" onclick="navTo('register')">Register</a></p>
            </div>
        </div>

        <!-- 2. Register Page -->
        <div id="register-content" class="page-content">
            <div class="auth-container card">
                <h2>Register</h2>
                <div id="reg-error" style="color:red; margin: 10px 0;"></div>
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" id="reg-user">
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" id="reg-pass">
                </div>
                <button class="btn btn-primary" style="width:100%" onclick="doRegister()">Register</button>
                <p style="margin-top:10px">Have account? <a href="#" onclick="navTo('login')">Login</a></p>
            </div>
        </div>

        <!-- 3. Dashboard Page -->
        <div id="dashboard-content" class="page-content">
            <h2>Dashboard</h2>
            <br>
            <div class="stats-grid">
                <div class="card stat-card">
                    <div class="stat-icon bg-blue"><i class="fas fa-coins"></i></div>
                    <div><small>Balance</small><h3 id="dash-balance">0</h3></div>
                </div>
                <div class="card stat-card">
                    <div class="stat-icon bg-green"><i class="fas fa-sync"></i></div>
                    <div><small>Spins Left</small><h3 id="dash-spins">0</h3></div>
                </div>
            </div>
            
            <div class="card">
                <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
                <br>
                <button class="btn btn-primary" onclick="navTo('spin-wheel')">Go to Spin Wheel</button>
            </div>

            <div class="card">
                <h3>Recent Activity</h3>
                <ul id="activity-list" style="list-style:none; margin-top:15px">
                    <!-- JS populated -->
                </ul>
            </div>
        </div>

        <!-- 4. Spin Wheel Page -->
        <div id="spin-wheel-content" class="page-content">
            <div class="card wheel-container">
                <h3>Spin & Win</h3>
                <p>Spins Left: <span id="wheel-spins">0</span></p>
                
                <div style="position:relative; width: 250px; margin: 20px auto;">
                    <div class="pointer"></div>
                    <div class="wheel" id="the-wheel"></div>
                </div>

                <div id="spin-result" style="font-weight:bold; height: 30px;"></div>
                <br>
                <button class="btn btn-primary" id="btn-spin" onclick="doSpin()">Spin Now</button>
            </div>
        </div>
        
        <!-- 5. History Page -->
        <div id="history-content" class="page-content">
            <div class="card">
                <h3>Full Activity History</h3>
                <ul id="full-history-list" style="list-style:none; margin-top:15px"></ul>
            </div>
        </div>

    </main>
</div>

<script>
    // State
    let currentUser = null;

    // Navigation Logic
    function navTo(pageId) {
        document.querySelectorAll('.page-content').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.nav-links a').forEach(a => a.classList.remove('active'));
        
        const target = document.getElementById(pageId + '-content');
        if(target) target.classList.add('active');
        
        // Update sidebar active state (simple match)
        // ... (simplified for brevity)
        
        if(pageId === 'dashboard' || pageId === 'spin-wheel' || pageId === 'history') {
            fetchUserData();
        }
    }

    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('open');
    }

    function updateUI(user) {
        currentUser = user;
        const guestEls = document.querySelectorAll('.guest-only');
        const userEls = document.querySelectorAll('.user-only');

        if (user) {
            guestEls.forEach(e => e.classList.add('hidden'));
            userEls.forEach(e => e.classList.remove('hidden'));
            
            document.getElementById('header-greeting').innerText = `Hi, ${user.username}!`;
            document.getElementById('dash-balance').innerText = user.balance;
            document.getElementById('dash-spins').innerText = user.spins;
            document.getElementById('wheel-spins').innerText = user.spins;
            
            // Render Activity
            renderHistory(user.history);
        } else {
            guestEls.forEach(e => e.classList.remove('hidden'));
            userEls.forEach(e => e.classList.add('hidden'));
        }
    }

    function renderHistory(history) {
        const list = document.getElementById('activity-list');
        const fullList = document.getElementById('full-history-list');
        if(!list) return;
        
        let html = '';
        (history || []).forEach(h => {
            html += `<li style="padding:10px; border-bottom:1px solid #eee; display:flex; align-items:center; gap:10px;">
                <div style="background:#eee; padding:8px; border-radius:50%"><i class="${h.icon}"></i></div>
                <div><div>${h.desc}</div><small style="color:#888">Just now</small></div>
            </li>`;
        });
        list.innerHTML = html;
        if(fullList) fullList.innerHTML = html;
    }

    // API Calls
    async function fetchUserData() {
        const res = await fetch('api/me');
        if (res.ok) {
            const data = await res.json();
            updateUI(data);
        } else {
            updateUI(null);
            navTo('login');
        }
    }

    async function doLogin() {
        const user = document.getElementById('login-user').value;
        const pass = document.getElementById('login-pass').value;
        
        const res = await fetch('api/login', {
            method: 'POST', body: JSON.stringify({username: user, password: pass})
        });
        const data = await res.json();
        
        if (data.success) {
            updateUI(data.user);
            navTo('dashboard');
        } else {
            document.getElementById('login-error').innerText = data.message;
        }
    }

    async function doRegister() {
        const user = document.getElementById('reg-user').value;
        const pass = document.getElementById('reg-pass').value;

        const res = await fetch('api/register', {
            method: 'POST', body: JSON.stringify({username: user, password: pass})
        });
        const data = await res.json();
        
        if (data.success) {
            alert('Registered! Please login.');
            navTo('login');
        } else {
            document.getElementById('reg-error').innerText = data.message;
        }
    }

    async function logout() {
        await fetch('api/logout');
        updateUI(null);
        navTo('login');
    }

    async function doSpin() {
        const btn = document.getElementById('btn-spin');
        const wheel = document.getElementById('the-wheel');
        const resultDiv = document.getElementById('spin-result');
        
        if(btn.disabled) return;
        btn.disabled = true;
        resultDiv.innerText = "Spinning...";
        
        // Visual Spin
        wheel.style.transform = `rotate(${360 * 5}deg)`; // Spin 5 times visually

        const res = await fetch('api/spin', { method: 'POST' });
        const data = await res.json();

        setTimeout(() => {
            wheel.style.transition = 'none';
            wheel.style.transform = 'rotate(0deg)';
            setTimeout(() => { wheel.style.transition = 'transform 4s cubic-bezier(0.25, 0.1, 0.25, 1)'; }, 50);

            if(data.success) {
                resultDiv.innerText = `You won ${data.points} points!`;
                fetchUserData(); // Refresh stats
            } else {
                resultDiv.innerText = data.message;
            }
            btn.disabled = false;
        }, 4000); // Wait for animation
    }

    // Init
    fetchUserData();
</script>
</body>
</html>
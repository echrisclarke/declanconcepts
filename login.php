<?php
// If already logged in, skip the login page
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/api/auth.php';
if (declanconcepts_is_logged_in()) {
  header('Location: index.php');
  exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login | Declan Concepts</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <script>(function(){var t=localStorage.getItem('dc-theme');if(t)document.documentElement.setAttribute('data-theme',t);})();</script>
  <style>
    .login-page { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; background: var(--bg); }
    .login-box { width: 100%; max-width: 320px; padding: 2rem; background: var(--white); border-radius: var(--radius); box-shadow: var(--shadow); }
    .login-box h1 { margin: 0 0 1.5rem; font-size: 1.35rem; color: var(--ink); }
    .login-box label { display: block; margin-bottom: 0.5rem; font-size: 0.9rem; color: var(--ink-soft); }
    .login-box input[type="password"] { width: 100%; padding: 0.6rem 0.75rem; font-size: 1rem; border: 1px solid var(--border-medium); border-radius: var(--radius-sm); box-sizing: border-box; background: var(--white); color: var(--ink); }
    .login-box input:focus { outline: none; border-color: var(--blue); }
    .login-box .error { margin-top: 0.75rem; font-size: 0.9rem; color: var(--error); }
    .login-box button { margin-top: 1.25rem; width: 100%; padding: 0.65rem; font-size: 1rem; background: var(--blue); color: #fff; border: none; border-radius: var(--radius-sm); cursor: pointer; }
    .login-box button:hover { opacity: 0.9; }
    .login-box button:disabled { opacity: 0.6; cursor: not-allowed; }
  </style>
</head>
<body class="login-page">
  <div class="login-box">
    <h1>Declan Concepts</h1>
    <form id="login-form" method="post" action="">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" autocomplete="current-password" required autofocus>
      <p class="error" id="login-error" role="alert" hidden></p>
      <button type="submit" id="login-btn">Sign in</button>
    </form>
  </div>
  <script>
    (function() {
      var form = document.getElementById('login-form');
      var password = document.getElementById('password');
      var errorEl = document.getElementById('login-error');
      var btn = document.getElementById('login-btn');

      form.addEventListener('submit', function(e) {
        e.preventDefault();
        errorEl.hidden = true;
        btn.disabled = true;
        fetch('api/login.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify({ password: password.value })
        })
          .then(function(r) {
            return r.text().then(function(txt) {
              try { return { ok: r.ok, status: r.status, data: JSON.parse(txt) }; }
              catch(_) { return { ok: false, status: r.status, data: { error: 'Server returned invalid response (status ' + r.status + ')' } }; }
            });
          })
          .then(function(r) {
            if (r.data && r.data.ok) {
              var returnTo = new URLSearchParams(window.location.search).get('return') || 'index.php';
              // Prevent open redirect — only allow relative paths
              if (/^https?:\/\//i.test(returnTo) || returnTo.indexOf('//') === 0) returnTo = 'index.php';
              window.location.href = returnTo;
            } else {
              errorEl.textContent = (r.data && r.data.error) || 'Invalid password';
              errorEl.hidden = false;
              btn.disabled = false;
            }
          })
          .catch(function(err) {
            errorEl.textContent = 'Cannot reach server. Check your connection and try again.';
            errorEl.hidden = false;
            btn.disabled = false;
          });
      });
    })();
  </script>
</body>
</html>

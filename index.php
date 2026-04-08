<?php
require_once __DIR__ . '/includes/require-login.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Declan Concepts</title>
  <meta name="description" content="Design collaboration artboard for creative projects">
  <meta name="theme-color" content="#7ba3c9" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#121218" media="(prefers-color-scheme: dark)">
  <meta name="robots" content="noindex, nofollow">
  <link rel="stylesheet" href="assets/css/style.css">
  <script>
  (function(){var t=localStorage.getItem('dc-theme');if(t)document.documentElement.setAttribute('data-theme',t);})();
  </script>
</head>
<body class="main-page">
  <main>
  <div style="display:flex;align-items:center;justify-content:center;gap:0.75rem;margin-top:clamp(2rem,6vw,4rem);">
    <h1 class="main-title" style="margin:0;">Declan Concepts</h1>
    <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Toggle dark mode" title="Toggle dark mode">🌙</button>
  </div>
  <ul class="main-grid" id="concepts-grid">
    <li><div class="skeleton skeleton-card"></div></li>
    <li><div class="skeleton skeleton-card"></div></li>
    <li><div class="skeleton skeleton-card"></div></li>
  </ul>
  <script>
    (function(){
      var btn = document.getElementById('theme-toggle');
      function updateIcon() {
        var isDark = document.documentElement.getAttribute('data-theme') === 'dark' ||
          (!document.documentElement.getAttribute('data-theme') && window.matchMedia('(prefers-color-scheme: dark)').matches);
        btn.textContent = isDark ? '☀️' : '🌙';
      }
      updateIcon();
      btn.addEventListener('click', function() {
        var current = document.documentElement.getAttribute('data-theme');
        var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        var next;
        if (current === 'dark') next = 'light';
        else if (current === 'light') next = 'dark';
        else next = prefersDark ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('dc-theme', next);
        updateIcon();
      });
      window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', updateIcon);

      fetch('api/concepts.php', { credentials: 'same-origin' })
        .then(function(res){ return res.status === 200 ? res.json() : null; })
        .then(function(data){
          var grid = document.getElementById('concepts-grid');
          grid.innerHTML = '';
          if (!grid || !data || !data.concepts || !data.concepts.length) return;
          data.concepts.forEach(function(c){
            var li = document.createElement('li');
            if (c.thumbnail) {
              li.innerHTML = '<a class="grid-card" href="' + c.id + '.php"><img src="' + c.thumbnail + '" alt="' + c.name + '" loading="lazy" decoding="async"></a>';
            } else {
              li.innerHTML = '<a class="grid-card grid-card-placeholder" href="' + c.id + '.php"><span class="grid-card-letter">' + (c.name.charAt(0) || '') + '</span><span class="grid-card-name">' + c.name + '</span></a>';
            }
            grid.appendChild(li);
          });
        });
    })();
  </script>
  </main>
</body>
</html>

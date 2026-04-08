<?php
/**
 * Shared concept page template.
 * 
 * Expects these variables to be set before including this file:
 *   $concept_id         - e.g. 'seersucker'
 *   $concept_name       - e.g. 'Seersucker'
 *   $builtin_items_html - HTML string of built-in .board-item elements
 *   $default_layout     - JSON string of default positions (without folder positions)
 */
require_once __DIR__ . '/sections.php';
require_once __DIR__ . '/../api/auth.php';
require_once __DIR__ . '/meta.php';
$csrf_token = declanconcepts_csrf_token();

$section_param = isset($_GET['section']) ? preg_replace('/[^a-z0-9_-]/', '', $_GET['section']) : '';
$is_hub = ($section_param === '' || !in_array($section_param, $DECLANCONCEPTS_HUB_FOLDER_IDS, true));
$current_section = $is_hub ? '' : $section_param;

// Merge folder positions into default layout for hub
$layout_data = json_decode($default_layout, true) ?: [];
$folder_positions = [
  'folder-references' => ['x' => 30, 'y' => 30],
  'folder-colors'     => ['x' => 310, 'y' => 30],
  'folder-drafts'     => ['x' => 590, 'y' => 30],
  'folder-final'      => ['x' => 870, 'y' => 30],
];
$layout_data = array_merge($folder_positions, $layout_data);
$combined_layout_json = json_encode($layout_data, JSON_UNESCAPED_SLASHES);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token); ?>">
  <?php echo declanconcepts_meta_tags(
    htmlspecialchars($concept_name) . ' | Declan Concepts',
    'Design artboard for ' . htmlspecialchars($concept_name)
  ); ?>
  <title><?php echo htmlspecialchars($concept_name); ?><?php if (!$is_hub): ?> | <?php echo htmlspecialchars($DECLANCONCEPTS_SECTIONS[$current_section][1]); ?><?php endif; ?> | Declan Concepts</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Caveat:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
  <script>(function(){var t=localStorage.getItem('dc-theme');if(t)document.documentElement.setAttribute('data-theme',t);})();</script>
</head>
<body class="concept-page">
  <a href="#artboard" class="skip-link">Skip to content</a>
  <header class="concept-header">
    <nav class="breadcrumb" aria-label="Breadcrumb">
      <a href="index.php" class="breadcrumb-link">Declan Concepts</a>
      <?php if ($is_hub): ?>
      <span class="breadcrumb-sep">/</span>
      <span class="breadcrumb-current"><?php echo htmlspecialchars($concept_name); ?></span>
      <?php else: ?>
      <span class="breadcrumb-sep">/</span>
      <a href="<?php echo htmlspecialchars($concept_id); ?>.php" class="breadcrumb-link"><?php echo htmlspecialchars($concept_name); ?></a>
      <span class="breadcrumb-sep">/</span>
      <span class="breadcrumb-current"><?php echo htmlspecialchars($DECLANCONCEPTS_SECTIONS[$current_section][1]); ?></span>
      <?php endif; ?>
    </nav>
    <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Toggle dark mode" title="Toggle dark mode">🌙</button>
    <a href="logout.php" class="header-btn header-link header-logout">Log out</a>
  </header>

  <!-- Floating toolbar (Figma-style) -->
  <div class="concept-toolbar" id="concept-toolbar">
    <button type="button" class="toolbar-btn" id="btn-undo" aria-label="Undo"><span class="toolbar-icon">↩</span><span class="toolbar-label">Undo</span></button>
    <button type="button" class="toolbar-btn" id="btn-redo" aria-label="Redo"><span class="toolbar-icon">↪</span><span class="toolbar-label">Redo</span></button>
    <span class="toolbar-sep"></span>
    <button type="button" class="toolbar-btn add-image-btn" aria-label="Add image"><span class="toolbar-icon">🖼</span><span class="toolbar-label">Image</span></button>
    <button type="button" class="toolbar-btn add-url-btn" aria-label="Add URL"><span class="toolbar-icon">🔗</span><span class="toolbar-label">URL</span></button>
    <button type="button" class="toolbar-btn add-note-btn" aria-label="Add note"><span class="toolbar-icon">✎</span><span class="toolbar-label">Note</span></button>
    <span class="toolbar-sep"></span>
    <button type="button" class="toolbar-btn" id="btn-trash" aria-label="View trash"><span class="toolbar-icon">🗑</span><span class="toolbar-label">Trash</span></button>
    <button type="button" class="toolbar-btn reset-layout" aria-label="Reset layout"><span class="toolbar-icon">↺</span><span class="toolbar-label">Reset</span></button>
  </div>

  <div class="artboard-viewport" id="viewport" data-page="<?php echo htmlspecialchars($concept_id); ?>"<?php if (!$is_hub): ?> data-section="<?php echo htmlspecialchars($current_section); ?>"<?php endif; ?>>
    <div class="artboard" id="artboard">
      <?php if ($is_hub): ?>
      <?php foreach ($DECLANCONCEPTS_HUB_FOLDER_IDS as $sid):
        $info = $DECLANCONCEPTS_SECTIONS[$sid];
        list($emoji, $label) = $info;
      ?>
      <div class="board-item board-folder" data-id="folder-<?php echo htmlspecialchars($sid); ?>" data-folder="1" data-target-section="<?php echo htmlspecialchars($sid); ?>" data-href="?section=<?php echo rawurlencode($sid); ?>"><span class="concept-hub-emoji"><?php echo $emoji; ?></span><span class="concept-hub-label"><?php echo htmlspecialchars($label); ?></span></div>
      <?php endforeach; ?>
      <?php endif; ?>
      <?php echo $builtin_items_html; ?>
    </div>
  </div>

  <!-- Trash Modal -->
  <div class="trash-modal" id="trash-modal" hidden>
    <div class="trash-modal-inner">
      <div class="trash-modal-header">
        <h2>Trash <span class="trash-modal-count"></span></h2>
        <span class="trash-modal-subtitle">All deleted items across all projects</span>
        <button type="button" class="trash-modal-close" aria-label="Close">×</button>
      </div>
      <div class="trash-modal-grid"></div>
      <p class="trash-modal-empty" hidden>Trash is empty. Items are permanently deleted after 15 days.</p>
    </div>
  </div>

  <div class="lightbox" id="lightbox" aria-hidden="true" role="dialog" aria-modal="true">
    <button type="button" class="lightbox-close" aria-label="Close">×</button>
    <button type="button" class="lightbox-prev" aria-label="Previous">‹</button>
    <button type="button" class="lightbox-next" aria-label="Next">›</button>
    <div class="lightbox-content"><img src="" alt=""></div>
    <div class="lightbox-filmstrip" id="lightbox-filmstrip"></div>
    <a class="lightbox-download" id="lightbox-download" href="#" download hidden aria-label="Download original">⬇ Download original</a>
  </div>

  <div class="modal" id="add-image-modal" role="dialog" aria-modal="true" hidden>
    <div class="modal-inner">
      <h2 class="modal-title">Add image or PDF</h2>
      <form id="add-image-form">
        <label for="image-url">Image URL</label>
        <input type="url" id="image-url" placeholder="https://…">
        <label for="image-alt">Description (optional)</label>
        <input type="text" id="image-alt" placeholder="Brief description">
        <p style="margin:0.75rem 0 0; font-size:0.9rem; color:var(--ink-soft);">or upload a file</p>
        <input type="file" id="image-file" accept="image/*,.pdf,application/pdf" style="margin-top:0.25rem;">
        <div class="modal-actions">
          <button type="button" class="header-btn cancel-modal">Cancel</button>
          <button type="submit" class="header-btn submit-btn">Add</button>
        </div>
      </form>
    </div>
  </div>
  <div class="modal" id="add-url-modal" role="dialog" aria-modal="true" hidden>
    <div class="modal-inner">
      <h2 class="modal-title">Add URL</h2>
      <form id="add-url-form">
        <label for="link-url">URL</label>
        <input type="url" id="link-url" required placeholder="https://example.com/…">
        <p class="modal-hint" id="url-preview-status" hidden></p>
        <div class="modal-actions">
          <button type="button" class="header-btn cancel-modal">Cancel</button>
          <button type="submit" class="header-btn submit-btn" id="url-submit-btn">Add</button>
        </div>
      </form>
    </div>
  </div>
  <div class="modal" id="add-note-modal" role="dialog" aria-modal="true" hidden>
    <div class="modal-inner">
      <h2 class="modal-title">Add note</h2>
      <form id="add-note-form">
        <label for="note-title">Title</label>
        <input type="text" id="note-title" required placeholder="Note title">
        <label for="note-body">Text</label>
        <textarea id="note-body" rows="4" placeholder="Your note…"></textarea>
        <div class="modal-actions">
          <button type="button" class="header-btn cancel-modal">Cancel</button>
          <button type="submit" class="header-btn submit-btn">Add</button>
        </div>
      </form>
    </div>
  </div>

  <script type="application/json" id="default-layout"><?php echo $combined_layout_json; ?></script>
  <script>
  (function() {
    var saved = localStorage.getItem('dc-theme');
    if (saved) document.documentElement.setAttribute('data-theme', saved);
    var btn = document.getElementById('theme-toggle');
    if (!btn) return;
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
  })();
  </script>
  <script src="assets/js/artboard.js"></script>
  <script>if('serviceWorker' in navigator) navigator.serviceWorker.getRegistrations().then(function(regs){regs.forEach(function(r){if(r.scope.indexOf('declanconcepts')!==-1)r.unregister();});});</script>
</body>
</html>

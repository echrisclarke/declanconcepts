/**
 * Declan Concepts — Artboard
 * Fixed 1200×800 board, viewport scale/pan, drag, pinch, add/delete/restore, undo/redo.
 */
(function () {
  const BOARD_W = 1200;
  const BOARD_H = 800;
  const API_BASE = 'api';
  const CSRF_TOKEN = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var pageEl = document.getElementById('viewport') || document.getElementById('artboard');
  const PAGE_ID = (pageEl && pageEl.closest && pageEl.closest('[data-page]'))
    ? pageEl.closest('[data-page]').dataset.page
    : (function () { var p = window.location.pathname.split('/').pop() || ''; return p.replace(/\.html$/, '') || 'index'; })();

  const viewportEl = document.getElementById('viewport');
  const boardEl = document.getElementById('artboard');
  if (!viewportEl || !boardEl) return;

  var CURRENT_SECTION = (viewportEl.dataset.section || '').trim() || null;
  var SECTION_IDS = ['references', 'colors', 'drafts', 'final', 'unassigned'];
  var SECTION_LABELS = { references: 'References', colors: 'Colors', drafts: 'Drafts', final: 'Final designs' };

  let state = { positions: {}, customItems: [], trash: [], directoryImages: [] };
  let viewport = { scale: 1, tx: 0, ty: 0 };
  let undoStack = [];
  let redoStack = [];
  const MAX_UNDO = 50;

  // Focus trap utility for modals
  function createFocusTrap(container) {
    const focusable = 'a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select, [tabindex]:not([tabindex="-1"])';
    let prevFocus = null;
    function trap(e) {
      if (e.key !== 'Tab') return;
      const els = Array.from(container.querySelectorAll(focusable)).filter(el => el.offsetParent !== null);
      if (els.length === 0) return;
      const first = els[0], last = els[els.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
    return {
      activate() {
        prevFocus = document.activeElement;
        container.addEventListener('keydown', trap);
        const first = container.querySelector(focusable);
        if (first) setTimeout(() => first.focus(), 50);
      },
      deactivate() {
        container.removeEventListener('keydown', trap);
        if (prevFocus) prevFocus.focus();
      }
    };
  }

  function getDefaultLayout() {
    var script = document.getElementById('default-layout');
    if (script && script.textContent) {
      try {
        var o = JSON.parse(script.textContent.trim());
        if (o && typeof o === 'object') return o;
      } catch (_) {}
    }
    return {};
  }

  function getSection(id) {
    var p = state.positions[id];
    if (p && p.section) return p.section;
    var def = getDefaultLayout()[id];
    if (def && def.section) return def.section;
    var el = boardEl.querySelector('.board-item[data-id="' + id + '"]');
    if (el && el.dataset.section) return el.dataset.section;
    return 'unassigned';
  }

  function shouldShowItem(id, el) {
    if (el && el.dataset.folder === '1') return !CURRENT_SECTION; // Folders on hub only
    var section = getSection(id);
    if (CURRENT_SECTION) return section === CURRENT_SECTION;
    return section === 'unassigned'; // Hub: show unassigned items
  }

  function setVisibleSection() {
    var visibleCount = 0;
    boardEl.querySelectorAll('.board-item').forEach(function (el) {
      if (el.dataset.trashed === '1') return;
      var id = el.dataset.id;
      var show = shouldShowItem(id, el);
      el.style.display = show ? '' : 'none';
      if (show) visibleCount++;
    });
    var existingEmpty = boardEl.querySelector('.empty-state');
    if (existingEmpty) existingEmpty.remove();
    if (visibleCount === 0) {
      var empty = document.createElement('div');
      empty.className = 'empty-state';
      empty.innerHTML = '<div class="empty-state-icon">📂</div>' +
        '<p class="empty-state-text">No items here yet. Use the toolbar below to add images, notes, or links.</p>';
      boardEl.appendChild(empty);
    }
  }

  function normalizePositionSection(id, pos) {
    if (!pos) return pos;
    if (pos.section) return pos;
    var def = getDefaultLayout()[id];
    pos.section = (def && def.section) ? def.section : 'unassigned';
    return pos;
  }

  function fitViewport() {
    var r = viewportEl.getBoundingClientRect();
    var w = r.width;
    var h = r.height;
    if (w <= 0 || h <= 0) return;
    var s = Math.min(w / BOARD_W, h / BOARD_H);
    viewport.scale = s;
    viewport.tx = (w - BOARD_W * s) / 2;
    viewport.ty = (h - BOARD_H * s) / 2;
    applyViewportTransform();
  }

  function applyViewportTransform() {
    boardEl.style.transform = `translate(${viewport.tx}px,${viewport.ty}px) scale(${viewport.scale})`;
  }

  function screenToBoard(sx, sy) {
    const r = viewportEl.getBoundingClientRect();
    return {
      x: (sx - r.left - viewport.tx) / viewport.scale,
      y: (sy - r.top - viewport.ty) / viewport.scale
    };
  }

  async function loadState(cb) {
    try {
      const res = await fetch(`${API_BASE}/concept-data.php?page=${encodeURIComponent(PAGE_ID)}`, { credentials: 'same-origin' });
      if (res.status === 401) { cb?.(null); return; }
      const data = await res.json();
      if (!data) { cb?.(null); return; }
      const def = getDefaultLayout();
      let positions = data.positions && typeof data.positions === 'object' ? data.positions : {};
      const customItems = Array.isArray(data.customItems) ? data.customItems : [];
      const trash = Array.isArray(data.trash) ? data.trash : [];
      const directoryImages = Array.isArray(data.directoryImages) ? data.directoryImages : [];
      let appliedDefault = false;
      if (Object.keys(positions).length === 0 && customItems.length === 0) {
        positions = def;
        appliedDefault = Object.keys(def).length > 0;
      }
      state = { positions, customItems, trash, directoryImages };
      Object.keys(state.positions).forEach(id => normalizePositionSection(id, state.positions[id]));
      let dirIndex = 0;
      directoryImages.forEach(dirItem => {
        const inTrash = state.trash.some(t => t.type === 'directory-image' && t.data?.id === dirItem.id);
        if (inTrash) return;
        if (!state.positions[dirItem.id]) {
          const autoSec = dirItem.autoSection || 'unassigned';
          state.positions[dirItem.id] = { x: 50 + (dirIndex % 5) * 220, y: 600 + Math.floor(dirIndex / 5) * 180, section: autoSec };
          dirIndex++;
        }
      });
      if (dirIndex > 0 || appliedDefault) saveState();
      cb?.(state);
    } catch (_) {
      cb?.(null);
    }
  }

  function applyLayoutToBoard() {
    var def = getDefaultLayout();
    boardEl.querySelectorAll('.board-item').forEach(function (el) {
      var id = el.dataset.id;
      if (!id) return;
      var p = state.positions[id] || def[id];
      if (p) {
        el.style.left = p.x + 'px';
        el.style.top = p.y + 'px';
      }
    });
  }

  let saveTimer = null;
  function saveState(cb) {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(async () => {
      try {
        const payload = { page: PAGE_ID, positions: state.positions, customItems: state.customItems, trash: state.trash };
        const r = await fetch(`${API_BASE}/concept-data.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
          credentials: 'same-origin',
          body: JSON.stringify(payload)
        });
        if (!r.ok) showToast('Failed to save changes', true);
        cb?.(r.ok);
      } catch (_) {
        showToast('Network error: changes not saved', true);
        cb?.(false);
      }
    }, 500);
  }

  function pushUndo() {
    undoStack.push({
      positions: JSON.parse(JSON.stringify(state.positions)),
      customItems: JSON.parse(JSON.stringify(state.customItems)),
      trash: JSON.parse(JSON.stringify(state.trash))
    });
    if (undoStack.length > MAX_UNDO) undoStack.shift();
    redoStack = [];
  }

  function undo() {
    if (undoStack.length === 0) return;
    redoStack.push({ positions: JSON.parse(JSON.stringify(state.positions)), customItems: JSON.parse(JSON.stringify(state.customItems)), trash: JSON.parse(JSON.stringify(state.trash)) });
    var prev = undoStack.pop();
    state.positions = prev.positions;
    state.customItems = prev.customItems;
    state.trash = prev.trash;
    clearSelection();
    fullRender();
    saveState();
  }

  function redo() {
    if (redoStack.length === 0) return;
    undoStack.push({ positions: JSON.parse(JSON.stringify(state.positions)), customItems: JSON.parse(JSON.stringify(state.customItems)), trash: JSON.parse(JSON.stringify(state.trash)) });
    var next = redoStack.pop();
    state.positions = next.positions;
    state.customItems = next.customItems;
    state.trash = next.trash;
    clearSelection();
    fullRender();
    saveState();
  }

  function render() {
    var items = boardEl.querySelectorAll('.board-item');
    items.forEach(function (el) {
      var id = el.dataset.id;
      if (!id) return;
      var p = state.positions[id];
      if (p) {
        el.style.left = p.x + 'px';
        el.style.top = p.y + 'px';
      }
    });
    renderTrashModal();
  }

  function fullRender() {
    // Show/hide built-in items based on trash state
    boardEl.querySelectorAll('.board-item').forEach(function (el) {
      if (el.dataset.custom === '1' || el.dataset.directory === '1') return;
      var id = el.dataset.id;
      if (!id) return;
      var inTrash = state.trash.some(function (t) { return t.id === id; });
      if (inTrash) {
        el.style.display = 'none';
        el.dataset.trashed = '1';
      } else {
        delete el.dataset.trashed;
        el.style.display = '';
        var p = state.positions[id];
        if (p) {
          el.style.left = p.x + 'px';
          el.style.top = p.y + 'px';
        }
      }
    });
    // Remove dynamic items — they will be re-injected
    boardEl.querySelectorAll('.board-item[data-custom="1"], .board-item[data-directory="1"]').forEach(function (el) {
      el.remove();
    });
    injectCustomItems();
    injectDirectoryItems();
    setVisibleSection();
    ensureSelectCircles();
    renderTrashModal();
  }

  // ========== Selection System ==========
  var selectedIds = {};

  function ensureSelectCircles() {
    boardEl.querySelectorAll('.board-item').forEach(function (el) {
      if (el.dataset.folder === '1') return;
      if (el.querySelector('.item-select')) return;
      var circle = document.createElement('button');
      circle.type = 'button';
      circle.className = 'item-select';
      circle.setAttribute('aria-label', 'Select');
      el.insertBefore(circle, el.firstChild);
    });
  }

  function toggleSelect(id) {
    if (selectedIds[id]) delete selectedIds[id];
    else selectedIds[id] = true;
    updateSelectionUI();
  }

  function clearSelection() {
    selectedIds = {};
    closeMoveMenu();
    updateSelectionUI();
  }

  function updateSelectionUI() {
    boardEl.querySelectorAll('.board-item').forEach(function (el) {
      if (selectedIds[el.dataset.id]) el.classList.add('board-item-selected');
      else el.classList.remove('board-item-selected');
    });
    renderSelectionBar();
  }

  function renderSelectionBar() {
    var bar = document.getElementById('selection-bar');
    if (!bar) {
      bar = document.createElement('div');
      bar.id = 'selection-bar';
      bar.className = 'selection-bar';
      document.body.appendChild(bar);
    }
    var count = Object.keys(selectedIds).length;
    if (count === 0) { bar.hidden = true; closeMoveMenu(); return; }
    bar.hidden = false;
    var html = '<span class="sel-count">' + count + ' selected</span>';
    html += '<button type="button" class="sel-btn sel-delete">Delete</button>';
    html += '<button type="button" class="sel-btn sel-move-trigger">Move to ▾</button>';
    html += '<button type="button" class="sel-btn sel-deselect" aria-label="Deselect all">✕</button>';
    bar.innerHTML = html;
    bar.querySelector('.sel-delete').onclick = deleteSelected;
    bar.querySelector('.sel-deselect').onclick = clearSelection;
    bar.querySelector('.sel-move-trigger').onclick = function (e) {
      e.stopPropagation();
      toggleMoveMenu();
    };
  }

  // ========== Move-to Dropdown (project tree) ==========
  var moveMenuEl = null;
  var MOVE_SECTIONS = [
    { id: 'references', label: 'References' },
    { id: 'colors', label: 'Colors' },
    { id: 'drafts', label: 'Drafts' },
    { id: 'final', label: 'Final designs' },
    { id: 'unassigned', label: 'Hub' }
  ];

  function toggleMoveMenu() {
    if (moveMenuEl && !moveMenuEl.hidden) { closeMoveMenu(); return; }
    showMoveMenu();
  }

  function closeMoveMenu() {
    if (moveMenuEl) moveMenuEl.hidden = true;
  }

  function showMoveMenu() {
    if (!moveMenuEl) {
      moveMenuEl = document.createElement('div');
      moveMenuEl.id = 'move-menu';
      moveMenuEl.className = 'move-menu';
      document.body.appendChild(moveMenuEl);
      document.addEventListener('click', function (e) {
        if (moveMenuEl && !moveMenuEl.hidden && !moveMenuEl.contains(e.target) && !(e.target.classList && e.target.classList.contains('sel-move-trigger'))) {
          closeMoveMenu();
        }
      });
    }
    moveMenuEl.hidden = false;
    moveMenuEl.innerHTML = '<div class="move-menu-inner"><div class="move-menu-loading">Loading projects…</div></div>';

    fetch(API_BASE + '/concepts.php', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        var concepts = (data && data.concepts) || [];
        renderMoveMenuTree(concepts);
      })
      .catch(function () {
        moveMenuEl.querySelector('.move-menu-inner').innerHTML = '<div class="move-menu-empty">Failed to load projects</div>';
      });
  }

  function renderMoveMenuTree(concepts) {
    var inner = moveMenuEl.querySelector('.move-menu-inner');
    if (!inner) return;
    var html = '';

    concepts.forEach(function (c) {
      var isCurrentProject = c.id === PAGE_ID;
      var expanded = isCurrentProject; // auto-expand current project
      html += '<div class="move-tree-project' + (isCurrentProject ? ' move-tree-current-project' : '') + '" data-project-id="' + escapeHtml(c.id) + '">';
      html += '<button type="button" class="move-tree-toggle' + (expanded ? ' move-tree-expanded' : '') + '">';
      html += '<span class="move-tree-arrow">' + (expanded ? '▾' : '▸') + '</span>';
      html += '<span class="move-tree-name">' + escapeHtml(c.name) + '</span>';
      if (isCurrentProject) html += '<span class="move-menu-current-tag">current</span>';
      html += '</button>';
      html += '<div class="move-tree-sections"' + (expanded ? '' : ' hidden') + '>';
      MOVE_SECTIONS.forEach(function (s) {
        var isHere = isCurrentProject && ((CURRENT_SECTION && s.id === CURRENT_SECTION) || (!CURRENT_SECTION && s.id === 'unassigned'));
        html += '<button type="button" class="move-tree-section' + (isHere ? ' move-tree-section-current' : '') + '"';
        html += ' data-target-project="' + escapeHtml(c.id) + '" data-target-section="' + s.id + '"';
        if (isHere) html += ' disabled';
        html += '>' + escapeHtml(s.label);
        if (isHere) html += ' <span class="move-menu-current-tag">here</span>';
        html += '</button>';
      });
      html += '</div></div>';
    });

    inner.innerHTML = html;

    // Toggle expand/collapse
    inner.querySelectorAll('.move-tree-toggle').forEach(function (btn) {
      btn.onclick = function (e) {
        e.stopPropagation();
        var project = btn.closest('.move-tree-project');
        var sections = project.querySelector('.move-tree-sections');
        var arrow = btn.querySelector('.move-tree-arrow');
        if (sections.hidden) {
          sections.hidden = false;
          btn.classList.add('move-tree-expanded');
          arrow.textContent = '▾';
        } else {
          sections.hidden = true;
          btn.classList.remove('move-tree-expanded');
          arrow.textContent = '▸';
        }
      };
    });

    // Section click handlers
    inner.querySelectorAll('.move-tree-section').forEach(function (btn) {
      if (btn.disabled) return;
      btn.onclick = function () {
        var targetProject = btn.dataset.targetProject;
        var targetSection = btn.dataset.targetSection;
        if (targetProject === PAGE_ID) {
          // Same project: just change section
          moveSelected(targetSection);
        } else {
          // Different project: cross-project move with target section
          moveToProject(targetProject, targetSection);
        }
        closeMoveMenu();
      };
    });
  }

  function collectItemData(id) {
    var item = boardEl.querySelector('.board-item[data-id="' + id + '"]');
    if (!item) return null;
    var pos = state.positions[id] ? JSON.parse(JSON.stringify(state.positions[id])) : { x: 400, y: 300, section: 'unassigned' };
    var custom = state.customItems.find(function (c) { return c.id === id; });
    if (custom) return { type: custom.type, data: JSON.parse(JSON.stringify(custom)), position: pos };
    if (item.dataset.directory === '1') {
      var img = item.querySelector('img');
      return { type: 'image', data: { type: 'image', src: img ? (img.getAttribute('src') || img.src) : '', alt: '' }, position: pos };
    }
    // Built-in item — collect its content
    var imgEl = item.querySelector('img');
    if (imgEl) return { type: 'image', data: { type: 'image', src: imgEl.src || '', alt: imgEl.alt || '' }, position: pos };
    if (item.classList.contains('note')) {
      var strong = item.querySelector('strong');
      return { type: 'note', data: { type: 'note', title: strong ? strong.textContent : '', body: item.innerText.replace(strong ? strong.textContent : '', '').trim() }, position: pos };
    }
    if (item.classList.contains('link-tile')) {
      var a = item.querySelector('a');
      return { type: 'link', data: { type: 'link', href: a ? a.href : '', title: (item.querySelector('.link-tile-title') || {}).textContent || '' }, position: pos };
    }
    return null;
  }

  async function moveToProject(targetPage, targetSection) {
    const ids = Object.keys(selectedIds);
    if (ids.length === 0) return;
    const items = ids.map(id => collectItemData(id)).filter(Boolean);
    if (items.length === 0) { showToast('Nothing to move', true); return; }
    const payload = { targetPage: targetPage, items: items };
    if (targetSection) payload.targetSection = targetSection;
    try {
      const r = await fetch(`${API_BASE}/move-items.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
        credentials: 'same-origin',
        body: JSON.stringify(payload)
      });
      const d = await r.json();
      if (d?.ok) {
        pushUndo();
        const now = new Date().toISOString();
        ids.forEach(id => trashItem(id, now));
        selectedIds = {};
        saveState();
        updateSelectionUI();
        fullRender();
        let dest = d.targetName || targetPage;
        if (d.sectionLabel && d.sectionLabel !== 'Hub') dest += ` / ${d.sectionLabel}`;
        showToast(`Moved ${items.length} item${items.length > 1 ? 's' : ''} to ${dest}`);
      } else {
        showToast(d?.error || 'Move failed', true);
      }
    } catch (_) {
      showToast('Network error: move failed', true);
    }
  }

  function trashItem(id, trashedAt) {
    var item = boardEl.querySelector('.board-item[data-id="' + id + '"]');
    if (!item) return;
    var pos = state.positions[id] ? JSON.parse(JSON.stringify(state.positions[id])) : null;
    var custom = state.customItems.find(function (c) { return c.id === id; });
    if (custom) {
      state.customItems = state.customItems.filter(function (c) { return c.id !== id; });
      state.trash.push({ id: id, type: custom.type, data: custom, position: pos, trashedAt: trashedAt, pageId: PAGE_ID });
    } else if (item.dataset.directory === '1') {
      var img = item.querySelector('img');
      state.trash.push({ id: id, type: 'directory-image', data: { id: id, src: img ? (img.getAttribute('src') || img.src) : '' }, position: pos, trashedAt: trashedAt, pageId: PAGE_ID });
    } else {
      var entry = { id: id, type: 'image', data: { id: id, type: 'image', src: '', alt: '' }, position: pos, trashedAt: trashedAt, pageId: PAGE_ID };
      var imgEl = item.querySelector('img');
      if (imgEl) { entry.data.src = imgEl.src || ''; entry.data.alt = imgEl.alt || ''; }
      if (item.classList.contains('note')) {
        var strong = item.querySelector('strong');
        entry.type = 'note';
        entry.data = { id: id, type: 'note', title: strong ? strong.textContent : '', body: item.innerText.replace(strong ? strong.textContent : '', '').trim() };
      }
      if (item.classList.contains('link-tile') || item.classList.contains('link-preview-card')) {
        var a = item.querySelector('a');
        entry.type = 'link';
        entry.data = { id: id, type: 'link', href: a ? a.href : '', title: (item.querySelector('.link-tile-title') || item.querySelector('.link-preview-title') || {}).textContent || '' };
      }
      state.trash.push(entry);
    }
    delete state.positions[id];
    if (item.dataset.custom === '1' || item.dataset.directory === '1') item.remove();
    else { item.style.display = 'none'; item.dataset.trashed = '1'; }
  }

  function deleteSelected() {
    var ids = Object.keys(selectedIds);
    if (ids.length === 0) return;
    pushUndo();
    var now = new Date().toISOString();
    ids.forEach(function (id) { trashItem(id, now); });
    selectedIds = {};
    saveState();
    updateSelectionUI();
    showToast(ids.length === 1 ? 'Moved to trash' : ids.length + ' items moved to trash');
  }

  function moveSelected(section) {
    var ids = Object.keys(selectedIds);
    if (ids.length === 0) return;
    pushUndo();
    ids.forEach(function (id) {
      if (!state.positions[id]) state.positions[id] = { x: 400, y: 300 };
      state.positions[id].section = section;
    });
    selectedIds = {};
    saveState();
    fullRender();
    updateSelectionUI();
    showToast('Moved to ' + (SECTION_LABELS[section] || section));
  }

  function injectCustomItems() {
    state.customItems.forEach(function (item) {
      if (!shouldShowItem(item.id, null)) return;
      if (document.querySelector('.board-item[data-id="' + item.id + '"]')) return;
      var el = document.createElement('div');
      el.dataset.id = item.id;
      el.dataset.custom = '1';
      el.dataset.section = getSection(item.id);

      if (item.type === 'link') {
        el.className = 'board-item link-preview-card';
        var html = '<a class="link-preview-anchor" href="' + escapeHtml(item.href || '') + '" target="_blank" rel="noopener">';
        if (item.image) {
          html += '<div class="link-preview-img"><img src="' + escapeHtml(item.image) + '" alt="" loading="lazy" decoding="async"></div>';
        }
        html += '<div class="link-preview-body">';
        if (item.favicon) {
          html += '<img class="link-preview-favicon" src="' + escapeHtml(item.favicon) + '" alt="" onerror="this.style.display=\'none\'">';
        }
        html += '<span class="link-preview-title">' + escapeHtml(item.title || item.domain || 'Link') + '</span>';
        if (item.description) {
          html += '<span class="link-preview-desc">' + escapeHtml(item.description) + '</span>';
        }
        html += '<span class="link-preview-domain">' + escapeHtml(item.domain || '') + '</span>';
        html += '</div></a>';
        el.innerHTML = html;
      } else if (item.type === 'pdf') {
        el.className = 'board-item pdf-card';
        var pdfHtml = '<a class="pdf-card-anchor" href="' + escapeHtml(item.src || '') + '" target="_blank" rel="noopener">';
        pdfHtml += '<div class="pdf-card-icon">📄</div>';
        pdfHtml += '<div class="pdf-card-name">' + escapeHtml(item.originalName || item.src || 'Document.pdf') + '</div>';
        pdfHtml += '</a>';
        el.innerHTML = pdfHtml;
      } else if (item.type === 'note') {
        el.className = 'board-item note size-note sticky-tilt-left';
        el.innerHTML = '<strong>' + escapeHtml(item.title || '') + '</strong><br>' + escapeHtml((item.body || '').replace(/\n/g, '<br>'));
      } else {
        // image (default)
        el.className = 'board-item size-m';
        el.innerHTML = '<img src="' + escapeHtml(item.src || '') + '" alt="' + escapeHtml(item.alt || '') + '" loading="lazy" decoding="async">';
      }

      var p = state.positions[item.id] || { x: 400, y: 300, section: 'unassigned' };
      el.style.left = p.x + 'px';
      el.style.top = p.y + 'px';
      boardEl.appendChild(el);
    });
    ensureSelectCircles();
  }

  var entranceIdx = 0;
  function animateEntrance(el) {
    el.classList.add('board-item-enter');
    el.style.animationDelay = (entranceIdx * 0.03) + 's';
    entranceIdx++;
    el.addEventListener('animationend', function () { el.classList.remove('board-item-enter'); el.style.animationDelay = ''; }, { once: true });
  }

  function injectDirectoryItems() {
    var list = state.directoryImages || [];
    list.forEach(function (dirItem) {
      if (!shouldShowItem(dirItem.id, null)) return;
      var inTrash = state.trash.some(function (t) { return t.type === 'directory-image' && t.data && t.data.id === dirItem.id; });
      if (inTrash) return;
      if (boardEl.querySelector('.board-item[data-id="' + dirItem.id + '"]')) return;
      var filename = dirItem.id.replace(/^dir-/, '');
      var alreadyOnBoard = Array.prototype.some.call(boardEl.querySelectorAll('.board-item img'), function (img) {
        var s = (img.getAttribute('src') || img.src || '');
        return s.indexOf(filename) >= 0;
      });
      if (alreadyOnBoard) return;
      var el = document.createElement('div');
      el.className = 'board-item size-m';
      el.dataset.id = dirItem.id;
      el.dataset.directory = '1';
      el.dataset.section = getSection(dirItem.id);
      el.innerHTML = '<img src="' + escapeHtml(dirItem.src || '') + '" alt="" loading="lazy" decoding="async">';
      var p = state.positions[dirItem.id] || { x: 50, y: 600, section: 'unassigned' };
      el.style.left = p.x + 'px';
      el.style.top = p.y + 'px';
      boardEl.appendChild(el);
      animateEntrance(el);
    });
    ensureSelectCircles();
  }

  function escapeHtml(s) {
    var d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
  }

  // Toast notifications for user feedback
  // ========== Stackable Toast System ==========
  var toastContainer = null;
  function getToastContainer() {
    if (!toastContainer) {
      toastContainer = document.createElement('div');
      toastContainer.className = 'toast-container';
      toastContainer.setAttribute('aria-live', 'polite');
      document.body.appendChild(toastContainer);
    }
    return toastContainer;
  }

  function showToast(msg, isError) {
    var container = getToastContainer();
    var toast = document.createElement('div');
    toast.className = 'artboard-toast' + (isError ? ' artboard-toast-error' : '');
    toast.innerHTML = '<span class="toast-msg">' + escapeHtml(msg) + '</span><div class="toast-progress"></div>';
    toast.onclick = function () { dismissToast(toast); };
    container.appendChild(toast);
    setTimeout(function () { toast.classList.add('artboard-toast-visible'); }, 10);
    var duration = isError ? 5000 : 3000;
    var progress = toast.querySelector('.toast-progress');
    if (progress) {
      progress.style.animationDuration = duration + 'ms';
      progress.classList.add('toast-progress-active');
    }
    setTimeout(function () { dismissToast(toast); }, duration);
  }

  function dismissToast(toast) {
    if (!toast || !toast.parentNode) return;
    toast.classList.remove('artboard-toast-visible');
    setTimeout(function () { if (toast.parentNode) toast.remove(); }, 300);
  }

  // ========== Unified Trash Modal (site-wide) ==========

  function timeAgo(isoStr) {
    if (!isoStr) return '';
    var diff = Date.now() - new Date(isoStr).getTime();
    var mins = Math.floor(diff / 60000);
    if (mins < 1) return 'just now';
    if (mins < 60) return mins + 'm ago';
    var hours = Math.floor(mins / 60);
    if (hours < 24) return hours + 'h ago';
    var days = Math.floor(hours / 24);
    return days + 'd ago';
  }

  function getTrashPreview(t) {
    if (t.type === 'pdf') return '<div class="trash-modal-pdf-preview">📄 ' + escapeHtml((t.data && t.data.originalName) || 'PDF') + '</div>';
    if (t.type === 'link' && t.data && t.data.image) return '<img src="' + escapeHtml(t.data.image) + '" alt="" class="trash-modal-thumb">';
    if (t.type === 'link') return '<div class="trash-modal-link-preview">🔗 ' + escapeHtml((t.data && (t.data.title || t.data.href)) || 'Link') + '</div>';
    if (t.data && t.data.src) return '<img src="' + escapeHtml(t.data.src) + '" alt="" class="trash-modal-thumb">';
    if (t.type === 'note') return '<div class="trash-modal-note-preview">' + escapeHtml((t.data && t.data.title) || 'Note') + '</div>';
    return '<div class="trash-modal-generic">' + escapeHtml(t.id) + '</div>';
  }

  var trashModalCache = null; // cached items from API

  function renderTrashModal() {
    var modal = document.getElementById('trash-modal');
    if (!modal || modal.hidden) return;
    var grid = modal.querySelector('.trash-modal-grid');
    var empty = modal.querySelector('.trash-modal-empty');
    var countEl = modal.querySelector('.trash-modal-count');
    if (!grid) return;

    // Show loading on first open
    grid.innerHTML = '<div class="trash-modal-loading">Loading trash…</div>';
    if (empty) empty.hidden = true;
    if (countEl) countEl.textContent = '';

    fetch(API_BASE + '/trash.php', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok) { grid.innerHTML = '<div class="trash-modal-loading">Failed to load trash</div>'; return; }
        trashModalCache = d.items || [];
        renderTrashItems(grid, empty, countEl, trashModalCache);
      })
      .catch(function () {
        grid.innerHTML = '<div class="trash-modal-loading">Network error</div>';
      });
  }

  function renderTrashItems(grid, empty, countEl, items) {
    grid.innerHTML = '';
    if (countEl) countEl.textContent = items.length ? '(' + items.length + ')' : '';
    if (items.length === 0) { if (empty) empty.hidden = false; return; }
    if (empty) empty.hidden = true;
    items.forEach(function (t, i) {
      var card = document.createElement('div');
      card.className = 'trash-modal-item';
      var name = (t.data && (t.data.title || t.data.originalName || t.data.alt || t.data.href)) || t.id || ('Item ' + (i + 1));
      var pageName = t.pageName || t.pageId || '';
      card.innerHTML =
        '<div class="trash-modal-item-preview">' + getTrashPreview(t) + '</div>' +
        '<div class="trash-modal-item-info">' +
          '<span class="trash-modal-item-name">' + escapeHtml(name) + '</span>' +
          (pageName ? '<span class="trash-modal-item-source">from ' + escapeHtml(pageName) + '</span>' : '') +
          '<span class="trash-modal-item-date">' + timeAgo(t.trashedAt) + '</span>' +
        '</div>' +
        '<div class="trash-modal-item-actions">' +
          '<button type="button" class="trash-modal-restore">Restore</button>' +
          '<button type="button" class="trash-modal-delete-forever">Delete forever</button>' +
        '</div>';
      card.querySelector('.trash-modal-restore').onclick = function () { unifiedRestore(t); };
      card.querySelector('.trash-modal-delete-forever').onclick = function () { unifiedDeleteForever(t); };
      grid.appendChild(card);
    });
  }

  function unifiedRestore(t) {
    var pageId = t.pageId || PAGE_ID;
    var itemId = t.id || (t.data && t.data.id) || '';
    fetch(API_BASE + '/trash.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      credentials: 'same-origin',
      body: JSON.stringify({ action: 'restore', pageId: pageId, itemId: itemId })
    })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok) {
          showToast('Restored to ' + (d.pageName || pageId));
          // If restored to current page, reload state so the item reappears
          if (pageId === PAGE_ID) {
            loadState(function (loadedState) {
              if (loadedState) fullRender();
            });
          }
          renderTrashModal(); // refresh the list
        } else {
          showToast((d && d.error) || 'Restore failed', true);
        }
      })
      .catch(function () { showToast('Network error: restore failed', true); });
  }

  function unifiedDeleteForever(t) {
    var pageId = t.pageId || PAGE_ID;
    var itemId = t.id || (t.data && t.data.id) || '';
    fetch(API_BASE + '/trash.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      credentials: 'same-origin',
      body: JSON.stringify({ action: 'delete_forever', pageId: pageId, itemId: itemId })
    })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok) {
          // Also remove from local state.trash if it's for current page
          if (pageId === PAGE_ID) {
            state.trash = state.trash.filter(function (x) {
              return !((x.id === itemId) || (x.data && x.data.id === itemId));
            });
            saveState();
          }
          showToast('Permanently deleted');
          renderTrashModal();
        } else {
          showToast((d && d.error) || 'Delete failed', true);
        }
      })
      .catch(function () { showToast('Network error', true); });
  }

  var didDrag = false;

  function addDragHandlers() {
    var active = null, startBoardX = 0, startBoardY = 0, startLeft = 0, startTop = 0;
    var touchTarget = null;

    function point(e) {
      if (e.touches && e.touches.length) return { x: e.touches[0].clientX, y: e.touches[0].clientY };
      return { x: e.clientX, y: e.clientY };
    }

    var multiDragPeers = [];

    function onStart(e) {
      var t = e.target.closest('.board-item');
      if (!t || e.target.classList.contains('item-select')) return;
      if (e.touches && e.touches.length >= 2) return;
      e.preventDefault();
      didDrag = false;
      touchTarget = e.touches ? e.target : null;
      active = t;
      var pt = point(e);
      var b = screenToBoard(pt.x, pt.y);
      startBoardX = b.x;
      startBoardY = b.y;
      startLeft = parseFloat(active.style.left) || 0;
      startTop = parseFloat(active.style.top) || 0;
      active.classList.add('dragging');
      active.style.opacity = '0.5';

      // Multi-drag: collect peer positions if dragged item is selected
      multiDragPeers = [];
      if (selectedIds[active.dataset.id] && Object.keys(selectedIds).length > 1) {
        Object.keys(selectedIds).forEach(function (sid) {
          if (sid === active.dataset.id) return;
          var peer = boardEl.querySelector('.board-item[data-id="' + sid + '"]');
          if (peer && peer.style.display !== 'none') {
            multiDragPeers.push({ el: peer, sx: parseFloat(peer.style.left) || 0, sy: parseFloat(peer.style.top) || 0 });
          }
        });
      }

      document.addEventListener('mousemove', onMove);
      document.addEventListener('mouseup', onEnd);
      document.addEventListener('touchmove', onMove, { passive: false });
      document.addEventListener('touchend', onEnd);
    }

    function clearGuides() {
      boardEl.querySelectorAll('.align-guide').forEach(function (g) { g.remove(); });
    }

    function showAlignGuides(x, y, w, h) {
      clearGuides();
      var SNAP = 5;
      var items = boardEl.querySelectorAll('.board-item');
      var cx = x + w / 2, cy = y + h / 2;

      items.forEach(function (el) {
        if (el === active || el.style.display === 'none') return;
        var ox = parseFloat(el.style.left) || 0;
        var oy = parseFloat(el.style.top) || 0;
        var ow = el.offsetWidth, oh = el.offsetHeight;
        var ocx = ox + ow / 2, ocy = oy + oh / 2;

        // Horizontal center alignment
        if (Math.abs(cy - ocy) < SNAP) {
          var g = document.createElement('div');
          g.className = 'align-guide align-guide-h';
          g.style.top = ocy + 'px';
          boardEl.appendChild(g);
          active.style.top = (ocy - h / 2) + 'px';
        }
        // Vertical center alignment
        if (Math.abs(cx - ocx) < SNAP) {
          var g = document.createElement('div');
          g.className = 'align-guide align-guide-v';
          g.style.left = ocx + 'px';
          boardEl.appendChild(g);
          active.style.left = (ocx - w / 2) + 'px';
        }
      });
    }

    function onMove(e) {
      if (!active) return;
      if (e.touches && e.touches.length >= 2) return;
      e.preventDefault();
      didDrag = true;
      var pt = point(e);
      var b = screenToBoard(pt.x, pt.y);
      var dx = b.x - startBoardX;
      var dy = b.y - startBoardY;
      var newX = startLeft + dx;
      var newY = startTop + dy;
      active.style.left = newX + 'px';
      active.style.top = newY + 'px';
      showAlignGuides(newX, newY, active.offsetWidth, active.offsetHeight);
      // Move peers in multi-drag
      multiDragPeers.forEach(function (p) {
        p.el.style.left = (p.sx + dx) + 'px';
        p.el.style.top = (p.sy + dy) + 'px';
      });
      // Highlight folder drop targets on hub
      if (!CURRENT_SECTION && active.dataset.folder !== '1') {
        var activeRect = active.getBoundingClientRect();
        boardEl.querySelectorAll('.board-item[data-folder="1"]').forEach(function (folder) {
          if (folder.style.display === 'none') return;
          var rect = folder.getBoundingClientRect();
          var ox = Math.max(0, Math.min(activeRect.right, rect.right) - Math.max(activeRect.left, rect.left));
          var oy = Math.max(0, Math.min(activeRect.bottom, rect.bottom) - Math.max(activeRect.top, rect.top));
          if (ox > 20 && oy > 20) folder.classList.add('folder-drop-highlight');
          else folder.classList.remove('folder-drop-highlight');
        });
      }
    }

    function onEnd() {
      if (!active) return;
      active.classList.remove('dragging');
      active.style.opacity = '';
      clearGuides();
      boardEl.querySelectorAll('.folder-drop-highlight').forEach(function (el) { el.classList.remove('folder-drop-highlight'); });
      if (!didDrag && touchTarget) {
        touchTarget.click();
        touchTarget = null;
        active = null;
        document.removeEventListener('mousemove', onMove);
        document.removeEventListener('mouseup', onEnd);
        document.removeEventListener('touchmove', onMove);
        document.removeEventListener('touchend', onEnd);
        return;
      }
      touchTarget = null;
      var id = active.dataset.id;
      if (id && didDrag) {
        pushUndo();
        var assignedToFolder = false;
        // Check if dropped onto a folder (hub only)
        if (!CURRENT_SECTION && active.dataset.folder !== '1') {
          var activeRect = active.getBoundingClientRect();
          boardEl.querySelectorAll('.board-item[data-folder="1"]').forEach(function (folder) {
            if (assignedToFolder || folder.style.display === 'none') return;
            var rect = folder.getBoundingClientRect();
            var ox = Math.max(0, Math.min(activeRect.right, rect.right) - Math.max(activeRect.left, rect.left));
            var oy = Math.max(0, Math.min(activeRect.bottom, rect.bottom) - Math.max(activeRect.top, rect.top));
            if (ox > 20 && oy > 20) {
              var targetSection = folder.dataset.targetSection;
              if (targetSection) {
                if (!state.positions[id]) state.positions[id] = {};
                state.positions[id].section = targetSection;
                state.positions[id].x = 400;
                state.positions[id].y = 300;
                active.style.display = 'none';
                assignedToFolder = true;
              }
            }
          });
        }
        if (!assignedToFolder) {
          var existingSection = (state.positions[id] && state.positions[id].section) ? state.positions[id].section : getSection(id);
          state.positions[id] = { x: parseFloat(active.style.left) || 0, y: parseFloat(active.style.top) || 0, section: existingSection };
        }
        // Save peer positions from multi-drag
        multiDragPeers.forEach(function (p) {
          var pid = p.el.dataset.id;
          if (pid) {
            var sec = (state.positions[pid] && state.positions[pid].section) ? state.positions[pid].section : 'unassigned';
            state.positions[pid] = { x: parseFloat(p.el.style.left) || 0, y: parseFloat(p.el.style.top) || 0, section: sec };
          }
        });
        multiDragPeers = [];
        saveState();
      }
      active = null;
      document.removeEventListener('mousemove', onMove);
      document.removeEventListener('mouseup', onEnd);
      document.removeEventListener('touchmove', onMove);
      document.removeEventListener('touchend', onEnd);
    }

    boardEl.addEventListener('mousedown', onStart, { passive: false });
    boardEl.addEventListener('touchstart', onStart, { passive: false });
  }

  function addClickLightbox() {
    boardEl.addEventListener('click', function (e) {
      if (didDrag) { didDrag = false; return; }
      // Handle selection circle click
      if (e.target.classList.contains('item-select')) {
        var selItem = e.target.closest('.board-item');
        if (selItem && selItem.dataset.id) toggleSelect(selItem.dataset.id);
        return;
      }
      var item = e.target.closest('.board-item');
      if (!item) return;
      // Folder cards: navigate to section page
      if (item.dataset.folder === '1') {
        var href = item.dataset.href;
        if (href) window.location.href = href;
        return;
      }
      if (item.classList.contains('note')) return;
      if (item.classList.contains('link-tile') || item.classList.contains('link-preview-card')) {
        var a = item.querySelector('a');
        if (a && a.href) window.open(a.href, '_blank');
        return;
      }
      if (item.classList.contains('pdf-card')) {
        var a = item.querySelector('a');
        if (a && a.href) window.open(a.href, '_blank');
        return;
      }
      var img = item.querySelector('img');
      if (!img || !img.src) return;
      e.preventDefault();
      var imageEls = Array.from(boardEl.querySelectorAll('.board-item:not(.note):not(.link-preview-card):not(.pdf-card):not(.link-tile) img')).filter(function (i) { return i.src; });
      var idx = imageEls.indexOf(img);
      if (idx < 0) idx = 0;
      openLightbox(imageEls.map(function (i) {
        var parent = i.closest('.board-item');
        return { src: i.src, alt: i.alt, download: parent ? (parent.dataset.download || '') : '' };
      }), idx);
    });
  }

  var lightboxEl = document.getElementById('lightbox');
  var lightboxImg = lightboxEl && lightboxEl.querySelector('.lightbox-content img');
  var lightboxDownload = document.getElementById('lightbox-download');
  var lightboxFilmstrip = document.getElementById('lightbox-filmstrip');
  var lightboxIdx = 0;
  var lightboxList = [];

  function updateLightboxDownload() {
    if (!lightboxDownload) return;
    var item = lightboxList[lightboxIdx];
    if (item && item.download) {
      lightboxDownload.href = item.download;
      lightboxDownload.download = item.download.split('/').pop();
      lightboxDownload.hidden = false;
    } else {
      lightboxDownload.hidden = true;
    }
  }

  function renderFilmstrip() {
    if (!lightboxFilmstrip) return;
    if (lightboxList.length <= 1) { lightboxFilmstrip.innerHTML = ''; return; }
    lightboxFilmstrip.innerHTML = lightboxList.map(function (item, i) {
      return '<img class="lightbox-filmstrip-thumb' + (i === lightboxIdx ? ' active' : '') + '" src="' + escapeHtml(item.src) + '" alt="" data-idx="' + i + '">';
    }).join('');
    lightboxFilmstrip.querySelectorAll('.lightbox-filmstrip-thumb').forEach(function (thumb) {
      thumb.onclick = function (e) {
        e.stopPropagation();
        goToLightbox(parseInt(thumb.dataset.idx, 10));
      };
    });
    var active = lightboxFilmstrip.querySelector('.active');
    if (active) active.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
  }

  function goToLightbox(idx) {
    if (idx < 0 || idx >= lightboxList.length) return;
    lightboxIdx = idx;
    lightboxImg.src = lightboxList[lightboxIdx].src;
    lightboxImg.alt = lightboxList[lightboxIdx].alt;
    updateLightboxDownload();
    renderFilmstrip();
  }

  function openLightbox(list, idx) {
    if (!lightboxEl || !lightboxImg) return;
    lightboxList = list;
    lightboxIdx = idx >= 0 ? idx : 0;
    lightboxImg.src = lightboxList[lightboxIdx].src;
    lightboxImg.alt = lightboxList[lightboxIdx].alt;
    updateLightboxDownload();
    renderFilmstrip();
    lightboxEl.classList.add('is-open');
    lightboxEl.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
  }

  function closeLightbox() {
    if (!lightboxEl) return;
    lightboxEl.classList.remove('is-open');
    lightboxEl.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
  }

  if (lightboxEl) {
    lightboxEl.querySelector('.lightbox-close').onclick = closeLightbox;
    lightboxEl.querySelector('.lightbox-prev').onclick = function () {
      goToLightbox((lightboxIdx - 1 + lightboxList.length) % lightboxList.length);
    };
    lightboxEl.querySelector('.lightbox-next').onclick = function () {
      goToLightbox((lightboxIdx + 1) % lightboxList.length);
    };
    lightboxEl.onclick = function (e) { if (e.target === lightboxEl) closeLightbox(); };

    // Swipe gesture support
    var lbTouchStartX = 0;
    lightboxEl.addEventListener('touchstart', function (e) {
      if (e.touches.length === 1) lbTouchStartX = e.touches[0].clientX;
    }, { passive: true });
    lightboxEl.addEventListener('touchend', function (e) {
      var dx = e.changedTouches[0].clientX - lbTouchStartX;
      if (Math.abs(dx) > 50) {
        if (dx < 0) goToLightbox((lightboxIdx + 1) % lightboxList.length);
        else goToLightbox((lightboxIdx - 1 + lightboxList.length) % lightboxList.length);
      }
    }, { passive: true });

    // Keyboard navigation in lightbox
    document.addEventListener('keydown', function (e) {
      if (!lightboxEl.classList.contains('is-open')) return;
      if (e.key === 'ArrowLeft') goToLightbox((lightboxIdx - 1 + lightboxList.length) % lightboxList.length);
      if (e.key === 'ArrowRight') goToLightbox((lightboxIdx + 1) % lightboxList.length);
      if (e.key === 'Escape') closeLightbox();
    });
  }

  function nextCustomId() {
    var max = 0;
    state.customItems.forEach(function (c) {
      var m = (c.id || '').match(/^custom-(?:img|note)-(\d+)$/);
      if (m) max = Math.max(max, parseInt(m[1], 10));
    });
    return max + 1;
  }

  function addItem(item, position) {
    pushUndo();
    state.customItems.push(item);
    state.positions[item.id] = { x: position.x, y: position.y, section: CURRENT_SECTION || 'unassigned' };
    injectCustomItems();
    saveState();
  }

  var resetBtn = document.querySelector('.reset-layout');
  if (resetBtn) resetBtn.addEventListener('click', function () {
    pushUndo();
    var def = getDefaultLayout();
    Object.keys(def).forEach(function (id) { state.positions[id] = def[id]; });
    state.customItems.forEach(function (c, i) {
      var prev = state.positions[c.id];
      var sec = (prev && prev.section) ? prev.section : 'unassigned';
      if (!state.positions[c.id]) state.positions[c.id] = { x: 800, y: 100 + i * 90, section: sec };
      else state.positions[c.id].section = sec;
    });
    fullRender();
    saveState();
  });

  var undoBtn = document.getElementById('btn-undo');
  if (undoBtn) undoBtn.addEventListener('click', undo);
  var redoBtn = document.getElementById('btn-redo');
  if (redoBtn) redoBtn.addEventListener('click', redo);

  // Keyboard shortcuts
  document.addEventListener('keydown', function (e) {
    // Don't intercept when typing in inputs/textareas
    if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
    if (e.key === 'Escape') {
      if (cmdPaletteEl && !cmdPaletteEl.hidden) { closeCommandPalette(); return; }
      if (ctxMenuEl && !ctxMenuEl.hidden) { hideContextMenu(); return; }
      if (moveMenuEl && !moveMenuEl.hidden) { closeMoveMenu(); return; }
      clearSelection(); return;
    }
    if ((e.ctrlKey || e.metaKey) && e.key === 'k') { e.preventDefault(); openCommandPalette(); return; }
    if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key === 'z') { e.preventDefault(); undo(); }
    if ((e.ctrlKey || e.metaKey) && (e.key === 'y' || (e.shiftKey && e.key === 'z') || (e.shiftKey && e.key === 'Z'))) { e.preventDefault(); redo(); }
    if (e.key === 'Delete' || e.key === 'Backspace') {
      if (Object.keys(selectedIds).length > 0) { e.preventDefault(); deleteSelected(); }
    }
  });
  var trashBtn = document.getElementById('btn-trash');
  var trashModal = document.getElementById('trash-modal');
  if (trashBtn) trashBtn.addEventListener('click', function () {
    if (trashModal) {
      trashModal.hidden = !trashModal.hidden;
      if (!trashModal.hidden) renderTrashModal();
    }
  });
  if (trashModal) {
    var closeBtn = trashModal.querySelector('.trash-modal-close');
    if (closeBtn) closeBtn.onclick = function () { trashModal.hidden = true; };
    trashModal.addEventListener('click', function (e) {
      if (e.target === trashModal) trashModal.hidden = true;
    });
  }

  var addImageModal = document.getElementById('add-image-modal');
  var addImageForm = document.getElementById('add-image-form');
  if (addImageForm) addImageForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var urlInput = document.getElementById('image-url');
    var fileInput = document.getElementById('image-file');
    var alt = (document.getElementById('image-alt').value || '').trim();
    if (fileInput.files.length) {
      var file = fileInput.files[0];
      var isPdf = file.type === 'application/pdf' || (file.name && file.name.toLowerCase().endsWith('.pdf'));
      var fd = new FormData();
      fd.append('image', file);
      fd.append('page', PAGE_ID);
      fetch(API_BASE + '/upload.php', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': CSRF_TOKEN }, body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.url) {
            if (d.isPdf) {
              // PDF upload: add as a custom PDF item
              var id = 'custom-pdf-' + nextCustomId();
              addItem({ id: id, type: 'pdf', src: d.url, originalName: d.originalName || file.name }, { x: 400, y: 300 });
            } else if (d.directoryId) {
              pushUndo();
              state.directoryImages = state.directoryImages || [];
              state.directoryImages.push({ id: d.directoryId, src: d.url });
              state.positions[d.directoryId] = { x: 400, y: 300, section: CURRENT_SECTION || 'unassigned' };
              injectDirectoryItems();
              ensureSelectCircles();
              saveState();
            } else {
              var id = 'custom-img-' + nextCustomId();
              addItem({ id: id, type: 'image', src: d.url, alt: alt }, { x: 400, y: 300 });
            }
            addImageModal.hidden = true;
            addImageForm.reset();
          } else {
            showToast((d && d.error) || 'Upload failed', true);
          }
        })
        .catch(function () { showToast('Upload failed: network error', true); });
      return;
    }
    var url = (urlInput.value || '').trim();
    if (!url) return;
    var id = 'custom-img-' + nextCustomId();
    addItem({ id: id, type: 'image', src: url, alt: alt }, { x: 400, y: 300 });
    addImageModal.hidden = true;
    addImageForm.reset();
  });

  var imageTrap = addImageModal ? createFocusTrap(addImageModal) : null;
  if (addImageModal) addImageModal.querySelectorAll('.cancel-modal').forEach(function (b) {
    b.onclick = function () { addImageModal.hidden = true; imageTrap?.deactivate(); };
  });

  var addImageBtn = document.querySelector('.add-image-btn');
  if (addImageBtn) addImageBtn.onclick = function () {
    if (addImageModal) { addImageModal.hidden = false; imageTrap?.activate(); }
  };

  var addNoteModal = document.getElementById('add-note-modal');
  var addNoteForm = document.getElementById('add-note-form');
  if (addNoteForm) addNoteForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var title = (document.getElementById('note-title').value || '').trim();
    var body = (document.getElementById('note-body').value || '').trim();
    if (!title) return;
    var id = 'custom-note-' + nextCustomId();
    addItem({ id: id, type: 'note', title: title, body: body }, { x: 400, y: 300 });
    addNoteModal.hidden = true;
    addNoteForm.reset();
  });
  if (addNoteModal) addNoteModal.querySelectorAll('.cancel-modal').forEach(function (b) {
    b.onclick = function () { addNoteModal.hidden = true; };
  });
  var addNoteBtn = document.querySelector('.add-note-btn');
  if (addNoteBtn) addNoteBtn.onclick = function () {
    if (addNoteModal) addNoteModal.hidden = false;
    var titleEl = document.getElementById('note-title');
    if (titleEl) titleEl.focus();
  };

  // ========== Add URL modal ==========
  var addUrlModal = document.getElementById('add-url-modal');
  var addUrlForm = document.getElementById('add-url-form');
  if (addUrlForm) addUrlForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var urlInput = document.getElementById('link-url');
    var statusEl = document.getElementById('url-preview-status');
    var submitBtn = document.getElementById('url-submit-btn');
    var url = (urlInput.value || '').trim();
    if (!url) return;

    // Show loading state
    if (statusEl) { statusEl.textContent = 'Fetching preview…'; statusEl.hidden = false; }
    if (submitBtn) submitBtn.disabled = true;

    fetch(API_BASE + '/url-preview.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      credentials: 'same-origin',
      body: JSON.stringify({ url: url })
    })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (submitBtn) submitBtn.disabled = false;
        if (statusEl) statusEl.hidden = true;
        var id = 'custom-link-' + nextCustomId();
        var item = {
          id: id,
          type: 'link',
          href: url,
          title: (d && d.title) || '',
          description: (d && d.description) || '',
          image: (d && d.image) || '',
          favicon: (d && d.favicon) || '',
          domain: (d && d.domain) || ''
        };
        addItem(item, { x: 400, y: 300 });
        addUrlModal.hidden = true;
        addUrlForm.reset();
        showToast('URL added');
      })
      .catch(function () {
        if (submitBtn) submitBtn.disabled = false;
        if (statusEl) { statusEl.textContent = 'Could not fetch preview, adding as plain link'; statusEl.hidden = false; }
        // Still add it as a basic link
        var id = 'custom-link-' + nextCustomId();
        var parsed;
        try { parsed = new URL(url); } catch (_) { parsed = null; }
        addItem({
          id: id, type: 'link', href: url,
          title: parsed ? parsed.hostname : url,
          description: '', image: '', favicon: '',
          domain: parsed ? parsed.hostname : ''
        }, { x: 400, y: 300 });
        addUrlModal.hidden = true;
        addUrlForm.reset();
      });
  });
  if (addUrlModal) addUrlModal.querySelectorAll('.cancel-modal').forEach(function (b) {
    b.onclick = function () { addUrlModal.hidden = true; };
  });
  var addUrlBtn = document.querySelector('.add-url-btn');
  if (addUrlBtn) addUrlBtn.onclick = function () {
    if (addUrlModal) addUrlModal.hidden = false;
    var el = document.getElementById('link-url');
    if (el) el.focus();
    var statusEl = document.getElementById('url-preview-status');
    if (statusEl) statusEl.hidden = true;
  };

  var pinchStartDist = 0, pinchStartScale = 1, pinchCenter = { x: 0, y: 0 };
  function getTouchCenter(touches) {
    var x = 0, y = 0;
    for (var i = 0; i < touches.length; i++) { x += touches[i].clientX; y += touches[i].clientY; }
    return { x: x / touches.length, y: y / touches.length };
  }
  function getTouchDist(touches) {
    if (touches.length < 2) return 0;
    return Math.hypot(touches[1].clientX - touches[0].clientX, touches[1].clientY - touches[0].clientY);
  }
  viewportEl.addEventListener('touchstart', function (e) {
    if (e.touches.length === 2) {
      e.preventDefault();
      pinchStartDist = getTouchDist(e.touches);
      pinchStartScale = viewport.scale;
      pinchCenter = getTouchCenter(e.touches);
      var r = viewportEl.getBoundingClientRect();
      pinchCenter.bx = (pinchCenter.x - r.left - viewport.tx) / viewport.scale;
      pinchCenter.by = (pinchCenter.y - r.top - viewport.ty) / viewport.scale;
    }
  }, { passive: false });
  viewportEl.addEventListener('touchmove', function (e) {
    if (e.touches.length === 2) {
      e.preventDefault();
      var dist = getTouchDist(e.touches);
      if (pinchStartDist > 0) {
        var s = (dist / pinchStartDist) * pinchStartScale;
        viewport.scale = Math.max(0.2, Math.min(4, s));
        var cen = getTouchCenter(e.touches);
        var r = viewportEl.getBoundingClientRect();
        viewport.tx = cen.x - r.left - pinchCenter.bx * viewport.scale;
        viewport.ty = cen.y - r.top - pinchCenter.by * viewport.scale;
        applyViewportTransform();
      }
    }
  }, { passive: false });

  // Mouse wheel zoom (centered on cursor)
  viewportEl.addEventListener('wheel', function (e) {
    e.preventDefault();
    var r = viewportEl.getBoundingClientRect();
    var cursorX = e.clientX - r.left;
    var cursorY = e.clientY - r.top;
    var bx = (cursorX - viewport.tx) / viewport.scale;
    var by = (cursorY - viewport.ty) / viewport.scale;
    var factor = e.deltaY < 0 ? 1.08 : 1 / 1.08;
    viewport.scale = Math.max(0.2, Math.min(4, viewport.scale * factor));
    viewport.tx = cursorX - bx * viewport.scale;
    viewport.ty = cursorY - by * viewport.scale;
    applyViewportTransform();
  }, { passive: false });

  // Lasso selection: Shift+drag on empty space draws a selection rectangle
  var lassoEl = null;
  function startLasso(e) {
    var sx = e.clientX, sy = e.clientY;
    lassoEl = document.createElement('div');
    lassoEl.className = 'lasso-rect';
    lassoEl.style.left = sx + 'px';
    lassoEl.style.top = sy + 'px';
    lassoEl.style.width = '0';
    lassoEl.style.height = '0';
    document.body.appendChild(lassoEl);
    if (!e.shiftKey) clearSelection();

    function onMove(ev) {
      var x = Math.min(sx, ev.clientX);
      var y = Math.min(sy, ev.clientY);
      var w = Math.abs(ev.clientX - sx);
      var h = Math.abs(ev.clientY - sy);
      lassoEl.style.left = x + 'px';
      lassoEl.style.top = y + 'px';
      lassoEl.style.width = w + 'px';
      lassoEl.style.height = h + 'px';
    }
    function onUp(ev) {
      document.removeEventListener('mousemove', onMove);
      document.removeEventListener('mouseup', onUp);
      if (!lassoEl) return;
      var lr = lassoEl.getBoundingClientRect();
      lassoEl.remove();
      lassoEl = null;
      if (lr.width < 5 && lr.height < 5) return;
      boardEl.querySelectorAll('.board-item').forEach(function (el) {
        if (el.dataset.folder === '1') return;
        if (el.style.display === 'none') return;
        var r = el.getBoundingClientRect();
        if (r.right > lr.left && r.left < lr.right && r.bottom > lr.top && r.top < lr.bottom) {
          selectedIds[el.dataset.id] = true;
        }
      });
      updateSelectionUI();
    }
    document.addEventListener('mousemove', onMove);
    document.addEventListener('mouseup', onUp);
  }

  // Viewport pan / lasso: click and drag on empty space (mouse)
  viewportEl.addEventListener('mousedown', function (e) {
    if (e.target.closest('.board-item') || e.target.closest('.item-select')) return;
    if (e.button !== 0 && e.button !== 1) return;
    e.preventDefault();

    // Shift+drag = lasso selection
    if (e.shiftKey && e.button === 0) {
      startLasso(e);
      return;
    }

    // Normal drag = pan
    var startX = e.clientX, startY = e.clientY;
    var startTx = viewport.tx, startTy = viewport.ty;
    viewportEl.style.cursor = 'grabbing';
    function onMove(ev) {
      viewport.tx = startTx + (ev.clientX - startX);
      viewport.ty = startTy + (ev.clientY - startY);
      applyViewportTransform();
    }
    function onUp() {
      viewportEl.style.cursor = '';
      document.removeEventListener('mousemove', onMove);
      document.removeEventListener('mouseup', onUp);
    }
    document.addEventListener('mousemove', onMove);
    document.addEventListener('mouseup', onUp);
  });

  // Viewport pan: single-finger touch on empty space
  viewportEl.addEventListener('touchstart', function (e) {
    if (e.touches.length !== 1) return;
    if (e.target.closest('.board-item')) return;
    var startX = e.touches[0].clientX, startY = e.touches[0].clientY;
    var startTx = viewport.tx, startTy = viewport.ty;
    var panning = true;
    function onMove(ev) {
      if (!panning || ev.touches.length !== 1) return;
      ev.preventDefault();
      viewport.tx = startTx + (ev.touches[0].clientX - startX);
      viewport.ty = startTy + (ev.touches[0].clientY - startY);
      applyViewportTransform();
    }
    function onEnd() {
      panning = false;
      viewportEl.removeEventListener('touchmove', onMove);
      viewportEl.removeEventListener('touchend', onEnd);
    }
    viewportEl.addEventListener('touchmove', onMove, { passive: false });
    viewportEl.addEventListener('touchend', onEnd);
  }, { passive: true });

  // ========== Context Menu ==========
  var ctxMenuEl = null;
  function hideContextMenu() { if (ctxMenuEl) ctxMenuEl.hidden = true; }

  boardEl.addEventListener('contextmenu', function (e) {
    var item = e.target.closest('.board-item');
    if (!item || item.dataset.folder === '1') return;
    e.preventDefault();
    var id = item.dataset.id;
    if (!selectedIds[id]) { clearSelection(); selectedIds[id] = true; updateSelectionUI(); }

    if (!ctxMenuEl) {
      ctxMenuEl = document.createElement('div');
      ctxMenuEl.className = 'ctx-menu';
      document.body.appendChild(ctxMenuEl);
      document.addEventListener('click', hideContextMenu);
    }
    ctxMenuEl.hidden = false;

    var hasLink = item.classList.contains('link-preview-card') || item.classList.contains('link-tile');
    var hasImg = item.querySelector('img') && !item.classList.contains('note');
    var html = '';
    if (hasLink || hasImg) {
      html += '<button class="ctx-menu-item ctx-open"><span class="ctx-menu-item-icon">↗</span>Open in new tab</button>';
    }
    html += '<button class="ctx-menu-item ctx-move"><span class="ctx-menu-item-icon">📁</span>Move to...</button>';
    html += '<button class="ctx-menu-item ctx-duplicate"><span class="ctx-menu-item-icon">⧉</span>Duplicate</button>';
    html += '<div class="ctx-menu-sep"></div>';
    html += '<button class="ctx-menu-item ctx-menu-item-danger ctx-trash"><span class="ctx-menu-item-icon">🗑</span>Move to trash</button>';
    ctxMenuEl.innerHTML = html;

    var vw = window.innerWidth, vh = window.innerHeight;
    var x = e.clientX, y = e.clientY;
    ctxMenuEl.style.left = Math.min(x, vw - 200) + 'px';
    ctxMenuEl.style.top = Math.min(y, vh - 200) + 'px';

    ctxMenuEl.querySelector('.ctx-trash').onclick = function () { hideContextMenu(); deleteSelected(); };
    ctxMenuEl.querySelector('.ctx-move').onclick = function () { hideContextMenu(); toggleMoveMenu(); };
    ctxMenuEl.querySelector('.ctx-duplicate').onclick = function () {
      hideContextMenu();
      var ids = Object.keys(selectedIds);
      ids.forEach(function (sid) {
        var orig = state.customItems.find(function (c) { return c.id === sid; });
        if (orig) {
          var nid = nextCustomId();
          var copy = JSON.parse(JSON.stringify(orig));
          copy.id = 'custom-' + (orig.type || 'img') + '-' + nid;
          state.customItems.push(copy);
          var pos = state.positions[sid] || { x: 400, y: 300, section: CURRENT_SECTION || 'unassigned' };
          state.positions[copy.id] = { x: pos.x + 30, y: pos.y + 30, section: pos.section };
        }
      });
      fullRender();
      saveState();
      showToast('Duplicated');
    };
    var openBtn = ctxMenuEl.querySelector('.ctx-open');
    if (openBtn) {
      openBtn.onclick = function () {
        hideContextMenu();
        var a = item.querySelector('a');
        if (a && a.href) window.open(a.href, '_blank');
        else {
          var img = item.querySelector('img');
          if (img && img.src) window.open(img.src, '_blank');
        }
      };
    }
  });

  // ========== Zoom Controls ==========
  var zoomCtrlEl = document.createElement('div');
  zoomCtrlEl.className = 'zoom-controls';
  zoomCtrlEl.innerHTML = '<button type="button" class="zoom-btn zoom-out" aria-label="Zoom out">−</button>' +
    '<button type="button" class="zoom-level" aria-label="Reset zoom">100%</button>' +
    '<button type="button" class="zoom-btn zoom-in" aria-label="Zoom in">+</button>' +
    '<button type="button" class="zoom-btn zoom-fit" aria-label="Fit to view" title="Fit to view">⊞</button>';
  document.body.appendChild(zoomCtrlEl);

  var zoomLevelEl = zoomCtrlEl.querySelector('.zoom-level');
  var origApply = applyViewportTransform;
  applyViewportTransform = function () {
    origApply();
    if (zoomLevelEl) zoomLevelEl.textContent = Math.round(viewport.scale * 100) + '%';
  };

  zoomCtrlEl.querySelector('.zoom-out').onclick = function () {
    viewport.scale = Math.max(0.2, viewport.scale / 1.15);
    applyViewportTransform();
  };
  zoomCtrlEl.querySelector('.zoom-in').onclick = function () {
    viewport.scale = Math.min(4, viewport.scale * 1.15);
    applyViewportTransform();
  };
  zoomCtrlEl.querySelector('.zoom-fit').onclick = fitViewport;
  zoomLevelEl.onclick = function () {
    var r = viewportEl.getBoundingClientRect();
    var cx = r.width / 2, cy = r.height / 2;
    var bx = (cx - viewport.tx) / viewport.scale;
    var by = (cy - viewport.ty) / viewport.scale;
    viewport.scale = 1;
    viewport.tx = cx - bx;
    viewport.ty = cy - by;
    applyViewportTransform();
  };

  // ========== Command Palette (Cmd+K) ==========
  var cmdPaletteEl = null;
  function openCommandPalette() {
    if (!cmdPaletteEl) {
      cmdPaletteEl = document.createElement('div');
      cmdPaletteEl.className = 'modal';
      cmdPaletteEl.id = 'cmd-palette';
      cmdPaletteEl.innerHTML =
        '<div class="modal-inner" style="max-width:480px;">' +
        '<input type="text" id="cmd-input" placeholder="Search commands and concepts..." autocomplete="off" style="width:100%;padding:0.65rem 0.85rem;font-size:1rem;border:1px solid var(--border-medium);border-radius:var(--radius-sm);background:var(--white);color:var(--ink);">' +
        '<div id="cmd-results" style="max-height:300px;overflow-y:auto;margin-top:0.5rem;"></div>' +
        '</div>';
      document.body.appendChild(cmdPaletteEl);
      cmdPaletteEl.addEventListener('click', function (e) { if (e.target === cmdPaletteEl) closeCommandPalette(); });
    }
    cmdPaletteEl.hidden = false;
    var input = document.getElementById('cmd-input');
    input.value = '';
    input.focus();
    buildCommandResults('');
    input.addEventListener('input', function () { buildCommandResults(input.value); });
    input.addEventListener('keydown', function (e) {
      var results = document.getElementById('cmd-results');
      var items = results.querySelectorAll('.cmd-result-item');
      var active = results.querySelector('.cmd-result-active');
      var idx = Array.from(items).indexOf(active);
      if (e.key === 'ArrowDown') { e.preventDefault(); setActiveCmd(items, Math.min(idx + 1, items.length - 1)); }
      if (e.key === 'ArrowUp') { e.preventDefault(); setActiveCmd(items, Math.max(idx - 1, 0)); }
      if (e.key === 'Enter' && active) { e.preventDefault(); active.click(); }
      if (e.key === 'Escape') { e.preventDefault(); closeCommandPalette(); }
    });
  }

  function closeCommandPalette() { if (cmdPaletteEl) cmdPaletteEl.hidden = true; }

  function setActiveCmd(items, idx) {
    items.forEach(function (el) { el.classList.remove('cmd-result-active'); });
    if (items[idx]) { items[idx].classList.add('cmd-result-active'); items[idx].scrollIntoView({ block: 'nearest' }); }
  }

  function buildCommandResults(query) {
    var results = document.getElementById('cmd-results');
    if (!results) return;
    var q = query.toLowerCase().trim();
    var commands = [
      { label: 'Toggle dark mode', icon: '🌙', action: function () { document.getElementById('theme-toggle').click(); } },
      { label: 'Undo', icon: '↩', action: undo },
      { label: 'Redo', icon: '↪', action: redo },
      { label: 'Open trash', icon: '🗑', action: function () { var b = document.getElementById('btn-trash'); if (b) b.click(); } },
      { label: 'Add image', icon: '🖼', action: function () { var b = document.querySelector('.add-image-btn'); if (b) b.click(); } },
      { label: 'Add note', icon: '📝', action: function () { var b = document.querySelector('.add-note-btn'); if (b) b.click(); } },
      { label: 'Add URL', icon: '🔗', action: function () { var b = document.querySelector('.add-url-btn'); if (b) b.click(); } },
      { label: 'Reset layout', icon: '↺', action: function () { var b = document.getElementById('btn-reset'); if (b) b.click(); } },
      { label: 'Fit to view', icon: '⊞', action: fitViewport },
      { label: 'Select all visible items', icon: '☐', action: function () {
        boardEl.querySelectorAll('.board-item').forEach(function (el) {
          if (el.style.display !== 'none' && el.dataset.folder !== '1' && el.dataset.id) selectedIds[el.dataset.id] = true;
        });
        updateSelectionUI();
      }}
    ];
    var filtered = commands.filter(function (c) { return !q || c.label.toLowerCase().indexOf(q) !== -1; });
    var html = '';
    filtered.forEach(function (c, i) {
      html += '<button class="ctx-menu-item cmd-result-item' + (i === 0 ? ' cmd-result-active' : '') + '" data-idx="' + i + '">' +
        '<span class="ctx-menu-item-icon">' + c.icon + '</span>' + c.label + '</button>';
    });
    if (!html) html = '<div style="padding:0.75rem;color:var(--ink-soft);font-size:0.85rem;">No results</div>';
    results.innerHTML = html;
    results.querySelectorAll('.cmd-result-item').forEach(function (el, i) {
      el.onclick = function () { closeCommandPalette(); filtered[i].action(); };
    });
  }

  function initBoard() {
    entranceIdx = 0;
    var def = getDefaultLayout();
    if (Object.keys(state.positions).length === 0) state.positions = JSON.parse(JSON.stringify(def));
    Object.keys(state.positions).forEach(function (id) { normalizePositionSection(id, state.positions[id]); });
    applyLayoutToBoard();
    injectCustomItems();
    injectDirectoryItems();
    setVisibleSection();
    ensureSelectCircles();
    fitViewport();
  }

  window.addEventListener('resize', fitViewport);

  function runInit() {
    fitViewport();
    addDragHandlers();
    addClickLightbox();
    state.positions = JSON.parse(JSON.stringify(getDefaultLayout()));
    initBoard();
    loadState(function (loadedState) {
      if (loadedState) {
        state = { positions: loadedState.positions || {}, customItems: loadedState.customItems || [], trash: loadedState.trash || [], directoryImages: loadedState.directoryImages || [] };
        var def = getDefaultLayout();
        if (Object.keys(state.positions).length === 0) state.positions = JSON.parse(JSON.stringify(def));
        initBoard();
        if (Object.keys(state.positions).length > 0 && state.customItems.length === 0 && state.trash.length === 0) saveState();
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', runInit);
  } else {
    runInit();
  }
})();

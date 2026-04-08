/**
 * Hub: load and display unassigned items; Move to buttons + drag-and-drop onto folder cards.
 */
(function () {
  var body = document.body;
  var pageId = body && body.dataset.page;
  if (!pageId) return;

  var grid = document.getElementById('hub-unassigned-grid');
  var hubGrid = document.getElementById('concept-hub-grid');
  var emptyEl = document.getElementById('hub-unassigned-empty');
  if (!grid) return;

  function applySavedFolderOrder() {
    if (!hubGrid || !pageId) return;
    try {
      var saved = localStorage.getItem(HUB_FOLDER_ORDER_KEY + pageId);
      var order = saved ? JSON.parse(saved) : null;
      if (!Array.isArray(order) || order.length === 0) return;
      var cards = Array.prototype.slice.call(hubGrid.querySelectorAll(':scope > li'));
      var bySection = {};
      cards.forEach(function (li) {
        var card = li.querySelector('.concept-hub-card[data-section]');
        if (card && card.dataset.section) bySection[card.dataset.section] = li;
      });
      order.forEach(function (sid) {
        var li = bySection[sid];
        if (li) hubGrid.appendChild(li);
      });
    } catch (e) {}
  }

  function saveFolderOrder() {
    if (!hubGrid || !pageId) return;
    var order = [];
    hubGrid.querySelectorAll(':scope > li .concept-hub-card[data-section]').forEach(function (card) {
      if (card.dataset.section) order.push(card.dataset.section);
    });
    if (order.length) localStorage.setItem(HUB_FOLDER_ORDER_KEY + pageId, JSON.stringify(order));
  }

  function setupFolderDragToReorder() {
    if (!hubGrid) return;
    var folderCards = hubGrid.querySelectorAll('.concept-hub-card[data-section]');
    folderCards.forEach(function (card) {
      card.draggable = true;
      card.setAttribute('aria-label', (card.querySelector('.concept-hub-label') && card.querySelector('.concept-hub-label').textContent) || 'Folder');
      card.ondragstart = function (e) {
        e.dataTransfer.setData('application/x-declan-folder', card.dataset.section);
        e.dataTransfer.effectAllowed = 'move';
        card.classList.add('concept-hub-card-dragging');
      };
      card.ondragend = function () {
        card.classList.remove('concept-hub-card-dragging');
        hubGrid.querySelectorAll('.concept-hub-card').forEach(function (c) { c.classList.remove('hub-drop-over'); });
      };
    });
    hubGrid.querySelectorAll(':scope > li').forEach(function (li) {
      var card = li.querySelector('.concept-hub-card[data-section]');
      if (!card) return;
      li.ondragover = function (e) {
        var isFolder = e.dataTransfer.types.indexOf('application/x-declan-folder') !== -1;
        if (isFolder) {
          e.preventDefault();
          e.dataTransfer.dropEffect = 'move';
          card.classList.add('hub-drop-over');
        }
      };
      li.ondragleave = function () {
        card.classList.remove('hub-drop-over');
      };
      li.ondrop = function (e) {
        e.preventDefault();
        card.classList.remove('hub-drop-over');
        var folderId = e.dataTransfer.getData('application/x-declan-folder');
        if (folderId) {
          var sourceCard = hubGrid.querySelector('.concept-hub-card[data-section="' + folderId + '"]');
          var sourceLi = sourceCard && sourceCard.closest('li');
          var targetLi = card.closest('li');
          if (sourceLi && targetLi && sourceLi !== targetLi) {
            targetLi.parentNode.insertBefore(sourceLi, targetLi);
            saveFolderOrder();
          }
          return;
        }
        var id = e.dataTransfer.getData('text/plain');
        var section = card.dataset.section;
        if (!id || !section) return;
        fetch('api/concept-data.php?page=' + encodeURIComponent(pageId), { credentials: 'same-origin' })
          .then(function (r) { return r.status === 200 ? r.json() : null; })
          .then(function (data) {
            if (!data) return;
            var positions = data.positions && typeof data.positions === 'object' ? data.positions : {};
            var pos = positions[id];
            if (!pos) positions[id] = { x: 400, y: 300, section: section };
            else pos.section = section;
            return fetch('api/concept-data.php', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              credentials: 'same-origin',
              body: JSON.stringify({ page: pageId, positions: positions, customItems: data.customItems || [], trash: data.trash || [] })
            });
          })
          .then(function (r) { if (r && r.ok) load(); })
          .catch(function () {});
      };
    });
  }

  var SECTION_LABELS = { references: 'References', colors: 'Colors', drafts: 'Drafts', final: 'Final designs' };
  var MOVE_TO_IDS = ['references', 'colors', 'drafts', 'final'];
  var HUB_FOLDER_ORDER_KEY = 'declanconcepts_hub_folders_';

  function getSection(pos) {
    return (pos && pos.section) ? pos.section : 'unassigned';
  }

  function load() {
    fetch('api/concept-data.php?page=' + encodeURIComponent(pageId), { credentials: 'same-origin' })
      .then(function (r) { return r.status === 200 ? r.json() : null; })
      .then(function (data) {
        if (!data) { render([]); return; }
        var positions = data.positions && typeof data.positions === 'object' ? data.positions : {};
        var customItems = Array.isArray(data.customItems) ? data.customItems : [];
        var directoryImages = Array.isArray(data.directoryImages) ? data.directoryImages : [];
        var trash = Array.isArray(data.trash) ? data.trash : [];

        var unassigned = [];
        Object.keys(positions).forEach(function (id) {
          if (getSection(positions[id]) !== 'unassigned') return;
          var inTrash = trash.some(function (t) { return (t.data && t.data.id === id) || t.id === id; });
          if (inTrash) return;
          var custom = customItems.find(function (c) { return c.id === id; });
          if (custom) {
            unassigned.push({ id: id, type: custom.type, title: custom.title || custom.alt || id, src: custom.src, alt: custom.alt });
            return;
          }
          var dir = directoryImages.find(function (d) { return d.id === id; });
          if (dir) {
            unassigned.push({ id: id, type: 'image', title: id.replace(/^dir-/, ''), src: dir.src, alt: '' });
          }
        });
        render(unassigned, { positions: positions, customItems: customItems, trash: trash });
        setupFolderDropTargetsForUnassigned();
      })
      .catch(function () { render([]); });
  }

  function render(items, state) {
    grid.innerHTML = '';
    if (emptyEl) emptyEl.hidden = items.length > 0;

    items.forEach(function (item) {
      var card = document.createElement('div');
      card.className = 'hub-unassigned-card';
      card.dataset.id = item.id;
      card.draggable = true;
      card.setAttribute('aria-label', 'Drag to a folder or use Move to');

      card.ondragstart = function (e) {
        e.dataTransfer.setData('text/plain', item.id);
        e.dataTransfer.effectAllowed = 'move';
        card.classList.add('hub-unassigned-card-dragging');
      };
      card.ondragend = function () {
        card.classList.remove('hub-unassigned-card-dragging');
        document.querySelectorAll('.concept-hub-card').forEach(function (c) { c.classList.remove('hub-drop-over'); });
      };

      if (item.type === 'note') {
        card.innerHTML = '<div class="hub-unassigned-card-label">' + escapeHtml(item.title || 'Note') + '</div>';
      } else if (item.src) {
        card.innerHTML = '<img src="' + escapeHtml(item.src) + '" alt="" class="hub-unassigned-card-img" draggable="false">';
      } else {
        card.innerHTML = '<div class="hub-unassigned-card-label">' + escapeHtml(item.id) + '</div>';
      }

      var moveWrap = document.createElement('div');
      moveWrap.className = 'hub-unassigned-move';
      moveWrap.innerHTML = '<span class="hub-unassigned-move-label">Move to:</span>';
      MOVE_TO_IDS.forEach(function (sid) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'hub-unassigned-move-btn';
        btn.textContent = SECTION_LABELS[sid];
        btn.onclick = function () { moveTo(item.id, sid, state); };
        moveWrap.appendChild(btn);
      });
      card.appendChild(moveWrap);
      grid.appendChild(card);
    });
  }

  function setupFolderDropTargetsForUnassigned() {
    var folders = document.querySelectorAll('.concept-hub-card[data-section]');
    folders.forEach(function (card) {
      card.ondragover = function (e) {
        if (e.dataTransfer.types.indexOf('application/x-declan-folder') !== -1) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        card.classList.add('hub-drop-over');
      };
      card.ondragleave = function () {
        card.classList.remove('hub-drop-over');
      };
      card.ondrop = function (e) {
        e.preventDefault();
        card.classList.remove('hub-drop-over');
        var folderId = e.dataTransfer.getData('application/x-declan-folder');
        if (folderId && hubGrid) {
          e.stopPropagation();
          var sourceCard = hubGrid.querySelector('.concept-hub-card[data-section="' + folderId + '"]');
          var sourceLi = sourceCard && sourceCard.closest('li');
          var targetLi = card.closest('li');
          if (sourceLi && targetLi && sourceLi !== targetLi) {
            targetLi.parentNode.insertBefore(sourceLi, targetLi);
            saveFolderOrder();
          }
          return;
        }
        var id = e.dataTransfer.getData('text/plain');
        var section = card.dataset.section;
        if (!id || !section) return;
        e.stopPropagation();
        fetch('api/concept-data.php?page=' + encodeURIComponent(pageId), { credentials: 'same-origin' })
          .then(function (r) { return r.status === 200 ? r.json() : null; })
          .then(function (data) {
            if (!data) return;
            var positions = data.positions && typeof data.positions === 'object' ? data.positions : {};
            var pos = positions[id];
            if (!pos) positions[id] = { x: 400, y: 300, section: section };
            else pos.section = section;
            return fetch('api/concept-data.php', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              credentials: 'same-origin',
              body: JSON.stringify({ page: pageId, positions: positions, customItems: data.customItems || [], trash: data.trash || [] })
            });
          })
          .then(function (r) { if (r && r.ok) load(); })
          .catch(function () {});
      };
    });
  }

  function escapeHtml(s) {
    var d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
  }

  function moveTo(id, section, state) {
    if (!state || !state.positions) return;
    var pos = state.positions[id];
    if (!pos) state.positions[id] = { x: 400, y: 300, section: section };
    else pos.section = section;

    fetch('api/concept-data.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({
        page: pageId,
        positions: state.positions,
        customItems: state.customItems,
        trash: state.trash
      })
    })
      .then(function (r) { if (r.ok) load(); })
      .catch(function () {});
  }

  applySavedFolderOrder();
  setupFolderDragToReorder();
  load();
})();

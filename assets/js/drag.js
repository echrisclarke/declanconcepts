/**
 * Draggable desk — move items with your hands.
 * Persists to API (shared for all users) when on a concept page; falls back to localStorage otherwise.
 */

(function () {
  const STORAGE_KEY_PREFIX = "declanconcepts-positions-";
  const API_BASE = "api";

  function getPageId(container) {
    if (container && container.dataset.page) return container.dataset.page;
    const path = window.location.pathname;
    const page = path.split("/").filter(Boolean).pop() || "index";
    return page.replace(/\.html$/, "") || "index";
  }

  function getStorageKey() {
    return STORAGE_KEY_PREFIX + getPageId(document.querySelector(".concept-canvas"));
  }

  function loadPositionsLocal() {
    try {
      const raw = localStorage.getItem(getStorageKey());
      return raw ? JSON.parse(raw) : null;
    } catch (_) {
      return null;
    }
  }

  function savePositionsLocal(positions) {
    try {
      localStorage.setItem(getStorageKey(), JSON.stringify(positions));
    } catch (_) {}
  }

  function clearStoredPositionsLocal() {
    try {
      localStorage.removeItem(getStorageKey());
    } catch (_) {}
  }

  function loadConceptDataFromApi(pageId, callback) {
    fetch(API_BASE + "/concept-data.php?page=" + encodeURIComponent(pageId), { credentials: "same-origin" })
      .then(function (r) {
        if (r.status === 401) return callback(null);
        return r.json().then(function (d) { return callback(d); });
      })
      .catch(function () { callback(null); });
  }

  function saveConceptDataToApi(pageId, data, callback) {
    fetch(API_BASE + "/concept-data.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "same-origin",
      body: JSON.stringify({ page: pageId, positions: data.positions || {}, customItems: data.customItems || [] }),
    })
      .then(function (r) { callback(r.ok); })
      .catch(function () { callback(false); });
  }

  function getDefaultLayout(container, items) {
    const script = document.getElementById("default-layout");
    if (script && script.textContent) {
      try {
        const parsed = JSON.parse(script.textContent.trim());
        if (parsed && typeof parsed === "object") return parsed;
      } catch (_) {}
    }
    const padding = 24;
    const gap = 20;
    const cols = 3;
    const positions = {};
    items.forEach((el, i) => {
      const w = el.offsetWidth;
      const h = el.offsetHeight;
      const col = i % cols;
      const row = Math.floor(i / cols);
      positions[el.dataset.id] = { x: padding + col * (w + gap), y: padding + row * (h + gap) };
    });
    return positions;
  }

  function applyPositions(items, positions) {
    items.forEach(function (el) {
      const p = positions[el.dataset.id];
      if (p) {
        el.style.left = p.x + "px";
        el.style.top = p.y + "px";
      }
    });
  }

  function clearPositions(items) {
    items.forEach(function (el) {
      el.style.left = "";
      el.style.top = "";
    });
  }

  function capturePositions(items) {
    const positions = {};
    items.forEach(function (el) {
      const x = parseFloat(el.style.left) || 0;
      const y = parseFloat(el.style.top) || 0;
      positions[el.dataset.id] = { x, y };
    });
    return positions;
  }

  function capturePositionsFromLayout(container, items) {
    const rect = container.getBoundingClientRect();
    const scrollLeft = container.scrollLeft || 0;
    const scrollTop = container.scrollTop || 0;
    const positions = {};
    items.forEach(function (el) {
      const r = el.getBoundingClientRect();
      positions[el.dataset.id] = { x: r.left - rect.left + scrollLeft, y: r.top - rect.top + scrollTop };
    });
    return positions;
  }

  function buildCustomItemsFromDom(container) {
    const items = container.querySelectorAll(".drag-item[data-custom]");
    var out = [];
    items.forEach(function (el) {
      var id = el.dataset.id;
      if (el.classList.contains("note")) {
        var strong = el.querySelector("strong");
        var title = strong ? strong.textContent.trim() : "";
        var body = el.innerText.replace(title, "").trim();
        out.push({ id: id, type: "note", title: title, body: body });
      } else {
        var img = el.querySelector("img");
        out.push({ id: id, type: "image", src: img ? img.src : "", alt: img ? img.alt || "" : "" });
      }
    });
    return out;
  }

  function injectCustomItem(container, item) {
    var wrap = document.createElement("div");
    wrap.className = "drag-item " + (item.type === "note" ? "note size-note sticky-tilt-left" : "size-m");
    wrap.dataset.id = item.id;
    wrap.dataset.custom = "1";
    if (item.type === "image") {
      wrap.innerHTML = "<img src=\"" + (item.src || "").replace(/"/g, "&quot;") + "\" alt=\"" + (item.alt || "").replace(/"/g, "&quot;") + "\">";
    } else {
      wrap.innerHTML = "<strong>" + (item.title || "").replace(/</g, "&lt;") + "</strong><br>" + (item.body || "").replace(/</g, "&lt;").replace(/\n/g, "<br>");
    }
    container.appendChild(wrap);
    return wrap;
  }

  function switchToDraggableMode(container, items, saveCb) {
    if (container.classList.contains("layout-draggable")) return;
    container.classList.add("layout-draggable");
    var positions = capturePositionsFromLayout(container, items);
    applyPositions(items, positions);
    if (saveCb) saveCb(positions); else savePositionsLocal(positions);
  }

  function switchToGridMode(container, items) {
    container.classList.remove("layout-draggable");
    clearPositions(items);
  }

  function initDrag(container, pageId, useApi) {
    var items = container.querySelectorAll(".drag-item");
    items.forEach(function (el, i) {
      if (!el.dataset.id) el.dataset.id = "item-" + i;
    });

    var savePositions = function (positions) {
      if (useApi) {
        var customItems = buildCustomItemsFromDom(container);
        saveConceptDataToApi(pageId, { positions: positions, customItems: customItems }, function () {});
      } else {
        savePositionsLocal(positions);
      }
    };

    if (useApi) {
      loadConceptDataFromApi(pageId, function (data) {
        if (data && (Object.keys(data.positions || {}).length > 0 || (data.customItems || []).length > 0)) {
          (data.customItems || []).forEach(function (item) {
            injectCustomItem(container, item);
          });
          items = container.querySelectorAll(".drag-item");
          items.forEach(function (el, i) { if (!el.dataset.id) el.dataset.id = "item-" + i; });
          if (Object.keys(data.positions || {}).length > 0) {
            container.classList.add("layout-draggable");
            applyPositions(items, data.positions);
          }
        } else {
          var local = loadPositionsLocal();
          if (local && Object.keys(local).length > 0) {
            container.classList.add("layout-draggable");
            applyPositions(items, local);
          }
        }
      });
    } else {
      var saved = loadPositionsLocal();
      if (saved && Object.keys(saved).length > 0) {
        container.classList.add("layout-draggable");
        applyPositions(items, saved);
      }
    }

    var active = null, startX = 0, startY = 0, startLeft = 0, startTop = 0, totalDragDistance = 0;

    function getEventPoint(e) {
      if (e.touches && e.touches.length) return { x: e.touches[0].clientX, y: e.touches[0].clientY };
      return { x: e.clientX, y: e.clientY };
    }

    function onStart(e) {
      var target = e.target.closest(".drag-item");
      if (!target) return;
      e.preventDefault();
      if (!container.classList.contains("layout-draggable")) {
        switchToDraggableMode(container, container.querySelectorAll(".drag-item"), savePositions);
      }
      active = target;
      totalDragDistance = 0;
      active.classList.add("dragging");
      var pt = getEventPoint(e);
      startX = pt.x;
      startY = pt.y;
      startLeft = parseFloat(active.style.left) || 0;
      startTop = parseFloat(active.style.top) || 0;
      active.style.zIndex = "100";
      document.addEventListener("mousemove", onMove);
      document.addEventListener("mouseup", onEnd);
      document.addEventListener("touchmove", onMove, { passive: false });
      document.addEventListener("touchend", onEnd);
    }

    function onMove(e) {
      if (!active) return;
      e.preventDefault();
      var pt = getEventPoint(e);
      active.style.left = (startLeft + pt.x - startX) + "px";
      active.style.top = (startTop + pt.y - startY) + "px";
      totalDragDistance += Math.abs(pt.x - startX) + Math.abs(pt.y - startY);
    }

    var justDraggedEnough = false;
    function onEnd() {
      if (!active) return;
      justDraggedEnough = totalDragDistance > 5;
      active.classList.remove("dragging");
      active.style.zIndex = "";
      var positions = capturePositions(container.querySelectorAll(".drag-item"));
      savePositions(positions);
      active = null;
      document.removeEventListener("mousemove", onMove);
      document.removeEventListener("mouseup", onEnd);
      document.removeEventListener("touchmove", onMove);
      document.removeEventListener("touchend", onEnd);
    }

    container.addEventListener("mousedown", onStart, { passive: false });
    container.addEventListener("touchstart", onStart, { passive: false });

    container.addEventListener("click", function (e) {
      if (justDraggedEnough) { justDraggedEnough = false; return; }
      var item = e.target.closest(".drag-item");
      if (!item || item.classList.contains("note")) return;
      var img = item.querySelector("img");
      if (!img || !img.src) return;
      e.preventDefault();
      e.stopPropagation();
      if (typeof initLightbox === "function") initLightbox(container, img);
    }, true);
  }

  function initReset(container, pageId, useApi) {
    var btn = document.querySelector(".reset-layout");
    if (!btn) return;
    btn.addEventListener("click", function () {
      var customItems = buildCustomItemsFromDom(container);
      if (useApi) {
        saveConceptDataToApi(pageId, { positions: {}, customItems: customItems }, function () {});
      }
      clearStoredPositionsLocal();
      switchToGridMode(container, container.querySelectorAll(".drag-item"));
    });
  }

  var lightboxIndex = 0, lightboxList = [], lightboxEl = null, lightboxImg = null, lightboxKeyHandler = null;

  function initLightbox(container, clickedImg) {
    var imageItems = container.querySelectorAll(".drag-item:not(.note) img");
    lightboxList = Array.prototype.map.call(imageItems, function (img) { return { src: img.src, alt: img.alt || "" }; });
    if (!lightboxList.length) return;
    var idx = Array.prototype.indexOf.call(imageItems, clickedImg);
    if (idx < 0) idx = 0;
    lightboxIndex = idx;
    lightboxEl = document.getElementById("lightbox");
    if (!lightboxEl) return;
    lightboxImg = lightboxEl.querySelector(".lightbox-content img");
    if (!lightboxImg) return;
    function show() { lightboxImg.src = lightboxList[lightboxIndex].src; lightboxImg.alt = lightboxList[lightboxIndex].alt; }
    function open() {
      show();
      lightboxEl.classList.add("is-open");
      lightboxEl.setAttribute("aria-hidden", "false");
      document.body.style.overflow = "hidden";
      lightboxKeyHandler = function (e) {
        if (e.key === "Escape") close();
        else if (e.key === "ArrowLeft") prev();
        else if (e.key === "ArrowRight") next();
      };
      document.addEventListener("keydown", lightboxKeyHandler);
    }
    function close() {
      lightboxEl.classList.remove("is-open");
      lightboxEl.setAttribute("aria-hidden", "true");
      document.body.style.overflow = "";
      if (lightboxKeyHandler) document.removeEventListener("keydown", lightboxKeyHandler);
    }
    function prev() { lightboxIndex = (lightboxIndex - 1 + lightboxList.length) % lightboxList.length; show(); }
    function next() { lightboxIndex = (lightboxIndex + 1) % lightboxList.length; show(); }
    lightboxEl.querySelector(".lightbox-close").onclick = close;
    lightboxEl.querySelector(".lightbox-prev").onclick = prev;
    lightboxEl.querySelector(".lightbox-next").onclick = next;
    lightboxEl.onclick = function (e) { if (e.target === lightboxEl) close(); };
    lightboxEl.querySelector(".lightbox-content").onclick = function (e) { e.stopPropagation(); };
    open();
  }

  function nextCustomId(container) {
    var max = 0;
    container.querySelectorAll(".drag-item[data-custom]").forEach(function (el) {
      var m = (el.dataset.id || "").match(/^custom-(?:img|note)-(\d+)$/);
      if (m) max = Math.max(max, parseInt(m[1], 10));
    });
    return max + 1;
  }

  function initAddImage(container, pageId, useApi) {
    var btn = document.querySelector(".add-image-btn");
    var modal = document.getElementById("add-image-modal");
    var form = document.getElementById("add-image-form");
    if (!btn || !modal || !form) return;
    btn.addEventListener("click", function () {
      modal.hidden = false;
      modal.classList.add("is-open");
      form.reset();
      document.getElementById("image-url").focus();
    });
    modal.querySelectorAll(".cancel-modal").forEach(function (b) {
      b.addEventListener("click", function () { modal.hidden = true; modal.classList.remove("is-open"); });
    });
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var url = (document.getElementById("image-url").value || "").trim();
      var alt = (document.getElementById("image-alt").value || "").trim();
      if (!url) return;
      var id = "custom-img-" + nextCustomId(container);
      var item = { id: id, type: "image", src: url, alt: alt };
      injectCustomItem(container, item);
      if (!container.classList.contains("layout-draggable")) {
        container.classList.add("layout-draggable");
        var positions = capturePositionsFromLayout(container, container.querySelectorAll(".drag-item"));
        applyPositions(container.querySelectorAll(".drag-item"), positions);
      }
      var positions = capturePositions(container.querySelectorAll(".drag-item"));
      var customItems = buildCustomItemsFromDom(container);
      if (useApi) saveConceptDataToApi(pageId, { positions: positions, customItems: customItems }, function () {});
      modal.hidden = true;
      modal.classList.remove("is-open");
    });
  }

  function initAddNote(container, pageId, useApi) {
    var btn = document.querySelector(".add-note-btn");
    var modal = document.getElementById("add-note-modal");
    var form = document.getElementById("add-note-form");
    if (!btn || !modal || !form) return;
    btn.addEventListener("click", function () {
      modal.hidden = false;
      modal.classList.add("is-open");
      form.reset();
      document.getElementById("note-title").focus();
    });
    modal.querySelectorAll(".cancel-modal").forEach(function (b) {
      b.addEventListener("click", function () { modal.hidden = true; modal.classList.remove("is-open"); });
    });
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var title = (document.getElementById("note-title").value || "").trim();
      var body = (document.getElementById("note-body").value || "").trim();
      if (!title) return;
      var id = "custom-note-" + nextCustomId(container);
      var item = { id: id, type: "note", title: title, body: body };
      injectCustomItem(container, item);
      if (!container.classList.contains("layout-draggable")) {
        container.classList.add("layout-draggable");
        var positions = capturePositionsFromLayout(container, container.querySelectorAll(".drag-item"));
        applyPositions(container.querySelectorAll(".drag-item"), positions);
      }
      var positions = capturePositions(container.querySelectorAll(".drag-item"));
      var customItems = buildCustomItemsFromDom(container);
      if (useApi) saveConceptDataToApi(pageId, { positions: positions, customItems: customItems }, function () {});
      modal.hidden = true;
      modal.classList.remove("is-open");
    });
  }

  function init() {
    var canvas = document.querySelector(".concept-canvas");
    if (!canvas) return;
    var pageId = getPageId(canvas);
    var useApi = !!canvas.dataset.page;
    initDrag(canvas, pageId, useApi);
    initReset(canvas, pageId, useApi);
    initAddImage(canvas, pageId, useApi);
    initAddNote(canvas, pageId, useApi);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();

# Declan Concepts — Full Implementation Plan

This document captures all required fixes and features so the concept pages behave like a **nice, full-viewport artboard** with drag, touch (pinch/zoom/pan), add/delete/restore, undo/redo, and upload — with **one stable layout** that does not change when switching mobile/desktop.

---

## 1. Layout & visual: no piles, no borders, full viewport

### Current problems
- **Grid mode vs draggable mode**: When there’s no saved layout, the canvas uses CSS Grid, so images stack at the top and notes at the bottom (DOM order). That’s the “pile” effect.
- **Adding an item** switches to draggable mode and captures “current” positions; in grid mode that capture is wrong and everything stacks.
- Canvas has **max-width: 900px**, **border-radius**, **box-shadow**, **padding** — so it looks like a box, not a full-page artboard.

### Required behavior
- **No grid mode.** The artboard is always an **absolute-positioned layer**. Every item has `(x, y)` from day one.
- **First load (no saved data):** Apply the **curated default layout** from `#default-layout` JSON (already in the HTML) and apply it immediately. So the page always looks like a designed layout, not a pile.
- **Full viewport:** Artboard fills the entire viewport. No visible border, no inner box, no max-width. Optional: minimal header (back, title, tools) as overlay or thin bar.
- **Plain “website” look:** Same content and layout quality as a normal page; the only extra is that items can be dragged and features (add note, add image, etc.) are available.

### Implementation
- Remove all CSS that uses **grid** for `.concept-canvas`. Canvas is always `position: relative` (or a wrapper is), children are always `position: absolute` with `left`/`top`.
- On init: if API returns no data (or empty positions), use **default-layout** JSON and apply it; then add class so canvas is “positioned” from the start. Never render in “flow” mode.
- CSS: `.concept-canvas` full width/height (100vw/100vh minus header if any), no border, no box-shadow, no max-width. Background can be a single flat colour.

---

## 2. One coordinate system: positions do not change on mobile/desktop

### Current problem
- Positions are stored in **pixels**. On a narrow viewport the same pixel positions can overlap or go off-screen. If we ever used responsive breakpoints for the canvas, layout would “change” when resizing.

### Required behavior
- **Same data everywhere:** Positions are stored in a **fixed artboard coordinate system** (e.g. artboard width = 1200, height = 800 logical pixels). Mobile and desktop show the **same layout**; only the way we **scale and pan** the artboard changes.
- **Items move only when:** the user drags them, or the user clicks Reset. No automatic re-layout on resize or viewport change.

### Implementation
- **Artboard:** One inner div (e.g. `.artboard`) with fixed size (e.g. `width: 1200px; height: 800px`). All items are absolutely positioned inside it in those coordinates.
- **Viewport fit:** A wrapper (e.g. `.artboard-viewport`) fills the screen and uses **transform: scale(…)** so the 1200×800 artboard fits (e.g. `scale = min(viewportWidth/1200, viewportHeight/800)`). Optionally **pan** when zoomed (two-finger or drag on background).
- **Storage:** Save positions in artboard coordinates (0–1200, 0–800). No “responsive” repositioning — one JSON for all devices.
- **Default layout:** The existing default-layout in the HTML uses pixel positions; we either define that in artboard space (e.g. scale existing numbers into 1200×800) or keep a single artboard size and author the default layout once in that space.

---

## 3. Reset: restore default layout, keep user-added stuff

### Current problem
- Reset clears positions and switches back to **grid mode**, so everything piles again. User-added items are kept in data but the layout is broken.

### Required behavior
- **Reset** = “Restore default positions for this page.”  
  - All **built-in** items get their positions from the **default layout** (e.g. from `#default-layout` or from server).  
  - **User-added** items (custom images/notes) are **not** removed; they keep their current positions, or we assign them a single “default” position (e.g. bottom-right area) so they don’t disappear.
- Reset does **not** delete custom items.

### Implementation
- Reset handler:  
  - Load default layout (from JSON or API).  
  - For each built-in item id, set position to default.  
  - For each custom item id, keep existing position (or set a fallback, e.g. 800, 600).  
  - Apply all positions, then **save** to API (positions + customItems).  
- No more “switch to grid mode” or clearing positions to empty.

---

## 4. Touch: finger drag, pinch-zoom, two-finger pan

### Current state
- Single-touch drag is implemented (touchstart/touchmove/touchend). No pinch or two-finger pan.

### Required behavior
- **One finger on an item:** drag to move that item (already there; ensure it doesn’t conflict with pan).
- **Two fingers:**  
  - **Pinch** = zoom the artboard in/out.  
  - **Two-finger drag** = pan the artboard.
- **Mouse:** drag item to move; optional: mouse wheel to zoom, or drag on background to pan when zoomed.

### Implementation
- **Layers:**  
  - **Artboard viewport** (fills screen): handles two-touch (pinch + pan) and optional wheel/pan with mouse.  
  - **Items on artboard:** handle one-touch (or mouse) drag to move item.
- **Touch logic:**  
  - If `touches.length === 2`: do not start item drag; update viewport scale and pan (e.g. from pinch center and distance, and from two-finger center movement).  
  - If `touches.length === 1`: and the touch is on an item, start item drag (existing logic).  
- Use **transform: scale(…) translate(…)** on the artboard container so the same artboard coordinates stay stable; only the view changes.
- Prevent default on touchmove when handling pinch/pan/drag to avoid page scroll/zoom.

---

## 5. Persistence for all logged-in users

### Current state
- Concept data (positions + customItems) is saved via API and stored per page in DB. All users who share the same login see the same data.

### Required behavior
- Everything (positions, custom items, later: deleted/trash if we persist it) is **persistent** and **shared** for everyone who logs in with the password. No per-browser storage for the main artboard state.

### Implementation
- Keep using **api/concept-data.php** (GET/POST) for the single source of truth.  
- On load: always fetch from API; if no data, apply default layout and optionally save it once so the next user sees the same.  
- Ensure **uploaded image URLs** and **custom items** are stored in the same concept data so they persist for all users.

---

## 6. Upload images to the artboard

### Current state
- Only “Add image by URL” exists.

### Required behavior
- User can **upload an image file** (e.g. from device or paste). It’s stored on the server and added to the artboard like “Add image by URL,” and persisted for all users.

### Implementation
- **Backend:** New endpoint, e.g. `api/upload.php`: accept `multipart/form-data` file upload; validate type/size; save under `uploads/` (or similar) with a unique name; return JSON `{ url: "…" }`. Use existing auth (require login).
- **Frontend:** In the “Add image” flow, support **tab or option**: “URL” vs “Upload.” Upload = file input, POST to upload.php, then add one image item with the returned URL and a sensible default position (e.g. center of viewport in artboard coords). Append to customItems and save.

---

## 7. Delete items and restore deleted

### Current state
- No delete or restore.

### Required behavior
- User can **delete** an item from the artboard (button or context menu on the item).  
- **Restore:** Deleted items go to a “trash” (or “recently deleted”) list; user can **restore** one (or all) so it reappears on the board (e.g. with previous or default position).

### Implementation
- **Data model:** Extend stored state to include a **trash** list (e.g. array of `{ id, type, ...itemData, deletedAt, previousPosition }`). When user deletes, remove from main items (and positions), append to trash, save.  
- **Restore:** Move item from trash back to customItems (and positions), remove from trash, save.  
- **UI:** Per-item delete control (e.g. small × on hover or long-press menu). A “Restore” or “Trash” panel (e.g. in header or sidebar) listing recently deleted items with “Restore” action. Optionally limit trash to last N items.

---

## 8. Undo / Redo

### Required behavior
- **Undo** reverses the last action (move, add, delete, etc.).  
- **Redo** re-applies the last undone action.  
- Buttons in header (or toolbar) for Undo and Redo.

### Implementation
- **In-memory history** (session only): Stack of actions. Each action: `{ type: 'move'|'add'|'delete'|'restore', itemId?, beforeState, afterState }` where state = `{ positions, customItems, trash }`.  
- On **move/add/delete/restore**, push current state as `afterState` and previous state as `beforeState`; then apply `afterState`.  
- **Undo:** Pop last action, apply `beforeState`, push action to redo stack.  
- **Redo:** Pop from redo stack, apply `afterState`, push back to undo stack.  
- **Save:** After each user action (and optionally after undo/redo), persist the current state to the API so other users and refreshes see it. Undo/redo then only affect local history; the “saved” state is the last applied state.  
- Optional: persist last N actions in DB so undo/redo survive refresh (more complex; can be Phase 2).

---

## 9. Fix “add item stacks everything” bug

### Root cause
- When there’s no saved layout, the canvas is in **grid mode**. Adding an item triggers “switch to draggable” and **capturePositionsFromLayout**: in grid layout, items are in flow, so the captured positions don’t match a nice layout and everything ends up in a pile when we apply absolute positioning.

### Fix (consistent with §1 and §2)
- **Eliminate grid mode.** On first load, always apply **default layout** (from JSON or API) so the canvas is in “positioned” mode from the start.  
- **When adding an item:** Compute a new position in **artboard coordinates** (e.g. center of visible viewport mapped to artboard, or “next” position so it doesn’t overlap). Append the new item with that position. **Apply only that item’s position** and merge with existing positions; **save** full state. No “capture from layout” when adding.

---

## 10. Implementation order (phases)

| Phase | Scope | Delivers |
|-------|--------|----------|
| **A** | Layout & no grid | Always use default/saved positions; no grid; full viewport; no border/box. Add item gets a proper position, no stacking. |
| **B** | Artboard coordinates | Fixed artboard size (e.g. 1200×800); scale to fit viewport; positions in artboard space; same layout on mobile/desktop. |
| **C** | Reset correctly | Reset = default positions for built-ins, keep custom items and their positions (or assign fallback); persist after reset. |
| **D** | Touch | Pinch-zoom and two-finger pan on artboard; one-finger drag on item; no layout change on resize. |
| **E** | Upload | api/upload.php + “Upload” in Add image flow; persist URL in customItems. |
| **F** | Delete & restore | Delete moves to trash; Restore from trash; trash in stored state. |
| **G** | Undo/Redo | Session history stack; Undo/Redo buttons; persist after each action. |

Phases A and B (and the add-item fix in §9) address the “layout sucks” and “everything stacks” issues. C–G add the remaining behaviour and polish.

---

## Summary checklist

- [ ] **Layout:** No grid; always absolute; default layout applied on first load; full viewport; no border/edge.  
- [ ] **Stable positions:** Artboard coordinate system; scale to viewport; positions unchanged on mobile/desktop.  
- [ ] **Items move only when:** User drags or user clicks Reset.  
- [ ] **Reset:** Restore default layout; do not delete user-added items.  
- [ ] **Touch:** One-finger drag item; two-finger pinch zoom and pan.  
- [ ] **Persistence:** All state (positions, custom items, trash) for all logged-in users.  
- [ ] **Upload:** Add images by file upload; stored and persisted.  
- [ ] **Delete:** Remove from board; move to trash.  
- [ ] **Restore:** Restore from trash.  
- [ ] **Undo/Redo:** Session-based; buttons in UI.  
- [ ] **Add item:** New items get a correct position; no stacking.

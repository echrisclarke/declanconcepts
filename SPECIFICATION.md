# Declan Concepts — Application Specification

This document describes what the Declan Concepts app is **intended** to do and how it is **intended** to work, based on the product discussions and the codebase. It is a narrative specification, not a bug report or implementation status.

---

## 1. Purpose and audience

**Declan Concepts** is a private, password-protected backend for a design team. It is not a public site. Its purpose is to:

- Organize design work by **concept** (e.g. Seersucker, Egg, Tapestry, Japanese Designs).
- For each concept, organize content into **sections**: Influences & References, Colors, Drafts, and Final designs.
- Let the team place images and notes on **artboards**, move them between sections, and keep everything in one place without deleting files from disk.

Only authenticated users should see any content. Unauthenticated users should only see the login page.

---

## 2. How the app is supposed to work (user journey)

### 2.1 Authentication

- Every page except the login page is protected. If a user is not logged in and tries to open the index or any concept page, the server redirects them to **login.php** with a return URL. After they enter the correct password (validated against a hash stored in the database), the app sets a session flag and sends them back to the return URL (e.g. the index or the concept they were trying to open).
- Logout clears the session; the user must log in again to see content.

### 2.2 Index (home)

- The **index** is the home page after login. It shows a grid of **concept cards**, one per concept.
- Concepts are **discovered from the filesystem**: the app looks at subdirectories of `assets/img/`. Each subdirectory (e.g. `seersucker`, `egg`, `tapestry`, `japanese-designs`) is one concept. The card shows the concept name (derived from the folder name, e.g. “Japanese Designs”) and a **cover image**.
- The cover image is **chosen dynamically** by section priority: **Final designs** first, then **Drafts**, then **Colors**, then **References**. If the concept has images in Final designs or Drafts, one of those is used as the cover; otherwise Colors, then References, then the first image in the concept’s directory, then nothing (and the card shows a letter placeholder). This way, as the team adds drafts and final work, the index reflects that.
- Clicking a card opens that concept’s **hub** (e.g. `seersucker.php`).

### 2.3 Concept hub (intended behavior)

The concept hub is the **main page for a concept**. In the intended design:

- The hub is **the same experience as the section artboards**: one artboard (canvas) with pan and zoom, drag-and-drop, and the same toolbar (Undo, Redo, Reset, Add image, Add note, Trash).
- On this hub artboard there are **four folder cards** (Influences & References, Colors, Drafts, Final designs). These are draggable items on the canvas. Clicking a folder opens that section’s page (e.g. `seersucker.php?section=references`).
- Any **content that is not yet in a section** (new uploads, new notes, or images from the concept directory that haven’t been assigned) also appears on this hub artboard. The user can drag items around and **drop them onto a folder** to assign them to that section. There is no separate “Unassigned” section or label—those items simply live on the hub board until they are moved into a folder.
- So: one artboard, same interaction model as section pages; the only difference is that this board shows folders plus “hub” content, and dropping onto a folder assigns the item to that section.

### 2.4 Section pages (References, Colors, Drafts, Final designs)

- Each section (References, Colors, Drafts, Final designs) has its **own URL** and its **own artboard view**, e.g. `seersucker.php?section=drafts`. Opening a folder from the hub is meant to feel like “opening a folder”: you go to a new page that shows only that section’s content.
- On a section page, the user sees:
  - A **fixed-size artboard** (1200×800 logical pixels) inside a viewport that scales and pans (mouse and touch). Only items that belong to **this section** are visible; others are hidden.
  - **Built-in content** defined in the PHP (images and notes with `data-id` and `data-section`) and a **default layout** in a `<script type="application/json" id="default-layout">` that gives initial x, y, and section for each item.
  - **Directory images**: any image files in `assets/img/{concept}/` (e.g. `seersucker`) are offered by the API. If they have a position and section in the saved state, they appear on the correct section board; if not yet assigned, they appear on the hub (in the intended design) or in the “unassigned” bucket for display there.
  - **Custom items**: images or notes added via “+ Image” or “+ Note” (URL, upload, or text). New items are assigned to no section by default (or “unassigned” in data terms) so they show on the hub until the user moves them into a folder.
- The user can **drag items** to reposition them; positions are persisted. They can **add images** (by URL or file upload) and **add notes**. Uploads can be saved into the concept’s directory (`assets/img/{concept}/`) when the user is on a concept page, so new files automatically become part of that concept’s pool. **Delete** (×) removes an item from the board and puts it in **Trash**; it does **not** delete the file from disk, so the item can be restored from Trash later.
- **Undo / Redo** and **Reset layout** work on the current concept’s state. Reset restores default positions (and preserves section assignments for custom items where intended).

### 2.5 Sections as logical buckets (not physical folders)

- Sections (References, Colors, Drafts, Final designs) are **logical only**. They are stored in the database as `section` on each item’s position (e.g. `positions["img1"].section = "drafts"`). There are no physical subdirectories per section under `assets/img/{concept}/`; that directory is flat. Moving an item “into” a folder only updates its section in the stored state.

---

## 3. Data model and persistence

### 3.1 Database

- The app uses either **SQLite** (default, `data/concepts.db`) or **MySQL** (if configured via env). Two tables matter for behavior:
  - **Settings** (e.g. `settings` / `declanconcepts_settings`): stores the password hash for login.
  - **Concept data** (e.g. `concept_data` / `declanconcepts_concept_data`): one row per concept, keyed by `page_id` (e.g. `seersucker`, `egg`). Columns: `positions`, `custom_items`, `trash`, `updated_at`. All are JSON.

### 3.2 Concept data (one row per concept)

- **positions**: Object keyed by item id. Each value is `{ x, y, section }`. So every item (built-in, directory image, or custom) that has been positioned has an entry; `section` says which section it belongs to (references, colors, drafts, final, or unassigned for “on the hub”).
- **custom_items**: Array of user-created items. Each has at least `id`, `type` (image or note), and for images `src` (URL or path) and optionally `alt`; for notes `title` and `body`. These are the items added via “+ Image” and “+ Note”.
- **trash**: Array of removed items (with enough data to restore them). Deleting an item from the board adds it here and removes it from `positions`; it does not delete files from `assets/img/`.

The **same** row is used for the hub and for all four section views of that concept. The client decides what to show based on `data-section` (current view) and each item’s `section` in `positions` or default layout.

### 3.3 Directory images

- Images in `assets/img/{concept}/` are **not** stored in the database as content; they are **scanned** by the server when concept data is requested. The API returns a list `directoryImages` with `id` (e.g. `dir-filename.jpg`) and `src` (URL). The client merges these with `positions`: if an item has a position and section, it appears on the right section (or hub); if not, it gets a default (e.g. unassigned) so it can appear on the hub until assigned.

---

## 4. API endpoints (intended behavior)

### 4.1 Auth and session

- **api/auth.php**: Session helpers; `declanconcepts_is_logged_in()`, `declanconcepts_require_login()`. Used by other APIs and by `require-login.php` (which redirects HTML pages to login).
- **api/login.php**: POST JSON `{ password }`. Verifies password against the hash in settings; on success sets `$_SESSION['declanconcepts_authenticated']` and returns `{ ok: true }`. The login page then redirects to the `return` URL.
- **api/logout.php**: Clears the session and redirects to login.
- **api/auth-check.php**: Can be used to check auth without redirect (e.g. for fetch).

### 4.2 Concept data (single source of truth per concept)

- **api/concept-data.php**
  - **GET** `?page=seersucker`: Returns JSON `{ positions, customItems, trash, directoryImages }`. `positions`, `customItems`, and `trash` come from the concept_data row for that page; if there is no row, they are empty arrays. `directoryImages` is built by scanning `assets/img/{page}/` for image files (e.g. jpg, png, gif, webp) and returning id and URL for each. Requires login.
  - **POST** JSON `{ page, positions, customItems, trash }`: Saves that object for the given page (upsert by `page_id`). Used by the artboard (and hub) to persist layout and content. Requires login.

### 4.3 Concepts list and index cover

- **api/concepts.php**
  - **GET**: Returns JSON `{ concepts: [ { id, name, thumbnail } ] }`. Scans `assets/img/` for subdirectories; each directory is a concept with `id` (folder name) and `name` (title-cased). For each concept, **thumbnail** is chosen by section priority (Final designs > Drafts > Colors > References) using that concept’s saved positions and custom items plus directory scan; if no image is found in those sections, it falls back to the first image in the concept directory, or null. Requires login. The index uses this to build the grid and show the right cover.

### 4.4 Upload

- **api/upload.php**
  - **POST** multipart with `image` file. Optionally `page` (concept id). If `page` is present, the file is saved under `assets/img/{page}/` and the response includes `directoryId` (e.g. `dir-filename.jpg`) so the client can add it to the board and positions. If `page` is omitted, the file is saved under `uploads/`. Requires login. Max size and type checks apply.

---

## 5. Page structure and code (intended roles)

### 5.1 Entry and protection

- **index.php**: Protected by `require-login.php`. Renders the main grid container and a script that fetches `api/concepts.php` and fills the grid with concept cards (image or letter placeholder). Links go to `{id}.php` (e.g. `seersucker.php`).
- **login.php**: The only public page. Renders a password form; on submit POSTs to `api/login.php` and redirects on success to the `return` query param or index.
- **includes/require-login.php**: Included at the top of protected pages. Uses `api/auth.php`; if the user is not logged in, redirects to `login.php?return=...` and exits. So no HTML content is sent for protected pages until the user is authenticated.

### 5.2 Concept pages (hub vs section)

- Each concept has one PHP file (e.g. **seersucker.php**, **egg.php**, **tapestry.php**, **japanese-designs.php**). The file:
  - Includes `require-login.php` and `includes/sections.php` (which defines section ids, labels, and the list of “folder” sections for the hub).
  - Reads `$_GET['section']`. If there is no section or the section is invalid, the page is in **hub mode**. Otherwise it is in **section mode** for that section (references, colors, drafts, final).

**Hub mode (intended):** The hub should render the **same chrome** as a section page (header with Back, title, Undo, Redo, Reset, + Image, + Note, Trash, Log out) and an **artboard viewport** containing the artboard. On the artboard are the four folder tiles (as board items) and any content that belongs on the hub (e.g. items with no section or “unassigned”). Everything is draggable; dropping an item onto a folder assigns it to that section. Same script as section pages (artboard.js) so behavior is identical.

**Section mode:** The page renders the header (Back to concept hub, section title, same toolbar), then the artboard viewport with `data-page` and `data-section`. The artboard div contains the **built-in** items for that concept (only those for this section are relevant; visibility is controlled by the client). A `<script type="application/json" id="default-layout">` provides default x, y, and section for each built-in and supports merging when the DB is empty. Then modals (add image, add note), trash panel, lightbox, and `artboard.js` are loaded.

### 5.3 Sections definition

- **includes/sections.php**: Defines `$DECLANCONCEPTS_SECTIONS` (id => [ emoji, label ]) for references, colors, drafts, final, and unassigned. Defines `$DECLANCONCEPTS_HUB_FOLDER_IDS`: the four section ids that appear as folder cards on the hub (references, colors, drafts, final). Sections are logical only (no physical directories).

---

## 6. Front-end scripts (intended behavior)

### 6.1 Artboard (section pages and hub)

- **assets/js/artboard.js** is the single artboard engine. It runs on any page that has `#viewport` and `#artboard` (section pages and, in the intended design, the hub).
  - It reads **PAGE_ID** from the viewport’s `data-page` and **CURRENT_SECTION** from `data-section`. For a section page this is e.g. `drafts`; for the hub it would be a special value (e.g. `hub`) so that the board shows folders and “hub” items only.
  - It **loads state** from `api/concept-data.php?page=PAGE_ID` (positions, customItems, trash, directoryImages). If positions and customItems are empty, it merges in the **default layout** from the page’s `#default-layout` script so the concept has a valid starting state.
  - It **applies positions** to every board item (built-in and injected), **injects** custom items and directory images that belong to the current view (current section or hub), and **hides** items that belong to other sections (`setVisibleSection`). So each URL shows only the right subset of items.
  - **Drag**: The user can drag any board item. On drag end, the new position is written to `state.positions[id]` and saved via POST to concept-data. Position objects should keep their `section` so that moving an item doesn’t change its section.
  - **Add image**: Modal for URL or file. On upload, if `page` is sent, the file goes to the concept directory and the new item gets a directory id; otherwise it’s a custom item with a URL. New items get `section: 'unassigned'` (or equivalent) so they appear on the hub until assigned.
  - **Add note**: Modal for title and body. New note is appended to customItems and given a position and section unassigned.
  - **Delete (×)**: Removes the item from the board, adds it to `state.trash` (with enough data to restore), removes it from `positions`, and saves. Does not delete files from disk.
  - **Trash panel**: Lists trashed items; the user can restore one, which puts it back in positions (and customItems if applicable) and removes it from trash, then saves.
  - **Undo / Redo**: Push state (positions, customItems, trash) onto stacks on each change; restore a previous state on Undo/Redo and save.
  - **Reset layout**: Restore default positions from the page’s default layout; preserve section for custom items; save.
  - **Link tiles**: Items with class `link-tile` (e.g. reference links) open the link in a new tab on click instead of opening the image lightbox.
  - On the hub (when implemented), **drop onto a folder tile** should set the dragged item’s section to that folder’s section and save, then refresh visibility so the item disappears from the hub.

### 6.2 Hub-specific script (current / transitional)

- **assets/js/hub-unassigned.js** runs on the hub when the hub is rendered as a **grid of folder cards plus a separate “Unassigned” area** (the current layout). It fetches concept data, finds items whose section is unassigned, and renders them as small cards with “Move to” buttons and drag-and-drop onto folder cards to set section. Folder cards can be reordered (order stored in localStorage). In the **intended** design, the hub becomes an artboard and this script is no longer needed for the hub; the same artboard behavior (including “drop onto folder”) handles assignment.

---

## 7. File and directory layout (intended)

- **assets/img/{concept}/**: One directory per concept (e.g. `seersucker`, `egg`, `tapestry`, `japanese-designs`). Image files here are “directory images” for that concept. Adding or removing files here is reflected on the next load (and in the concepts list and cover logic). No subdirectories per section.
- **uploads/**: Default destination for uploads when no concept `page` is provided (fallback).
- **data/concepts.db**: Default SQLite database (or MySQL if configured). Created and initialized by `init-db.php` (tables and default password).

---

## 8. Development and maintenance

- **api/reset-concept-data.php**: GET, optional `?page=seersucker`. Deletes the concept_data row(s) so the app re-initializes from defaults and directory scan on next load. Requires login. Used during development to “clear state” and see default layouts and fresh directory content.
- **api/restore-seersucker.php**: One-time restore script that writes a known default layout (positions) for Seersucker and clears trash/custom items, so the Seersucker concept returns to a defined starting state. Requires login.

---

## 9. Summary

Declan Concepts is a **private concept board** for a design team. Users log in, see an index of concepts (with dynamic covers favoring Final designs and Drafts), and open a concept to see its **hub** (one artboard with four section folders and any unassigned content) and **section pages** (one artboard per section). All content is positioned and sectioned in the database; directory images are scanned from `assets/img/{concept}/`. Deleting only moves items to Trash; files are not removed. The hub is intended to behave like the section artboards (same canvas, same interactions, with folders and drop-to-assign). Sections are logical only; the app does not use an “Unassigned” section as a visible fifth section—only four folders and content that lives on the hub until it is moved into one of them.

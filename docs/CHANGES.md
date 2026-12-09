# Rubys Admin portal: change log

Every change made for the portal, where it is, and how to undo it.

## 2026-11-24

### Backups taken first
- `C:\Rubys\backups\WhisperingWillows-src-20261124.tar.gz`: WW source before any edit (no git there).
- `C:\Rubys\backups\TeakTownAdmin-src-20261124.tar.gz`: TT source, including `.git`.
  These contain each project's **local** `server/api/config.php`; `backups/` is git-ignored and must never be uploaded.

### Whispering Willows admin (`C:\WhisperingWillows`)

| File | Change |
| --- | --- |
| `src/lib/embed.ts` | **New.** Detects that the admin is framed by the portal (`?embed=rubys` + parent origin exactly `https://ruby.dranzo.com`; the local portal at `localhost:5190` only when the admin itself runs on localhost). |
| `src/components/EmbedBridge.tsx` | **New.** In embed mode only: tells the portal the current page and the signed-in user's name, email and role (never the token); signs out when the portal asks. Exact-origin checks both ways. |
| `src/main.tsx` | Renders `<EmbedBridge />` inside `AuthProvider`. |
| `src/components/Topbar.tsx` | In embed mode only, the mobile top bar shows "Menu" instead of repeating the logo and name. |
| `public/.htaccess` (→ `admin/.htaccess`) | Adds `Content-Security-Policy: frame-ancestors 'self' https://ruby.dranzo.com` and unsets `X-Frame-Options`. Before this, any site could frame the WW admin. |

Undo: restore those files from the backup tarball (or delete the two new files and revert the three edits).

### Teak Town admin (`C:\TeakTownAdmin`, uncommitted on `master`)

Same five changes as Whispering Willows. In `public/.htaccess` the existing CSP's
`frame-ancestors 'self'` became `frame-ancestors 'self' https://ruby.dranzo.com`, and
`Header always unset X-Frame-Options` was added (the root `.htaccess` still sends
`SAMEORIGIN` for the website).

Undo: `git -C C:/TeakTownAdmin checkout -- public/.htaccess src/main.tsx src/components/Topbar.tsx`
and delete `src/lib/embed.ts` and `src/components/EmbedBridge.tsx`.

Not changed in either admin: the API (`server/api/*`), `config.php`, the database, roles, uploads, the website.

### Portal (`C:\Rubys`, new)
Vite + React + Tailwind shell. See `docs/PLAN.md` and `README.md`.

### Cloudflare (dranzo.com zone)
- **Added** `A ruby → 167.86.105.17`, Proxied, TTL Auto. No other record touched.
  Undo: delete that one record.
- Zone SSL/TLS mode is **Flexible** (unchanged). Noted: with Flexible, Cloudflare reaches the
  origin over plain HTTP for every dranzo.com site, including Whispering Willows.

- **Added** Configuration Rule "ruby portal full strict ssl": `http.host eq "ruby.dranzo.com"` →
  SSL Strict (Full strict). Only this hostname; the zone stays Flexible for every other site.
  Undo: delete that rule (Rules → Configuration Rules).

### WHM / cPanel
- **Created** account `rubydranzo` (ruby.dranzo.com, package default). AutoSSL issued a
  Let's Encrypt certificate (valid to 2027-02-22, auto-renews).

### Production deployment (2026-11-24)
Portal → Whispering Willows admin → Teak Town admin, each admin backed up first to
`~/rubys-backups-20261124/` in its own account. Steps and rollback: `docs/DEPLOY.md`.
Live checks after deploy: portal 200 with its CSP; both admins 200 with
`frame-ancestors 'self' https://ruby.dranzo.com`; both APIs unchanged (401 without a session);
Teak Town website pages unchanged. In Chrome, the live portal loaded both admins and switching worked.

### One sign-in page (2026-11-24, later the same day)

Requested: a single portal login (Admin ID + password); panels can only be switched after it.

- **Portal**: new `LoginScreen` is the only thing shown until signed in (no top bar, no switcher,
  panels hidden and inert). Both admins are framed from the start; on sign-in the portal sends the
  Admin ID and password to each admin's own frame, and each admin signs in through its own
  `/api/login`. Tokens stay in each admin's own storage; the portal keeps neither the password nor
  any token. An admin that refuses the details (account not there, different password, inactive)
  shows its own "Sign in to …" card inside the portal. "Sign out of all" returns to the login page.
- **Both admins**: `EmbedBridge.tsx` also handles a `login` message (exact portal origin and
  parent frame only) by calling the admin's normal `login()`, and answers `login-result`.
- **Portal**: fixed the "not responding" timer, which restarted on every render and so never fired.
- **Cloudflare Access**: dropped from the plan. It would add a second login page in front.
- **Deployed** in this order: WW admin, TT admin (backups in `~/rubys-backups-20261124-2/`), then
  the portal (backup in `/home/rubydranzo/portal-backups/public_html-20261124-1216/`).
- Live check: `ruby.dranzo.com` shows only the login page (also for deep links); a non-existent
  account is refused by both live admins with "Incorrect email or password.", no switcher shown.

Note: one sign-in opens an admin only where the same Admin ID (email) and password exist in that
admin's Users page. Otherwise that admin asks for its own sign-in inside the portal.

### Single portal login (2026-11-24)
Using `deploy/set-admin-password.php` from WHM Terminal (the user typed each password):
- Whispering Willows: new password for `admin@whisperingwillows.com` (Administrator).
- TeakTown: new password for `admin@theteaktown.com`, and a new Administrator account
  `admin@whisperingwillows.com` with the same password as in Whispering Willows.
- Their old sign-in sessions were signed out. Users-table backups (made before each change):
  `/root/rubys-backups-20261124/users-*.json`. The script was deleted from both accounts afterwards.
- Then, at the user's request, the portal Admin ID became **`admin@ruby.com`** (same password):
  Whispering Willows got a new Administrator `admin@ruby.com` with the password hash copied from
  `admin@whisperingwillows.com` (which stays as it was); in TeakTown the portal account
  `admin@whisperingwillows.com` was renamed to `admin@ruby.com`. Backups first:
  `/root/rubys-backups-20261124/<db>-users-before-ruby.sql` (mysqldump of `users`).

## 2026-11-30: Add room (both admins)

The Rooms page in both admins has an **Add room** button (name, short code, colour, optional
description, min/max guests, base rate). Added rooms are stored in a new `added_rooms` table in each
admin's own database (created automatically on the first add) and appear everywhere rooms do
(calendar, room filters, new booking, reports). An added room can be removed (bin icon) only
while no booking, expense or user refers to it; built-in rooms can't be removed. Adding and
removing need the `edit_villas` right (Administrator by default).

- **TeakTown** (`C:\TeakTownAdmin`, uncommitted): built in this project's session —
  `src/lib/config.ts`, `src/types.ts`, `src/lib/api.ts`, `src/data/store.tsx`, `src/pages/Rooms.tsx`,
  `src/pages/Calendar.tsx`, `server/api/lib.php`, `server/api/index.php` (`POST /rooms`,
  `DELETE /rooms/{id}`, capacity edits allowed for added rooms), `server/api/install.php`.
  Local tests: 22 API checks and 16 browser checks passed.
- **Whispering Willows** (`C:\WhisperingWillows`): built by the separate Saiyad-WhisperingWillows
  session (same design); deployed from here after reviewing its server code.
- **Deployed** 2026-11-30 from WHM Terminal: `public_html/admin/` and `public_html/api/{index,lib}.php`
  in each account (`config.php` untouched). The live API files differed from the previous ones
  only by the add-room code. Backups first, per account, in `~/rubys-backups-20261130/`:
  `admin/`, `api/index.php`, `api/lib.php` and a full `mysqldump` (`<db>.sql.gz`).
  Undo: copy `admin/` and `api/*.php` back from that folder.
- Live check: both admins serve the new build; `/api/rooms` refuses requests without a sign-in (401);
  the portal can still frame both.

## 2026-11-30: Serenity added as a third panel

- **New admin `C:\SerenityAdmin`** (local git repo, nothing committed): a copy of the Teak Town admin,
  renamed to Serenity (PHP namespace `SerenityAdmin`, token key `serenity-admin.token`, invoice
  prefix `SR-`), with the website's five rooms (Garden Double Room, Timber Room, Timber Family Room,
  Bunk Room, Forest Dormitory; the dormitory's 1–10 capacity is a placeholder), Serenity's
  night-forest green and copper colours and leaf mark, and blank contact details (TT's were removed,
  not reused). It keeps the portal add-on and `frame-ancestors 'self' https://ruby.dranzo.com`.
  Local: `npm run local` (set `SR_PHP` to a PHP 8 with pdo_mysql) → http://127.0.0.1:8092 (MySQL 3319).
- **Hosting**: https://serenity.dranzo.com, cPanel account `serenitydranzo` (the account and the DNS
  record already existed; the Serenity website session put the public website at `/`). The admin
  package holds only `admin/` and `api/`, and its installer refuses anything else, so the website's
  files and `.htaccess` are never touched. Installed 2026-11-30 with `sr-deploy/deploy-whm.sh`:
  database `serenitydranzo_sr`, user `serenitydranzo_srapp` (password only in `api/config.php`),
  first admin `admin@ruby.com` (the user typed the password). Backup of `public_html` before:
  `/home/serenitydranzo/sr-backups/`. Installer files removed afterwards.
- **Portal**: third entry in `src/apps.ts` (`sr`, addresses `/sr/...`), `VITE_SR_ORIGIN` in both
  `.env` files, `scripts/build.mjs` checks every admin address and puts all three in `frame-src`,
  `tests/test_portal.py` covers Serenity (39 checks passed locally).
  Deployed 2026-11-30; previous version in `/home/rubydranzo/portal-backups/public_html-20261130-serenity/`.
- **Incident**: deploying the portal, `chown -R rubydranzo:rubydranzo public_html` changed the folder's
  group from `nobody`, and ruby.dranzo.com returned 403 for about a minute until it was set back
  (`chgrp nobody public_html`, mode 750). Never change the group of `public_html` itself.

## 2026-11-30: All three admins rebuilt in the Resoria style

At the user's request the three panels now have the UI, menu and features of the Resoria admin
(`C:\Resoria`, the zip `resoria-deploy-20261130-1514.zip`): Dashboard (room status board, charts),
Bookings (bills, room availability), Calendar, Expenses, **Cash Deposit** (kept from ours),
**Inventory**, Reports, **Financial Overview**, **Users and Role**, **Configuration** (rooms, room
pricing, B2B agents, OTA platforms, referrals, restaurant menu, Conference Hall, inventory master),
**Rating** (manual entry; the guest feedback link is hidden: `FEEDBACK_LINKS = false`).

- **How**: TeakTown was rebuilt on Resoria's code (helper agent, reviewed and tested here), keeping
  Cash Deposit, Add / rename / remove room (now with a room category), the portal embed add-on,
  per-role bootstrap filtering and the stricter booking-prefix rule. Serenity and Whispering
  Willows were then generated from it by a script (`scratchpad/make_property.py`): same shared code,
  each with its own name, colours, fonts, logo, token key, prefix, upload folder, rooms and
  categories. Property settings live in `src/lib/config.ts` (top block), `src/index.css` (@theme),
  `src/lib/api.ts` TOKEN_KEY, `server/api/lib.php` (PROPERTY SETTINGS block + namespace), `public/`.
- **Categories**: WW: Water Villa, Garden View, Mountain View, Suite. TT: Rooms. Serenity: Private
  Rooms, Dormitory. Any room can be moved between categories in Configuration → Rooms (new
  `PUT /rooms/{id}/category`; built-in rooms keep it in `room_categories`, added rooms in
  `added_rooms.category`). WW's two rooms added live before categories existed (Bunk Beds,
  Mountain View Tent 2) were set to Mountain View by SQL at the user's choice.
- **Database**: upgrades itself on the first API request (`ensure_schema`, schema version 7): new
  tables (inventory, ratings, charges, events, settings, counters, …) and columns; roles gain the
  new rights (Administrator: all 23). Nothing is deleted. Before the upgrade each DB had 0 bookings.
- **Tests (local)**: each admin 48/48 smoke checks (every page/tab, booking + expense + deposit
  create/delete, room add/rename/remove, Front Desk limits), room rename 20/20, category 10/10,
  portal 39/39 with all three.
- **Deployed** 2026-11-30 in two steps, each with backups first, per account:
  `~/rubys-backups-20261130-resoria/` (before the rebuild: old admin/, api/index.php, lib.php,
  full DB dump) and `~/rubys-backups-20261130-category/` (before the Category field).
  Undo the rebuild: copy back admin/ and api/*.php from the `-resoria` folder and restore the DB dump.
- Local source backups before the rebuild: `C:\Rubys\backups\*-src-20261130-before-resoria.tar.gz`.
- Whispering Willows' login page has a plain teal gradient (`public/login-bg.jpg`) because no
  property photo was available; replace it with a real photo when there is one.

## 2026-11-30: Inventory removed, Configuration renamed (all three admins)
- **Menu**: no Inventory item; "Configuration" is now **Room Configurations** (page title and
  "Room Configurations → …" hints too). The URL stays `/configuration`.
- **Room Configurations tabs**: Inventory master and Departments removed (Departments were only
  used by Inventory → Record usage).
- **Users and Role**: the two inventory rights are no longer offered.
- **Old links**: `/inventory/...` goes to the Dashboard. Older stock-purchase expenses still show
  their reference, without a link.
- **Nothing deleted**: inventory tables, data and API endpoints are left on the server, so it can
  be brought back.
- **Front-end only**: no PHP or database change. Made in C:\TeakTownAdmin and regenerated to
  Serenity and Whispering Willows (`make_property.py`).
- **Tests (local)**: each admin 47/47 smoke checks, including the new menu, the page title and
  the `/inventory` redirect.
- **Deploy**: bundles `C:\Rubys\release\*-noinventory-20261130.zip` (admin/ only), uploaded to
  `~/rubys-upload-noinv/` in each account. **Deployed** 2026-11-30 after backing up each account
  to `~/rubys-backups-20261130-noinventory/` (old admin/ + full DB dump). Live builds: TT
  `index-Bg3Ll9E6.js`, Serenity `index-Do5erv2u.js`, WW `index-B0GuyUO4.js`; no PHP error logs.
  Undo: copy admin/ back from that folder.

## 2026-11-30: Fix: room edits not showing in Serenity (all three admins hardened)
- **Symptom**: in Serenity, renaming or changing a room said "Saved" but the old values stayed on
  screen, even after reloading. The server *had* saved them (e.g. `room_names` r1 = "Stream
  Cottage Superior").
- **Cause**: the Serenity website's `public_html/.htaccess` has `ExpiresDefault "access plus 1 day"`,
  which also applied to the admin's API replies, so the browser kept showing a day-old
  `/api/bootstrap`. TeakTown and Whispering Willows don't have that rule.
- **Fix** (website's .htaccess left untouched): the API sends `Cache-Control: no-store, private`
  and `Expires: 0` on every reply (`server/api/lib.php` `cors()`), and the admin fetches with
  `cache: 'no-store'` (`src/lib/api.ts`). Applied to all three so it can't happen elsewhere.
- **Tests (local)**: new room-edit UI test on each admin (rename, category, base rate, capacity,
  notes, reload, restore): all pass; 47/47 smoke checks on each; Serenity category test passes.
- **Deploy**: bundles `C:\Rubys\release\*-nocache-20261130.zip` (admin/ + api/lib.php). Deployed to
  Serenity on 2026-12-01 with backup `~serenitydranzo/rubys-backups-20261201-nocache/` (verified: the
  renamed room shows; the test rename was undone). The TT and WW accounts no longer existed.

## 2026-12-01: Whispering Willows and TeakTown moved into ruby.dranzo.com
- **Why**: the `whisperingwillow` and `teaktown` cPanel accounts were removed in WHM on 2026-12-01
  (07:33 and 07:36 server time), with their files and databases. The user asked for new admins
  under ruby.dranzo.com instead of new accounts.
- **Where**: https://ruby.dranzo.com/whisperingwillows/admin/ and /teaktown/admin/, each with its own
  `api/`, database (`rubydranzo_ww`, `rubydranzo_tt`), DB user, `config.php` and upload folder
  (`~/whisperingwillows_admin_uploads`, `~/teaktown_admin_uploads`). Databases are not merged.
- **Data**: fresh. Bookings, users, rooms added live (WW's Bunk Beds and Mountain View Tent 2) and
  settings from the old accounts are gone; the server had no account backups. Built-in rooms,
  categories, colours and logos are as before. Sign-in: admin@ruby.com with the same password as
  Serenity: its stored hash was copied from `serenitydranzo_sr.users` (users tables backed up first in
  `~rubydranzo/rubys-backups-20261201-hosted/`; nobody saw or typed the password). Upload folder deleted.
  Later on 2026-12-01 WW's two rooms were added back through the admin's own `POST /rooms`, under
  Mountain View with no base rate: Bunk Beds (BB, 1–4 guests) and Mountain View Tent 2 (MV-TENT2,
  1–3 guests, copied from Mountain View Tent because its old code and capacity weren't recorded).
- **Portal**: `.env.*` hold full admin addresses (`VITE_*_ADMIN=https://host[/folder]/admin`);
  `src/apps.ts` frames `<origin><path>`; messages are matched to the sending frame, since two
  admins now share an origin. CSP `frame-src https://ruby.dranzo.com https://serenity.dranzo.com`.
- **Same origin**: WW, TT and the portal share ruby.dranzo.com's browser storage (each admin under
  its own key); sessions, APIs and databases stay separate (tested: each API rejects the other's token).
- **New files**: `scripts/build-hosted-admins.mjs`, `deploy/setup-hosted-admin.sh`. The admins'
  `src/lib/embed.ts` also trusts the local test portal at 127.0.0.1:8095.
- **Tests (local)**: portal 37/37 in both modes (`RUBYS_HOSTED=1` = admins in folders of one origin).
- **Backup**: `/home/rubydranzo/rubys-backups-20261201-hosted/portal-public_html.tgz` (portal before).

## 2026-12-01: Delete any room; design polish (all three admins)
- **Delete any room**: Room Configurations → Rooms now has a delete button on every room, built-in ones
  too. Same rule as before: refused while a booking, expense or user uses the room, and the last room
  can't be deleted. A built-in room is recorded in a new `removed_rooms` table (created on first use;
  the room's own name/category rows and its rate override are removed); added rooms are deleted as
  before. Bootstrap sends `removedRooms`. There is no "restore" button: re-add it with Add room, or
  delete its row from `removed_rooms`.
- **Design polish** (ui-ux-pro-max checklist; each property keeps its colours and logo):
  sidebar items get icons and 44 px rows; KPI cards get an icon, fixed-width figures, a soft shadow
  and two per row on phones; every clickable thing shows the pointer; 44 px edit/delete and menu
  buttons; "Skip to main content" link; honours "reduce motion"; a page-shaped placeholder instead
  of a spinner on first load.
- **Tests (local)**: 47/47 smoke on each admin; delete-room test (TT, Serenity) and room-edit test
  (TT, WW) pass; portal 37/37 with the admins in folders.
- **Deploy bundles**: `release/ruby-teaktown-20261201.zip`, `release/ruby-whisperingwillows-20261201.zip`
  (admin + api), `release/serenity-rooms-ui-20261201.zip` (admin + api/index.php + api/lib.php).
- **Deployed** 2026-12-01 to all three, backups first in `~/rubys-backups-20261201-roomsui/` (rubydranzo:
  per folder; serenitydranzo) with admin/, api/index.php, lib.php and a DB dump. Live builds: TT
  `index-Ry1Hhq7S.js`, WW `index-BxJ1AI3V.js`, Serenity `index-Dj1C_8qW.js`; no PHP error logs.

## 2026-12-04: New admin password; everything moved to rubyserenity.com
- **New password**: `deploy/set-admin-password.php` now takes several api folders and asks for the
  password once (each database is changed in its own PHP process; children get only the hash).
  The user typed a new admin@ruby.com password in WHM Terminal; it was set in rubydranzo_ww,
  rubydranzo_tt and serenitydranzo_sr (users tables backed up to `/root/rubys-backups-20261204/`).
- **Found on 2026-12-04** (changed on 2026-12-03 in WHM/cPanel, not by this project): account
  rubydranzo's domain was changed from ruby.dranzo.com to **rubyserenity.com** (ruby.dranzo.com is no
  longer on the server; Cloudflare gives 526); the portal's `.htaccess` frame-src was edited to
  rubyserenity.com + serenity.dranzo.com; Serenity's admin, api, website homepage and images were
  deleted to `~serenitydranzo/.trash/` with cPanel File Manager; serenity.dranzo.com now points to
  another host (the website is served from there; /admin gives 404). So no admin could load in the portal.
- **Serenity restored** in its own account (`public_html/admin`, `api` copied back from the trash; the
  trash copy is kept; backup `~serenitydranzo/rubys-backups-20261204-restore/`). Not reachable at
  serenity.dranzo.com any more, so it is unused.
- **Moved to rubyserenity.com** (user's choice): portal at https://rubyserenity.com/, admins at
  `/whisperingwillows/admin/`, `/teaktown/admin/` and, new, `/serenity/admin/` (files in account
  rubydranzo; database serenitydranzo_sr stays in account serenitydranzo; uploads copied to
  `~rubydranzo/serenity_admin_uploads`). Code changes: `embed.ts` PORTAL_ORIGINS and
  `public/.htaccess` frame-ancestors → https://rubyserenity.com in all three admins; portal
  `.env.production` addresses; `build-hosted-admins.mjs` builds Serenity too; live config.php
  ALLOWED_ORIGINS → https://rubyserenity.com. Deployed with `release/deploy-rubyserenity-20261204.sh`
  after backups in `~rubydranzo/rubys-backups-20261204-rubyserenity/` (portal + both folders + all
  three DB dumps). Checks: portal 200; each admin 200 and API login 401; the three panels load in
  the portal and all answer a sign-in; no PHP error logs. Not tested locally first (only origin strings
  and folder paths changed).
- **Password set again and confirmed**: the user ran `set-admin-password.php` once more for all three
  api folders and typed a new password (admin@ruby.com existed everywhere, so nothing was created;
  script deleted from the server afterwards). The user signed in at https://rubyserenity.com/ and
  confirmed all three panels open with it.

## 2026-12-08: Place and ID proof optional on New booking (all three admins)
- New booking no longer requires **Place** or **Attach document** (asterisks removed; a rejected file
  still blocks saving). Frontend only; the API already allowed both to be empty. Tested locally
  (booking saved without either). Deployed only `public_html/whisperingwillows/admin/` with
  `release/deploy-ww-admin-20261208.sh`; backup `~rubydranzo/rubys-backups-20261208-ww-admin/admin.tgz`.
  Live build `index-_fFE5VN4.js` (was `index-Zd3J7LTK.js`). Commit c91dd82 in whisperingwillows-admin.
- Same change in **TeakTown** (commit 243ced6, live `index-l4JZl_0M.js`, was `index-B9blZzFQ.js`) and
  **Serenity** (commit fabc58d, live `index-DMcYwTOB.js`, was `index-CV96Kk_K.js`), tested locally,
  deployed with `release/deploy-tt-sr-admin-20261208.sh`; backups
  `~rubydranzo/rubys-backups-20261208-tt-sr-admin/{teaktown,serenity}-admin.tgz`.

## 2026-12-09: Serenity — parts inside a room (Family Villa)
- Configuration → Rooms: a room can list parts under its Capacity ("Inside Family Villa"), each with a
  name and min–max guests; edited on the room's card (add / remove, up to 20). The room is still booked
  as one; parts appear nowhere else. Stored as JSON in `room_overrides.parts` (new column, schema v8,
  added by the API on its first request). Serenity only; TeakTown and Whispering Willows unchanged.
- Family Villa's parts set on the server: Room 1 (2–3 guests), Room 2 (2–3), Bunk bed (1–2). The villa's
  own capacity on the server is 2–10 (changed in the admin after the screenshot showed 1–2; left as is).
- Deployed with `release/deploy-sr-parts-20261209.sh` (checked the live API matched the 2026-12-04 code
  first). Backups `~rubydranzo/rubys-backups-20261209-sr-parts/` (Serenity files + full DB dump). Live
  build `index-CwHi5YXU.js` (was `index-DMcYwTOB.js`). Tested locally: add/edit/remove, duplicate names
  and min > max refused, phone width.
- New / Edit booking: when a room with parts is selected, a box under the room buttons lists them
  ("Family Villa includes Room 1 · 2–3 guests, …"); information only, the villa is still one room.
  Admin page only, deployed with `release/deploy-sr-admin-20261209b.sh`; backup
  `~rubydranzo/rubys-backups-20261209b-sr-admin/admin.tgz`. Live build `index-CfL3DYBu.js`.
- **Removed again the same day** (user's request): the booking-form box is gone; the live admin page
  was restored from that backup (`index-CwHi5YXU.js`, room-card parts kept). Code reverted in
  serenity-admin (BookingForm.tsx back to before 662ed04).

## Testing done (local)
`python tests/test_portal.py` against both admins running locally (`npm run local`) and the portal
dev server. Checks cover loading, sign-in, switching without reload, refresh, data and
token isolation, rights (Front Desk), framing by a non-portal site, "Sign out of all",
tablet/mobile layout. All passed.

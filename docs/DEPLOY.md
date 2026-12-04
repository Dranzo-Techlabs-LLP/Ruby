# Rubys Admin portal: deployment

| Site | Address | cPanel account | What runs there |
| --- | --- | --- | --- |
| Portal | https://rubyserenity.com | `rubydranzo` | static shell (`public_html`: `index.html`, `assets/`, `apps/`, `.htaccess`) |
| Whispering Willows | https://rubyserenity.com/whisperingwillows/admin/ | `rubydranzo` | `public_html/whisperingwillows/{admin,api}`, DB `rubydranzo_ww` (since 2026-12-01) |
| TeakTown | https://rubyserenity.com/teaktown/admin/ | `rubydranzo` | `public_html/teaktown/{admin,api}`, DB `rubydranzo_tt` (since 2026-12-01) |
| Serenity | https://rubyserenity.com/serenity/admin/ | `rubydranzo` | `public_html/serenity/{admin,api}`, uploads `~/serenity_admin_uploads`; DB `serenitydranzo_sr` stays in account `serenitydranzo` (since 2026-12-04) |

Account `rubydranzo`'s domain was ruby.dranzo.com until it was changed to rubyserenity.com in WHM on
2026-12-03; ruby.dranzo.com no longer exists. serenity.dranzo.com now points to another host (the
Serenity website); the old Serenity admin copy in `~serenitydranzo/public_html/{admin,api}` is unused.
Sections below that mention ruby.dranzo.com or serenity.dranzo.com are history.

The old `whisperingwillow` and `teaktown` cPanel accounts were removed in WHM on 2026-12-01, with
their files and databases. The sections below that mention them are history.

Server: WHM `vmi2490137.contaboserver.net` (167.86.105.17). DNS: Cloudflare, proxied.

## First deployment (2026-11-24)

1. **Cloudflare** (zone dranzo.com): added `A ruby → 167.86.105.17`, Proxied.
2. **WHM**: created account `rubydranzo`, domain `ruby.dranzo.com`, package `default`.
3. **Portal**: `npm run release` → `release/rubys-portal-*.zip`, uploaded to `/home/rubydranzo`,
   extracted into `public_html`, zip deleted.
4. **Whispering Willows admin**: backed up `public_html/admin` and `public_html/.htaccess` to
   `/home/whisperingwillow/rubys-backups-20261124/`; built with `npm run build`, packaged with
   `node scripts/package-admin.mjs C:/WhisperingWillows whispering-willows`, uploaded, extracted
   into `public_html`, zip deleted. This also shipped the Nov 19 responsive-tables change that had
   never been deployed (approved).
5. **Teak Town admin**: same, backup in `/home/teaktown/rubys-backups-20261124/`, package
   `node scripts/package-admin.mjs C:/TeakTownAdmin teaktown`. The website, API and `config.php`
   were not touched.
6. **SSL**: AutoSSL (Let's Encrypt) for `rubydranzo`.

Uploads were checked against their SHA-256 before extracting.

## Whispering Willows and TeakTown in folders of ruby.dranzo.com (2026-12-01)

Build both admins for their folders and zip them (`release/ruby-<folder>-<date>.zip`):
```
node scripts/build-hosted-admins.mjs
```
**First install** (done 2026-12-01): upload the zips, `deploy/setup-hosted-admin.sh` and
`deploy/set-admin-password.php` to `/home/rubydranzo/rubys-upload-hosted/`, then as root:
```
cd /home/rubydranzo/rubys-upload-hosted
bash setup-hosted-admin.sh teaktown tt ruby-teaktown-<date>.zip
bash setup-hosted-admin.sh whisperingwillows ww ruby-whisperingwillows-<date>.zip
php set-admin-password.php /home/rubydranzo/public_html/teaktown/api
php set-admin-password.php /home/rubydranzo/public_html/whisperingwillows/api
```
The setup script creates the database and user (random password, only in `config.php`, mode 600),
unpacks `admin/` and `api/`, keeps uploads in `~/<folder>_admin_uploads`, runs the installer
(admin@ruby.com with a random password), deletes `install.php` and empties `SEED_ACCOUNTS`.
It refuses to run if the folder, database or user already exists.

**Later releases** of these two: unzip the new bundle and copy `<folder>/admin/` (after removing the
old `assets/`) and `<folder>/api/{index.php,lib.php}` over the live ones; never `config.php`. Then
set folders 755 and files 644 under `public_html/<folder>` (zips made on Windows carry 777) and
`config.php` 600. Never chown or chmod `public_html` itself.

## Move to rubyserenity.com (2026-12-04)

Done with the one-off `release/deploy-rubyserenity-20261204.sh` (run as root from `/home/rubydranzo`
with the portal zip and the three `ruby-<folder>-20261204.zip` bundles). It backed up the portal
files, both admin folders and all three databases to `~rubydranzo/rubys-backups-20261204-rubyserenity/`,
replaced the portal and the TT/WW admin + API code, set their `config.php` `ALLOWED_ORIGINS` to
`https://rubyserenity.com`, and created `public_html/serenity/` with a `config.php` copied from the
serenitydranzo account (same database; `UPLOAD_DIR` → `~rubydranzo/serenity_admin_uploads`).
`install.php` was not deployed for Serenity. Details in [CHANGES.md](CHANGES.md).

The admin origin lives in four places; change all of them together if the domain changes again:
each admin's `src/lib/embed.ts` `PORTAL_ORIGINS` and `public/.htaccess` frame-ancestors, the
portal's `.env.production` `VITE_*_ADMIN`, and each live `config.php` `ALLOWED_ORIGINS`.

## Later releases

**The three admins** (`node scripts/build-hosted-admins.mjs` builds all three): unzip the new bundle
and copy `<folder>/admin/` and `<folder>/api/{index.php,lib.php,.htaccess,.user.ini}` over the live
ones, never `config.php` or `install.php`; then folders 755, files 644, `config.php` 600.

**Portal**:
```
npm run release
```
Upload `release/rubys-portal-*.zip` to `/home/rubydranzo`, extract into `public_html`, delete the zip,
then set `assets/` and `apps/` folders 755 and the portal files 644 (not `public_html` itself).

## Setting the admin password (one login for all three panels)

`deploy/set-admin-password.php` sets, or creates, a sign-in account's password in every admin
database you name, in one run. It lists each database's accounts, asks for the email and whether to
create it where missing, then asks for the password twice at a hidden prompt (you type it yourself).
For each database it backs up the `users` table, sets the password, and signs out that account's old
sessions. Upload it to `/root` (never `public_html`), then as root in WHM Terminal:
```
php /root/set-admin-password.php /home/rubydranzo/public_html/whisperingwillows/api /home/rubydranzo/public_html/teaktown/api /home/rubydranzo/public_html/serenity/api
rm /root/set-admin-password.php
```
The backups go to `/root/rubys-backups-<date>/`. It ends with "Done" only when every database was
changed. Last run 2026-12-04.

## Rollback

| To undo | Do |
| --- | --- |
| Portal framing of an admin | Copy `~/rubys-backups-20261124/admin/.htaccess` back over `public_html/admin/.htaccess` |
| An admin build | Copy `~/rubys-backups-20261124/admin/` back over `public_html/admin/` (the old `assets/index-*.js` files are still there too) |
| The rubyserenity.com move | Restore `~rubydranzo/rubys-backups-20261204-rubyserenity/files.tgz` into `public_html` (portal files, `teaktown/`, `whisperingwillows/`); remove `public_html/serenity/`. The `.sql.gz` dumps hold all three databases from before the move |
| The portal | Empty the portal files in `/home/rubydranzo/public_html` (never chmod/chown the folder itself) |

## Checks after a deploy
```
python tests/test_portal.py                   # local copies, separate origins
RUBYS_HOSTED=1 python tests/test_portal.py    # local copy of the hosted layout, admins in folders (port 8095)
curl -I https://rubyserenity.com/              # 200, CSP frame-src https://rubyserenity.com
curl -I https://rubyserenity.com/teaktown/admin/          # frame-ancestors 'self' https://rubyserenity.com, no X-Frame-Options
curl -I https://rubyserenity.com/whisperingwillows/admin/
curl -I https://rubyserenity.com/serenity/admin/
curl -s -o /dev/null -w '%{http_code}
' -X POST -H 'Content-Type: application/json' -d '{}' https://rubyserenity.com/serenity/api/login   # 401
```

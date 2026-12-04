# Rubys Admin

One place to manage **Whispering Willows**, **Teak Town** and **Serenity**: https://rubyserenity.com

The portal opens on **one sign-in page** (Admin ID + password). Only after signing in does it show
a top bar with the **Switch Admin Panel** drop-down and a profile menu, and below it the selected
admin, shown live from its own site:

| Panel | Admin | Source |
| --- | --- | --- |
| Whispering Willows | https://rubyserenity.com/whisperingwillows/admin/ | `C:\WhisperingWillows` |
| TeakTown | https://rubyserenity.com/teaktown/admin/ | `C:\TeakTownAdmin` |
| Serenity | https://rubyserenity.com/serenity/admin/ | `C:\SerenityAdmin` |

The sign-in page hands the Admin ID and password to each admin's own frame, and each admin signs
in through its own API, so one sign-in opens every admin where that account exists with the same
password. An admin that doesn't accept it asks for its own sign-in inside its panel. Each admin
keeps its own accounts, roles, API, database and uploads. The portal holds no data, tokens or
passwords, and never calls any admin's API. All three admins run in folders of rubyserenity.com
(same origin as the portal, so they share the browser's storage, each under its own key). The
site was ruby.dranzo.com until 2026-12-03, and Serenity was at serenity.dranzo.com until then
(see [docs/CHANGES.md](docs/CHANGES.md)). Every admin is kept loaded, so switching is instant; the address (`/ww/...`, `/tt/...`, `/sr/...`)
follows the admin's page, so a refresh or a shared link reopens the same place.

## Run it locally

Start the admins (`npm run local` in each project: WW on 8090, TT on 8091, Serenity on 8092), then:

```
npm install
npm run dev
```

Portal: http://localhost:5190. The admins only trust this local portal while they run locally too.

## Commands

| Command | What it does |
| --- | --- |
| `npm run dev` | Dev server on port 5190, framing the local admins (`.env.development`) |
| `npm run lint` | Type-check |
| `npm run build` | Production build to `dist/` plus a generated `.htaccess`; refuses to build without every admin address in `.env.production` |
| `npm run release` | `build`, then zips `dist/` into `release/` for cPanel |
| `node scripts/package-admin.mjs <admin project> <label>` | Zips an admin's built `dist/admin` for upload |
| `python tests/test_portal.py` | End-to-end test against the local copies |

## Layout

```
src/
├── App.tsx              # state, admin messages, address sync, sign out of all
├── apps.ts              # the admins: names, origins, colours
├── components/          # LoginScreen, SignInCard, TopBar, AppSwitcher, UserMenu, AdminFrame, RubyMark
└── lib/                 # route (addresses), menu
deploy/htaccess.template # security headers and routing for public_html
scripts/                 # build, package, package-admin, zip
docs/                    # PLAN.md, DEPLOY.md, CHANGES.md
```

Each admin carries a small add-on for the portal (`src/lib/embed.ts`, `src/components/EmbedBridge.tsx`)
and allows only `https://rubyserenity.com` to frame it. See [docs/CHANGES.md](docs/CHANGES.md).

Deploying: [docs/DEPLOY.md](docs/DEPLOY.md).

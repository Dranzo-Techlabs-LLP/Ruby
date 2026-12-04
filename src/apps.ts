// ------------------------------------------------------------------
//  The admin panels the portal can show.
//
//  Each one is the real admin with its own API, database, users and roles.
//  Some could run on their own domain (https://host/admin),
//  others in a folder of the portal's own site
//  (https://rubyserenity.com/teaktown/admin). The portal only frames the admin
//  page and never talks to any admin's API itself.
// ------------------------------------------------------------------

export type AppId = 'ww' | 'tt' | 'sr'

export interface AdminApp {
  id: AppId
  /** Shown in the switcher and the top bar. */
  name: string
  /** Origin of the admin's address, e.g. https://rubyserenity.com (from .env.*). */
  origin: string
  /** Path of the admin on that origin, no trailing slash, e.g. /teaktown/admin. */
  base: string
  /** Logo in public/apps/. */
  logo: string
  /** Top-bar stripe and badge colour. */
  accent: string
  /** The admin's own sidebar colour, used for the loading placeholder. */
  sidebar: string
  /** The admin's own page colour, used for the loading placeholder. */
  canvas: string
}

const env = import.meta.env

/** The admin's address (https://host/path/admin) split into origin and path; blank when unusable. */
function adminAddress(value: string | undefined): { origin: string; base: string } {
  const v = (value ?? '').trim().replace(/\/+$/, '')
  try {
    const u = new URL(v)
    if (u.search || u.hash || !/\/admin$/.test(u.pathname)) return { origin: '', base: '' }
    return { origin: u.origin, base: u.pathname }
  } catch {
    return { origin: '', base: '' }
  }
}

export const APPS: AdminApp[] = [
  {
    id: 'ww',
    name: 'Whispering Willows',
    ...adminAddress(env.VITE_WW_ADMIN),
    logo: '/apps/whispering-willows.png',
    accent: '#4fa3a9',
    sidebar: '#0c2529',
    canvas: '#faf7f0',
  },
  {
    id: 'tt',
    name: 'TeakTown',
    ...adminAddress(env.VITE_TT_ADMIN),
    logo: '/apps/teaktown.png',
    accent: '#c4a56a',
    sidebar: '#13261f',
    canvas: '#f7f4ee',
  },
  {
    id: 'sr',
    name: 'Serenity',
    ...adminAddress(env.VITE_SR_ADMIN),
    logo: '/apps/serenity.png',
    accent: '#c58a5a',
    sidebar: '#0f1712',
    canvas: '#f7f5f0',
  },
]

/** Opened when there is no earlier choice. */
export const DEFAULT_APP: AppId = 'ww'

export function appById(id: AppId): AdminApp {
  return APPS.find((a) => a.id === id)!
}

/** The admin page `path` (e.g. "/bookings/TT-00012"), framed in embed mode. */
export function frameUrl(app: AdminApp, path: string): string {
  const url = new URL(`${app.base}${path === '/' ? '/' : path}`, app.origin)
  url.searchParams.set('embed', 'rubys')
  return url.toString()
}

/** The admin opened on its own, for "Open in new tab". */
export function directUrl(app: AdminApp, path: string): string {
  return new URL(`${app.base}${path}`, app.origin).toString()
}

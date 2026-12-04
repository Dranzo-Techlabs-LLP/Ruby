// Production build of the portal into dist/, laid out like public_html:
//   index.html, assets/, apps/, favicon.svg and a generated .htaccess.
//
// Refuses to build unless every admin address in .env.production is a real
// https origin, because a wrong address would frame the wrong site.
import { readFileSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { build, loadEnv } from 'vite'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')

function fail(message) {
  console.error(`\n${message}\n`)
  process.exit(1)
}

const env = loadEnv('production', root, 'VITE_')
// Must match APPS in src/apps.ts.
const ADMINS = { VITE_WW_ADMIN: 'Whispering Willows', VITE_TT_ADMIN: 'TeakTown', VITE_SR_ADMIN: 'Serenity' }
const addresses = Object.fromEntries(Object.keys(ADMINS).map((key) => [key, (env[key] ?? '').trim()]))
const origins = {}
for (const [key, value] of Object.entries(addresses)) {
  if (!value) fail(`${key} is blank in .env.production. Set it to the admin's https address (e.g. https://example.com/admin).`)
  let u
  try { u = new URL(value) } catch { fail(`${key}="${value}" is not an address.`) }
  if (u.protocol !== 'https:' || u.search || u.hash || !/\/admin$/.test(u.pathname) || `${u.origin}${u.pathname}` !== value) {
    fail(`${key}="${value}" must be https://host[/folder]/admin, with no trailing slash.`)
  }
  origins[key] = u.origin
}
if (new Set(Object.values(addresses)).size !== Object.keys(addresses).length) fail('Every admin must have its own address.')

await build({ root, mode: 'production', logLevel: 'info' })

const frameSrc = [...new Set(Object.values(origins))].join(' ')
const htaccess = readFileSync(join(root, 'deploy', 'htaccess.template'), 'utf8').replaceAll('__FRAME_SRC__', frameSrc)
writeFileSync(join(root, 'dist', '.htaccess'), htaccess.replace(/\r\n/g, '\n'))

const framed = Object.entries(ADMINS).map(([key, name]) => `  ${name.padEnd(19)} ${addresses[key]}/`)
console.log(`\nPortal built in dist/. It frames:\n${framed.join('\n')}\n`)

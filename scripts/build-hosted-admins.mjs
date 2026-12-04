// Builds the TeakTown, Whispering Willows and Serenity admins for their folders on this site
// (https://rubyserenity.com/teaktown/, /whisperingwillows/ and /serenity/) and zips each one for upload.
//
//   node scripts/build-hosted-admins.mjs
//
// Output: release/ruby-<folder>-<yyyymmdd>.zip with
//   <folder>/admin/...   the admin page (Vite base /<folder>/admin/)
//   <folder>/api/...     index.php, lib.php, install.php, .htaccess, .user.ini
// config.php is never included: it is written once on the server (it holds the DB password).
// The admins' source stays in C:\TeakTownAdmin, C:\WhisperingWillows and C:\SerenityAdmin (regenerated with make_property.py).
import { execSync } from 'node:child_process'
import { cpSync, existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

const ADMINS = [
  { folder: 'teaktown', project: 'C:/TeakTownAdmin' },
  { folder: 'whisperingwillows', project: 'C:/WhisperingWillows' },
  { folder: 'serenity', project: 'C:/SerenityAdmin' },
]
const API_FILES = ['index.php', 'lib.php', 'install.php', '.htaccess', '.user.ini']
const root = join(import.meta.dirname, '..')
const stamp = new Date().toISOString().slice(0, 10).replaceAll('-', '')

for (const { folder, project } of ADMINS) {
  const out = join(project, 'dist-ruby')
  rmSync(out, { recursive: true, force: true })
  const adminDir = join(out, folder, 'admin')
  console.log(`\n== ${folder}: building ${project} for /${folder}/admin/`)
  execSync(`npx vite build --base /${folder}/admin/ --outDir dist-ruby/${folder}/admin --emptyOutDir`, {
    cwd: project, stdio: 'inherit', env: { ...process.env, VITE_API_BASE: `/${folder}/api` },
  })

  // The admin's .htaccess: SPA fallback for this folder
  const ht = join(adminDir, '.htaccess')
  const text = readFileSync(ht, 'utf8')
  if (!text.includes('RewriteBase /admin/')) throw new Error(`${ht}: RewriteBase /admin/ not found`)
  writeFileSync(ht, text.replace('RewriteBase /admin/', `RewriteBase /${folder}/admin/`)
    .replace(/^# .*lives at \/admin.*$/m, `# Admin SPA at /${folder}/admin/ on rubyserenity.com (public_html/${folder}/admin/.htaccess)`))

  // The API
  const apiDir = join(out, folder, 'api')
  mkdirSync(apiDir, { recursive: true })
  for (const f of API_FILES) cpSync(join(project, 'server', 'api', f), join(apiDir, f))
  const apiHt = join(apiDir, '.htaccess')
  const apiText = readFileSync(apiHt, 'utf8')
  if (!apiText.includes('RewriteBase /api/')) throw new Error(`${apiHt}: RewriteBase /api/ not found`)
  writeFileSync(apiHt, apiText.replace('RewriteBase /api/', `RewriteBase /${folder}/api/`))
  if (existsSync(join(apiDir, 'config.php'))) throw new Error('config.php must not be packaged')

  // Zip with Windows' tar (bsdtar): -a picks the format from the .zip name and keeps dot-files
  mkdirSync(join(root, 'release'), { recursive: true })
  const zip = join(root, 'release', `ruby-${folder}-${stamp}.zip`)
  rmSync(zip, { force: true })
  execSync(`"C:/Windows/System32/tar.exe" -a -c -f "${zip}" -C "${out}" ${folder}`, { stdio: 'inherit' })
  console.log(`== ${folder}: ${zip}`)
}

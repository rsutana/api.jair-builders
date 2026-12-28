/**
 * Makes what goes to the server, in build/hostinger: public_html/ (web app, index.php, .htaccess) and ims-app/ (Laravel).
 *
 *   node deploy/hostinger/build.mjs [path to web.jair-builders]
 *
 * Stop `pnpm dev` first: it uses the same .nuxt folder. `--built` takes the web app as last built.
 */
import { execFileSync } from 'node:child_process'
import { createHash } from 'node:crypto'
import { cpSync, existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const args = process.argv.slice(2)
const here = dirname(fileURLToPath(import.meta.url))
const api = resolve(here, '../..')
const web = resolve(args.find(arg => !arg.startsWith('--')) ?? join(api, '../web.jair-builders'))
const out = join(api, 'build/hostinger')
const site = join(out, 'public_html')
const app = join(out, 'ims-app')

function run(command, commandArgs, cwd, env = {}) {
  execFileSync(command, commandArgs, { cwd, env: { ...process.env, ...env }, stdio: 'inherit' })
}

/** CSP sources for the scripts written into the page. JSON blocks are data and need none. */
function inlineScriptHashes(html) {
  return [...html.matchAll(/<script(?![^>]*\ssrc=)([^>]*)>([\s\S]*?)<\/script>/g)]
    .filter(([, attributes]) => !attributes.includes('application/json'))
    .map(([, , code]) => `'sha256-${createHash('sha256').update(code).digest('base64')}'`)
}

rmSync(out, { recursive: true, force: true })
mkdirSync(site, { recursive: true })
mkdirSync(app, { recursive: true })

if (!args.includes('--built')) {
  run('pnpm', ['install', '--frozen-lockfile'], web)
  // Empty: the API is at the same address.
  run('pnpm', ['generate'], web, { NUXT_PUBLIC_API_BASE: '' })
}

const built = join(web, '.output/public')
const html = readFileSync(join(built, '200.html'), 'utf8')

if (!html.includes('apiBase:""')) {
  throw new Error('The web app was built for another API address. Run this without --built.')
}

for (const name of ['_nuxt', 'favicon.ico', '200.html']) {
  cpSync(join(built, name), join(site, name), { recursive: true })
}
cpSync(join(here, 'public_html/index.php'), join(site, 'index.php'))
const hashes = inlineScriptHashes(html)
const htaccess = readFileSync(join(here, 'public_html/.htaccess'), 'utf8')
writeFileSync(join(site, '.htaccess'), htaccess.replace("script-src 'self' __SCRIPT_HASHES__", ["script-src 'self'", ...hashes].join(' ')))

// What git knows or would add, so .env, logs and backups on this computer stay here.
const skipped = /^(tests|deploy|docs|\.docker|\.github|\.claude|public)\/|^(phpunit|phpstan)|^CLAUDE\.md$/
const files = execFileSync('git', ['ls-files', '-co', '--exclude-standard'], { cwd: api, encoding: 'utf8' }).split('\n')

for (const file of files.filter(file => file && !skipped.test(file) && existsSync(join(api, file)))) {
  cpSync(join(api, file), join(app, file))
}

if (existsSync(join(app, '.env'))) {
  throw new Error('.env must not be uploaded.')
}
cpSync(join(here, '.env.production.example'), join(app, '.env.production.example'))
// It belongs outside every public_html. Should it ever end up inside one, nothing in it is served.
writeFileSync(join(app, '.htaccess'), 'Require all denied\n')
run('composer', ['install', '--no-dev', '--no-scripts', '--optimize-autoloader', '--no-interaction', '--quiet'], app)

console.log(`\nReady in ${out}\nNext: docs/deploy-hostinger.md`)

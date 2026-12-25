#!/usr/bin/env node
/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

/**
 * Console error sweep — run this as the LAST task of any change.
 *
 * Drives a real headless Chrome through the app and fails if any page logs a
 * console error, an uncaught exception, a failed request or a non-2xx status.
 * Alpine expression compile failures are reported with the offending source,
 * because those never show up as a plain syntax message.
 *
 *   npm run check:console                       # every parameterless GET route + Studio tabs
 *   npm run check:console -- /dashboard /bom/1  # only the paths you name
 *   node scripts/console-check.mjs --guest      # logged-out pages only
 *   node scripts/console-check.mjs --modal      # also open the first modal form per page
 *   node scripts/console-check.mjs --base=http://127.0.0.1:8000
 *
 * Login: root / ROOT_PASSWORD from .env (override with CHECK_USER / CHECK_PASS).
 * Chrome: auto-detected; override with CHROME_PATH.
 *
 * Exit code 1 when anything failed, so it drops straight into CI.
 */
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

const argv = process.argv.slice(2);
const flag = (name) => argv.includes(`--${name}`);
const opt = (name, fallback) => {
  const hit = argv.find((a) => a.startsWith(`--${name}=`));
  return hit ? hit.slice(name.length + 3) : fallback;
};

const BASE = opt('base', 'http://127.0.0.1:8000').replace(/\/$/, '');
const GUEST = flag('guest');
const MODAL = flag('modal');
const explicitPaths = argv.filter((a) => !a.startsWith('--'));

const chromeCandidates = [
  process.env.CHROME_PATH,
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
  'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
  '/usr/bin/google-chrome',
  '/usr/bin/chromium-browser',
  '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
  'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
  'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
].filter(Boolean);

const CHROME = chromeCandidates.find((p) => existsSync(p));
if (!CHROME) {
  console.error('console-check: no Chrome/Edge found — set CHROME_PATH.');
  process.exit(2);
}

const { default: puppeteer } = await import('puppeteer-core');

/** Routes that only exist before (or instead of) a session. */
const GUEST_ROUTES = new Set([
  'login', 'super-admin', 'forgot-password', 'verify-email',
  'confirm-password', 'force-password', 'password.request', 'password.email',
]);

/** Studio tabs are the interesting part of a route that carries a {company}. */
const STUDIO_TABS = ['overview', 'modules', 'branding', 'menus', 'products', 'templates', 'users', 'database', 'theme'];

function envFile(key) {
  try {
    const line = readFileSync(path.join(ROOT, '.env'), 'utf8')
      .split(/\r?\n/)
      .find((l) => l.startsWith(`${key}=`));
    return line ? line.slice(key.length + 1).trim().replace(/^["']|["']$/g, '') : '';
  } catch {
    return '';
  }
}

function runPhp(args) {
  return execFileSync('php', args, { cwd: ROOT, encoding: 'utf8', maxBuffer: 16 * 1024 * 1024 });
}

function discoverPaths() {
  const routes = JSON.parse(runPhp(['artisan', 'route:list', '--json']));
  const paths = [];

  for (const route of routes) {
    const methods = String(route.method).split('|');
    if (!methods.includes('GET')) continue;
    const uri = String(route.uri).replace(/^\/+|\/+$/g, '');
    if (uri.includes('{')) continue;
    if (GUEST_ROUTES.has(uri)) continue;
    paths.push(`/${uri}`);
  }

  // Studio lives behind {company}, so it never shows up in the flat list.
  let companies = '1';
  try {
    const ids = runPhp(['artisan', 'tinker', '--execute=echo App\\Models\\Company::query()->orderBy("id")->pluck("id")->join(",");'])
      .replace(/\s+/g, '');
    if (/^\d+(,\d+)*$/.test(ids)) companies = ids;
  } catch {
    // Company lookup is a convenience — fall back to the first company.
  }

  for (const id of companies.split(',')) {
    for (const tab of STUDIO_TABS) paths.push(`/superadmin/companies/${id}/studio?tab=${tab}`);
  }

  return [...new Set(paths)].sort();
}

const PATHS = explicitPaths.length ? explicitPaths : discoverPaths();

const browser = await puppeteer.launch({
  executablePath: CHROME,
  headless: 'new',
  args: ['--no-sandbox', '--disable-gpu', '--window-size=1440,900'],
  defaultViewport: { width: 1440, height: 900 },
});

const page = await browser.newPage();

/**
 * Alpine compiles every expression through AsyncFunction and swallows the
 * SyntaxError into console.error, which loses the source. Wrap the constructor
 * so a compile failure prints the expression that broke.
 */
await page.evaluateOnNewDocument(() => {
  const proto = Object.getPrototypeOf(async function () {});
  const Original = proto.constructor;
  const Wrapped = function (params, body) {
    try {
      return new Original(params, body);
    } catch (error) {
      const expression = /__self\.result = ([\s\S]*?); __self\.finished/.exec(String(body));
      console.error(`[alpine-compile-fail] ${(expression?.[1] ?? body).trim().slice(0, 900)}`);
      throw error;
    }
  };
  Wrapped.prototype = Original.prototype;
  try {
    Object.defineProperty(proto, 'constructor', { value: Wrapped, writable: true, configurable: true });
  } catch {
    // Non-configurable runtime — the sweep still works, just without source.
  }
});

const report = [];

async function visit(pathname, isFirst) {
  const url = pathname.startsWith('http') ? pathname : BASE + pathname;
  const errors = [];
  const warnings = [];
  const failedRequests = [];

  const onConsole = (message) => {
    const text = message.text();
    if (message.type() === 'error') errors.push(`console: ${text}`);
    else if (message.type() === 'warning') warnings.push(`console: ${text}`);
  };
  const onPageError = (error) => errors.push(`uncaught: ${error.message}`);
  const onRequestFailed = (request) => {
    // Aborted navigations are routine (SPA/redirects), real failures are not.
    if (request.failure()?.errorText === 'net::ERR_ABORTED') return;
    failedRequests.push(`${request.failure()?.errorText} ${request.url()}`);
  };

  page.on('console', onConsole);
  page.on('pageerror', onPageError);
  page.on('requestfailed', onRequestFailed);

  let status = 0;
  try {
    const response = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
    status = response?.status() ?? 0;
    await new Promise((resolve) => setTimeout(resolve, isFirst ? 2500 : 1800));
  } catch (error) {
    errors.push(`navigation: ${error.message}`);
  }

  if (MODAL) {
    const modalUrl = await page.evaluate(() => {
      const link = document.querySelector('a[data-modal-form]');
      if (!link) return null;
      link.click();
      return link.getAttribute('href');
    });
    if (modalUrl) {
      await new Promise((resolve) => setTimeout(resolve, 2500));
      record(`${pathname} :: modal(${modalUrl})`, status, errors, warnings, failedRequests);
      errors.length = 0;
      warnings.length = 0;
      failedRequests.length = 0;
    }
  }

  page.off('console', onConsole);
  page.off('pageerror', onPageError);
  page.off('requestfailed', onRequestFailed);

  record(pathname, status, errors, warnings, failedRequests, page.url());
}

function record(pathname, status, errors, warnings, failedRequests, finalUrl = '') {
  report.push({
    path: pathname,
    status,
    finalUrl,
    errors: [...new Set(errors)],
    warnings: [...new Set(warnings)],
    failedRequests: [...new Set(failedRequests)],
  });
}

// ---- login -------------------------------------------------------------
if (! GUEST) {
  await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
  await page.type('input[name="email"]', process.env.CHECK_USER || 'root');
  await page.type('input[name="password"]', process.env.CHECK_PASS || envFile('ROOT_PASSWORD') || 'password');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }).catch(() => {}),
    page.click('button[type="submit"]'),
  ]);
  await new Promise((resolve) => setTimeout(resolve, 2500));

  if (page.url().includes('/login')) {
    console.error(`console-check: login failed at ${page.url()} — set CHECK_USER / CHECK_PASS.`);
    await browser.close();
    process.exit(2);
  }
  if (page.url().includes('force-password')) {
    console.error('console-check: account is parked on the forced-password screen — nothing can be swept.');
    await browser.close();
    process.exit(2);
  }
}

let first = true;
for (const pathname of PATHS) {
  await visit(pathname, first);
  first = false;
}

// ---- report ------------------------------------------------------------
const lines = [];
let failures = 0;

for (const entry of report) {
  const problems = [
    ...entry.errors,
    ...entry.failedRequests.map((r) => `request-failed: ${r}`),
    ...((entry.status < 200 || entry.status >= 400) ? [`HTTP ${entry.status}`] : []),
  ];

  if (!problems.length) {
    lines.push(`${entry.status} OK   ${entry.path}`);
    continue;
  }

  failures += 1;
  lines.push(`${entry.status} FAIL ${entry.path}`);
  for (const problem of [...new Set(problems)]) {
    lines.push(`        - ${problem.split('\n')[0].slice(0, 300)}`);
  }
}

const warningCount = report.reduce((sum, entry) => sum + entry.warnings.length, 0);
console.log(lines.join('\n'));
console.log(`\n${report.length} pages · ${failures} failed · ${warningCount} warnings`);

if (warningCount) {
  console.log('\nWarnings:');
  for (const entry of report) {
    for (const warning of entry.warnings) console.log(`  ${entry.path}: ${warning.slice(0, 300)}`);
  }
}

await browser.close();
process.exit(failures ? 1 : 0);

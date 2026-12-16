const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('@playwright/test');

const BASE = new URL(process.env.DEMO_BASE_URL || 'https://demo.multischoolerp.com');
const ROLES = [
  { key: 'platform-owner', slug: 'superadmin', label: 'Platform Owner' },
  { key: 'branch-admin', slug: 'branchadmin', label: 'Branch Admin' },
  { key: 'school-admin', slug: 'schooladmin', label: 'School Admin' },
  { key: 'teacher', slug: 'teacher', label: 'Teacher' },
  { key: 'accountant', slug: 'accountant', label: 'Accountant' },
  { key: 'parent', slug: 'parent', label: 'Student / Parent' },
];
const ROLE_FILTER = process.env.DEMO_AUDIT_ROLE_KEYS ? new Set(process.env.DEMO_AUDIT_ROLE_KEYS.split(',').map(value => value.trim()).filter(Boolean)) : null;
const ACTIVE_ROLES = ROLE_FILTER ? ROLES.filter(role => ROLE_FILTER.has(role.key)) : ROLES;
const MAX_PAGES = Math.max(1, Number(process.env.DEMO_AUDIT_MAX_PAGES_PER_ROLE || 1200)); // Safety cap applies to distinct route templates, not records
const DELAY = Math.max(0, Number(process.env.DEMO_AUDIT_DELAY_MS || 650));
const OUT = path.resolve(__dirname, '..', 'benchmark-output');
const SHOTS = path.join(OUT, 'screenshots');
fs.mkdirSync(SHOTS, { recursive: true });

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

async function gotoWithRetry(page, url, options = {}) {
  const timeout = options.timeout || 45000;
  for (let attempt = 0; attempt < 3; attempt++) {
    try { return await page.goto(url, { ...options, timeout }); }
    catch (error) {
      const message = String(error);
      if (/Download is starting|net::ERR_ABORTED/i.test(message) || attempt === 2 || !/Timeout|ERR_TIMED_OUT|ERR_CONNECTION|ERR_NETWORK_CHANGED/i.test(message)) throw error;
      await page.waitForTimeout(1500 * (attempt + 1));
    }
  }
  throw new Error('Navigation retry exhausted for ' + url);
}
const safeName = value => value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 65) || 'page';

function isDownloadUrl(href) {
  try { const u = new URL(href, BASE); return u.origin === BASE.origin && /(?:\/(?:template|sample-zip|pdf|excel|csv|workbook|evaluated-pdf)|\/invoice\/\d+)(?:\/|$)/i.test(u.pathname); } catch { return false; }
}

function canonicalPageKey(input) {
  const u = input instanceof URL ? new URL(input.href) : new URL(input, BASE);
  // Record IDs and generated UUIDs are data instances, not separate page templates.
  const pathname = u.pathname.split('/').map(segment =>
    /^\d+$/.test(segment) || /^[0-9a-f]{8}-[0-9a-f-]{27,}$/i.test(segment) ? ':id' : segment
  ).join('/');
  const params = new URLSearchParams();
  // Preserve only bounded pagination and tab state; discard record IDs, search strings and tracking noise.
  const pageNumber = Number(u.searchParams.get('page') || 1);
  if (Number.isInteger(pageNumber) && pageNumber >= 1 && pageNumber <= 3) params.set('page', String(pageNumber));
  const tab = u.searchParams.get('tab');
  if (tab && /^[a-z0-9_-]{1,40}$/i.test(tab)) params.set('tab', tab);
  return pathname + (params.size ? '?' + params.toString() : '');
}

function safeInternalUrl(href) {
  try {
    const u = new URL(href, BASE);
    if (u.origin !== BASE.origin || !['http:', 'https:'].includes(u.protocol) || isDownloadUrl(u.href) || /(?:^|\/)\.(?:env|git|svn|hg)(?:\/|$)/i.test(u.pathname)) return null;
    if (/\.(?:png|jpe?g|gif|svg|webp|pdf|zip|xlsx?|docx?|mp4|mp3|css|js|woff2?)(?:$|\?)/i.test(u.pathname)) return null;
    if (/(?:logout|signout|delete|destroy|remove|force-delete|download|export|print|payment|checkout|razorpay|stripe)/i.test(u.pathname)) return null;
    if (u.pathname === '/' || u.pathname.startsWith('/demo-login/')) return null;
    u.hash = '';
    return u;
  } catch { return null; }
}

async function inspectPage(page, role, index) {
  return page.evaluate(({ role, index }) => {
    const text = el => (el?.innerText || el?.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 500);
    const labelFor = el => {
      if (el.labels?.length) return [...el.labels].map(x => text(x)).join(' ');
      const wrapping = el.closest('label');
      if (wrapping) return text(wrapping);
      return el.getAttribute('aria-label') || el.getAttribute('placeholder') || '';
    };
    const fields = [...document.querySelectorAll('input,select,textarea')]
      .filter(el => !['hidden','submit','button','image'].includes((el.type || '').toLowerCase()))
      .map(el => ({
        tag: el.tagName.toLowerCase(), type: el.type || null, name: el.name || null,
        id: el.id || null, label: labelFor(el), placeholder: el.placeholder || null,
        required: !!el.required, disabled: !!el.disabled,
        options: el.tagName === 'SELECT' ? [...el.options].slice(0, 40).map(o => ({ label: text(o), value: o.value })) : undefined,
      }));
    const links = [...document.querySelectorAll('a[href]')].map(a => ({
      text: text(a), href: a.href, title: a.title || null,
      aria: a.getAttribute('aria-label') || null,
    })).filter(x => x.href);
    const buttons = [...document.querySelectorAll('button,[role="button"],input[type="submit"]')]
      .map(el => ({ text: text(el), type: el.type || null, aria: el.getAttribute('aria-label') || null, disabled: !!el.disabled }));
    const tables = [...document.querySelectorAll('table')].map(table => ({
      caption: text(table.querySelector('caption')),
      headers: [...table.querySelectorAll('thead th')].map(text),
      rows: table.querySelectorAll('tbody tr').length,
      sample: [...table.querySelectorAll('tbody tr')].slice(0, 3).map(row => text(row)),
    }));
    const headings = [...document.querySelectorAll('h1,h2,h3,h4')].map(el => ({ level: el.tagName.toLowerCase(), text: text(el) })).filter(x => x.text);
    const nav = [...document.querySelectorAll('nav,aside,[role="navigation"]')].map(text).filter(Boolean);
    const cards = [...document.querySelectorAll('.card,[class*="card"],[class*="stat"],[class*="widget"],[class*="dashboard"]')]
      .map(el => text(el)).filter(x => x.length > 8).slice(0, 80);
    return {
      role, index, url: location.href, title: document.title,
      viewport: { width: innerWidth, height: innerHeight, documentWidth: document.documentElement.scrollWidth, documentHeight: document.documentElement.scrollHeight },
      horizontalOverflow: document.documentElement.scrollWidth > innerWidth + 2,
      headings, nav: nav.slice(0, 15), links, buttons, fields, tables, cards,
      bodyText: text(document.body).slice(0, 16000),
      forms: [...document.forms].map(form => ({ action: form.action, method: (form.getAttribute('method') || 'get').toUpperCase(), fields: [...form.elements].map(el => ({ name: el.name || null, type: el.type || el.tagName.toLowerCase(), required: !!el.required })).slice(0, 80) })),
    };
  }, { role, index });
}

async function main() {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_EXECUTABLE_PATH || undefined });
  const results = [];
  try {
    for (const role of ACTIVE_ROLES) {
      const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, ignoreHTTPSErrors: false });
      const page = await context.newPage();
      // Some demo pages open native alerts while loading. Dismiss them safely; a page can
      // detach between dialog creation and dismissal during route navigation.
      page.on('dialog', dialog => { void dialog.dismiss().catch(() => {}); });
      page.setDefaultNavigationTimeout(25000);
      const consoleErrors = [];
      const resourceErrors = [];
      const failedResponses = [];
      page.on('console', msg => { if (msg.type() === 'error') { const message = msg.text().slice(0, 500); if (/Failed to load resource/i.test(message)) resourceErrors.push(message); else consoleErrors.push(message); } });
      page.on('pageerror', err => consoleErrors.push(String(err).slice(0, 500)));
      page.on('response', res => { if (res.status() >= 400) failedResponses.push({ status: res.status(), url: res.url() }); });
      const queue = [];
      const visited = new Set();
      const roleResult = { role: role.label, slug: role.slug, pages: [], errors: [], warnings: [], downloads: [], consoleErrors, resourceErrors, failedResponses };
      const retriedAfterSessionExpiry = new Set();
      try {
        const entry = new URL('/demo-login/' + role.slug, BASE).href;
        const response = await gotoWithRetry(page, entry, { waitUntil: 'domcontentloaded', timeout: 45000 });
        await page.waitForTimeout(1300);
        if (response && response.status() >= 400) throw new Error('Quick demo entry returned HTTP ' + response.status());
        queue.push(page.url());
        while (queue.length && (!MAX_PAGES || roleResult.pages.length < MAX_PAGES)) {
          const target = queue.shift();
          const parsed = new URL(target);
          const key = canonicalPageKey(parsed);
          if (visited.has(key)) continue;
          visited.add(key);
          try {
            const res = await gotoWithRetry(page, target, { waitUntil: 'domcontentloaded', timeout: 25000 });
            await page.waitForTimeout(DELAY);
            // Expand only explicit navigation disclosure controls; never click arbitrary page actions.
            await page.locator('nav button[aria-expanded="false"], aside button[aria-expanded="false"], [role="navigation"] button[aria-expanded="false"], nav [role="button"][aria-expanded="false"], aside [role="button"][aria-expanded="false"]').evaluateAll(els => els.forEach(el => el.click())).catch(() => {});
            await page.waitForTimeout(150);
            const record = await inspectPage(page, role.label, roleResult.pages.length + 1);
            if (record.url.includes('/login') && !record.url.includes('/demo-login/') && !target.includes('/login')) {
              if (!retriedAfterSessionExpiry.has(key)) { retriedAfterSessionExpiry.add(key); visited.delete(key); await gotoWithRetry(page, entry, { waitUntil: 'domcontentloaded', timeout: 45000 }); await page.waitForTimeout(1300); queue.unshift(target); }
              else roleResult.warnings.push('Role session expired again while revisiting ' + key + '; route was not classified as an application failure.');
              continue;
            }
            record.httpStatus = res ? res.status() : null;
            record.downloadLinks = record.links.filter(link => isDownloadUrl(link.href)).map(link => ({ text: link.text, href: link.href }));
            record.screenshot = path.relative(OUT, path.join(SHOTS, role.key + '-' + String(roleResult.pages.length + 1).padStart(2,'0') + '-' + safeName(new URL(page.url()).pathname) + '.jpg'));
            await page.screenshot({ path: path.join(OUT, record.screenshot), fullPage: true, type: 'jpeg', quality: 55, animations: 'disabled', timeout: 15000 }).catch(e => roleResult.errors.push('Desktop screenshot: ' + String(e).slice(0,250)));
            // Capture the same screen at a narrow mobile viewport; this is still read-only.
            await page.setViewportSize({ width: 390, height: 844 });
            await page.waitForTimeout(100);
            record.mobileViewport = await page.evaluate(() => ({
              width: innerWidth, height: innerHeight,
              documentWidth: document.documentElement.scrollWidth,
              documentHeight: document.documentElement.scrollHeight,
              horizontalOverflow: document.documentElement.scrollWidth > innerWidth + 2,
            }));
            record.mobileScreenshot = path.relative(OUT, path.join(SHOTS, role.key + '-' + String(roleResult.pages.length + 1).padStart(4,'0') + '-mobile-' + safeName(new URL(page.url()).pathname) + '.jpg'));
            await page.screenshot({ path: path.join(OUT, record.mobileScreenshot), fullPage: true, type: 'jpeg', quality: 55, animations: 'disabled', timeout: 15000 }).catch(e => roleResult.errors.push('Mobile screenshot: ' + String(e).slice(0,250)));
            await page.setViewportSize({ width: 1440, height: 1000 });
            roleResult.pages.push(record);
            for (const link of record.links) {
              const u = safeInternalUrl(link.href);
              if (!u) continue;
              const linkKey = canonicalPageKey(u);
              if (!visited.has(linkKey) && !queue.some(q => { const x = new URL(q); return canonicalPageKey(x) === linkKey; })) queue.push(u.href);
            }
          } catch (error) {
            if (/Download is starting/i.test(String(error))) roleResult.downloads.push(target);
            else if (/net::ERR_ABORTED/i.test(String(error))) roleResult.warnings.push('Navigation was interrupted by the browser while visiting ' + target);
            else roleResult.errors.push(target + ': ' + String(error).slice(0, 500));
          }
          await sleep(DELAY);
        }
        roleResult.visitedCount = visited.size;
        roleResult.canonicalRouteTemplates = [...visited].sort();
        roleResult.httpStatusCounts = roleResult.pages.reduce((counts, page) => {
          const status = String(page.httpStatus ?? 'unknown');
          counts[status] = (counts[status] || 0) + 1;
          return counts;
        }, {});
        roleResult.pagesQueuedButNotVisited = queue.length;
        roleResult.routeTemplateCapReached = queue.length > 0 && roleResult.pages.length >= MAX_PAGES;
      } catch (error) {
        roleResult.errors.push('Role entry failed: ' + String(error).slice(0, 1000));
      } finally {
        results.push(roleResult);
        await context.close();
      }
      console.log(role.label + ': inspected ' + roleResult.pages.length + ' pages; errors=' + roleResult.errors.length + '; consoleErrors=' + roleResult.consoleErrors.length);
    }
  } finally {
    await browser.close();
  }

  const summary = {
    source: BASE.origin,
    auditMode: 'read-only GET navigation; no forms submitted; no write actions clicked',
    generatedAt: new Date().toISOString(),
    roles: results.map(r => ({
      role: r.role, entry: '/demo-login/' + r.slug, pagesInspected: r.pages.length, downloadLinksSkipped: r.downloads.length + r.pages.reduce((n, page) => n + (page.downloadLinks?.length || 0), 0), uniqueRouteTemplates: r.visitedCount || 0, canonicalRouteTemplates: r.canonicalRouteTemplates || [], httpStatusCounts: r.httpStatusCounts || {}, pagesQueuedButNotVisited: r.pagesQueuedButNotVisited || 0, routeTemplateCapReached: !!r.routeTemplateCapReached, mobileOverflowPages: r.pages.filter(p => p.mobileViewport?.horizontalOverflow).length,
      pageTitles: r.pages.map(p => ({ url: p.url, title: p.title, headings: p.headings })),
      errors: r.errors, warnings: r.warnings, downloads: r.downloads, consoleErrors: r.consoleErrors.slice(0, 30), resourceErrors: r.resourceErrors.slice(0, 60),
      failedResponses: r.failedResponses.slice(0, 60),
      forms: r.pages.flatMap(p => p.forms.map(f => ({ page: p.url, ...f }))),
      notificationsIndicators: r.pages.flatMap(p => p.links.concat(p.buttons).filter(x => /notification|notice|message|alert|reminder|inbox|announcement|communication/i.test((x.text || '') + ' ' + (x.href || '') + ' ' + (x.aria || ''))).map(x => ({ page: p.url, ...x }))),
      pages: r.pages,
    })),
  };
  fs.writeFileSync(path.join(OUT, 'audit.json'), JSON.stringify(summary, null, 2));
  const lines = [
    '# MultiSchoolERP v3.8 live demo — automated role audit',
    '',
    '- Source: ' + BASE.origin,
    '- Mode: read-only browser navigation; no forms submitted and no write actions clicked.',
    '- Generated: ' + summary.generatedAt,
    '- Roles: ' + results.length,
    '- Total pages inspected: ' + results.reduce((n, r) => n + r.pages.length, 0),
    '- Distinct canonical route templates: ' + results.reduce((n, r) => n + (r.visitedCount || 0), 0),
    '',
    '## Role coverage',
    '',
    '| Role | Visits | Unique templates | Queued | HTTP failures | Forms | Tables | Mobile overflow | JavaScript errors | Resource errors | Downloads skipped | Audit errors |',
    '|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|',
  ];
  for (const r of results) {
    const pages = r.pages;
    lines.push('| ' + r.role + ' | ' + pages.length + ' | ' + (r.visitedCount || 0) + ' | ' + (r.pagesQueuedButNotVisited || 0) + ' | ' + pages.filter(p => p.httpStatus >= 400).length + ' | ' + pages.reduce((n,p)=>n+p.forms.length,0) + ' | ' + pages.reduce((n,p)=>n+p.tables.length,0) + ' | ' + pages.filter(p=>p.mobileViewport?.horizontalOverflow).length + ' | ' + r.consoleErrors.length + ' | ' + r.resourceErrors.length + ' | ' + (r.downloads.length + pages.reduce((n, page) => n + (page.downloadLinks?.length || 0), 0)) + ' | ' + r.errors.length + ' |');
  }
  for (const r of results) {
    lines.push('', '## ' + r.role, '');
    if (r.errors.length) lines.push('**Crawl errors:** ' + r.errors.join('; '), '');
    if (r.warnings.length) lines.push('**Crawl warnings:** ' + r.warnings.join('; '), '');
    const skippedDownloads = [...new Set(r.downloads.concat(r.pages.flatMap(page => (page.downloadLinks || []).map(link => link.href))))];
    if (skippedDownloads.length) lines.push('**Download endpoints skipped:** ' + skippedDownloads.join('; '), '');
    for (const p of r.pages) {
      lines.push('### ' + (p.title || p.url), '', '- URL: ' + p.url, '- HTTP: ' + p.httpStatus, '- Screenshot: ' + p.screenshot, '- Headings: ' + p.headings.map(h=>h.text).join(' / '), '- Forms: ' + p.forms.length + '; fields: ' + p.fields.length + '; tables: ' + p.tables.length, '- Horizontal overflow: ' + p.horizontalOverflow, '- Navigation links: ' + p.links.length, '- Actions/buttons: ' + p.buttons.map(b=>b.text).filter(Boolean).slice(0,25).join(' | '), '');
      if (p.fields.length) lines.push('**Fields:** ' + p.fields.map(f => [f.label || f.name || f.id || f.type, f.required ? '(required)' : ''].filter(Boolean).join(' ')).join('; '), '');
      if (p.tables.length) lines.push('**Tables:** ' + p.tables.map(t => t.headers.join(', ') + ' (' + t.rows + ' rows)').join('; '), '');
      if (p.bodyText) lines.push('<details><summary>Visible page text</summary>', '', p.bodyText, '', '</details>', '');
    }
  }
  lines.push('', '## Limitations', '', '- The crawler deduplicates record IDs into route templates, preserves only bounded pagination (pages 1–3) and tabs, captures desktop and 390px mobile screenshots, and caps each role at ' + MAX_PAGES + ' distinct route templates as a runaway-crawl safety guard.', '- It does not submit forms, trigger payment/approval/delete/export actions, or inspect private server databases.', '- Screens and routes hidden behind unexpanded client-side menus may require additional interaction-specific tests.', '- Public demo availability and session behaviour can change; evidence records the observed session only.');
  fs.writeFileSync(path.join(OUT, 'audit-summary.md'), lines.join('\n'));
  console.log('Audit complete. Total pages: ' + results.reduce((n, r) => n + r.pages.length, 0));
}

main().catch(error => { console.error(error); process.exitCode = 1; });
